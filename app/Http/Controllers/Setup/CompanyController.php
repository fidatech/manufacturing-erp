<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Company name, logo, phone and address as they appear on screen and on printed bills. */
class CompanyController extends Controller
{
    public const FIELDS = [
        'company_name' => 'Company name',
        'company_name_local' => 'Company name (Dari / Pashto)',
        'company_phone' => 'Phone',
        'company_email' => 'Email',
        'company_email_2' => 'Second email',
        'company_address' => 'Address',
        'company_address_local' => 'Address (Dari / Pashto)',
        'invoice_note' => 'Note printed at the bottom of every bill',
    ];

    public function edit(): View
    {
        Gate::authorize('setup.view');

        return view('setup.company', ['fields' => self::FIELDS, 'hasLogo' => (bool) self::logoPath(), 'hasPrintLogo' => (bool) self::logoPath(self::PRINT_LOGO),
            'hasInvoiceLogo' => (bool) self::logoPath(self::INVOICE_LOGO), 'hasInvoiceQr' => (bool) self::logoPath(self::INVOICE_QR)]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('setup.manage');

        $data = $request->validate(array_fill_keys(array_keys(self::FIELDS), ['nullable', 'string', 'max:500']) + [
            // a small picture keeps every page fast on a slow connection
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:300'],
            'remove_logo' => ['nullable'],
            // a black and white logo for printed papers (receipts, bills, statements, reports)
            'print_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:300'],
            'remove_print_logo' => ['nullable'],
            // the black and white logo printed at the top of sales bills
            'invoice_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:300'],
            'remove_invoice_logo' => ['nullable'],
            // a QR code picture printed beside the contact details on sales bills (e.g. a WhatsApp link)
            'invoice_qr' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:300'],
            'remove_invoice_qr' => ['nullable'],
            'app_font' => ['nullable', Rule::in(array_keys(config('fonts')))],
        ]);

        foreach (array_keys(self::FIELDS) as $key) {
            Setting::updateOrCreate(['key' => $key], ['value' => $data[$key] ?? null]);
        }

        Setting::updateOrCreate(['key' => 'app_font'], ['value' => $data['app_font'] ?? null]);

        $this->keepLogo($request, 'logo', 'remove_logo', self::LOGO);
        $this->keepLogo($request, 'print_logo', 'remove_print_logo', self::PRINT_LOGO);
        $this->keepLogo($request, 'invoice_logo', 'remove_invoice_logo', self::INVOICE_LOGO);
        $this->keepLogo($request, 'invoice_qr', 'remove_invoice_qr', self::INVOICE_QR);
        app()->forgetInstance('erp.settings');
        audit('updated', null, 'Company settings');

        return back()->with('success', __('Saved.'));
    }

    /** Replace or remove one of the logos. */
    private function keepLogo(Request $request, string $field, string $remove, string $key): void
    {
        if ($request->boolean($remove) || $request->hasFile($field)) {
            if ($old = self::logoPath($key)) {
                Storage::disk('local')->delete($old);
            }
            Setting::updateOrCreate(['key' => $key], ['value' => null]);
        }
        if ($request->hasFile($field)) {
            Setting::updateOrCreate(['key' => $key], ['value' => $request->file($field)->store('company', 'local')]);
        }
    }

    /** A logo file (?print=1 for the black and white one, ?kind=invoice or ?kind=qr for the sales bill pictures). Browsers keep it for a day. */
    public function logo(Request $request): Response
    {
        $path = match (true) {
            $request->query('kind') === 'invoice' => self::logoPath(self::INVOICE_LOGO),
            $request->query('kind') === 'qr' => self::logoPath(self::INVOICE_QR),
            $request->boolean('print') => self::logoPath(self::PRINT_LOGO),
            default => self::logoPath(),
        };
        abort_unless($path, 404);

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => Storage::disk('local')->mimeType($path) ?: 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public const LOGO = 'company_logo';

    public const PRINT_LOGO = 'company_logo_print';

    public const INVOICE_LOGO = 'company_logo_invoice';

    public const INVOICE_QR = 'company_invoice_qr';

    public static function logoPath(string $key = self::LOGO): ?string
    {
        $path = Setting::where('key', $key)->value('value');

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    /** Address of the logo with a version, or null when the company has none. */
    public static function logoUrl(): ?string
    {
        $path = self::logoPath();

        return $path ? route('company.logo').'?v='.substr(md5($path), 0, 8) : null;
    }

    /** The logo for papers: the black and white one when there is one, otherwise the usual logo. */
    public static function printLogoPath(): ?string
    {
        return self::logoPath(self::PRINT_LOGO) ?? self::logoPath();
    }

    /** Address of the paper logo, for papers printed straight from a screen. */
    public static function printLogoUrl(): ?string
    {
        if ($path = self::logoPath(self::PRINT_LOGO)) {
            return route('company.logo', ['print' => 1]).'&v='.substr(md5($path), 0, 8);
        }

        return self::logoUrl();
    }

    /** The paper logo inside the page itself, for printed papers (receipts, bills, statements, reports). */
    public static function logoDataUri(): ?string
    {
        $path = self::printLogoPath();

        return $path ? 'data:'.(Storage::disk('local')->mimeType($path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($path)) : null;
    }

    /** Address of a sales bill picture (invoice or qr) for the settings page. */
    public static function pictureUrl(string $kind): ?string
    {
        $path = self::logoPath($kind === 'qr' ? self::INVOICE_QR : self::INVOICE_LOGO);

        return $path ? route('company.logo', ['kind' => $kind]).'&v='.substr(md5($path), 0, 8) : null;
    }

    /** The logo of sales bills inside the page: the invoice logo, otherwise the paper logo. */
    public static function invoiceLogoDataUri(): ?string
    {
        return self::dataUri(self::logoPath(self::INVOICE_LOGO) ?? self::printLogoPath());
    }

    /** The QR code of sales bills inside the page, or null. */
    public static function invoiceQrDataUri(): ?string
    {
        return self::dataUri(self::logoPath(self::INVOICE_QR));
    }

    private static function dataUri(?string $path): ?string
    {
        return $path ? 'data:'.(Storage::disk('local')->mimeType($path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($path)) : null;
    }
}
