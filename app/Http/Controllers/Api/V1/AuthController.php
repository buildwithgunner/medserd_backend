<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Professional;
use App\Models\User;
use App\Services\OtpService;
use App\Services\TurnstileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(
        private OtpService $otpService,
        private TurnstileService $turnstileService,
    ) {}

    private function verifyTurnstile(Request $request): ?JsonResponse
    {
        $token = $request->input('turnstile_token');

        if (app()->environment('production') && (! is_string($token) || trim($token) === '')) {
            return response()->json([
                'status'  => 'error',
                'message' => 'CAPTCHA verification is required. Please complete the challenge and retry.',
            ], 422);
        }

        if (! $this->turnstileService->verify(is_string($token) ? $token : null, $request->ip())) {
            Log::channel('security')->warning('turnstile_verification_failed', [
                'ip'    => $request->ip(),
                'path'  => $request->path(),
                'email' => $request->filled('email') ? strtolower(trim((string) $request->email)) : null,
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'CAPTCHA verification failed. Please retry.',
            ], 422);
        }

        return null;
    }

    /**
     * Register a new user (patient or professional) and send email verification OTP.
     */
    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name'             => 'required|string|max:255',
            'email'            => 'required|string|email|max:255|unique:users',
            'password'         => ['required', 'string', 'min:8', 'confirmed'],
            'turnstile_token'  => 'nullable|string',
            'role'             => 'nullable|in:patient,professional',
            'phone'            => 'nullable|string|max:50',
            // optional professional fields
            'specialization'   => 'nullable|string|max:255',
            'license_number'   => 'nullable|string|max:255',
            'title'            => 'nullable|string|max:255',
            'profession'       => 'nullable|string|max:255',
            'experience_years' => 'nullable|integer|min:0|max:70',
            'hourly_rate'      => 'nullable|numeric|min:0',
            'bio'              => 'nullable|string|max:3000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => 'error',
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        if ($failed = $this->verifyTurnstile($request)) {
            return $failed;
        }

        $role = $request->role ?? 'patient';
        if ($role === 'admin') {
            $role = 'patient'; // block public admin registration
        }

        $email = strtolower(trim($request->email));
        $profession = $request->filled('profession') ? trim((string) $request->profession) : null;
        $specialization = $request->filled('specialization')
            ? trim((string) $request->specialization)
            : ($profession ?: 'General Healthcare');

        try {
            $user = DB::transaction(function () use ($request, $role, $email, $profession, $specialization) {
                $user = User::create([
                    'name'     => trim((string) $request->name),
                    'email'    => $email,
                    'password' => $request->password, // cast as hashed on User
                    'role'     => $role,
                    'phone'    => $request->filled('phone') ? trim((string) $request->phone) : null,
                ]);

                if ($role === 'professional') {
                    Professional::create([
                        'user_id'             => $user->id,
                        'name'                => trim((string) $request->name),
                        'email'               => $email,
                        'phone'               => $request->filled('phone') ? trim((string) $request->phone) : null,
                        'title'               => $request->filled('title') ? trim((string) $request->title) : null,
                        'specialization'      => $specialization,
                        'profession'          => $profession,
                        'license_number'      => $request->filled('license_number') ? trim((string) $request->license_number) : null,
                        'experience_years'    => $request->filled('experience_years') ? (int) $request->experience_years : 1,
                        'hourly_rate'         => $request->filled('hourly_rate') ? $request->hourly_rate : null,
                        'bio'                 => $request->filled('bio') ? trim((string) $request->bio) : null,
                        'is_approved'         => false,
                        'verification_status' => 'incomplete',
                        'is_available'        => true,
                    ]);
                }

                $this->otpService->send($user->email, OtpService::PURPOSE_VERIFICATION);

                return $user;
            });
        } catch (\Throwable $e) {
            Log::error('Registration failed', [
                'email' => $email,
                'role'  => $role,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => 'Unable to complete registration or send verification email right now. Please try again shortly.',
            ], 500);
        }

        $user->load('professional');

        return response()->json([
            'status'                => 'success',
            'message'               => 'Registration successful. Please verify your email using the 6-digit OTP sent to your inbox.',
            'requires_verification' => true,
            'email'                 => $user->email,
            'user'                  => $user,
        ], 201);
    }

    /**
     * Verify new user's email with 6-digit OTP and return Sanctum token.
     */
    public function verifyEmailOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|digits:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'No account found for this email.',
            ], 404);
        }

        $this->otpService->verify($email, OtpService::PURPOSE_VERIFICATION, $request->code, consume: true);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $user->tokens()->delete();
        $token = $user->createToken('auth_token')->plainTextToken;
        $user->load('professional');

        return response()->json([
            'status' => 'success',
            'message' => 'Email verified successfully.',
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user,
        ]);
    }

    /**
     * Resend email verification OTP.
     */
    public function resendVerificationOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'           => 'required|email',
            'turnstile_token' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($failed = $this->verifyTurnstile($request)) {
            return $failed;
        }

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if ($user && ! $user->hasVerifiedEmail()) {
            $this->otpService->send($email, OtpService::PURPOSE_VERIFICATION);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'If an unverified account exists with that email, a verification code has been sent.',
        ]);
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

        $email = strtolower(trim($request->email));

        // 1. users table (patient / professional / admin-on-users)
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            if (empty($user->password)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This account uses Google sign-in and has no password set yet. Sign in with Google or set a password in your profile.',
                ], 422);
            }

            if (Hash::check($request->password, $user->password)) {
                if (isset($user->is_active) && ! $user->is_active) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'This account has been deactivated.',
                    ], 403);
                }

                if (! $user->hasVerifiedEmail()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Please verify your email address before logging in.',
                        'requires_verification' => true,
                        'email' => $user->email,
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
        }

        // 2. Optional separate admins table
        if (class_exists(Admin::class)) {
            $admin = Admin::whereRaw('LOWER(email) = ?', [$email])->first();

            if ($admin && ! empty($admin->password) && Hash::check($request->password, $admin->password)) {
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

    /**
     * Allow Google/OAuth users without a password to create a local password once.
     */
    public function setPassword(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! empty($user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Password is already set. Use password reset or change password instead.',
            ], 422);
        }

        $validator = Validator::make($request->all(), [
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $user->forceFill([
            'password' => $request->password, // cast as hashed on User
        ])->save();

        $user->load('professional');

        return response()->json([
            'status' => 'success',
            'message' => 'Password created successfully. You can now sign in with email and password or Google.',
            'has_password' => true,
            'user' => $user,
        ]);
    }

    /**
     * Send 6-digit password reset OTP.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email'           => 'required|email',
            'turnstile_token' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($failed = $this->verifyTurnstile($request)) {
            return $failed;
        }

        $email = strtolower(trim($request->email));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user) {
            $this->otpService->send($email, OtpService::PURPOSE_PASSWORD_RESET);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'If an account exists with that email, a password reset code has been sent.',
        ]);
    }

    /**
     * Verify password reset OTP before showing password reset form (optional UI step).
     */
    public function verifyResetOtp(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|digits:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim($request->email));
        $this->otpService->verify($email, OtpService::PURPOSE_PASSWORD_RESET, $request->code, consume: false);

        return response()->json([
            'status' => 'success',
            'message' => 'Reset code verified. You may now set a new password.',
        ]);
    }

    /**
     * Reset password using email + 6-digit OTP + new password.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'code' => 'required|digits:6',
            'password' => ['required', 'string', Password::min(8), 'confirmed'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim($request->email));
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'No account found for this email.',
            ], 404);
        }

        $this->otpService->verify($email, OtpService::PURPOSE_PASSWORD_RESET, $request->code, consume: true);

        $user->forceFill([
            'password' => $request->password, // cast as hashed on User
        ])->save();

        // Revoke active tokens so old sessions cannot continue
        $user->tokens()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Password reset successfully. You can now log in with your new password.',
        ]);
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