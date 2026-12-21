<?php

use Illuminate\Support\Facades\Artisan;

// `php artisan optimize` runs on every deployment; it caches the views and
// fails if resources/views is missing.
it('can cache the views during deployment', function () {
    expect(Artisan::call('view:cache'))->toBe(0);

    Artisan::call('view:clear');
});
