<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Message;
use App\Services\ChatShieldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    protected ChatShieldService $shield;

    public function __construct(ChatShieldService $shield)
    {
        $this->shield = $shield;
    }

    /**
     * Fetch messages for a specific booking.
     */
    public function index(Request $request, int $bookingId): JsonResponse
    {
        $booking = Booking::with('professional')->findOrFail($bookingId);
        $user = $request->user();

        // Security check: Only the patient or assigned professional can read messages
        $isPatient = $booking->user_id === $user->id;
        $isProfessional = $booking->professional && $booking->professional->user_id === $user->id;

        if (!$isPatient && !$isProfessional) {
            return response()->json(['message' => 'Unauthorized access to chat.'], 403);
        }

        $messages = Message::where('booking_id', $bookingId)
            ->with('sender:id,name,role')
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $messages,
        ]);
    }

    /**
     * Send a sanitized message.
     */
    public function store(Request $request, int $bookingId): JsonResponse
    {
        $request->validate([
            'body' => 'required|string|max:1000',
        ]);

        $booking = Booking::with('professional')->findOrFail($bookingId);
        $user = $request->user();

        // Security check
        $isPatient = $booking->user_id === $user->id;
        $isProfessional = $booking->professional && $booking->professional->user_id === $user->id;

        if (!$isPatient && !$isProfessional) {
            return response()->json(['message' => 'Unauthorized to send messages for this visit.'], 403);
        }

        // Sanitize the text body through the Chat Shield
        $cleanBody = $this->shield->sanitize($request->input('body'));

        $message = Message::create([
            'booking_id' => $bookingId,
            'sender_id' => $user->id,
            'body' => $cleanBody,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => $message->load('sender:id,name,role'),
        ], 201);
    }
}