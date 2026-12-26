<?php

namespace App\Services;

use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentService
{
    public function initializeIdempotent(
        int $userId,
        ?int $bookingId,
        string $gateway,
        int $amountMinor,
        string $currency,
        string $idempotencyKey,
        array $metadata = []
    ): Payment {
        return DB::transaction(function () use (
            $userId,
            $bookingId,
            $gateway,
            $amountMinor,
            $currency,
            $idempotencyKey,
            $metadata
        ) {
            $existing = Payment::where('user_id', $userId)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return Payment::create([
                'user_id'         => $userId,
                'booking_id'      => $bookingId,
                'gateway'         => strtolower($gateway),
                'reference'       => 'MSR-' . strtoupper(Str::random(16)),
                'idempotency_key' => $idempotencyKey,
                'amount_minor'    => $amountMinor,
                'currency'        => strtoupper($currency),
                'status'          => 'pending',
                'metadata'        => $metadata,
            ]);
        });
    }

    public function fulfillPayment(
        string $reference,
        int $gatewayAmountMinor,
        string $gatewayCurrency,
        string $gateway,
        string $eventId,
        ?string $providerReference,
        array $payload
    ): bool {
        return DB::transaction(function () use (
            $reference,
            $gatewayAmountMinor,
            $gatewayCurrency,
            $gateway,
            $eventId,
            $providerReference,
            $payload
        ) {
            $payment = Payment::where('reference', $reference)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                return false;
            }

            if (
                (int) $payment->amount_minor !== $gatewayAmountMinor
                || strtoupper($payment->currency) !== strtoupper($gatewayCurrency)
            ) {
                Log::critical('Payment amount/currency mismatch', [
                    'reference' => $reference,
                    'expected'  => [$payment->amount_minor, $payment->currency],
                    'received'  => [$gatewayAmountMinor, $gatewayCurrency],
                ]);

                return false;
            }

            DB::table('webhook_events')->insertOrIgnore([
                'gateway'      => strtolower($gateway),
                'event_id'     => $eventId,
                'reference'    => $reference,
                'payload'      => json_encode($payload),
                'processed_at' => now(),
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);

            if ($payment->status === 'paid') {
                return true;
            }

            $payment->update([
                'status'             => 'paid',
                'provider_reference' => $providerReference ?: $payment->provider_reference,
                'paid_at'            => now(),
            ]);

            DB::afterCommit(function () use ($payment) {
                Log::info('Payment settled', ['reference' => $payment->reference]);
                // Hook booking confirmation + receipt mail job here
            });

            return true;
        });
    }
}
