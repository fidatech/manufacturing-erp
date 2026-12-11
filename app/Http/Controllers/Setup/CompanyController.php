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

    /** Signature boxes of the delivery note and the goods received note, each on or off. */
    public const PAPER_BOXES = [
        'paper.dn.signature' => 'Delivery note: signature / stamp',
        'paper.dn.received' => 'Received by on delivery notes, quotations, orders and returns (only with the signature / stamp)',
        'paper.grn.signature' => 'Goods received note (GRN): signature / stamp',
        'paper.grn.received' => 'Goods received note (GRN): received by',
    ];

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
        // which signature boxes the delivery note and the GRN carry
        foreach (self::PAPER_BOXES as $key => $label) {
            Setting::updateOrCreate(['key' => $key], ['value' => $request->boolean(str_replace('.', '_', $key)) ? '1' : '0']);
        }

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
            $request->query('kind') === 'paper' => self::paperLogoPath(),
            $request->query('kind') === 'invoice' => self::logoPath(self::INVOICE_LOGO),
            $request->query('kind') === 'qr' => self::logoPath(self::INVOICE_QR),
            $request->boolean('print') => self::logoPath(self::PRINT_LOGO),
            default => self::logoPath(),
        };
        abort_unless($path, 404);
        if ($request->query('kind') === 'paper') {
            return response(self::grey($path)[1], 200, ['Content-Type' => self::grey($path)[0], 'Cache-Control' => 'public, max-age=86400']);
        }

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

    /**
     * The logo of every printed paper (bills, delivery notes, GRNs, receipts, statements, reports):
     * the bill logo when there is one, otherwise the black and white logo, otherwise the usual logo.
     * It is always printed in black and white.
     */
    public static function paperLogoPath(): ?string
    {
        return self::logoPath(self::INVOICE_LOGO) ?? self::printLogoPath();
    }

    /** Address of the paper logo (black and white), for papers printed straight from a screen. */
    public static function printLogoUrl(): ?string
    {
        $path = self::paperLogoPath();

        return $path ? route('company.logo', ['kind' => 'paper']).'&v='.substr(md5($path.'grey'), 0, 8) : null;
    }

    /** The paper logo (black and white) inside the page itself. */
    public static function logoDataUri(): ?string
    {
        $path = self::paperLogoPath();
        if (! $path) {
            return null;
        }
        [$type, $bytes] = self::grey($path);

        return 'data:'.$type.';base64,'.base64_encode($bytes);
    }

    /**
     * The picture in black and white (grey shades, see-through parts kept), worked out once per file.
     *
     * @return array{0: string, 1: string} type and bytes
     */
    private static function grey(string $path): array
    {
        $type = Storage::disk('local')->mimeType($path) ?: 'image/png';
        $bytes = Storage::disk('local')->get($path);
        if (! function_exists('imagefilter') || ! in_array($type, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return [$type, $bytes];
        }

        return \Illuminate\Support\Facades\Cache::rememberForever('logo.grey.'.md5($path.'|'.strlen($bytes)), function () use ($type, $bytes) {
            $image = @imagecreatefromstring($bytes);
            if (! $image) {
                return [$type, $bytes];
            }
            imagepalettetotruecolor($image);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefilter($image, IMG_FILTER_GRAYSCALE);
            ob_start();
            imagepng($image, null, 6);
            $png = (string) ob_get_clean();
            imagedestroy($image);

            return ['image/png', $png];
        });
    }

    /** Address of a sales bill picture (invoice or qr) for the settings page. */
    public static function pictureUrl(string $kind): ?string
    {
        $path = self::logoPath($kind === 'qr' ? self::INVOICE_QR : self::INVOICE_LOGO);

        return $path ? route('company.logo', ['kind' => $kind]).'&v='.substr(md5($path), 0, 8) : null;
    }

    /** The logo of sales bills inside the page: the same black and white paper logo as every other paper. */
    public static function invoiceLogoDataUri(): ?string
    {
        return self::logoDataUri();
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
