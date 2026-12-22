<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\LocationUpdated;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function updateLocation(Request $request)
    {
        $user = $request->user();

        if (! $user->isProfessional()) {
            return response()->json([
                'message' => 'Only professionals can broadcast live location.',
            ], 403);
        }

        $validated = $request->validate([
            'latitude'  => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'is_online' => ['sometimes', 'boolean'],
        ]);

        $isOnline = $validated['is_online'] ?? true;

        $user->update([
            'latitude'            => $validated['latitude'],
            'longitude'           => $validated['longitude'],
            'is_online'           => $isOnline,
            'location_updated_at' => now(),
        ]);

        broadcast(new LocationUpdated(
            userId: (int) $user->id,
            latitude: (float) $validated['latitude'],
            longitude: (float) $validated['longitude'],
            updatedAt: $user->location_updated_at?->toIso8601String() ?? now()->toIso8601String(),
            isOnline: (bool) $isOnline,
        ));

        return response()->json([
            'message'             => 'Location synced',
            'is_online'           => $user->is_online,
            'location_updated_at' => $user->location_updated_at,
        ]);
    }

    public function setOffline(Request $request)
    {
        $user = $request->user();

        $user->update([
            'is_online' => false,
        ]);

        if ($user->latitude !== null && $user->longitude !== null) {
            broadcast(new LocationUpdated(
                userId: (int) $user->id,
                latitude: (float) $user->latitude,
                longitude: (float) $user->longitude,
                updatedAt: now()->toIso8601String(),
                isOnline: false,
            ));
        }

        return response()->json([
            'message' => 'You are now offline',
        ]);
    }

    public function nearbyProfessionals(Request $request)
    {
        $validated = $request->validate([
            'lat'    => ['required', 'numeric', 'between:-90,90'],
            'lng'    => ['required', 'numeric', 'between:-180,180'],
            'radius' => ['sometimes', 'numeric', 'min:1', 'max:100'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        $radiusKm = (float) ($validated['radius'] ?? 20);

        $professionals = User::query()
            ->with('professional')
            ->where('role', 'professional')
            ->where('is_online', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where('location_updated_at', '>=', now()->subMinutes(10))
            ->selectRaw(
                "id, name, email, latitude, longitude, location_updated_at,
                (6371 * acos(
                    LEAST(1.0,
                        cos(radians(?)) * cos(radians(latitude)) *
                        cos(radians(longitude) - radians(?)) +
                        sin(radians(?)) * sin(radians(latitude))
                    )
                )) AS distance_km",
                [$lat, $lng, $lat]
            )
            ->having('distance_km', '<=', $radiusKm)
            ->orderBy('distance_km')
            ->limit(30)
            ->get()
            ->map(function ($pro) {
                return [
                    'id'          => $pro->id,
                    'name'        => $pro->name,
                    'specialty'   => $pro->professional?->specialty ?? 'Clinical Practitioner',
                    'distance_km' => round($pro->distance_km, 1),
                    'lat'         => round((float) $pro->latitude, 3),
                    'lng'         => round((float) $pro->longitude, 3),
                    'updated_at'  => $pro->location_updated_at,
                ];
            });

        return response()->json([
            'professionals' => $professionals,
        ]);
    }

    public function route(Request $request, \App\Services\RoutingService $routing)
    {
        $validated = $request->validate([
            'from_lat' => ['required', 'numeric', 'between:-90,90'],
            'from_lng' => ['required', 'numeric', 'between:-180,180'],
            'to_lat'   => ['required', 'numeric', 'between:-90,90'],
            'to_lng'   => ['required', 'numeric', 'between:-180,180'],
        ]);

        $data = $routing->getRoute(
            (float) $validated['from_lat'],
            (float) $validated['from_lng'],
            (float) $validated['to_lat'],
            (float) $validated['to_lng']
        );

        return response()->json([
            'status' => 'success',
            'data'   => $data,
        ]);
    }
}