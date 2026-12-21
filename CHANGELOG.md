# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.5.0] - 2026-12-21

### Added

- Daily sync of macOS versions and hardware models with the [SOFA feed](https://sofa.macadmins.io) (`php artisan nudge:sync-sofa`, "Sync with SOFA" in the admin panel). Needs the Laravel scheduler (`php artisan schedule:run` in cron)
- Entries created or edited in the admin panel are marked as manual and never changed by the sync; differences to SOFA are noted in the audit log
- New major versions from SOFA are added inactive and have to be approved by an admin; all admins get an email. Inactive major versions are never offered to Macs
- Email to all admins when the scheduled sync fails
- New settings `NUDGE_SOFA_SYNC`, `NUDGE_SOFA_URL`, `NUDGE_SOFA_SYNC_TIME` and `NUDGE_SOFA_MAX_AGE_DAYS`

### Changed

- Major versions can be marked inactive; the Major OS form has fields for "Active" and the "about update" URL
- The Major OS, Minor OS and Hardware lists show where an entry comes from (seeder, SOFA or manual)
- Removed the scheduled example command `inspire`

## [0.4.1] - 2026-12-21

### Fixed

- `php artisan optimize` failed during deployment because the `resources/views` directory was missing
- No more deprecation warnings for `PDO::MYSQL_ATTR_SSL_CA` on PHP 8.5

## [0.4.0] - 2026-12-21

### Added

- Audit log (read-only, "Audit log" in the admin panel): records who created, changed or deleted which configuration, macOS version, hardware model or user, with old and new values, time and IP address. Password and MFA changes are recorded without their values
- The audit log also records sign-ins, sign-outs, failed sign-ins (wrong password, wrong MFA code, rate limit) and password resets
- Database migration for the `activity_log` table
- Added major version 27 (macOS 27 Golden Gate) with minor versions 27.0 to 27.3
- Added update info for macOS minor versions up to 26.7.4, 15.8.4 and 14.8.9 (released 2026-02-11 to 2026-12-14)
- Added hardware models: MacBook Air (13-inch and 15-inch, M5), MacBook Neo, MacBook Pro (14-inch and 16-inch, M5 Pro or M5 Max), MacBook Pro (14-inch and 16-inch, PROLED XDR), MacBook Pro (14-inch, M6), iMac (24-inch, M6, 2026), Mac mini (M5 Pro), Mac mini (M6), Mac Studio (M5 Max or M5 Ultra)
- Added the Apple Virtual Machine (`VirtualMac2,1`) as a hardware model, so Nudge in macOS virtual machines gets a configuration

### Security

- Removed self-registration: Jetstream/Fortify exposed `/register`, and every registered account had full access to the admin panel
- Multi-factor authentication (authenticator app with recovery codes) is now required for all admin users (`NUDGE_MFA_REQUIRED`)
- Rate limit for the public JSON endpoint (`NUDGE_RATE_LIMIT_PER_MINUTE`, default 600 requests per minute and IP)
- The local database seeder creates the first admin with a random password instead of `admin`
- `make:user` no longer creates accounts with an empty password and enforces a minimum password length of 12 characters
- Updated all dependencies; `composer audit` reports no advisories (previously 171 advisories in 29 packages)

### Changed

- Upgraded to Laravel 13, Filament 5, Livewire 4 and Pest 5; PHP 8.4 or newer is required
- Removed Laravel Jetstream, Fortify and Sanctum, including their views, routes and the Vite/Tailwind front-end build (Filament provides login, password reset and profile)
- Database migration drops the Jetstream leftovers (old two-factor secrets, `personal_access_tokens`) and adds the Filament MFA columns. Users who had set up 2FA in Jetstream have to set it up again in Filament
- macOS 26 is the last supported major version for the Intel models iMac (Retina 5K, 27-inch, 2020), MacBook Pro (16-inch, 2019), MacBook Pro (13-inch, 2020, Four Thunderbolt 3 ports) and Mac Pro (2019), which macOS 27 no longer supports

### Fixed

- Null values from empty form fields are no longer sent to Nudge
- Configurations can no longer inherit from each other in a cycle
- `HardwareModelSeeder` can run more than once per process
- Corrected the release date of macOS 14.0 (2023-09-26)
- Fresh installs no longer depend on Fortify in an old migration
- The JSON endpoint no longer fails with an error 500 when the newest (or maximum) major version has no release older than the configuration's deferral days yet, e.g. right after a new major version was added. It falls back to the newest qualifying release of an older major version (404 if there is none at all)

## [0.3.5] - 2026-01-29

### Added

- Added hardware model MacBook Pro (14-inch, M5, Oct 2025)
- Added update info for recent macOS minor versions 14, 15 and 26


## [0.3.4] - 2025-09-17

### Added

- Second model identifier for Mac Studio (2025)
- Added major version 26
- Added update info for recent macOS  minor versions 14, 15 and 26


## [0.3.3] - 2025-09-05

### Fixed

- Fixed max OS for MacBook Air (Retina, 13-inch, 2018) and MacBook Air (Retina, 13-inch, 2019)

## [0.3.2] - 2025-06-23

## Added

- Added major version 15
- Added update info for recent macOS minor versions 15, 14 and 13
- Added new devices

## Changed

- Major versions for devices not capable of macOS 26

### Fixed

- Fixed max OS for MacBook (Retina, 12-inch, 2017)

## [0.3.1] - 2024-05-14

## Added

- Added update info for macOS 14.5, 13.6.7, and 12.7.5

## Changed

- Updated dependecies

## [0.3.0] - 2024-04-17

### Changed

- Enhanced the README with some more information and screenshots

## [0.2.0] - 2024-04-03

### Added

- Added a database seeder to update hardware models and operating system versions after an app update

### Changed

- Adjusted the displayed meta data for minor operating system versions
- Set the alignment of icon columns to center
- Explicitly set a date format (Y-m-d) for the release dates

### Fixed

- Prevent null values for acceptableApplicationBundleIDs and blockedApplicationBundleIDs, what has led to an error in Nudge
- Set correct attribute name for blockedApplicationBundleIDs

## [0.1.1] - 2024-03-27

### Added

- Added previously missing 13.6.3 and 13.6.4 to database seeder

## [0.1.0] - 2024-03-26

### Added

- Added a CHANGELOG to document notable changes
- Allow the definition of days before a new update gets enforced
