<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Professional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfessionalKycController extends Controller
{
    private function isAdminUser($user): bool
    {
        if (! $user) {
            return false;
        }

        return $user instanceof Admin || ($user->role ?? null) === 'admin';
    }

    private function ensureAdmin(Request $request): ?JsonResponse
    {
        if (! $this->isAdminUser($request->user())) {
            return response()->json(['message' => 'Unauthorized. Admin access required.'], 403);
        }

        return null;
    }

    private function resolveVerifierId($user): ?int
    {
        if (! $user || $user instanceof Admin) {
            return null;
        }

        return (int) $user->id;
    }

    public function queue(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $status = $request->query('status', 'pending_review');

        $query = Professional::query()
            ->with(['user:id,name,email,phone', 'services', 'serviceAreas'])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if ($status && $status !== 'all') {
            $query->where('verification_status', $status);
        }

        $professionals = $query->get()->map(function (Professional $prof) {
            return [
                'id' => $prof->id,
                'user_id' => $prof->user_id,
                'name' => $prof->name ?? optional($prof->user)->name,
                'email' => $prof->email ?? optional($prof->user)->email,
                'phone' => $prof->phone ?? optional($prof->user)->phone,
                'specialization' => $prof->specialization,
                'profession' => $prof->profession,
                'verification_status' => $prof->verification_status,
                'is_approved' => (bool) $prof->is_approved,
                'license_number' => $prof->license_number,
                'issuing_body' => $prof->issuing_body,
                'license_expiry_date' => optional($prof->license_expiry_date)->toDateString(),
                'government_id_type' => $prof->government_id_type,
                'government_id_number' => $prof->government_id_number,
                'has_license_document' => (bool) $prof->license_document_path,
                'has_government_id' => (bool) $prof->government_id_path,
                'has_selfie' => (bool) $prof->selfie_path,
                'rejection_reason' => $prof->rejection_reason,
                'submitted_at' => $prof->submitted_at,
                'verified_at' => $prof->verified_at,
            ];
        });

        return response()->json([
            'status' => 'success',
            'count' => $professionals->count(),
            'data' => $professionals,
        ]);
    }

    public function show(Request $request): JsonResponse
    {
        $professional = Professional::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'verification_status' => 'incomplete',
                'is_approved' => false,
            ]
        );

        return response()->json([
            'status' => 'success',
            'data' => [
                'verification_status' => $professional->verification_status,
                'is_approved' => (bool) $professional->is_approved,
                'license_number' => $professional->license_number,
                'issuing_body' => $professional->issuing_body,
                'license_expiry_date' => optional($professional->license_expiry_date)->toDateString(),
                'government_id_type' => $professional->government_id_type,
                'government_id_number' => $professional->government_id_number,
                'has_license_document' => (bool) $professional->license_document_path,
                'has_government_id' => (bool) $professional->government_id_path,
                'has_selfie' => (bool) $professional->selfie_path,
                'rejection_reason' => $professional->rejection_reason,
                'submitted_at' => $professional->submitted_at,
                'verified_at' => $professional->verified_at,
            ],
        ]);
    }

    public function submit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'license_number' => ['required', 'string', 'max:100'],
            'issuing_body' => ['required', 'string', 'max:150'],
            'license_expiry_date' => ['required', 'date', 'after:today'],
            'government_id_type' => ['required', 'string', 'in:nin,passport,drivers_license,voters_card'],
            'government_id_number' => ['required', 'string', 'max:100'],
            'license_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'government_id_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'selfie_photo' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $user = $request->user();
        $professional = Professional::firstOrCreate(['user_id' => $user->id]);

        $baseDir = "kyc/{$user->id}";

        foreach (['license_document_path', 'government_id_path', 'selfie_path'] as $col) {
            if ($professional->{$col} && Storage::disk('local')->exists($professional->{$col})) {
                Storage::disk('local')->delete($professional->{$col});
            }
        }

        $licensePath = $request->file('license_document')->store("{$baseDir}/license", 'local');
        $govIdPath = $request->file('government_id_document')->store("{$baseDir}/id", 'local');
        $selfiePath = $request->file('selfie_photo')->store("{$baseDir}/selfie", 'local');

        $professional->update([
            'license_number' => $validated['license_number'],
            'issuing_body' => $validated['issuing_body'],
            'license_expiry_date' => $validated['license_expiry_date'],
            'government_id_type' => $validated['government_id_type'],
            'government_id_number' => $validated['government_id_number'],
            'license_document_path' => $licensePath,
            'government_id_path' => $govIdPath,
            'selfie_path' => $selfiePath,
            'verification_status' => 'pending_review',
            'is_approved' => false,
            'rejection_reason' => null,
            'submitted_at' => now(),
            'verified_at' => null,
            'verified_by' => null,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'KYC documents submitted for accreditation review.',
            'data' => [
                'verification_status' => $professional->verification_status,
                'is_approved' => (bool) $professional->is_approved,
                'submitted_at' => $professional->submitted_at,
            ],
        ], 201);
    }

    public function viewDocument(Request $request, int $professionalId, string $docType): StreamedResponse|JsonResponse
    {
        $professional = Professional::findOrFail($professionalId);
        $user = $request->user();

        if (! $this->isAdminUser($user) && $professional->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $columnMap = [
            'license' => 'license_document_path',
            'id' => 'government_id_path',
            'selfie' => 'selfie_path',
        ];

        $column = $columnMap[$docType] ?? null;
        $path = $column ? $professional->{$column} : null;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return response()->json(['message' => 'Document not found'], 404);
        }

        return Storage::disk('local')->response($path);
    }

    public function approve(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $professional = Professional::findOrFail($id);

        $professional->update([
            'verification_status' => 'approved',
            'is_approved' => true,
            'rejection_reason' => null,
            'verified_at' => now(),
            'verified_by' => $this->resolveVerifierId($request->user()),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Professional accredited and verified.',
            'data' => $professional->fresh(),
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $professional = Professional::findOrFail($id);

        $professional->update([
            'verification_status' => 'rejected',
            'is_approved' => false,
            'rejection_reason' => $validated['reason'],
            'verified_at' => null,
            'verified_by' => $this->resolveVerifierId($request->user()),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'KYC submission rejected.',
            'data' => $professional->fresh(),
        ]);
    }
}