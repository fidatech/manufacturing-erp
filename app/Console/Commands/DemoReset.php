<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * Puts the public demo back to its demo data: every table dropped and built again, the starting
 * records and the demo data loaded, files that visitors uploaded removed, everyone signed out.
 * Runs every night on the demo site (routes/console.php). Refuses anywhere DEMO_MODE is not on.
 */
class DemoReset extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Reset the public demo to its demo data (only where DEMO_MODE=true)';

    public function handle(): int
    {
        if (! config('demo.enabled')) {
            $this->error('DEMO_MODE is not on for this site. Nothing was changed.');

            return self::FAILURE;
        }

        Artisan::call('down', ['--retry' => 30]);
        try {
            Artisan::call('migrate:fresh', ['--force' => true]);
            Artisan::call('db:seed', ['--force' => true]);
            Artisan::call('db:seed', ['--class' => \Database\Seeders\DemoSeeder::class, '--force' => true]);

            // what visitors uploaded: documents, receipts, logos (the folders the app writes to)
            foreach (['documents', 'company'] as $folder) {
                File::deleteDirectory(storage_path('app/private/'.$folder));
            }
            foreach (File::files(storage_path('framework/sessions')) as $file) {
                if ($file->getFilename() !== '.gitignore') {
                    File::delete($file->getPathname());
                }
            }
            Artisan::call('cache:clear');
            File::put(storage_path('app/.demo-reset'), now()->toDateTimeString());
        } finally {
            Artisan::call('up');
        }

        $this->info('The demo is back to its demo data.');

        return self::SUCCESS;
    }
}
