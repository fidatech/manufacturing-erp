<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Request;
use Masterminds\HTML5;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permissions, screen by screen (see App\Support\Access):
 *  1. a request needs its permission: opening a page, saving, deleting, printing, a PDF or an Excel file;
 *  2. a page is cleaned before it is sent: buttons, links, forms and "+ New" boxes that lead where the person
 *     may not go are taken out, and so is every element marked data-can="screen.action" they may not see.
 * The Administrator sees everything and their pages are never changed.
 */
class EnforceAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        Access::forget();
        $user = $request->user();
        // permissions as they are now (a role may have been changed since the user was loaded)
        $user?->unsetRelation('roles')->unsetRelation('permissions');
        $route = $request->route();

        if ($user && $route && ! $user->isAdmin()) {
            $need = Access::needs($route, $request);
            if ($need !== null) {
                $missing = array_values(array_filter($need, fn (string $permission) => ! Access::has($user, $permission)));
                if ($missing) {
                    abort(403, __('You do not have permission for this.'));
                }
            }
        }

        $response = $next($request);

        if ($user && ! $user->isAdmin() && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            $html = (string) $response->getContent();
            $clean = $this->clean($html, $request);
            if ($clean !== null) {
                $response->setContent($clean);
            }
        }

        return $response;
    }

    /** The page without what this person may not use or see, or null when nothing had to go. */
    private function clean(string $html, Request $request): ?string
    {
        if (! str_contains($html, '<html')) {
            return null;
        }
        $user = $request->user();
        $html5 = new HTML5(['disable_html_ns' => true]);
        $dom = $html5->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $own = $request->getSchemeAndHttpHost();
        $local = function (string $url) use ($own): ?string {
            $url = trim($url);
            if ($url === '' || str_starts_with($url, '#') || preg_match('/^(mailto|tel|javascript|data):/i', $url)) {
                return null;
            }
            if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
                return $own.$url;
            }

            return str_starts_with($url, $own.'/') || $url === $own ? $url : null;
        };
        $changed = false;
        $remove = function (DOMElement $el) use (&$changed) {
            $el->parentNode?->removeChild($el);
            $changed = true;
        };

        // anything marked as private: data-can="customer.balance" (or several: "a|b", any of them is enough)
        foreach (iterator_to_array($xpath->query('//*[@data-can]')) as $el) {
            $any = array_filter(array_map('trim', explode('|', $el->getAttribute('data-can'))));
            if (! collect($any)->contains(fn (string $p) => Access::has($user, $p))) {
                $remove($el);
            }
        }

        // forms that send somewhere this person may not
        foreach (iterator_to_array($xpath->query('//form[@action]')) as $form) {
            $url = $local($form->getAttribute('action'));
            if ($url === null) {
                continue;
            }
            $method = strtoupper($form->getAttribute('method') ?: 'GET');
            $spoof = $xpath->query('.//input[@name="_method"]', $form)->item(0);
            if ($method === 'POST' && $spoof instanceof DOMElement) {
                $method = strtoupper($spoof->getAttribute('value'));
            }
            if ($method !== 'GET' && ! Access::allowsUrl($user, $url, $method)) {
                $remove($form);
            }
        }

        // links: a button or a menu entry goes; a link inside text keeps its words
        foreach (iterator_to_array($xpath->query('//a[@href]')) as $link) {
            $url = $local($link->getAttribute('href'));
            if ($url === null || Access::allowsUrl($user, $url)) {
                continue;
            }
            $class = ' '.$link->getAttribute('class').' ';
            $button = preg_match('/ (btn|dropdown-item|nav-link|tab-item|quick-add|menu-link|stat-link) /', $class)
                || $link->hasAttribute('data-pdf') || $link->hasAttribute('data-print')
                || $xpath->query('ancestor::nav|ancestor::aside|ancestor::*[contains(concat(" ",@class," ")," page-header-actions ")]', $link)->length > 0;
            if ($button) {
                $remove($link);
            } else {
                $span = $dom->createElement('span');
                while ($link->firstChild) {
                    $span->appendChild($link->firstChild);
                }
                $link->parentNode?->replaceChild($span, $link);
                $changed = true;
            }
        }

        // "+ New" beside a pick list (and buttons that open such a form)
        foreach (iterator_to_array($xpath->query('//*[@data-quick-add]')) as $el) {
            $url = $local($el->getAttribute('data-quick-add'));
            if ($url !== null && ! Access::allowsUrl($user, $url)) {
                if (in_array($el->tagName, ['button', 'a'], true)) {
                    $remove($el);
                } else {
                    $el->removeAttribute('data-quick-add');
                    $el->removeAttribute('data-quick-title');
                    $changed = true;
                }
            }
        }

        return $changed ? $html5->saveHTML($dom) : null;
    }
}
