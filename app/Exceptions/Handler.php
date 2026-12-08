<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
        'key_password',
        'csd_password',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // El MCP le dice al cliente dónde está el OAuth (RFC 9728), para que
        // Claude pida permiso en vez de quedarse en un 401.
        $this->renderable(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->is('api/mcp') || $request->is('api/despacho/mcp')) {
                $metadatos = $request->is('api/despacho/mcp') ? '/.well-known/oauth-protected-resource/api/despacho/mcp' : '/.well-known/oauth-protected-resource';

                return response()->json(['message' => 'Unauthenticated.'], 401, [
                    'WWW-Authenticate' => 'Bearer resource_metadata="'.url($metadatos).'"',
                ]);
            }
        });
    }
}
