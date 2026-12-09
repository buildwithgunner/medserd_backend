<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\ConsultationController;
use App\Http\Controllers\Api\V1\DispatchController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProfessionalController;
use App\Http\Controllers\Api\V1\ProfessionalProfileController;
use App\Http\Controllers\Api\V1\ServiceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ---------------------------------------------------------------
    // Public: Services & Professionals Directory
    // ---------------------------------------------------------------
    Route::get('/services', [ServiceController::class, 'index']);
    Route::get('/services/{id}', [ServiceController::class, 'show']);

    Route::get('/professionals', [ProfessionalController::class, 'index']);
    Route::get('/professionals/{id}', [ProfessionalController::class, 'show']);

    // ---------------------------------------------------------------
    // Public: Authentication & OTP Flows
    // ---------------------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])
            ->middleware('throttle:otp-send');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:login');

        // New user email verification OTP
        Route::post('/email/verify-otp', [AuthController::class, 'verifyEmailOtp'])
            ->middleware('throttle:otp-verify');
        Route::post('/email/resend-otp', [AuthController::class, 'resendVerificationOtp'])
            ->middleware('throttle:otp-send');

        // Forgot / Reset password OTP
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
            ->middleware('throttle:otp-send');
        Route::post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp'])
            ->middleware('throttle:otp-verify');
        Route::post('/reset-password', [AuthController::class, 'resetPassword'])
            ->middleware('throttle:otp-verify');
    });

    // ---------------------------------------------------------------
    // Public: Booking / 24-7 Dispatch request (with or without account)
    // ---------------------------------------------------------------
    Route::post('/dispatch', [DispatchController::class, 'store']);

    // ---------------------------------------------------------------
    // Authenticated Endpoints
    // ---------------------------------------------------------------
    Route::middleware('auth:sanctum')->group(function () {

        // Auth
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Bookings (shared – role logic inside controller)
        Route::post('/bookings', [BookingController::class, 'store']);
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::get('/bookings/{id}', [BookingController::class, 'show']);
        Route::patch('/bookings/{id}/status', [BookingController::class, 'updateStatus']);

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead']);

        // Consultation Records
        Route::get('/consultations', [ConsultationController::class, 'index']);
        Route::post('/consultations', [ConsultationController::class, 'store']);
        Route::get('/consultations/{id}', [ConsultationController::class, 'show']);
        Route::patch('/consultations/{id}', [ConsultationController::class, 'update']);

        // ---------------------------------------------------------------
        // Patient Routes
        // ---------------------------------------------------------------
        Route::prefix('patient')->group(function () {
            Route::get('/dashboard', [PatientController::class, 'dashboard']);
            Route::patch('/profile', [PatientController::class, 'updateProfile']);
            Route::patch('/bookings/{id}/cancel', [PatientController::class, 'cancelBooking']);
        });

        // ---------------------------------------------------------------
        // Professional Routes
        // ---------------------------------------------------------------
        Route::prefix('professional')->group(function () {
            Route::get('/profile', [ProfessionalProfileController::class, 'show']);
            Route::put('/profile', [ProfessionalProfileController::class, 'update']);
            Route::get('/bookings', [ProfessionalProfileController::class, 'bookings']);
            Route::patch('/bookings/{id}/status', [ProfessionalProfileController::class, 'updateBookingStatus']);
        });

        // ---------------------------------------------------------------
        // Admin Routes (admin role enforced inside AdminController)
        // ---------------------------------------------------------------
        Route::prefix('admin')->group(function () {
            Route::get('/stats', [AdminController::class, 'stats']);

            // Professional verification
            Route::get('/professionals', [AdminController::class, 'professionals']);
            Route::get('/professionals/pending', [AdminController::class, 'pendingProfessionals']);
            Route::get('/professionals/{id}', [AdminController::class, 'showProfessional']);
            Route::post('/professionals/{id}/approve', [AdminController::class, 'approveProfessional']);
            Route::post('/professionals/{id}/reject', [AdminController::class, 'rejectProfessional']);
            Route::post('/professionals/{id}/suspend', [AdminController::class, 'suspendProfessional']);
            Route::post('/professionals/{id}/reactivate', [AdminController::class, 'reactivateProfessional']);

            // Patient management
            Route::get('/patients', [AdminController::class, 'patients']);
            Route::get('/patients/{id}', [AdminController::class, 'showPatient']);

            // Booking & Dispatch management
            Route::get('/bookings', [AdminController::class, 'bookings']);
            Route::get('/dispatches', [DispatchController::class, 'index']);

            // Service management
            Route::get('/services', [AdminController::class, 'services']);
            Route::post('/services', [AdminController::class, 'storeService']);
            Route::patch('/services/{id}', [AdminController::class, 'updateService']);
            Route::put('/services/{id}', [ServiceController::class, 'update']);

            // Service areas
            Route::get('/service-areas', [AdminController::class, 'serviceAreas']);

            Route::post('/payment/initialize', [PaymentController::class, 'initializeEscrow']);
        });

        Route::get('/bookings/{bookingId}/messages', [MessageController::class, 'index']);
        Route::post('/bookings/{bookingId}/messages', [MessageController::class, 'store']);
    });
});