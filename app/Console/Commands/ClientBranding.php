<?php

namespace App\Console\Commands;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Puts a client's own bill pictures and contact details in place, from resources/clients/{client}/branding.php.
 * Pictures replace those in Settings → Company whenever a file in that folder changes; texts fill only empty settings.
 * Running it again with nothing changed does nothing.
 */
class ClientBranding extends Command
{
    protected $signature = 'app:client-branding {client : Short name, e.g. kanozay}';

    protected $description = "Apply a client's bill logo, QR code and contact details";

    public function handle(): int
    {
        $client = strtolower((string) $this->argument('client'));
        $folder = resource_path('clients/'.$client);
        if (! preg_match('/^[a-z0-9_-]+$/', $client) || ! is_file($folder.'/branding.php')) {
            $this->info("No branding for {$client}.");

            return self::SUCCESS;
        }

        $files = glob($folder.'/*') ?: [];
        sort($files);
        $hash = md5(implode('|', array_map(fn ($f) => basename($f).':'.md5_file($f), $files)));
        $flag = 'branding.'.$client;
        if (Setting::where('key', $flag)->value('value') === $hash) {
            $this->info("The branding of {$client} is up to date.");

            return self::SUCCESS;
        }

        $branding = require $folder.'/branding.php';

        foreach ($branding['pictures'] ?? [] as $key => $file) {
            $target = 'company/'.$client.'-'.basename($file);
            $old = Setting::where('key', $key)->value('value');
            if ($old && $old !== $target) {
                Storage::disk('local')->delete($old);
            }
            Storage::disk('local')->put($target, file_get_contents($folder.'/'.$file));
            Setting::updateOrCreate(['key' => $key], ['value' => $target]);
        }

        foreach ($branding['settings'] ?? [] as $key => $value) {
            $setting = Setting::firstOrNew(['key' => $key]);
            if (blank($setting->value)) {
                $setting->value = $value;
                $setting->save();
            }
        }

        Setting::updateOrCreate(['key' => $flag], ['value' => $hash]);
        app()->forgetInstance('erp.settings');
        $this->info("Applied the branding of {$client}.");

        return self::SUCCESS;
    }
}
