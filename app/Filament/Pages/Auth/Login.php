<?php

namespace App\Filament\Pages\Auth;

use App\Auth\RecordAuthenticationActivity;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Filament's login page, extended to write failed multi-factor challenges and
 * rate-limited sign-in attempts to the audit log. Wrong passwords are logged
 * through Laravel's `Failed` event (see RecordAuthenticationActivity).
 */
class Login extends BaseLogin
{
    // Filament only lets Livewire call methods marked #[Exposed]; attributes are not inherited.
    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $isSubmittingMultiFactorChallenge = $this->isSubmittingMultiFactorChallenge();
        $user = $isSubmittingMultiFactorChallenge ? $this->getUserUndertakingMultiFactorAuthentication() : null;

        try {
            return parent::authenticate();
        } catch (ValidationException $exception) {
            $failedChallenge = collect($exception->errors())
                ->keys()
                ->contains(fn (string $key) => Str::startsWith($key, 'data.multiFactor'));

            if ($isSubmittingMultiFactorChallenge && $failedChallenge) {
                RecordAuthenticationActivity::record(
                    'mfa_failed',
                    'Failed sign-in: wrong multi-factor authentication code',
                    null,
                    $user,
                );
            }

            throw $exception;
        }
    }

    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        RecordAuthenticationActivity::record(
            'login_rate_limited',
            'Sign-in blocked: too many attempts',
            null,
            $this->getUserUndertakingMultiFactorAuthentication(),
            ['email' => RecordAuthenticationActivity::attemptedLogin($this->data ?? [])],
        );

        return parent::getRateLimitedNotification($exception);
    }
}
