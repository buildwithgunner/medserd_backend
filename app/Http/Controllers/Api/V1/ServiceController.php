<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ServiceController extends Controller
{
    /**
     * Display a listing of active services.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Service::where('is_active', true)
            ->withCount(['professionals' => function ($q) {
                $q->where('is_approved', true)->where('is_available', true);
            }]);

        if ($request->filled('category') && strtolower($request->query('category')) !== 'all') {
            $query->where('category', $request->query('category'));
        }

        $services = $query->get();

        return response()->json([
            'status' => 'success',
            'data' => $services,
        ]);
    }

    /**
     * Update service base price and duration.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'base_price' => 'required|numeric|min:0',
            'duration' => 'nullable|integer|min:15',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $service = Service::findOrFail($id);
        $service->update([
            'base_price' => $request->input('base_price'),
            'duration' => $request->input('duration', $service->duration),
            'description' => $request->input('description', $service->description),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Service pricing updated successfully.',
            'data' => $service,
        ]);
    }

    /**
     * Display the specified service with its professionals.
     */
    public function show(string $id): JsonResponse
    {
        $service = Service::where('id', $id)
            ->orWhere('slug', $id)
            ->with(['professionals' => function ($query) {
                $query->where('is_approved', true)
                      ->where('is_available', true)
                      ->with(['serviceAreas']);
            }])
            ->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $service,
        ]);
    }
}