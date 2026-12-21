<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class MakeUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:user';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a new administrator account for the admin panel';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->ask('What is the new user\'s email address?');
        $name = $this->ask('What is the new user\'s name?') ?: '';
        $password = $this->secret('What is the new user\'s password? (leave blank to generate a random one)');
        $generated = blank($password);

        if ($generated) {
            $password = Str::password(32);
        }

        $validator = Validator::make(compact('email', 'password'), [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', PasswordRule::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            $this->error('The user was not created.');

            return self::FAILURE;
        }

        // The "hashed" cast on the model hashes the password.
        $user = User::create(compact('email', 'name', 'password'));
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Created new user for email {$email}.");

        if ($generated) {
            if ($this->confirm('Send a password reset email so the user can choose a password?', true)) {
                Password::sendResetLink(['email' => $email]);
                $this->info("Sent password reset email to {$email}.");
            } else {
                $this->warn("Generated password (shown once): {$password}");
            }
        }

        $this->line('The user has to set up an authenticator app (MFA) on first sign-in.');

        return self::SUCCESS;
    }
}
