<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Action Button Paths
    |--------------------------------------------------------------------------
    |
    | Which paths should be used for the action button in the Nudge.
    |
    */

    'major' => [
        'action_button_path' => env('NUDGE_MAJOR_ACTION_PATH', '/System/Library/CoreServices/Software Update.app'),
        'about_update_url' => env('NUDGE_MAJOR_UPDATE_URL', 'https://www.apple.com/macos/'),
    ],

    'minor' => [
        'action_button_path' => env('NUDGE_MINOR_ACTION_PATH', '/System/Library/CoreServices/Software Update.app'),
        'about_update_url' => env('NUDGE_MINOR_UPDATE_URL', 'https://support.apple.com/en-us/HT201222'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Languages
    |--------------------------------------------------------------------------
    |
    | Determine the languages for the Nudge preference items.
    |
    */

    'locales' => explode(',', env('NUDGE_LOCALES', 'en-us,de-de,fr-fr,es-es')),

    /*
    |--------------------------------------------------------------------------
    | Rate Limit
    |--------------------------------------------------------------------------
    |
    | Maximum number of requests per minute and client IP address for the
    | public JSON endpoint. Keep it high enough for many Macs behind one NAT.
    |
    */

    'rate_limit_per_minute' => env('NUDGE_RATE_LIMIT_PER_MINUTE', 600),

    /*
    |--------------------------------------------------------------------------
    | Multi-Factor Authentication
    |--------------------------------------------------------------------------
    |
    | Require every admin user to set up an authenticator app (TOTP).
    | Only disable this for local development.
    |
    */

    'mfa_required' => env('NUDGE_MFA_REQUIRED', true),

    /*
    |--------------------------------------------------------------------------
    | SOFA Sync
    |--------------------------------------------------------------------------
    |
    | macOS versions and hardware models are synced daily with the SOFA feed
    | (https://sofa.macadmins.io), see `php artisan nudge:sync-sofa`.
    | Requires the Laravel scheduler (cron: `php artisan schedule:run`).
    |
    */

    'sofa' => [
        'enabled' => env('NUDGE_SOFA_SYNC', true),
        'url' => env('NUDGE_SOFA_URL', 'https://sofafeed.macadmins.io/v2/macos_data_feed.json'),
        'time' => env('NUDGE_SOFA_SYNC_TIME', '05:30'),
        // Releases older than this are left as they are (SOFA's history is incomplete).
        'max_age_days' => env('NUDGE_SOFA_MAX_AGE_DAYS', 365),
    ],

];
