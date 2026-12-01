<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public const LINKS_PER_MINUTE = 20;

    public const LINKS_PER_DAY = 500;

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
        // Public auth endpoints: keyed by IP, stricter, since failed logins count against it.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Authenticated API endpoints: keyed by the authenticated user.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));

        // Link creation: a tighter per-user budget on top of `api`, so a leaked or scripted token
        // cannot mint short links in bulk (spam and phishing campaigns) at the general API rate.
        // The keys differ per window so the minute and day counters never share a bucket.
        RateLimiter::for('links', fn (Request $request) => [
            Limit::perMinute(self::LINKS_PER_MINUTE)->by('links:minute:'.($request->user()?->id ?: $request->ip())),
            Limit::perDay(self::LINKS_PER_DAY)->by('links:day:'.($request->user()?->id ?: $request->ip())),
        ]);

        // Public redirect: keyed by IP.
        RateLimiter::for('redirect', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }
}
