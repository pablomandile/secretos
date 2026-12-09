<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionVerified;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\AbstractUser;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Login con Google (Socialite). Google solo AUTENTICA la identidad; el desbloqueo
 * de la bóveda sigue requiriendo la clave maestra (zero-knowledge intacto). Por eso
 * el callback abre sesión y el cliente decide: setup de clave (cuenta nueva) o
 * pantalla de desbloqueo (cuenta ya configurada).
 */
class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect('/login?error=google');
        }

        // Solo emails que Google verificó: se usan para vincular cuentas por email.
        $raw = $googleUser instanceof AbstractUser ? $googleUser->getRaw() : [];
        if (! filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN) || ! $googleUser->getEmail()) {
            return redirect('/login?error=google-email');
        }

        // Vincula por google_id; si no, por email (cuenta creada con clave maestra).
        // Vincular por email es seguro porque la sesión que abre Google no toca la
        // bóveda hasta presentar el verifier de la clave maestra (ver más abajo).
        $user = User::where('google_id', $googleUser->getId())->first()
            ?? User::where('email', $googleUser->getEmail())->first();

        // La cuenta demo entra solo con su clave maestra: nadie la vincula a su Google.
        if ($user?->isDemo()) {
            return redirect('/login?error=google');
        }

        // Con el registro cerrado, Google solo sirve para cuentas que ya existen.
        if (! $user && ! config('secretos.registro_abierto')) {
            return redirect('/login?error=registro-cerrado');
        }

        if (! $user) {
            $user = User::create([
                'email' => $googleUser->getEmail(),
                'name' => $googleUser->getName(),
                'google_id' => $googleUser->getId(),
            ]);
        } elseif (! $user->google_id) {
            $user->update(['google_id' => $googleUser->getId()]);
        }

        Auth::login($user);
        request()->session()->regenerate();

        // Google prueba la identidad, no la clave maestra. Si la cuenta ya tiene
        // bóveda, la sesión queda sin acceso a ella hasta POST /api/auth/verify.
        // (Sin bóveda todavía no hay nada que proteger: el cliente va a /setup.)
        if ($user->protected_key) {
            request()->session()->put(EnsureSessionVerified::SESSION_KEY, true);
        }

        // El cliente (router) enruta a /setup o /unlock según tenga protected_key.
        return redirect('/app');
    }
}
