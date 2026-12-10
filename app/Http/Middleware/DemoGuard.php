<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On the public demo everyone shares one login, so nobody may lock the others out:
 * the demo login cannot be changed, switched off or deleted, the Administrator role cannot be
 * changed or deleted, and the company's logos and details stay as they are.
 * Everything else can be tried; the data goes back to the demo data every night.
 */
class DemoGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('demo.enabled') || $request->isMethodSafe()) {
            return $next($request);
        }

        $route = $request->route();
        $name = $route?->getName();
        $id = (int) $route?->parameter('id');
        $blocked = match (true) {
            in_array($name, ['users.update', 'users.destroy'], true) => $id === (int) User::where('email', config('demo.email'))->value('id'),
            in_array($name, ['roles.update', 'roles.destroy'], true) => $id === (int) \Spatie\Permission\Models\Role::where('name', User::ADMIN_ROLE)->value('id'),
            $name === 'company.update' => true,
            in_array($name, ['signature.mine.update', 'users.signature.update'], true) => true,   // a picture every visitor would see
            default => false,
        };
        if (! $blocked) {
            return $next($request);
        }

        $message = __('This is a demo: the demo login, its password and the company details cannot be changed. Everything else can be tried, and the data is reset every 24 hours.');

        return $request->expectsJson()
            ? response()->json(['message' => $message], 403)
            : back()->withInput($request->except(['password', 'password_confirmation']))->with('danger', $message);
    }
}
