<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Log;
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
    }

    /**
     * Convert an authentication exception into a JSON response.
     */
    protected function unauthenticated($request, AuthenticationException $exception)
    {
        return response()->json(['message' => 'Unauthenticated.'], 401);
    }
}