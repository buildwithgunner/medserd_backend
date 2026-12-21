<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class PaymentController extends Controller
{
    private function dashboardPathForRole(?string $role): string
    {
        return match (strtolower((string) $role)) {
            'admin' => '/admin/dashboard',
            'professional', 'clinician' => '/professional/dashboard',
            default => '/patient/dashboard',
        };
    }

    public function initializeEscrow(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'booking_id' => 'required|exists:bookings,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $secretKey = config('services.paystack.secret_key');
        if (! $secretKey) {
            return response()->json([
                'status' => 'error',
                'message' => 'Paystack secret key is not configured on the server.',
            ], 500);
        }

        $booking = Booking::with('service')->findOrFail($request->booking_id);
        $user = $request->user();

        if ($user->role !== 'admin' && $booking->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $amountInNaira = $booking->service?->base_price ?? 15000;
        $amountInKobo = (int) round(((float) $amountInNaira) * 100);

        $frontendUrl = rtrim((string) config('app.frontend_url', env('FRONTEND_URL', 'http://localhost:8081')), '/');
        $callbackUrl = $frontendUrl . $this->dashboardPathForRole($user->role);

        $response = Http::withToken($secretKey)
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $user->email ?: ($booking->patient_email ?? 'patient@medserd.com'),
                'amount' => $amountInKobo,
                'callback_url' => $callbackUrl,
                'metadata' => [
                    'booking_id' => $booking->id,
                    'customer_name' => $user->name,
                    'role' => $user->role,
                    'custom_fields' => [
                        [
                            'display_name' => 'Service Booking ID',
                            'variable_name' => 'booking_id',
                            'value' => $booking->id,
                        ],
                    ],
                ],
            ]);

        if ($response->successful()) {
            $responseData = $response->json();
            $reference = $responseData['data']['reference'] ?? null;
            $authorizationUrl = $responseData['data']['authorization_url'] ?? null;

            if (! $authorizationUrl || ! $reference) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Paystack did not return a checkout URL.',
                    'details' => $responseData,
                ], 502);
            }

            $booking->update([
                'payment_reference' => $reference,
                'payment_status' => $booking->payment_status === 'paid' ? 'paid' : 'pending',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Escrow payment initialized successfully',
                'data' => [
                    'authorization_url' => $authorizationUrl,
                    'reference' => $reference,
                ],
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Could not initialize Paystack payment gateway.',
            'details' => $response->json(),
        ], 422);
    }

    public function verify(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reference' => ['required', 'string'],
        ]);

        $secretKey = config('services.paystack.secret_key');
        if (! $secretKey) {
            return response()->json([
                'status' => 'error',
                'message' => 'Paystack secret key is not configured on the server.',
            ], 500);
        }

        $response = Http::withToken($secretKey)
            ->get('https://api.paystack.co/transaction/verify/' . urlencode($validated['reference']));

        if (! $response->successful()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unable to verify payment with Paystack.',
            ], 502);
        }

        $payload = $response->json();
        $data = $payload['data'] ?? null;

        if (! ($payload['status'] ?? false) || ($data['status'] ?? '') !== 'success') {
            return response()->json([
                'status' => 'error',
                'message' => 'Payment was not successful.',
                'payment_status' => $data['status'] ?? 'failed',
            ], 400);
        }

        $booking = Booking::where('payment_reference', $data['reference'])
            ->orWhere('id', $data['metadata']['booking_id'] ?? null)
            ->first();

        if ($booking) {
            $user = $request->user();
            if ($user && $user->role !== 'admin' && $booking->user_id !== $user->id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }

            $booking->update([
                'payment_reference' => $data['reference'],
                'payment_status' => 'paid',
                'amount_paid_kobo' => isset($data['amount']) ? (int) $data['amount'] : null,
                'paid_at' => now(),
                'status' => $booking->status === 'pending' ? 'confirmed' : $booking->status,
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Payment verified',
            'data' => [
                'reference' => $data['reference'],
                'amount' => $data['amount'],
                'booking_id' => $booking?->id,
                'payment_status' => 'paid',
            ],
        ]);
    }

    public function webhook(Request $request): JsonResponse
    {
        $secretKey = config('services.paystack.secret_key');
        $signature = $request->header('x-paystack-signature');
        $rawBody = $request->getContent();

        if (! $signature || ! $secretKey) {
            return response()->json(['message' => 'Invalid signature'], 401);
        }

        $computed = hash_hmac('sha512', $rawBody, $secretKey);

        if (! hash_equals($computed, $signature)) {
            return response()->json(['message' => 'Invalid webhook signature'], 401);
        }

        if ($request->input('event') === 'charge.success') {
            $data = $request->input('data', []);
            $reference = $data['reference'] ?? null;
            $bookingId = $data['metadata']['booking_id'] ?? null;

            $booking = Booking::when($reference, fn ($q) => $q->where('payment_reference', $reference))
                ->when(! $reference && $bookingId, fn ($q) => $q->orWhere('id', $bookingId))
                ->first();

            if ($booking && $booking->payment_status !== 'paid') {
                $booking->update([
                    'payment_reference' => $reference ?: $booking->payment_reference,
                    'payment_status' => 'paid',
                    'amount_paid_kobo' => isset($data['amount']) ? (int) $data['amount'] : null,
                    'paid_at' => now(),
                    'status' => $booking->status === 'pending' ? 'confirmed' : $booking->status,
                ]);
            }
        }

        return response()->json(['status' => 'ok'], 200);
    }
}