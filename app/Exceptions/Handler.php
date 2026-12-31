<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            if ($e instanceof AuthenticationException) {
                $request = request();
                Log::channel('security')->warning('http.401.unauthenticated', [
                    'ip' => $request?->ip(),
                    'method' => $request?->method(),
                    'path' => $request?->path(),
                    'user_agent' => $request?->userAgent(),
                ]);
            }

            if ($e instanceof ThrottleRequestsException) {
                $request = request();
                Log::channel('security')->notice('http.429.rate_limited', [
                    'ip' => $request?->ip(),
                    'method' => $request?->method(),
                    'path' => $request?->path(),
                    'retry_after' => $e->getHeaders()['Retry-After'] ?? null,
                    'user_agent' => $request?->userAgent(),
                ]);
            }
        });

        // Global JSON error masking for API routes
        $this->renderable(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            // Keep normal 422 validation errors intact for forms
            if ($e instanceof ValidationException) {
                return null;
            }

            // Let unauthenticated() handle 401
            if ($e instanceof AuthenticationException) {
                return null;
            }

            // Clean 429 rate-limit message
            if ($e instanceof ThrottleRequestsException) {
                return response()->json([
                    'message' => 'Too many requests. Please try again later.',
                ], 429, $e->getHeaders());
            }

            // Clean 404 for missing routes or models
            if ($e instanceof NotFoundHttpException) {
                return response()->json([
                    'message' => 'The requested resource was not found.',
                ], 404);
            }

            // Mask raw SQL / database errors
            if ($e instanceof QueryException) {
                return response()->json([
                    'message' => 'A server error occurred while processing your request.',
                ], 500);
            }

            // Other HTTP exceptions (403, 405, etc.)
            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = $status >= 500
                    ? 'Something went wrong on our end. Please try again shortly.'
                    : ($e->getMessage() ?: 'Request could not be completed.');

                return response()->json(['message' => $message], $status, $e->getHeaders());
            }

            // Catch-all for any unexpected server/runtime error
            return response()->json([
                'message' => 'Something went wrong on our end. Please try again shortly.',
            ], 500);
        });
    }

    /**
     * Convert an authentication exception into a JSON response.
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        return response()->json(['message' => 'Unauthenticated.'], 401);
    }
}