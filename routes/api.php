<?php

use App\Http\Controllers\Api\V1\AdminController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookingController;
use App\Http\Controllers\Api\V1\ConsultationController;
use App\Http\Controllers\Api\V1\DispatchController;
use App\Http\Controllers\Api\V1\LocationController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\ProfessionalController;
use App\Http\Controllers\Api\V1\ProfessionalKycController;
use App\Http\Controllers\Api\V1\ProfessionalProfileController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\SocialAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {

    // ---------------------------------------------------------------
    // Public: Services & Professionals Directory
    // ---------------------------------------------------------------
    Route::middleware('throttle:public-read')->group(function () {
        Route::get('/services', [ServiceController::class, 'index']);
        Route::get('/services/{id}', [ServiceController::class, 'show'])->whereNumber('id');

        Route::get('/professionals', [ProfessionalController::class, 'index']);
        Route::get('/professionals/{id}', [ProfessionalController::class, 'show'])->whereNumber('id');
    });

    // Scraping / GPS-enumeration-prone public reads
    Route::middleware('throttle:geo-lookup')->group(function () {
        Route::get('/professionals/nearby', [LocationController::class, 'nearbyProfessionals']);
        Route::get('/location/route', [LocationController::class, 'route']);
    });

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

        // Social OAuth
        Route::get('/{provider}/redirect', [SocialAuthController::class, 'redirect'])
            ->whereIn('provider', ['google', 'apple'])
            ->middleware('throttle:oauth');
        Route::match(['get', 'post'], '/{provider}/callback', [SocialAuthController::class, 'callback'])
            ->whereIn('provider', ['google', 'apple'])
            ->middleware('throttle:oauth');
    });

    // ---------------------------------------------------------------
    // Public: Booking / 24-7 Dispatch request & Paystack Webhook
    // ---------------------------------------------------------------
    Route::post('/dispatch', [DispatchController::class, 'store'])
        ->middleware('throttle:dispatch-create');
    Route::post('/payment/webhook', [PaymentController::class, 'webhook'])
        ->middleware('throttle:webhook');

    // ---------------------------------------------------------------
    // Authenticated Endpoints
    // ---------------------------------------------------------------
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

        // Auth
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/auth/set-password', [AuthController::class, 'setPassword'])
            ->middleware('throttle:password-update');
        Route::post('/auth/change-password', [AuthController::class, 'changePassword'])
            ->middleware('throttle:password-update');

        // Payments / Paystack Escrow
        Route::post('/payment/initialize', [PaymentController::class, 'initializeEscrow'])
    ->middleware('throttle:payment-init');
Route::post('/payments/paystack/verify', [PaymentController::class, 'verify'])
    ->middleware('throttle:payment-init');
