<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una sesión abierta con Google todavía no probó conocer la contraseña maestra.
 * Hasta que presente el verifier (POST /api/auth/verify) no puede leer la bóveda
 * cifrada ni modificarla: si no, controlar la cuenta de Google alcanzaría para
 * bajarse el ciphertext y atacarlo offline, o para borrar la bóveda.
 */
class EnsureSessionVerified
{
    public const SESSION_KEY = 'requiere_verifier';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->session()->get(self::SESSION_KEY)) {
            return response()->json([
                'message' => 'Ingresá tu contraseña maestra para continuar.',
                'verificacion_requerida' => true,
            ], 403);
        }

        return $next($request);
    }
}
