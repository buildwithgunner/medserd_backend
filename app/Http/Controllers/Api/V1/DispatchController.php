<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Notification;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class DispatchController extends Controller
{
    /**
     * Store an immediate or scheduled 24/7 care dispatch request.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'patient_name' => 'required|string|max:255',
            'phone'        => 'required|string|max:50',
            'email'        => 'nullable|email|max:255',
            'city'         => 'required|string|max:150',
            'service_type' => 'nullable|string|max:150',
            'service_id'   => 'nullable|exists:services,id',
            'address'      => 'required|string|max:500',
            'latitude'     => 'nullable|numeric|between:-90,90',
            'longitude'    => 'nullable|numeric|between:-180,180',
            'urgency'      => 'nullable|in:immediate,scheduled',
            'notes'        => 'nullable|string|max:2000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Please complete all required fields before submitting your dispatch request.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $data = $validator->validated();
            $user = $request->user('sanctum');
            $referenceCode = 'MSD-' . strtoupper(Str::random(6));

            // Match service by ID or title/slug if provided
            $service = null;
            if (!empty($data['service_id'])) {
                $service = Service::find($data['service_id']);
            } elseif (!empty($data['service_type'])) {
                $service = Service::where('name', 'like', "%{$data['service_type']}%")
                    ->orWhere('slug', 'like', "%{$data['service_type']}%")
                    ->first();
            }

            // 1. Prefer an approved & available professional in the requested city/area
            $matchedProfessional = Professional::approved()
                ->where('is_available', true)
                ->whereHas('serviceAreas', function ($q) use ($data) {
                    $q->where('name', 'like', "%{$data['city']}%")
                      ->orWhere('city', 'like', "%{$data['city']}%");
                })
                ->orderBy('rating', 'desc')
                ->first();

            // 2. Open/global fallback to any approved professional
            if (!$matchedProfessional) {
                $matchedProfessional = Professional::approved()
                    ->orderBy('rating', 'desc')
                    ->first();
            }

            // 3. Final fallback so NOT NULL professional_id never fails
            if (!$matchedProfessional) {
                $matchedProfessional = Professional::first();
            }

            if (!$matchedProfessional) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Our dispatch team is currently onboarding clinicians for this hub. Please try again shortly or contact support.',
                ], 503);
            }

            $booking = Booking::create([
                'user_id'             => $user?->id,
                'professional_id'     => $matchedProfessional->id,
                'service_id'          => $service?->id,
                'scheduled_at'        => now()->addMinutes(45),
                'patient_name'        => $data['patient_name'],
                'patient_email'       => $data['email'] ?? $user?->email,
                'patient_phone'       => $data['phone'],
                'address'             => "{$data['address']} ({$data['city']})",
                'latitude'            => $data['latitude'] ?? null,
                'longitude'           => $data['longitude'] ?? null,
                'concern_description' => ($data['notes'] ?? null) ?: ('24/7 Dispatch Request: ' . ($data['service_type'] ?? $service?->name ?? 'General Consultation')),
                'notes'               => "Ref: {$referenceCode} | Hub: {$data['city']} | Urgency: " . ($data['urgency'] ?? 'immediate'),
                'status'              => 'pending',
            ]);

            if ($matchedProfessional->user_id) {
                Notification::create([
                    'user_id' => $matchedProfessional->user_id,
                    'type'    => 'dispatch_request',
                    'title'   => 'Urgent Home Visit Dispatch',
                    'body'    => "Dispatch #{$referenceCode} from {$data['patient_name']} in {$data['city']} ({$data['address']}).",
                    'data'    => [
                        'booking_id'     => $booking->id,
                        'reference_code' => $referenceCode,
                        'city'           => $data['city'],
                    ],
                ]);
            }

            foreach (User::where('role', 'admin')->get() as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'type'    => 'dispatch_request',
                    'title'   => "New 24/7 Dispatch (#{$referenceCode})",
                    'body'    => "{$data['patient_name']} ({$data['phone']}) requested care in {$data['city']}.",
                    'data'    => [
                        'booking_id'     => $booking->id,
                        'reference_code' => $referenceCode,
                    ],
                ]);
            }

            return response()->json([
                'status'  => 'success',
                'message' => "Dispatch confirmed! Reference #{$referenceCode}. A Medserd care coordinator will contact you shortly.",
                'data'    => [
                    'id'             => $booking->id,
                    'reference_code' => $referenceCode,
                    'booking'        => $booking->load(['professional', 'service']),
                ],
            ], 201);
        } catch (Throwable $e) {
            Log::error('Dispatch creation failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'We could not complete your dispatch request right now. Please try again in a moment.',
            ], 500);
        }
    }

    /**
     * List recent dispatch/booking requests (for admin / coordinator).
     */
    public function index(): JsonResponse
    {
        try {
            $dispatches = Booking::with(['professional', 'service'])
                ->where('notes', 'like', 'Ref: MSD-%')
                ->orderBy('created_at', 'desc')
                ->paginate(20);

            return response()->json([
                'status' => 'success',
                'data'   => $dispatches,
            ]);
        } catch (Throwable $e) {
            Log::error('Dispatch listing failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'Unable to load dispatch requests at the moment.',
            ], 500);
        }
    }
}