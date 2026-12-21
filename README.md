# Nudge Config

## Overview

This is a small web application for managing [Nudge](https://github.com/macadmins/nudge) configurations for multiple environments.

### Alright. But why?

Assuming you are managing your Nudge config with your MDM of choice. If this MDM does not support the [Jamf JSON scheme](https://github.com/macadmins/nudge/wiki/Jamf-Pro-Guide#configuration-profile) you will need to build the mobileconfig files by hand or utilize tools like [iMazing Profile Editor](https://imazing.com/profile-editor). Now imagine the following scenarios:

- Apple releases a new [security update](https://support.apple.com/en-us/HT201222).
  - You probably want to test the release
  - After a testing period you will need to update your mobileconfig (by hand or using the Jamf interface)
  - Deploy the new mobileconfig to your clients
- Apple releases a new major macOS version
  - You need to check the compatibility of your managed devices
  - You need to make sure that Nudge does not offer this major update to incompatible devices

And now imagine you have to do this not for a *single* environment, but for a *few dozens*. And some of those environments have good reasons to stick to a specific macOS version for a bit longer than you would usually recommend. This leads to a significant effort in actively managing all those Nudge configs. 🤯

With this web application this whole process may be a set and forget.

### Features

- Manage multiple Nudge configurations:
  - Adjusting all of [Nudge's preferences](https://github.com/macadmins/nudge/wiki/Preferences)
  - Defining a maximum OS version
  - Define deferral dates to ignore specific updates for a given time
  - Inherit settings from other configurations
- Define major and minor macOS versions:
  - Set a custom release date for each update
  - Set an [about update url](https://github.com/macadmins/nudge/wiki/aboutUpdateURLs) for each update, falling back to a given default
  - Automatically create localized urls for all configured locales
- Manage hardware models to define a maximum OS version for each of them

### Screenshots

These are some screenshots to get an idea of the interface:

![Configurations](resources/images/screenshots/02_00_Configurations.png?raw=true "Configurations")
![Configurations Settings](resources/images/screenshots/02_10_Edit_Configuration.png?raw=true "Configuration Settings")
![Nudge Options: Optional Features](resources/images/screenshots/02_25_Edit_Configuration_Nudge-Options.png?raw=true "Nudge Options: Optional Features")
![Search Hardware Models](resources/images/screenshots/03_01_Search_Hardware-Models.png?raw=true "Search Hardware Models")
![Edit Major OS](resources/images/screenshots/04_10_Edit_Major-OS.png?raw=true "Edit Major OS")
![Dark Mode](resources/images/screenshots/05_Dark-Mode.png?raw=true "Dark Mode Support")

## Installation

Since Nudge Config is based on [Laravel](https://laravel.com) and [Filament](https://filamentphp.com) you find the corresponding information on how to deploy this app in the [Laravel Docs](https://laravel.com/docs/13.x/deployment).

You may seed the database with senseful default values, especially an initial configuration, macOS definitions and hardware models using the Artisan command `db:seed`:

```shell
php artisan db:seed
```

To create a first user account you may use the interactive Artisan command `make:user`:

```shell
php artisan make:user
```

Requirements: PHP 8.4 or newer. No Node.js build step is needed; Filament ships its own assets.

There is no self-registration: every account is created with `make:user` and has full admin rights. Every user has to set up an authenticator app (multi-factor authentication) on first sign-in (`NUDGE_MFA_REQUIRED`).

**Note**: In a local environment (`APP_ENV=local`) the database seeder creates a first admin account `admin@<hostname of APP_URL>` with a random password that is printed once on the console.

## Updating

macOS versions and hardware models are synced daily with the [SOFA feed](https://sofa.macadmins.io). This needs the Laravel scheduler, so add this cron entry (on Laravel Forge: "Scheduler", every minute):

```shell
php artisan schedule:run
```

You can also start the sync with "Sync with SOFA" in the admin panel, or on the command line (`--dry-run` only shows what would change):

```shell
php artisan nudge:sync-sofa --dry-run
php artisan nudge:sync-sofa
```

The sync never changes entries you created or edited in the admin panel, never deletes anything and only takes releases of the last 365 days. New **major** versions are added *inactive*: they are not offered to any Mac until an admin approves them ("Approve" in the Major Operating Systems list); all admins get an email when one is waiting. A failed sync is mailed to all admins as well, so make sure mail is configured.

The seeders (`php artisan db:seed UpdateSeeder --force`) still provide the initial data, but they overwrite entries edited in the panel, so don't run them on every deployment.

## Configuration

Beside the common options for a Laravel application there are some app specific configuration you may adjust by defining them in your `.env` file:

```env
# The locales for Nudge's UI elements and the automatically generated About Update URLs
NUDGE_LOCALES="en-us,de-de,fr-fr,es-es"

# URL for installing major macOS releases, look for actionButtonPath in Nudge wiki: https://github.com/macadmins/nudge/wiki/osVersionRequirements#actionbuttonpath---type-string-default-value-nil
NUDGE_MAJOR_ACTION_PATH="munki://detail-app_macos"

# URL for installing minor macOS releases, look for actionButtonPath in Nudge wiki: https://github.com/macadmins/nudge/wiki/osVersionRequirements#actionbuttonpath---type-string-default-value-nil
NUDGE_MINOR_ACTION_PATH="/System/Library/CoreServices/Software Update.app"

# URL to be used if no AboutUpdateUrl is given for a major macOS update
NUDGE_MAJOR_UPDATE_URL="https://www.apple.com/macos/"

# URL to be used if no AboutUpdateUrl is given for a minor macOS update
NUDGE_MINOR_UPDATE_URL="https://support.apple.com/en-us/HT201222"

# Requests per minute and client IP for the public JSON endpoint
NUDGE_RATE_LIMIT_PER_MINUTE=600

# Require multi-factor authentication for all admin users
NUDGE_MFA_REQUIRED=true

# Daily sync with the SOFA feed (time in the app's timezone), and how many days back releases are synced
NUDGE_SOFA_SYNC=true
NUDGE_SOFA_URL="https://sofafeed.macadmins.io/v2/macos_data_feed.json"
NUDGE_SOFA_SYNC_TIME="05:30"
NUDGE_SOFA_MAX_AGE_DAYS=365
```

Please make sure to rebuild the [config cache](https://laravel.com/docs/13.x/configuration#configuration-caching) after adjusting these settings:

```shell
php artisan config:clear
```

## Usage

This application is able to dynamically generate a hardware specific JSON file which may be used by Nudge. To use this file Nudge needs to be invoked using the `-json-url` argument, as described in the [Nudge Wiki](https://github.com/macadmins/nudge/wiki/Command-Line-Arguments#json-url--json-url), so please adjust your [LaunchAgent](https://github.com/macadmins/nudge/wiki/Getting-Started#launchagent) accordingly. It may look like this example:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>AssociatedBundleIdentifiers</key>
    <array>
        <string>com.github.macadmins.Nudge</string>
    </array>
    <key>Label</key>
    <string>com.github.macadmins.Nudge</string>
    <key>LimitLoadToSessionType</key>
    <array>
        <string>Aqua</string>
    </array>
    <key>ProgramArguments</key>
    <array>
        <string>/Applications/Utilities/Nudge.app/Contents/MacOS/Nudge</string>
        <string>-json-url</string>
        <string>https://nudge-config.test/macos/config/generic/model/`sysctl hw.model | awk '{ print \$2 }'`</string>
    </array>
    <key>RunAtLoad</key>
    <true/>
    <key>StartCalendarInterval</key>
    <array>
        <dict>
            <key>Minute</key>
            <integer>0</integer>
        </dict>
        <dict>
            <key>Minute</key>
            <integer>30</integer>
        </dict>
    </array>
</dict>
</plist>
```

The configuration specific JSON url may be copied using the `Copy URL` button in the Configurations table. To review the generated config for your own machine, just run the following command in your Terminal app, replacing the URL with the copied configuration URL:

```shell
curl https://nudge-config.test/macos/config/generic/model/`sysctl hw.model | awk '{ print \$2 }'` > ~/Desktop/nudge-config-test.json
```

This will generate a new file `nudge-config-test.json` on your Desktop, which may be viewed with your prefered text editor or, for example, [Mozilla Firefox](https://www.mozilla.org/firefox/).

## Contributing

Pull requests are welcome!
