<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Professional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProfessionalProfileController extends Controller
{
    /**
     * Get the professional's own profile.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'professional') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $professional = $user->professional()->with(['services', 'serviceAreas', 'bookings', 'user:id,latitude,longitude,is_online'])->first();
        if (!$professional) {
            return response()->json([
                'status'  => 'success',
                'data'    => null,
                'message' => 'No professional profile exists yet.',
            ]);
        }

        return response()->json(['status' => 'success', 'data' => $professional]);
    }

    /**
     * Create or update the professional's own profile.
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'professional') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'name'             => 'required|string|max:255',
            'title'            => 'nullable|string|max:255',
            'specialization'   => 'required|string|max:255',
            'profession'       => 'nullable|string|max:255',
            'bio'              => 'nullable|string|max:3000',
            'license_number'   => 'nullable|string|max:100',
            'phone'            => 'nullable|string|max:50',
            'email'            => 'nullable|email|max:255',
            'hourly_rate'      => 'nullable|numeric|min:0',
            'experience_years' => 'nullable|integer|min:0|max:60',
            'is_available'     => 'boolean',
            'service_ids'      => 'nullable|array',
            'service_ids.*'    => 'exists:services,id',
            'area_ids'         => 'nullable|array',
            'area_ids.*'       => 'exists:service_areas,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $existing = Professional::where('user_id', $user->id)->first();
        $isAccredited = $existing && $existing->verification_status === 'approved';

        $data = collect($validator->validated())
            ->except(['service_ids', 'area_ids', 'verification_status', 'is_approved'])
            ->merge([
                'user_id'      => $user->id,
                'is_available' => $isAccredited
                    ? (bool) ($validator->validated()['is_available'] ?? false)
                    : false,
            ])
            ->toArray();

        if (!$existing) {
            $data['verification_status'] = 'incomplete';
            $data['is_approved'] = false;
        }

        $professional = Professional::updateOrCreate(
            ['user_id' => $user->id],
            $data
        );

        if ($request->has('service_ids')) {
            $professional->services()->sync($request->service_ids ?? []);
        }
        if ($request->has('area_ids')) {
            $professional->serviceAreas()->sync($request->area_ids ?? []);
        }

        return response()->json([
            'status' => 'success',
            'data'   => $professional->load(['services', 'serviceAreas']),
        ]);
    }

    /**
     * Get all bookings assigned to this professional.
     */
    public function bookings(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'professional') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $professional = $user->professional;
        if (!$professional) {
            return response()->json(['status' => 'success', 'data' => []]);
        }

        $query = \App\Models\Booking::with(['user', 'service'])
            ->where('professional_id', $professional->id);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $bookings = $query->orderByDesc('scheduled_at')->paginate(20);

        return response()->json(['status' => 'success', 'data' => $bookings]);
    }

    /**
     * Accept or reject a booking request (requires approved KYC accreditation).
     */
    public function updateBookingStatus(Request $request, int $bookingId): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'professional') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $professional = $user->professional;
        if (!$professional || !$professional->is_approved || $professional->verification_status !== 'approved') {
            return response()->json([
                'status'              => 'error',
                'verification_status' => $professional->verification_status ?? 'incomplete',
                'message'             => 'Your KYC accreditation must be approved before accepting or updating bookings.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'status'             => 'required|in:confirmed,cancelled,completed',
            'professional_notes' => 'nullable|string|max:2000',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $booking = \App\Models\Booking::where('professional_id', $professional->id)->findOrFail($bookingId);

        // Status transition rules
        $allowedTransitions = [
            'pending'   => ['confirmed', 'cancelled'],
            'confirmed' => ['completed', 'cancelled'],
        ];

        if (!isset($allowedTransitions[$booking->status]) || !in_array($request->status, $allowedTransitions[$booking->status])) {
            return response()->json([
                'status'  => 'error',
                'message' => "Cannot transition from '{$booking->status}' to '{$request->status}'.",
            ], 422);
        }

        $booking->update([
            'status'             => $request->status,
            'professional_notes' => $request->professional_notes ?? $booking->professional_notes,
        ]);

        // Notify patient
        if ($booking->user_id) {
            $messages = [
                'confirmed'  => ['Booking Accepted', 'Your home visit request has been accepted by the healthcare professional.'],
                'cancelled'  => ['Booking Cancelled', 'Your home visit has been cancelled by the healthcare professional.'],
                'completed'  => ['Visit Completed', 'Your home visit has been marked as completed.'],
            ];
            [$title, $body] = $messages[$request->status];
            Notification::create([
                'user_id' => $booking->user_id,
                'type'    => 'booking_' . $request->status,
                'title'   => $title,
                'body'    => $body,
                'data'    => ['booking_id' => $booking->id],
            ]);
        }

        return response()->json(['status' => 'success', 'data' => $booking->load(['user', 'service'])]);
    }
}