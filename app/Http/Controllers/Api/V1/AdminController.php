<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Notification;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class AdminController extends Controller
{
    /**
     * Enforce admin authentication on all methods.
     */
    private function requireAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'Unauthorized. Please log in.'], 401);
        }

        $isAdminModel = $user instanceof Admin;
        $hasAdminRole = isset($user->role) && $user->role === 'admin';

        if (!$isAdminModel && !$hasAdminRole) {
            return response()->json(['message' => 'Unauthorized. Administrator access required.'], 403);
        }

        return null;
    }

    // -------------------------------------------------------------------
    // Dashboard Stats
    // -------------------------------------------------------------------

    public function stats(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        return response()->json([
            'status' => 'success',
            'data' => [
                'total_patients'         => User::where('role', 'patient')->count(),
                'total_professionals'    => User::where('role', 'professional')->count(),
                'pending_verifications'  => Professional::where('is_approved', false)->count(),
                'approved_professionals' => Professional::where('is_approved', true)->count(),
                'total_bookings'         => Booking::count(),
                'pending_bookings'       => Booking::where('status', 'pending')->count(),
                'confirmed_bookings'     => Booking::where('status', 'confirmed')->count(),
                'completed_bookings'     => Booking::where('status', 'completed')->count(),
                'cancelled_bookings'     => Booking::where('status', 'cancelled')->count(),
            ],
        ]);
    }

    // -------------------------------------------------------------------
    // Professional Verification & Management
    // -------------------------------------------------------------------

    public function pendingProfessionals(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $professionals = Professional::with(['user', 'services', 'serviceAreas'])
            ->where('is_approved', false)
            ->orderBy('created_at')
            ->paginate(20);

        return response()->json(['status' => 'success', 'data' => $professionals]);
    }

    public function approveProfessional(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $professional = Professional::findOrFail($id);
        $professional->update([
            'is_approved'         => true,
            'verification_status' => 'approved',
            'verified_at'         => now(),
            'rejection_reason'    => null,
        ]);

        if ($professional->user_id) {
            Notification::create([
                'user_id' => $professional->user_id,
                'type'    => 'verification_approved',
                'title'   => 'Account Verified',
                'body'    => 'Your professional account has been approved. You can now receive booking requests.',
                'data'    => ['professional_id' => $professional->id],
            ]);
        }

        return response()->json(['status' => 'success', 'message' => 'Professional approved.', 'data' => $professional]);
    }

    public function rejectProfessional(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $validator = Validator::make($request->all(), [
            'rejection_reason' => 'required|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $professional = Professional::findOrFail($id);
        $professional->update([
            'is_approved'      => false,
            'rejection_reason' => $request->rejection_reason,
        ]);

        if ($professional->user_id) {
            Notification::create([
                'user_id' => $professional->user_id,
                'type'    => 'verification_rejected',
                'title'   => 'Verification Not Approved',
                'body'    => 'Your professional verification was not approved: ' . $request->rejection_reason,
                'data'    => ['professional_id' => $professional->id],
            ]);
        }

        return response()->json(['status' => 'success', 'message' => 'Professional rejected.', 'data' => $professional]);
    }

    public function professionals(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $query = Professional::with(['user', 'services', 'serviceAreas']);

        if ($request->has('is_approved')) {
            $query->where('is_approved', filter_var($request->query('is_approved'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->has('is_available')) {
            $query->where('is_available', filter_var($request->query('is_available'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($status = $request->query('status')) {
            if ($status === 'suspended' || $status === 'inactive') {
                $query->where('is_available', false);
            } elseif ($status === 'active' || $status === 'verified') {
                $query->where('is_available', true)->where('is_approved', true);
            } elseif ($status === 'pending') {
                $query->where('is_approved', false);
            }
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('specialization', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return response()->json(['status' => 'success', 'data' => $query->orderBy('name')->paginate(20)]);
    }

    public function showProfessional(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $professional = Professional::with(['user', 'services', 'serviceAreas', 'bookings'])->findOrFail($id);
        return response()->json(['status' => 'success', 'data' => $professional]);
    }

    public function suspendProfessional(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $professional = Professional::findOrFail($id);
        $professional->update(['is_available' => false]);

        if ($professional->user_id) {
            User::where('id', $professional->user_id)->update(['is_active' => false]);
        }

        return response()->json(['status' => 'success', 'message' => 'Professional account suspended.']);
    }

    public function reactivateProfessional(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $professional = Professional::findOrFail($id);
        $professional->update(['is_available' => true]);

        if ($professional->user_id) {
            User::where('id', $professional->user_id)->update(['is_active' => true]);
        }

        return response()->json(['status' => 'success', 'message' => 'Professional account reactivated.']);
    }

    // -------------------------------------------------------------------
    // Patient Management
    // -------------------------------------------------------------------

    public function patients(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $query = User::where('role', 'patient');
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $patients = $query->select(['id', 'name', 'email', 'phone', 'address', 'is_active', 'created_at'])
            ->orderBy('name')
            ->paginate(20);

        return response()->json(['status' => 'success', 'data' => $patients]);
    }

    public function showPatient(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $patient = User::where('role', 'patient')
            ->select(['id', 'name', 'email', 'phone', 'address', 'is_active', 'created_at'])
            ->findOrFail($id);

        $bookingCount = Booking::where('user_id', $id)->count();

        return response()->json([
            'status' => 'success',
            'data'   => array_merge($patient->toArray(), ['booking_count' => $bookingCount]),
        ]);
    }

    // -------------------------------------------------------------------
    // Admin Booking Management
    // -------------------------------------------------------------------

    public function bookings(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $query = Booking::with(['professional', 'service', 'user']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('patient_name', 'like', "%{$search}%")
                  ->orWhere('patient_email', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%");
            });
        }

        return response()->json(['status' => 'success', 'data' => $query->orderByDesc('created_at')->paginate(25)]);
    }

    // -------------------------------------------------------------------
    // Services Management
    // -------------------------------------------------------------------

    public function services(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $services = Service::withCount('professionals')->orderBy('name')->get();
        return response()->json(['status' => 'success', 'data' => $services]);
    }

    public function storeService(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255|unique:services,name',
            'slug'        => 'required|string|max:255|unique:services,slug',
            'description' => 'nullable|string|max:1000',
            'icon'        => 'nullable|string|max:20',
            'is_active'   => 'boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $service = Service::create($validator->validated());
        return response()->json(['status' => 'success', 'data' => $service], 201);
    }

    public function updateService(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $service = Service::findOrFail($id);
        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|string|max:255|unique:services,name,' . $id,
            'description' => 'nullable|string|max:1000',
            'icon'        => 'nullable|string|max:20',
            'is_active'   => 'boolean',
        ]);
        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $service->update($validator->validated());
        return response()->json(['status' => 'success', 'data' => $service]);
    }

    // -------------------------------------------------------------------
    // Service Areas
    // -------------------------------------------------------------------

    public function serviceAreas(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $areas = ServiceArea::withCount('professionals')->orderBy('name')->get();
        return response()->json(['status' => 'success', 'data' => $areas]);
    }

    public function storeServiceArea(Request $request): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $validator = Validator::make($request->all(), [
            'name'      => 'required|string|max:255|unique:service_areas,name',
            'city'      => 'nullable|string|max:150',
            'state'     => 'nullable|string|max:150',
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'radius_km' => 'nullable|numeric|min:0.5|max:200',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $payload = $this->filterServiceAreaColumns($validator->validated());
        if (Schema::hasColumn('service_areas', 'is_active') && !array_key_exists('is_active', $payload)) {
            $payload['is_active'] = true;
        }

        $area = ServiceArea::create($payload);
        $area->loadCount('professionals');

        return response()->json([
            'status'  => 'success',
            'message' => 'Coverage zone created.',
            'data'    => $area,
        ], 201);
    }

    public function updateServiceArea(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $area = ServiceArea::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'name'      => 'sometimes|required|string|max:255|unique:service_areas,name,' . $id,
            'city'      => 'nullable|string|max:150',
            'state'     => 'nullable|string|max:150',
            'latitude'  => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'radius_km' => 'nullable|numeric|min:0.5|max:200',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'errors' => $validator->errors()], 422);
        }

        $payload = $this->filterServiceAreaColumns($validator->validated());
        $area->update($payload);
        $area->loadCount('professionals');

        return response()->json([
            'status'  => 'success',
            'message' => 'Coverage zone updated.',
            'data'    => $area,
        ]);
    }

    public function destroyServiceArea(Request $request, int $id): JsonResponse
    {
        if ($err = $this->requireAdmin($request)) return $err;

        $area = ServiceArea::findOrFail($id);
        $area->delete();

        return response()->json([
            'status'  => 'success',
            'message' => 'Coverage zone deleted.',
        ]);
    }

    private function filterServiceAreaColumns(array $data): array
    {
        $filtered = [];
        foreach ($data as $key => $value) {
            if (Schema::hasColumn('service_areas', $key)) {
                $filtered[$key] = $value;
            }
        }
        return $filtered;
    }
}