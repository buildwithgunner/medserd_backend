<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments)
    {
    }

    public function initializeEscrow(Request $request): JsonResponse
    {
        $rules = [
            'booking_id' => ['nullable', 'integer'],
            'gateway'    => ['nullable', 'in:paystack,flutterwave,stripe'],
        ];
        if (Schema::hasTable('bookings')) {
            $rules['booking_id'][] = 'exists:bookings,id';
        }

        $data = $request->validate($rules);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 120) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Idempotency-Key header is required.',
            ], 422);
        }

        $gateway = strtolower((string) ($data['gateway'] ?? 'paystack'));

        // Compute amount server-side from booking/service record; never trust client amounts.
        $amountMinor = $this->resolveAmountMinor($request->user()->id, $data['booking_id'] ?? null);
        $currency    = 'NGN';

        $payment = $this->payments->initializeIdempotent(
            userId: $request->user()->id,
            bookingId: $data['booking_id'] ?? null,
            gateway: $gateway,
            amountMinor: $amountMinor,
            currency: $currency,
            idempotencyKey: $idempotencyKey,
            metadata: [
                'email' => $request->user()->email,
            ],
        );

        if ($payment->status === 'paid' || $payment->checkout_url) {
            return response()->json([
                'status'         => 'success',
                'reference'      => $payment->reference,
                'payment_status' => $payment->status,
                'checkout_url'   => $payment->checkout_url,
            ], $payment->status === 'paid' ? 200 : 202);
        }

        if ($gateway === 'paystack') {
            $secret = (string) config('services.paystack.secret_key');
            if ($secret !== '') {
                $response = Http::withToken($secret)
                    ->timeout(15)
                    ->post('https://api.paystack.co/transaction/initialize', [
                        'email'     => $request->user()->email,
                        'amount'    => $payment->amount_minor,
                        'currency'  => $payment->currency,
                        'reference' => $payment->reference,
                        'metadata'  => [
                            'payment_id' => $payment->id,
                            'booking_id' => $payment->booking_id,
                            'user_id'    => $payment->user_id,
                        ],
                    ]);

                if ($response->successful()) {
                    $authUrl = (string) data_get($response->json(), 'data.authorization_url', '');
                    if ($authUrl !== '') {
                        $payment->update([
                            'checkout_url'       => $authUrl,
                            'provider_reference' => (string) data_get($response->json(), 'data.reference', $payment->reference),
                        ]);
                    }
                }
            }
        }

        return response()->json([
            'status'         => 'success',
            'reference'      => $payment->reference,
            'payment_status' => $payment->status,
            'checkout_url'   => $payment->checkout_url,
        ], 202);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:120'],
        ]);

        $reference = trim($data['reference']);
        $payment   = Payment::where('reference', $reference)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        if ($payment->status === 'paid') {
            return response()->json([
                'status'         => 'success',
                'reference'      => $payment->reference,
                'payment_status' => 'paid',
                'paid_at'        => $payment->paid_at,
            ]);
        }

        $secret = (string) config('services.paystack.secret_key');
        if ($secret === '') {
            return response()->json(['message' => 'Gateway not configured.'], 500);
        }

        $response = Http::withToken($secret)
            ->timeout(15)
            ->get("https://api.paystack.co/transaction/verify/" . rawurlencode($reference));

        if (! $response->successful()) {
            return response()->json(['message' => 'Unable to verify payment.'], 502);
        }

        $payload = $response->json();
        if (data_get($payload, 'data.status') !== 'success') {
            return response()->json([
                'status'         => 'pending',
                'reference'      => $payment->reference,
                'payment_status' => $payment->status,
            ], 202);
        }

        $settled = $this->payments->fulfillPayment(
            reference: $reference,
            gatewayAmountMinor: (int) data_get($payload, 'data.amount', 0),
            gatewayCurrency: (string) data_get($payload, 'data.currency', 'NGN'),
            gateway: 'paystack',
            eventId: 'verify:' . $reference,
            providerReference: (string) data_get($payload, 'data.reference', $reference),
            payload: is_array($payload) ? $payload : [],
        );

        $payment->refresh();

        return response()->json([
            'status'         => $settled ? 'success' : 'mismatch',
            'reference'      => $payment->reference,
            'payment_status' => $payment->status,
            'paid_at'        => $payment->paid_at,
        ], $settled ? 200 : 409);
    }

    public function status(Request $request, string $reference): JsonResponse
    {
        $payment = Payment::where('reference', $reference)
            ->where('user_id', $request->user()->id)
            ->first();

        if (! $payment) {
            return response()->json(['message' => 'Payment not found.'], 404);
        }

        return response()->json([
            'reference'      => $payment->reference,
            'payment_status' => $payment->status,
            'paid_at'        => $payment->paid_at,
        ]);
    }

    public function webhook(Request $request, string $gateway = 'paystack'): JsonResponse
    {
        $gateway = strtolower($gateway);
        $rawBody = $request->getContent();

        if ($gateway === 'paystack') {
            $secret = (string) config('services.paystack.secret_key');
            $sig    = (string) $request->header('x-paystack-signature', '');
            $calc   = hash_hmac('sha512', $rawBody, $secret);

            if ($secret === '' || $sig === '' || ! hash_equals($calc, $sig)) {
                return response()->json(['message' => 'Invalid signature.'], 401);
            }

            $payload = $request->json()->all();
            if (($payload['event'] ?? '') !== 'charge.success') {
                return response()->json(['status' => 'ignored']);
            }

            $data      = $payload['data'] ?? [];
            $reference = trim((string) ($data['reference'] ?? ''));
            if ($reference === '') {
                return response()->json(['status' => 'missing_reference'], 422);
            }

            $eventId = (string) ($data['id'] ?? sha1($rawBody));

            $settled = $this->payments->fulfillPayment(
                reference: $reference,
                gatewayAmountMinor: (int) ($data['amount'] ?? 0),
                gatewayCurrency: (string) ($data['currency'] ?? 'NGN'),
                gateway: 'paystack',
                eventId: $eventId,
                providerReference: $reference,
                payload: $payload,
            );

            return response()->json(['status' => $settled ? 'ok' : 'unmatched']);
        }

        if ($gateway === 'flutterwave') {
            $secretHash = (string) config('services.flutterwave.webhook_hash');
            $sig        = (string) $request->header('verif-hash', '');

            if ($secretHash === '' || $sig === '' || ! hash_equals($secretHash, $sig)) {
                return response()->json(['message' => 'Invalid signature.'], 401);
            }

            $payload = $request->json()->all();
            if (
                ($payload['event'] ?? '') !== 'charge.completed'
                || ($payload['data']['status'] ?? '') !== 'successful'
            ) {
                return response()->json(['status' => 'ignored']);
            }

            $data      = $payload['data'] ?? [];
            $reference = trim((string) ($data['tx_ref'] ?? ''));
            if ($reference === '') {
                return response()->json(['status' => 'missing_reference'], 422);
            }

            $eventId     = (string) ($data['id'] ?? sha1($rawBody));
            $amountMinor = (int) round(((float) ($data['amount'] ?? 0)) * 100);

            $settled = $this->payments->fulfillPayment(
                reference: $reference,
                gatewayAmountMinor: $amountMinor,
                gatewayCurrency: (string) ($data['currency'] ?? 'NGN'),
                gateway: 'flutterwave',
                eventId: $eventId,
                providerReference: (string) ($data['id'] ?? ''),
                payload: $payload,
            );

            return response()->json(['status' => $settled ? 'ok' : 'unmatched']);
        }

        return response()->json(['message' => 'Unsupported gateway.'], 400);
    }

    private function resolveAmountMinor(int $userId, ?int $bookingId): int
    {
        if ($bookingId && Schema::hasTable('bookings')) {
            $booking = DB::table('bookings')
                ->where('id', $bookingId)
                ->where('user_id', $userId)
                ->first();

            if ($booking) {
                foreach (['amount_minor', 'total_amount_minor', 'price_minor'] as $col) {
                    if (isset($booking->{$col}) && (int) $booking->{$col} > 0) {
                        return (int) $booking->{$col};
                    }
                }

                foreach (['total_amount', 'amount', 'price'] as $col) {
                    if (isset($booking->{$col}) && (float) $booking->{$col} > 0) {
                        return (int) round(((float) $booking->{$col}) * 100);
                    }
                }
            }
        }

        return 500000; // Fallback 5000.00 NGN in kobo until booking pricing is wired
    }
}