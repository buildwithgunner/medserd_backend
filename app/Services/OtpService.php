<?php

namespace App\Services;

use App\Mail\OtpCodeMail;
use App\Models\EmailOtp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class OtpService
{
    public const PURPOSE_VERIFICATION = 'verification';
    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    private const TTL_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    public function send(string $email, string $purpose): void
    {
        $normalizedEmail = strtolower(trim($email));
        $code = (string) random_int(100000, 999999);

        // Invalidate previous unconsumed codes for this email & purpose
        EmailOtp::where('email', $normalizedEmail)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->delete();

        EmailOtp::create([
            'email' => $normalizedEmail,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'consumed_at' => null,
        ]);

        Mail::to($normalizedEmail)->send(
            new OtpCodeMail($code, $purpose, self::TTL_MINUTES)
        );
    }

    public function verify(string $email, string $purpose, string $code, bool $consume = true): void
    {
        $normalizedEmail = strtolower(trim($email));

        $otp = EmailOtp::where('email', $normalizedEmail)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $otp) {
            throw ValidationException::withMessages([
                'code' => ['No active verification code found. Please request a new code.'],
            ]);
        }

        if ($otp->expires_at->isPast()) {
            $otp->update(['consumed_at' => now()]);
            throw ValidationException::withMessages([
                'code' => ['This verification code has expired. Please request a new one.'],
            ]);
        }

        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'code' => ['Too many invalid attempts. Please request a new code.'],
            ]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages([
                'code' => ['Invalid verification code. Please try again.'],
            ]);
        }

        if ($consume) {
            $otp->update(['consumed_at' => now()]);
        }
    }
}