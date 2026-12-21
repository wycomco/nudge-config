# CLAUDE.md

Guidance for working on this repository.

## What this is

**Nudge Config** is a small Laravel + Filament web app that wycomco uses to manage
[Nudge](https://github.com/macadmins/nudge) configurations for many customer
environments at once. Production instance: `https://nudge-config.wycomco.de`.

Two halves:

1. **Admin panel** (`/admin`, Filament). Staff maintain:
   - **Configurations** (one per customer/environment, addressed by a short `slug`)
   - **Major / minor macOS versions** with release dates and "about update" URLs
   - **Hardware models** (model identifiers like `Mac15,3`) with the highest macOS
     major version each model supports
2. **Public JSON endpoint** that Nudge on the Macs reads:
   `GET /macos/config/{slug}/model/{hw.model}` → `JsonConfigController@show`
   (rate limited, `throttle:nudge-config`). Nudge's LaunchAgent calls it with
   `-json-url`. It has no authentication on purpose, because Nudge cannot send
   credentials (see README "Usage").

Everything an admin enters ends up on customer Macs (button paths, URLs, texts).
Treat admin access as highly privileged.

## How the JSON is computed (`App\Models\Configuration::resolveNudgeConfig`)

- Look up the `HardwareModel` whose `model_identifier` JSON array contains the
  requested model (404 if unknown).
- Only **active** major versions are considered (`MajorOperatingSystem::active()`).
- Target OS = the *lower* of the hardware's max major OS and the configuration's
  (inherited) max major OS. If neither is set, use the newest major OS in the DB.
  Within that major, take the newest minor release that is older than
  `minor_update_deferral_days`.
- `nudge_config` (Filament Builder JSON: blocks `optionalFeatures`,
  `userExperience`, `userInterface`) is merged over the parent configuration's
  effective config (`parent_configuration`, recursive inheritance; deferral days
  and max OS are inherited the same way). The form rejects inheritance cycles.
- Two `osVersionRequirements` are emitted: a minor one (targeted at the current
  major) and a `default` one. `requiredInstallationDate` = release date +
  deferral days + user deferral days. `aboutUpdateURLs` are localised for every
  entry of `NUDGE_LOCALES` by rewriting Apple URLs (`localizeAppleUrl`).
- `null` values are stripped from the output (empty form fields are stored as
  null, and Nudge fails on null).
- App-specific settings live in `config/nudge.php` (env `NUDGE_*`).

`App\Models\NudgeConfig` is an unused leftover that holds a sample Nudge config.

## Data maintenance

macOS releases and hardware models come from two places:

1. **SOFA sync** (`php artisan nudge:sync-sofa`, `App\Services\Sofa\SofaSync`),
   scheduled daily (`routes/console.php`, needs the cron `php artisan schedule:run`)
   and available as "Sync with SOFA" on the Major OS and Hardware lists. It reads
   the SOFA feed (`NUDGE_SOFA_URL`) and:
   - matches by version (macOS) and model identifier (hardware), never by name;
   - never changes rows whose `source` is `manual` (any save by a signed-in admin
     sets it, `App\Models\Concerns\HasDataSource`); differences are logged once
     as `sofa_differs`;
   - creates new **major** versions with `is_active = false`. Inactive majors are
     never targeted; an admin approves them ("Approve" action), and all admins get
     a mail (`MajorVersionAwaitingApproval`);
   - only syncs releases of the last `NUDGE_SOFA_MAX_AGE_DAYS` (365) days, and drops
     releases with future dates, a device scope other than `universal`, or a date
     later than a higher version of the same major (SOFA has placeholder dates for
     old releases). Links are only taken from `support.apple.com`;
   - never deletes, writes in one transaction, skips the run if the feed's
     `UpdateHash` is unchanged (`--force`), and supports `--dry-run`;
   - marks its audit log entries with `via: SOFA sync`; a failed scheduled run
     mails all admins (at most once a day).
2. **Seeders** (upserts) in `database/seeders/`: `MajorOperatingSystemSeeder`,
   `MinorOperatingSystemSeeder` and `HardwareModelSeeder`. They are the initial
   data for new installations (`source = seeder`). `UpdateSeeder` overwrites rows
   regardless of `source`, so don't run it in deployments that use the SOFA sync.

`UsersSeeder` only runs in `APP_ENV=local` and prints a random password.

## Stack

- PHP ≥ 8.4 (Symfony 8 and activitylog v5 need it), Laravel 13, Filament 5 (Livewire 4), `webbingbrasil/filament-copyactions`
  for the "Copy URL" table action
- Authentication is **Filament only** (`AdminPanelProvider`): login, password
  reset, profile, and mandatory app-based MFA (`NUDGE_MFA_REQUIRED`; columns
  `app_authentication_secret` / `app_authentication_recovery_codes`).
  There is no registration and no API. Accounts are created with
  `php artisan make:user`, and every user is an admin (`User::canAccessPanel`).
- Jetstream/Fortify/Sanctum and the Vite/Tailwind front-end were removed in the
  2026-12 security upgrade. Don't reintroduce them.
- No Node build: Filament's assets are published to `public/js/filament`,
  `public/css/filament` by `php artisan filament:upgrade` (runs from
  `post-autoload-dump`). Commit the regenerated files after a Filament update.
- Tests: Pest 5 in `tests/Feature` (JSON endpoint behaviour, auth surface,
  `make:user`, inheritance cycles, audit log).
- Database: SQLite by default (`database/database.sqlite`, gitignored).

## Local development

PHP and Composer come from Laravel Herd (`php`/`composer` are shell aliases for
`herd php`/`herd composer`; in non-interactive shells call `herd php` directly).

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate --seed   # prints the local admin password
php artisan serve
php artisan test
```

`phpunit.xml` runs tests on in-memory SQLite with its own `APP_KEY`. Never point
tests at a real database, because tests use `RefreshDatabase`.

## Upgrading dependencies

- `composer outdated -D` and `composer audit` must be clean before a release.
- Filament major upgrades: `composer require filament/upgrade:"^N.0" --dev -W`,
  run `vendor/bin/filament-vN` (pipe empty input to accept the default `app`
  directory), follow the printed commands, then remove `filament/upgrade`.
- After upgrading, run the tests and open the admin panel. Check that saving a
  configuration leaves the JSON output unchanged.

## Conventions

- Git flow: `main` (releases), `develop`, `feature/*`, `release/*`. A release
  merges `release/x.y.z` into `main` and back into `develop`.
- Keep `CHANGELOG.md` (Keep a Changelog) updated with every user-visible change.

## Security notes

- Only the JSON endpoint, `/up`, and Filament's login and password-reset pages
  may be reachable without authentication. `tests/Feature/AuthenticationSurfaceTest.php`
  guards this.
- Configuration slugs are the only thing protecting a customer's config from
  being read. They are short and guessable (max 10 chars). The JSON contains no
  credentials, but it reveals customer names and policies.
- **Audit log** (`spatie/laravel-activitylog` v5, table `activity_log`, read-only
  in the panel under "Audit log", `App\Filament\Resources\ActivityResource`):
  - Log `audit`: create/update/delete of `Configuration`, `MajorOperatingSystem`,
    `MinorOperatingSystem`, `HardwareModel` (trait `App\Models\Concerns\RecordsAuditLog`)
    and `User`, with the acting user, old/new values, IP and user agent
    (`App\Support\LogActivityAction`). New models that admins can edit must use
    the trait.
  - `User` logs only `name`, `email`, `email_verified_at`. Changes to the password
    or MFA secret/recovery codes are logged by name only (`changed_secrets`), never
    their values. Keep it that way when adding sensitive columns.
  - Log `auth`: sign-in, sign-out, failed sign-in (wrong password, wrong MFA code,
    rate limit; with the attempted email) and password reset
    (`App\Auth\RecordAuthenticationActivity`, `App\Filament\Pages\Auth\Login`).
  - Changes made outside Eloquent are not logged per record: the seeders upsert
    via the query builder (`UpdateSeeder` writes one `seeded` entry), and direct
    database access bypasses the log entirely. Anyone with database or shell
    access can alter the log, so it guards against panel misuse, not against a
    compromised server.
  - Nothing deletes old entries automatically (`activitylog:clean` is not scheduled).
