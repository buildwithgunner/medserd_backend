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
    /**
     * Initialize Paystack transaction for escrow payment.
     */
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

        $booking = Booking::with('service')->findOrFail($request->booking_id);
        $user = $request->user();

        // Ensure authorization (only the booking owner or admin can pay)
        if ($user->role !== 'admin' && $booking->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Determine amount from the linked service base price or fallback
        $amountInNaira = 15000; // Default fallback fee in Naira
        if ($booking->service && isset($booking->service->base_price)) {
            $amountInNaira = $booking->service->base_price;
        }

        // Paystack expects amount in Kobo (Naira * 100)
        $amountInKobo = intval($amountInNaira * 100);

        $secretKey = env('PAYSTACK_SECRET_KEY');

        // Call Paystack Transaction Initialize API
        $response = Http::withToken($secretKey)
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $user->email,
                'amount' => $amountInKobo,
                'callback_url' => url('/api/v1/payment/callback'),
                'metadata' => [
                    'booking_id' => $booking->id,
                    'customer_name' => $user->name,
                    'custom_fields' => [
                        [
                            'display_name' => 'Service Booking ID',
                            'variable_name' => 'booking_id',
                            'value' => $booking->id,
                        ]
                    ]
                ],
            ]);

        if ($response->successful()) {
            $responseData = $response->json();

            // Optionally save the reference to the booking
            $booking->update([
                'payment_reference' => $responseData['data']['reference'] ?? null,
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Escrow payment initialized successfully',
                'data' => [
                    'authorization_url' => $responseData['data']['authorization_url'],
                    'reference' => $responseData['data']['reference'],
                ],
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Could not initialize Paystack payment gateway.',
            'details' => $response->json(),
        ], 422);
    }
}