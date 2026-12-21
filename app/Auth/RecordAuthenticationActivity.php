<?php

namespace App\Auth;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;

/**
 * Writes sign-ins, sign-outs, failed sign-ins and password resets to the
 * audit log (log name "auth"). Passwords and one-time codes are never logged.
 *
 * Registered with Event::subscribe() in AppServiceProvider. It deliberately lives
 * outside app/Listeners so event discovery does not register it a second time.
 */
class RecordAuthenticationActivity
{
    public const LOG_NAME = 'auth';

    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Logout::class => 'handleLogout',
            Failed::class => 'handleFailed',
            PasswordReset::class => 'handlePasswordReset',
        ];
    }

    public function handleLogin(Login $event): void
    {
        self::record('login', 'Signed in', $event->user, $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        self::record('logout', 'Signed out', $event->user, $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        self::record('login_failed', 'Failed sign-in: wrong email address or password', null, $event->user, [
            'email' => self::attemptedLogin($event->credentials),
        ]);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        self::record('password_reset', 'Password reset via email link', $event->user, $event->user);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    public static function record(
        string $event,
        string $description,
        ?Authenticatable $causer,
        ?Authenticatable $subject,
        array $properties = [],
    ): void {
        $logger = activity(self::LOG_NAME)
            ->event($event)
            ->withProperties(array_filter($properties, fn ($value) => ! is_null($value)));

        $causer instanceof Model ? $logger->causedBy($causer) : $logger->causedByAnonymous();

        if ($subject instanceof Model) {
            $logger->performedOn($subject);
        }

        $logger->log($description);
    }

    /**
     * The login name that was tried (never the password).
     *
     * @param  array<string, mixed>  $credentials
     */
    public static function attemptedLogin(#[\SensitiveParameter] array $credentials): ?string
    {
        $login = $credentials['email'] ?? null;

        return is_string($login) ? Str::limit($login, 255, '') : null;
    }
}
