<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // General authenticated / API traffic
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(90)->by(
                $request->user()?->id ?: $request->ip()
            );
        });

        // Public reads & geo lookups
        RateLimiter::for('public-read', fn (Request $request) =>
            Limit::perMinute(60)->by($request->ip())
        );

        RateLimiter::for('geo-lookup', fn (Request $request) =>
            Limit::perMinute(30)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('oauth', fn (Request $request) =>
            Limit::perMinute(20)->by($request->ip())
        );

        RateLimiter::for('webhook', fn (Request $request) =>
            Limit::perMinute(120)->by($request->ip())
        );

        // Login: block credential stuffing per email + IP
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('email'));
            return [
                Limit::perMinute(12)->by($request->ip()),
                Limit::perMinute(5)->by($email . '|' . $request->ip()),
            ];
        });

        // Register, forgot-password, resend-otp
        RateLimiter::for('otp-send', function (Request $request) {
            $email = strtolower((string) $request->input('email'));
            return [
                Limit::perMinute(4)->by($request->ip()),
                Limit::perHour(6)->by($email . '|' . $request->ip()),
            ];
        });

        // Reset password & verify OTP: 5 attempts per 15-minute window per email+IP
        RateLimiter::for('otp-verify', function (Request $request) {
            $email = strtolower((string) $request->input('email'));
            return [
                Limit::perMinute(8)->by($request->ip()),
                Limit::perMinute(5)->decayMinutes(15)->by($email . '|' . $request->ip()),
            ];
        });

        // Authenticated password create / change
        RateLimiter::for('password-update', function (Request $request) {
            $key = ($request->user()?->id ?? 'guest') . '|' . $request->ip();
            return Limit::perMinute(5)->by($key);
        });

        // Mutations & spam-prone endpoints
        RateLimiter::for('dispatch-create', fn (Request $request) =>
            Limit::perMinute(6)->by($request->ip())
        );

        RateLimiter::for('booking-create', fn (Request $request) =>
            Limit::perMinute(10)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('payment-init', fn (Request $request) =>
            Limit::perMinute(10)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('uploads', fn (Request $request) =>
            Limit::perMinute(10)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('location-ping', fn (Request $request) =>
            Limit::perMinute(30)->by($request->user()?->id ?: $request->ip())
        );

        RateLimiter::for('messages-send', fn (Request $request) =>
            Limit::perMinute(30)->by($request->user()?->id ?: $request->ip())
        );
    }
}