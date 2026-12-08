<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ConsultationRecord;
use App\Models\Notification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ConsultationController extends Controller
{
    /**
     * List consultation records for the authenticated patient.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'patient') {
            $records = ConsultationRecord::with(['booking.service', 'professional'])
                ->where('patient_id', $user->id)
                ->orderByDesc('created_at')
                ->paginate(20);
        } elseif ($user->role === 'professional') {
            $professional = $user->professional;
            if (!$professional) {
                return response()->json(['status' => 'error', 'message' => 'No professional profile found.'], 404);
            }
            $records = ConsultationRecord::with(['booking.service', 'patient'])
                ->where('professional_id', $professional->id)
                ->orderByDesc('created_at')
                ->paginate(20);
        } elseif ($user->role === 'admin') {
            $records = ConsultationRecord::with(['booking.service', 'professional', 'patient'])
                ->orderByDesc('created_at')
                ->paginate(50);
        } else {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json(['status' => 'success', 'data' => $records]);
    }

    /**
     * Store a new consultation record (professionals only).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== 'professional') {
            return response()->json(['message' => 'Only healthcare professionals may document consultations.'], 403);
        }

        $professional = $user->professional;
        if (!$professional || !$professional->is_approved) {
            return response()->json(['message' => 'Your professional account is not approved.'], 403);
        }

        $validator = Validator::make($request->all(), [
            'booking_id'      => 'required|exists:bookings,id',
            'notes'           => 'nullable|string|max:5000',
            'vitals'          => 'nullable|array',
            'vitals.bp'       => 'nullable|string|max:20',
            'vitals.pulse'    => 'nullable|string|max:20',
            'vitals.temp'     => 'nullable|string|max:20',
            'vitals.weight'   => 'nullable|string|max:20',
            'vitals.spo2'     => 'nullable|string|max:20',
            'prescriptions'   => 'nullable|string|max:5000',
            'diagnosis'       => 'nullable|string|max:2000',
            'recommendations' => 'nullable|string|max:3000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        // Ensure the booking belongs to this professional
        $booking = \App\Models\Booking::findOrFail($request->booking_id);
        if ($booking->professional_id !== $professional->id) {
            return response()->json(['message' => 'You are not assigned to this booking.'], 403);
        }

        // Prevent duplicate records per booking
        $existing = ConsultationRecord::where('booking_id', $booking->id)->first();
        if ($existing) {
            return response()->json(['status' => 'error', 'message' => 'A consultation record already exists for this booking.'], 409);
        }

        $record = ConsultationRecord::create([
            'booking_id'      => $booking->id,
            'patient_id'      => $booking->user_id,
            'professional_id' => $professional->id,
            'notes'           => $request->notes,
            'vitals'          => $request->vitals,
            'prescriptions'   => $request->prescriptions,
            'diagnosis'       => $request->diagnosis,
            'recommendations' => $request->recommendations,
        ]);

        // Notify patient
        if ($booking->user_id) {
            Notification::create([
                'user_id' => $booking->user_id,
                'type'    => 'record_added',
                'title'   => 'New Consultation Record',
                'body'    => 'A consultation record has been added for your visit.',
                'data'    => ['booking_id' => $booking->id, 'record_id' => $record->id],
            ]);
        }

        return response()->json(['status' => 'success', 'data' => $record->load(['booking.service', 'professional'])], 201);
    }

    /**
     * Show a single consultation record.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $record = ConsultationRecord::with(['booking.service', 'professional', 'patient'])->findOrFail($id);

        $canView = match ($user->role) {
            'admin' => true,
            'patient' => $record->patient_id === $user->id,
            'professional' => $user->professional && $record->professional_id === $user->professional->id,
            default => false,
        };

        if (!$canView) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json(['status' => 'success', 'data' => $record]);
    }

    /**
     * Update a consultation record (professionals only, within 24h).
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        if ($user->role !== 'professional') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $professional = $user->professional;
        $record = ConsultationRecord::findOrFail($id);

        if ($record->professional_id !== $professional->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validator = Validator::make($request->all(), [
            'notes'           => 'nullable|string|max:5000',
            'vitals'          => 'nullable|array',
            'prescriptions'   => 'nullable|string|max:5000',
            'diagnosis'       => 'nullable|string|max:2000',
            'recommendations' => 'nullable|string|max:3000',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $record->update($validator->validated());

        return response()->json(['status' => 'success', 'data' => $record]);
    }
}
