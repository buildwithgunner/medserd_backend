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

        // Search by name, specialization, profession, service, area, or predictive symptom/keyword synonyms
        $search = trim((string) ($request->query('search') ?? $request->query('q') ?? $request->query('specialization') ?? ''));
        if ($search !== '') {
            $terms = $this->expandSearchTerms($search);
            $query->where(function ($q) use ($terms) {
                foreach ($terms as $term) {
                    $q->orWhere('name', 'like', "%{$term}%")
                      ->orWhere('title', 'like', "%{$term}%")
                      ->orWhere('specialization', 'like', "%{$term}%")
                      ->orWhere('profession', 'like', "%{$term}%")
                      ->orWhere('bio', 'like', "%{$term}%")
                      ->orWhereHas('services', function ($sq) use ($term) {
                          $sq->where('name', 'like', "%{$term}%");
                      })
                      ->orWhereHas('serviceAreas', function ($aq) use ($term) {
                          $aq->where('name', 'like', "%{$term}%")
                             ->orWhere('city', 'like', "%{$term}%");
                      });
                }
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

        // Optional proximity enrichment when patient lat/lng or saved profile coords are available
        $authUser = $request->user('sanctum');
        $patientLat = is_numeric($request->query('lat'))
            ? (float) $request->query('lat')
            : ($authUser && $authUser->latitude !== null ? (float) $authUser->latitude : null);
        $patientLng = is_numeric($request->query('lng'))
            ? (float) $request->query('lng')
            : ($authUser && $authUser->longitude !== null ? (float) $authUser->longitude : null);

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

    /**
     * Expand user search keywords/symptoms into related healthcare profession terms.
     */
    private function expandSearchTerms(string $search): array
    {
        $needle = strtolower(trim($search));
        $terms = [$search];

        $synonymMap = [
            'General Practitioner' => ['gp', 'doctor', 'physician', 'fever', 'malaria', 'flu', 'cough', 'checkup', 'family medicine'],
            'Nurse' => ['nursing', 'rn', 'wound', 'dressing', 'injection', 'iv', 'drip', 'vitals', 'catheter', 'post-op'],
            'Midwife' => ['birth', 'maternity', 'pregnancy', 'antenatal', 'postnatal', 'delivery', 'labor', 'newborn'],
            'Pharmacist' => ['pharmacy', 'medication', 'drug', 'prescription', 'medicine', 'dosage'],
            'Physiotherapist' => ['physio', 'rehab', 'rehabilitation', 'back pain', 'neck pain', 'joint', 'stroke', 'mobility'],
            'Dentist' => ['dental', 'tooth', 'teeth', 'toothache', 'gum'],
            'Optometrist' => ['eye', 'vision', 'glasses', 'sight', 'optometry'],
            'Medical Lab Scientist' => ['lab', 'laboratory', 'blood test', 'sample', 'urinalysis', 'cbc', 'genotype'],
            'Radiographer' => ['xray', 'x-ray', 'scan', 'ultrasound', 'imaging'],
            'Nutritionist' => ['diet', 'dietitian', 'nutrition', 'meal plan', 'weight'],
            'Occupational Therapist' => ['occupational', 'daily living', 'motor skills', 'hand therapy'],
            'Speech Therapist' => ['speech', 'stutter', 'swallowing', 'language', 'aphasia'],
            'Psychologist' => ['mental', 'therapy', 'counseling', 'anxiety', 'depression', 'stress', 'therapist'],
            'Community Health' => ['chew', 'immunization', 'primary care', 'vaccine', 'outreach'],
            'Paramedic' => ['emt', 'emergency', 'ambulance', 'first aid', 'urgent'],
            'Caregiver' => ['home health', 'elderly', 'aged', 'senior care', 'bedridden'],
            'Pediatrician' => ['child', 'baby', 'infant', 'pediatric', 'kid', 'toddler'],
            'Cardiologist' => ['heart', 'cardiac', 'chest pain', 'hypertension', 'bp'],
            'Dermatologist' => ['skin', 'rash', 'eczema', 'acne', 'itch'],
            'Orthopedic' => ['bone', 'fracture', 'knee', 'spine', 'sprain'],
            'Gynecologist' => ['obgyn', 'obstetrician', 'gynecology', 'pelvic', 'pregnancy', 'maternity'],
        ];

        foreach ($synonymMap as $profession => $keywords) {
            if (str_contains(strtolower($profession), $needle)) {
                $terms[] = $profession;
                continue;
            }
            foreach ($keywords as $kw) {
                if (str_contains($kw, $needle) || str_contains($needle, $kw)) {
                    $terms[] = $profession;
                    break;
                }
            }
        }

        return array_values(array_unique(array_filter($terms)));
    }
}