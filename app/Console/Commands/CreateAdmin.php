<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Asks for the name, email and password, or, for a deploy script, takes them without asking:
 *
 *   ADMIN_PASSWORD=... php artisan app:create-admin --name="..." --email=... --if-missing
 *
 * The password comes from the ADMIN_PASSWORD environment variable, never from the command line,
 * so it does not show in the server's process list. With --if-missing an existing email is not an error.
 */
class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin
        {--name= : Full name (no question asked)}
        {--email= : Email address (no question asked; the password is read from ADMIN_PASSWORD)}
        {--if-missing : Do nothing, successfully, when this email already has an account}';

    protected $description = 'Create an administrator account (asks for name, email and password)';

    public function handle(): int
    {
        if ($this->option('email')) {
            $password = (string) getenv('ADMIN_PASSWORD');
            $data = [
                'name' => trim((string) ($this->option('name') ?: 'Administrator')),
                'email' => strtolower(trim((string) $this->option('email'))),
                'password' => $password,
                'password_confirmation' => $password,
            ];
            if ($this->option('if-missing') && User::where('email', $data['email'])->exists()) {
                $this->info("Administrator {$data['email']} already exists. Nothing was changed.");

                return self::SUCCESS;
            }
        } else {
            $data = [
                'name' => trim((string) $this->ask('Full name')),
                'email' => strtolower(trim((string) $this->ask('Email address'))),
                'password' => (string) $this->secret('Password (at least 8 characters)'),
                'password_confirmation' => (string) $this->secret('Repeat the password'),
            ];
        }

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        Permissions::sync();

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $user->assignRole(User::ADMIN_ROLE);

        $this->info("Administrator {$data['email']} created. You can sign in now.");

        return self::SUCCESS;
    }
}
