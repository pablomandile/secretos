<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionVerified;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\PreloginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Support\KdfRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Paso 1 del login: el cliente pide los parámetros KDF + salt para re-derivar
     * la clave. Para emails inexistentes devolvemos valores por defecto y un salt
     * falso determinístico (anti-enumeración: indistinguible de una cuenta real).
     */
    public function prelogin(PreloginRequest $request): JsonResponse
    {
        $email = $request->string('email');
        $user = User::where('email', $email)->first();

        // Una cuenta creada con Google y sin clave maestra todavía no tiene salt:
        // contestar null la distinguiría de un email inexistente.
        if ($user && $user->kdf_salt) {
            return response()->json($user->kdfParams());
        }

        return response()->json([
            'kdf_type' => 1,
            'kdf_memory' => 65536,
            'kdf_iterations' => 3,
            'kdf_parallelism' => 4,
            'kdf_salt' => $this->fakeSalt($email),
        ]);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'email' => $data['email'],
            'name' => $data['name'] ?? null,
            'password' => Hash::make($data['verifier']),
            'kdf_type' => $data['kdf_type'],
            'kdf_memory' => $data['kdf_memory'],
            'kdf_iterations' => $data['kdf_iterations'],
            'kdf_parallelism' => $data['kdf_parallelism'],
            'kdf_salt' => $data['kdf_salt'],
            'protected_key' => $data['protected_key'],
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        // Presentó el verifier: si la sesión venía de Google sin verificar, ya no lo está.
        $request->session()->forget(EnsureSessionVerified::SESSION_KEY);

        return response()->json($this->sessionPayload($user), 201);
    }

    /**
     * Paso 2 del login: el cliente envía el verifier derivado. El servidor lo
     * compara (re-hasheado) y, si coincide, abre sesión y entrega el protected_key.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->string('email'))->first();

        // Sin usuario (o sin clave maestra) igual se paga un Argon2id contra un hash
        // ficticio: si no, la respuesta más rápida delataría qué emails existen.
        $hash = $user?->password ?: $this->dummyHash();
        if (! Hash::check($request->string('verifier'), $hash) || ! $user?->password) {
            throw ValidationException::withMessages([
                'email' => 'Credenciales inválidas.',
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        // Presentó el verifier: si la sesión venía de Google sin verificar, ya no lo está.
        $request->session()->forget(EnsureSessionVerified::SESSION_KEY);

        return response()->json($this->sessionPayload($user));
    }

    /**
     * Datos para la pantalla de desbloqueo tras un refresh (sesión viva, claves
     * perdidas en memoria). El desbloqueo en sí es 100% local.
     */
    public function session(Request $request): JsonResponse
    {
        return response()->json($this->sessionPayload($request->user(), $this->requiresVerifier($request)));
    }

    /**
     * Una sesión abierta con Google presenta el verifier (derivado de la clave
     * maestra en el cliente) para liberar la bóveda. Recién acá se entrega el
     * protected_key; el desbloqueo sigue siendo local.
     */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'verifier' => ['required', 'string', 'size:44', 'regex:/^[A-Za-z0-9+\/]{43}=$/'],
        ]);

        $user = $request->user();
        if (! $user->password || ! Hash::check($data['verifier'], $user->password)) {
            throw ValidationException::withMessages([
                'verifier' => 'Contraseña maestra incorrecta.',
            ]);
        }

        $request->session()->forget(EnsureSessionVerified::SESSION_KEY);
        $request->session()->regenerate();

        return response()->json($this->sessionPayload($user));
    }

    private function requiresVerifier(Request $request): bool
    {
        return (bool) $request->session()->get(EnsureSessionVerified::SESSION_KEY);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(null, 204);
    }

    /**
     * Setup de clave maestra para una cuenta sin bóveda (típicamente creada vía
     * Google). El cliente deriva todo y manda verifier + vaultKey envuelta.
     */
    public function setupKey(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->protected_key) {
            abort(409, 'La bóveda ya está configurada.');
        }

        $data = $request->validate(KdfRules::rules());

        $user->update([
            'password' => Hash::make($data['verifier']),
            'kdf_type' => $data['kdf_type'],
            'kdf_memory' => $data['kdf_memory'],
            'kdf_iterations' => $data['kdf_iterations'],
            'kdf_parallelism' => $data['kdf_parallelism'],
            'kdf_salt' => $data['kdf_salt'],
            'protected_key' => $data['protected_key'],
        ]);

        return response()->json($this->sessionPayload($user));
    }

    /**
     * Con $requiresVerifier (sesión de Google aún sin verifier) no se entrega el
     * protected_key: el cliente pide la clave maestra y llama a /auth/verify.
     */
    private function sessionPayload(User $user, bool $requiresVerifier = false): array
    {
        return [
            'verificacion_requerida' => $requiresVerifier,
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'name' => $user->name,
                'auto_lock_minutes' => $user->auto_lock_minutes,
                'demo' => $user->isDemo(),
            ],
            'kdf' => $user->kdfParams(),
            'protected_key' => $requiresVerifier ? null : $user->protected_key,
            'key_version' => $user->key_version,
        ];
    }

    /** Hash Argon2id de un valor aleatorio, con los mismos parámetros que los reales. */
    private function dummyHash(): string
    {
        return Cache::rememberForever('auth.dummy_hash', fn () => Hash::make(Str::random(64)));
    }

    private function fakeSalt(string $email): string
    {
        $hmac = hash_hmac('sha256', $email, config('app.key'), true);

        return base64_encode(substr($hmac, 0, 16)); // 24 chars, igual que un salt real
    }
}
