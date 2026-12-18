<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class PatientController extends Controller
{
    /**
     * Get patient's own dashboard summary.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        $bookings = \App\Models\Booking::with(['professional', 'service'])
            ->where('user_id', $user->id)
            ->orderByDesc('scheduled_at')
            ->take(5)
            ->get();

        $upcomingBookings = \App\Models\Booking::with(['professional', 'service'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->where('scheduled_at', '>=', now())
            ->orderBy('scheduled_at')
            ->take(3)
            ->get();

        $recentConsultations = \App\Models\ConsultationRecord::with(['booking.service', 'professional'])
            ->where('patient_id', $user->id)
            ->orderByDesc('created_at')
            ->take(3)
            ->get();

        $unreadNotifications = Notification::where('user_id', $user->id)
            ->where('is_read', false)
            ->orderByDesc('created_at')
            ->take(5)
            ->get();

        return response()->json([
            'status' => 'success',
            'data'   => [
                'user'                  => $user,
                'upcoming_bookings'     => $upcomingBookings,
                'recent_bookings'       => $bookings,
                'recent_consultations'  => $recentConsultations,
                'notifications'         => $unreadNotifications,
                'stats' => [
                    'total_bookings'    => \App\Models\Booking::where('user_id', $user->id)->count(),
                    'pending_bookings'  => \App\Models\Booking::where('user_id', $user->id)->where('status', 'pending')->count(),
                    'completed_visits'  => \App\Models\Booking::where('user_id', $user->id)->where('status', 'completed')->count(),
                ],
            ],
        ]);
    }

    /**
     * Update patient's own profile.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name'      => 'required|string|max:255',
            'phone'     => 'nullable|string|max:50',
            'address'   => 'nullable|string|max:500',
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user->update($validator->validated());

        return response()->json([
            'status'  => 'success',
            'message' => 'Profile updated successfully.',
            'user'    => $user->fresh(),
        ]);
    }

    /**
     * Upload and sanitize patient profile avatar.
     */
    public function uploadAvatar(Request $request, \App\Services\AvatarService $avatarService): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'avatar' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $user = $request->user();
        $stored = $avatarService->storeSanitized(
            $request->file('avatar'),
            $user->id,
            $user->avatar_url
        );

        $user->update(['avatar_url' => $stored['path']]);

        return response()->json([
            'status'          => 'success',
            'message'         => 'Profile photo updated.',
            'avatar_url'      => $stored['path'],
            'avatar_full_url' => $stored['url'],
            'user'            => $user->fresh(),
        ]);
    }

    /**
     * Cancel a patient's own booking.
     */
    public function cancelBooking(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $booking = \App\Models\Booking::where('user_id', $user->id)->findOrFail($id);

        if (!in_array($booking->status, ['pending', 'confirmed'])) {
            return response()->json([
                'status'  => 'error',
                'message' => 'This booking cannot be cancelled in its current status.',
            ], 422);
        }

        $booking->update(['status' => 'cancelled']);

        // Notify professional if assigned
        if ($booking->professional && $booking->professional->user_id) {
            Notification::create([
                'user_id' => $booking->professional->user_id,
                'type'    => 'booking_cancelled',
                'title'   => 'Booking Cancelled',
                'body'    => "Patient {$user->name} has cancelled the booking scheduled for {$booking->scheduled_at->format('M d, Y H:i')}.",
                'data'    => ['booking_id' => $booking->id],
            ]);
        }

        return response()->json(['status' => 'success', 'message' => 'Booking cancelled.', 'data' => $booking]);
    }
}
