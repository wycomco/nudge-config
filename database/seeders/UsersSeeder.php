<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

class UsersSeeder extends Seeder
{
    /**
     * Create a first admin account for local development.
     *
     * The password is random and printed once: a well-known default password would
     * let anybody sign in and enrol their own MFA device if this ever ran on a
     * reachable instance.
     */
    public function run(): void
    {
        $email = 'admin@'.parse_url(Config::get('app.url'), PHP_URL_HOST);

        if (User::where('email', $email)->exists()) {
            return;
        }

        $password = Str::password(24);

        $user = new User;
        $user->name = 'Nudge Admin';
        $user->email = $email;
        $user->password = $password;
        $user->email_verified_at = now();
        $user->save();

        $this->command?->warn("Created {$email} with password: {$password}");
    }
}
