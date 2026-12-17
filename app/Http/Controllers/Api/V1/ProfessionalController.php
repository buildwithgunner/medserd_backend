<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalController extends Controller
{
    /**
     * Display a filtered list of accredited and approved professionals.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Professional::query()
            ->where('is_approved', true)
            ->where('verification_status', 'approved')
            ->with(['services', 'serviceAreas', 'user:id,latitude,longitude,is_online']);

        // Filter by specialization or name
        if ($search = $request->query('specialization')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('specialization', 'like', "%{$search}%")
                  ->orWhere('profession', 'like', "%{$search}%");
            });
        }

        // Filter by service area name, city, or postal code
        if ($area = ($request->query('area') ?? $request->query('city'))) {
            $query->whereHas('serviceAreas', function ($q) use ($area) {
                $q->where('name', 'like', "%{$area}%")
                  ->orWhere('postal_code', 'like', "%{$area}%");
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

        $professionals = $query->orderBy('rating', 'desc')->get();

        return response()->json([
            'status' => 'success',
            'count' => $professionals->count(),
            'data' => $professionals,
        ]);
    }

    /**
     * Display the specified accredited professional.
     */
    public function show(int $id): JsonResponse
    {
        $professional = Professional::where('id', $id)
            ->where('is_approved', true)
            ->where('verification_status', 'approved')
            ->with(['services', 'serviceAreas', 'user:id,latitude,longitude,is_online'])
            ->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $professional,
        ]);
    }
}