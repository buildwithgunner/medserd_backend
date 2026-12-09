<?php

namespace App\Services;

use App\Mail\OtpCodeMail;
use App\Models\OtpCode;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public const PURPOSE_VERIFICATION = 'email_verification';
    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    private const EXPIRY_MINUTES = 10;
    private const RESEND_COOLDOWN_SECONDS = 60;
    private const MAX_VERIFY_ATTEMPTS = 5;

    public function send(string $email, string $purpose): void
    {
        $email = strtolower(trim($email));
        $cooldownKey = "otp-cooldown:{$purpose}:{$email}";

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);
            throw ValidationException::withMessages([
                'email' => ["Please wait {$seconds} seconds before requesting another code."],
            ]);
        }

        // Invalidate any previous unused codes for this email & purpose
        OtpCode::where('email', $email)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::create([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::EXPIRY_MINUTES),
        ]);

        RateLimiter::hit($cooldownKey, self::RESEND_COOLDOWN_SECONDS);

        Mail::to($email)->send(new OtpCodeMail($code, $purpose, self::EXPIRY_MINUTES));
    }

    public function verify(string $email, string $purpose, string $code, bool $consume = true): bool
    {
        $email = strtolower(trim($email));

        $record = OtpCode::where('email', $email)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (! $record || $record->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'code' => ['This verification code has expired or is invalid.'],
            ]);
        }

        if ($record->attempts >= self::MAX_VERIFY_ATTEMPTS) {
            $record->update(['used_at' => now()]);
            throw ValidationException::withMessages([
                'code' => ['Too many invalid attempts. Please request a new code.'],
            ]);
        }

        if (! Hash::check($code, $record->code_hash)) {
            $record->increment('attempts');
            $remaining = max(0, self::MAX_VERIFY_ATTEMPTS - $record->attempts);

            throw ValidationException::withMessages([
                'code' => ["Invalid verification code. {$remaining} attempts remaining."],
            ]);
        }

        if ($consume) {
            $record->update(['used_at' => now()]);
        }

        return true;
    }
}