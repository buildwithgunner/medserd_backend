<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Professional;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    /**
     * Register a new user (patient or professional).
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
            'role' => 'nullable|in:patient,professional',
            'phone' => 'nullable|string|max:50',
            // optional professional fields
            'specialization' => 'nullable|string|max:255',
            'license_number' => 'nullable|string|max:255',
            'title' => 'nullable|string|max:255',
            'profession' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $role = $request->role ?? 'patient';
        if ($role === 'admin') {
            $role = 'patient'; // block public admin registration
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password, // cast as hashed on User
            'role' => $role,
            'phone' => $request->phone,
        ]);

        if ($role === 'professional') {
            Professional::create([
                'user_id' => $user->id,
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'title' => $request->title,
                'specialization' => $request->specialization,
                'profession' => $request->profession,
                'license_number' => $request->license_number,
                'is_approved' => false,
                'is_available' => true,
            ]);
        }

        $token = $user->createToken('auth_token')->plainTextToken;
        $user->load('professional');

        return response()->json([
            'status' => 'success',
            'message' => 'User registered successfully.',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user,
        ], 201);
    }

    /**
     * Log in user (patient/professional) or admin.
     */
    public function login(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = trim($request->email);

        // 1. users table (patient / professional / admin-on-users)
        $user = User::where('email', $email)->first();

        if ($user && Hash::check($request->password, $user->password)) {
            if (isset($user->is_active) && ! $user->is_active) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This account has been deactivated.',
                ], 403);
            }

            $token = $user->createToken('auth_token')->plainTextToken;
            $user->load('professional');

            return response()->json([
                'status' => 'success',
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $user,
            ]);
        }

        // 2. Optional separate admins table
        if (class_exists(Admin::class)) {
            $admin = Admin::where('email', $email)->first();

            if ($admin && Hash::check($request->password, $admin->password)) {
                $token = $admin->createToken('auth_token')->plainTextToken;

                $adminData = $admin->toArray();
                $adminData['role'] = 'admin';

                return response()->json([
                    'status' => 'success',
                    'access_token' => $token,
                    'token_type' => 'Bearer',
                    'user' => $adminData,
                ]);
            }
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid email or password.',
        ], 401);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out successfully.',
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $authenticatedUser = $request->user();

        if (class_exists(Admin::class) && $authenticatedUser instanceof Admin) {
            $adminData = $authenticatedUser->toArray();
            $adminData['role'] = 'admin';

            return response()->json([
                'status' => 'success',
                'user' => $adminData,
            ]);
        }

        $user = $authenticatedUser->load([
            'professional.services',
            'professional.serviceAreas',
        ]);

        return response()->json([
            'status' => 'success',
            'user' => $user,
        ]);
    }
}