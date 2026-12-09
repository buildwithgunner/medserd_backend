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
        // Max 3 OTP email dispatches per 10 minutes per email+IP, and 10 per hour per IP
        RateLimiter::for('otp-send', function (Request $request) {
            $email = strtolower((string) $request->input('email', 'guest'));

            return [
                Limit::perMinutes(10, 3)->by("otp-send:{$email}|{$request->ip()}"),
                Limit::perHour(10)->by("otp-send-ip:{$request->ip()}"),
            ];
        });

        // Max 6 OTP verification/reset submissions per 10 minutes per email+IP
        RateLimiter::for('otp-verify', function (Request $request) {
            $email = strtolower((string) $request->input('email', 'guest'));

            return Limit::perMinutes(10, 6)->by("otp-verify:{$email}|{$request->ip()}");
        });
        RateLimiter::for('login', function (Request $request) {
    $email = strtolower(trim((string) $request->input('email', 'guest')));

    return [
        Limit::perMinute(10)->by("login:{$email}|{$request->ip()}"),
        Limit::perMinutes(15, 30)->by("login-ip:{$request->ip()}"),
    ];
});
    }
}