<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        Password::defaults(function () {
            return Password::min(8)->letters();
        });

        RateLimiter::for('chatbot', function (Request $request) {
            if ($user = $request->user()) {
                return Limit::perMinute((int) config('chatbot.rate_limit_auth_per_minute', 60))
                    ->by('user:'.$user->id);
            }

            return Limit::perMinute((int) config('chatbot.rate_limit_guest_per_minute', 15))
                ->by('ip:'.$request->ip());
        });
    }
}
