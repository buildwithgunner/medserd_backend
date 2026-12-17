<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BookingController extends Controller
{
    /**
     * List bookings for current authenticated user or professional.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Booking::with([
            'professional.user:id,latitude,longitude,is_online,location_updated_at',
            'service',
        ]);

        if ($user->role === 'professional') {
            $professional = $user->professional;
            if ($professional) {
                $query->where('professional_id', $professional->id);
            }
        } elseif ($user->role !== 'admin') {
            $query->where('user_id', $user->id);
        }

        $bookings = $query->orderBy('scheduled_at', 'desc')->get();

        return response()->json([
            'status' => 'success',
            'data' => $bookings,
        ]);
    }

    /**
     * Store a newly created home-visit booking.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'professional_id' => 'required|exists:professionals,id',
            'service_id' => 'nullable|exists:services,id',
            'scheduled_at' => 'required|date|after:now',
            'patient_name' => 'required|string|max:255',
            'patient_email' => 'nullable|email|max:255',
            'patient_phone' => 'nullable|string|max:50',
            'address' => 'required|string|max:500',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'concern_description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        if ($request->user()) {
            $data['user_id'] = $request->user()->id;
        }
        $data['patient_phone'] = !empty($data['patient_phone'])
            ? trim((string) $data['patient_phone'])
            : ($request->user()?->phone ?: 'Not provided');
        $data['concern_description'] = !empty($data['concern_description'])
            ? trim((string) $data['concern_description'])
            : 'Home visit request (details to be shared via chat)';
        $data['status'] = 'pending';

        $booking = Booking::create($data);
        $booking->load([
            'professional.user:id,latitude,longitude,is_online,location_updated_at',
            'service',
        ]);

        // Notify the professional user (if linked)
        $professional = $booking->professional;
        if ($professional && $professional->user_id) {
            \App\Models\Notification::create([
                'user_id' => $professional->user_id,
                'type'    => 'booking_submitted',
                'title'   => 'New Home Visit Request',
                'body'    => "A new home visit has been requested by {$data['patient_name']} for {$booking->scheduled_at->format('M d, Y H:i')}.",
                'data'    => ['booking_id' => $booking->id],
            ]);
        }

        // Notify the patient (if authenticated)
        if ($request->user()) {
            \App\Models\Notification::create([
                'user_id' => $request->user()->id,
                'type'    => 'booking_submitted',
                'title'   => 'Visit Request Submitted',
                'body'    => 'Your home visit request has been submitted and is pending acceptance.',
                'data'    => ['booking_id' => $booking->id],
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Home visit requested successfully.',
            'data' => $booking,
        ], 201);
    }

    /**
     * Display the specified booking.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $booking = Booking::with([
            'professional.user:id,latitude,longitude,is_online,location_updated_at',
            'service',
        ])->findOrFail($id);
        $user = $request->user();

        if ($user && $user->role !== 'admin') {
            $isOwner = $booking->user_id === $user->id;
            $isAssignedProfessional = $user->professional && $booking->professional_id === $user->professional->id;

            if (!$isOwner && !$isAssignedProfessional) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => $booking,
        ]);
    }

    /**
     * Update booking status.
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:pending,confirmed,completed,cancelled',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $booking = Booking::findOrFail($id);
        $booking->status = $request->input('status');
        $booking->save();

        return response()->json([
            'status' => 'success',
            'message' => "Booking status updated to {$booking->status}.",
            'data' => $booking,
        ]);
    }
}