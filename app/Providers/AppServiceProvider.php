<?php

namespace App\Providers;

use App\Auth\RecordAuthenticationActivity;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::subscribe(RecordAuthenticationActivity::class);

        // The public JSON endpoint is polled by every managed Mac (by default every 30 minutes),
        // so the limit is generous per IP (many Macs may share one NAT address) but stops
        // brute-forcing of configuration slugs and simple request floods.
        RateLimiter::for('nudge-config', function (Request $request) {
            return Limit::perMinute((int) config('nudge.rate_limit_per_minute'))->by($request->ip());
        });
    }
}
