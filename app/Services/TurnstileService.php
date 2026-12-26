<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileService
{
    public function verify(?string $token, ?string $remoteIp = null): bool
    {
        $secret = (string) config('services.turnstile.secret_key', '');

        if ($secret === '') {
            return !app()->environment('production');
        }

        if (empty($token)) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(8)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret'   => $secret,
                    'response' => $token,
                    'remoteip' => $remoteIp,
                ]);

            if (!$response->ok()) {
                return false;
            }

            return (bool) $response->json('success', false);
        } catch (\Throwable $e) {
            Log::channel('security')->warning('turnstile_verify_error', [
                'ip'    => $remoteIp,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }
}