Route::get('/payments/{reference}/status', [PaymentController::class, 'status']);
        // Bookings (shared – role logic inside controller)
        Route::post('/bookings', [BookingController::class, 'store'])
            ->middleware('throttle:booking-create');
        Route::get('/bookings', [BookingController::class, 'index']);
        Route::get('/bookings/{id}', [BookingController::class, 'show'])->whereNumber('id');
        Route::patch('/bookings/{id}/status', [BookingController::class, 'updateStatus'])->whereNumber('id');

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead'])->whereNumber('id');
        Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead']);

        // Consultation Records
        Route::get('/consultations', [ConsultationController::class, 'index']);
        Route::post('/consultations', [ConsultationController::class, 'store']);
        Route::get('/consultations/{id}', [ConsultationController::class, 'show'])->whereNumber('id');
        Route::patch('/consultations/{id}', [ConsultationController::class, 'update'])->whereNumber('id');

        // ---------------------------------------------------------------
        // Patient Routes
        // ---------------------------------------------------------------
        Route::prefix('patient')->group(function () {
            Route::get('/dashboard', [PatientController::class, 'dashboard']);
            Route::patch('/profile', [PatientController::class, 'updateProfile']);
            Route::post('/avatar', [PatientController::class, 'uploadAvatar'])
                ->middleware('throttle:uploads');
            Route::patch('/bookings/{id}/cancel', [PatientController::class, 'cancelBooking'])->whereNumber('id');
        });

        // ---------------------------------------------------------------
        // Professional Routes
        // ---------------------------------------------------------------
        Route::prefix('professional')->group(function () {
            Route::get('/profile', [ProfessionalProfileController::class, 'show']);
            Route::put('/profile', [ProfessionalProfileController::class, 'update']);
            Route::post('/avatar', [ProfessionalProfileController::class, 'uploadAvatar'])
                ->middleware('throttle:uploads');

            // KYC & Accreditation
            Route::get('/kyc', [ProfessionalKycController::class, 'show']);
            Route::post('/kyc/submit', [ProfessionalKycController::class, 'submit'])
                ->middleware('throttle:uploads');

            Route::get('/bookings', [ProfessionalProfileController::class, 'bookings']);
            Route::patch('/bookings/{id}/status', [ProfessionalProfileController::class, 'updateBookingStatus'])->whereNumber('id');
            Route::post('/bookings/{id}/arrive', [ProfessionalProfileController::class, 'confirmArrival'])->whereNumber('id');
            Route::post('/location', [LocationController::class, 'updateLocation'])
                ->middleware('throttle:location-ping');
            Route::post('/offline', [LocationController::class, 'setOffline']);
        });

        // Private KYC Document View (owner or admin checked inside controller)
        Route::get('/professionals/{profileId}/kyc/{docType}', [ProfessionalKycController::class, 'viewDocument'])
            ->whereNumber('profileId')
            ->whereIn('docType', ['license', 'id', 'selfie']);

        // ---------------------------------------------------------------
        // Admin Routes (admin role enforced inside AdminController)
        // ---------------------------------------------------------------
        Route::prefix('admin')->group(function () {
            Route::get('/stats', [AdminController::class, 'stats']);

            // Professional verification & KYC review
            Route::get('/professionals', [AdminController::class, 'professionals']);
            Route::get('/professionals/pending', [AdminController::class, 'pendingProfessionals']);
            Route::get('/professionals/{id}', [AdminController::class, 'showProfessional'])->whereNumber('id');
            Route::post('/professionals/{id}/approve', [AdminController::class, 'approveProfessional'])->whereNumber('id');
            Route::post('/professionals/{id}/reject', [AdminController::class, 'rejectProfessional'])->whereNumber('id');
            Route::post('/professionals/{id}/kyc/approve', [ProfessionalKycController::class, 'approve'])->whereNumber('id');
            Route::post('/professionals/{id}/kyc/reject', [ProfessionalKycController::class, 'reject'])->whereNumber('id');
            Route::post('/professionals/{id}/suspend', [AdminController::class, 'suspendProfessional'])->whereNumber('id');
            Route::post('/professionals/{id}/reactivate', [AdminController::class, 'reactivateProfessional'])->whereNumber('id');

            Route::get('/kyc/queue', [ProfessionalKycController::class, 'queue']);

            // Patient management
            Route::get('/patients', [AdminController::class, 'patients']);
            Route::get('/patients/{id}', [AdminController::class, 'showPatient'])->whereNumber('id');

            // Booking & Dispatch management
            Route::get('/bookings', [AdminController::class, 'bookings']);
            Route::get('/dispatches', [DispatchController::class, 'index']);

            // Service management
            Route::get('/services', [AdminController::class, 'services']);
            Route::post('/services', [AdminController::class, 'storeService']);
            Route::patch('/services/{id}', [AdminController::class, 'updateService'])->whereNumber('id');
            Route::put('/services/{id}', [ServiceController::class, 'update'])->whereNumber('id');

            // Service areas
            Route::get('/service-areas', [AdminController::class, 'serviceAreas']);
            Route::post('/service-areas', [AdminController::class, 'storeServiceArea']);
            Route::patch('/service-areas/{id}', [AdminController::class, 'updateServiceArea'])->whereNumber('id');
            Route::delete('/service-areas/{id}', [AdminController::class, 'destroyServiceArea'])->whereNumber('id');
        });

        Route::get('/bookings/{bookingId}/messages', [MessageController::class, 'index'])->whereNumber('bookingId');
        Route::post('/bookings/{bookingId}/messages', [MessageController::class, 'store'])
            ->middleware('throttle:messages-send');
    });
});