<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalController extends Controller
{
    /**
     * Display a filtered list of approved/accredited professionals,
     * optionally ordered by proximity to the patient's coordinates.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Professional::query()
            ->approved()
            ->with(['services', 'serviceAreas', 'user:id,latitude,longitude,is_online']);

        // Search by name, specialization, profession, service, or area
        $search = trim((string) ($request->query('search') ?? $request->query('q') ?? $request->query('specialization') ?? ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('specialization', 'like', "%{$search}%")
                  ->orWhere('profession', 'like', "%{$search}%")
                  ->orWhere('bio', 'like', "%{$search}%")
                  ->orWhereHas('services', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('serviceAreas', function ($aq) use ($search) {
                      $aq->where('name', 'like', "%{$search}%")
                         ->orWhere('city', 'like', "%{$search}%");
                  });
            });
        }

        // Filter by service area name, city, or postal code
        if ($area = ($request->query('area') ?? $request->query('city'))) {
            $query->whereHas('serviceAreas', function ($q) use ($area) {
                $q->where('name', 'like', "%{$area}%")
                  ->orWhere('postal_code', 'like', "%{$area}%")
                  ->orWhere('city', 'like', "%{$area}%");
            });
        }

        // Filter by service name, slug, or id
        if ($service = $request->query('service')) {
            $query->whereHas('services', function ($q) use ($service) {
                $q->where('name', 'like', "%{$service}%")
                  ->orWhere('slug', $service)
                  ->orWhere('services.id', $service);
            });
        }

        // Filter by availability
        if ($request->has('available')) {
            $query->where('is_available', filter_var($request->query('available'), FILTER_VALIDATE_BOOLEAN));
        }

        $professionals = $query->orderByDesc('rating')->get();

        // Optional proximity enrichment when patient lat/lng are provided
        $patientLat = is_numeric($request->query('lat')) ? (float) $request->query('lat') : null;
        $patientLng = is_numeric($request->query('lng')) ? (float) $request->query('lng') : null;

        if ($patientLat !== null && $patientLng !== null) {
            $professionals = $professionals->map(function (Professional $prof) use ($patientLat, $patientLng) {
                $coords = $this->resolveCoordinates($prof);
                if ($coords) {
                    $dist = $this->haversineKm($patientLat, $patientLng, $coords['lat'], $coords['lng']);
                    $prof->setAttribute('distance_km', $dist);
                    $prof->setAttribute('estimated_eta_min', max(3, (int) round(($dist / 28) * 60)));
                    $prof->setAttribute('origin_lat', $coords['lat']);
                    $prof->setAttribute('origin_lng', $coords['lng']);
                    $prof->setAttribute('origin_source', $coords['source']);
                    $prof->setAttribute('origin_label', $coords['label']);
                }
                return $prof;
            })->sortBy(function (Professional $prof) {
                $dist = $prof->getAttribute('distance_km');
                return $dist !== null ? $dist : 999999;
            })->values();
        }

        return response()->json([
            'status' => 'success',
            'count' => $professionals->count(),
            'data' => $professionals,
        ]);
    }

    /**
     * Display the specified approved professional.
     */
    public function show(int $id): JsonResponse
    {
        $professional = Professional::where('id', $id)
            ->approved()
            ->with(['services', 'serviceAreas', 'user:id,latitude,longitude,is_online'])
            ->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $professional,
        ]);
    }

    private function resolveCoordinates(Professional $prof): ?array
    {
        if ($prof->user && $prof->user->latitude !== null && $prof->user->longitude !== null) {
            return [
                'lat' => (float) $prof->user->latitude,
                'lng' => (float) $prof->user->longitude,
                'source' => 'clinician',
                'label' => $prof->name,
            ];
        }

        foreach ($prof->serviceAreas as $area) {
            if ($area->latitude !== null && $area->longitude !== null) {
                return [
                    'lat' => (float) $area->latitude,
                    'lng' => (float) $area->longitude,
                    'source' => 'area',
                    'label' => $area->name . ' Base',
                ];
            }
        }

        return null;
    }

    private function haversineKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 1);
    }
}