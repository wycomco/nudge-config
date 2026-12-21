<?php

namespace App\Models;

use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Contracts\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    use HasFactory;
    use InteractsWithAppAuthentication;
    use InteractsWithAppAuthenticationRecovery;
    use LogsActivity;
    use Notifiable;

    /**
     * Secrets whose values must never reach the audit log. A change to one of
     * them is recorded by name only (properties.changed_secrets).
     */
    private const AUDIT_SECRETS = [
        'password',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('audit')
            ->logOnly(['name', 'email', 'email_verified_at'])
            ->logOnlyDirty()
            // "Remember me" rotates the token on sign-in and sign-out; that is not an account change.
            ->dontLogIfAttributesChangedOnly(['remember_token', 'updated_at']);
    }

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        if ($eventName !== 'updated') {
            return;
        }

        $changedSecrets = array_values(array_intersect(self::AUDIT_SECRETS, array_keys($this->getChanges())));

        if ($changedSecrets !== []) {
            $activity->properties = collect($activity->properties)->put('changed_secrets', $changedSecrets);
        }
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Determine if the user can access the Filament admin panel.
     *
     * There is no self-registration: every account is created by an administrator
     * (`php artisan make:user`), so every account is an administrator.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
