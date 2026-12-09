<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // API autenticada: holgado (la importación de KeePass hace un POST por
        // entrada; el cliente reintenta solo ante un 429), pero con techo.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(600)
            ->by('api:'.($request->user()?->id ?: $request->ip())));

        // Intentos de verifier (login, cambio de clave): por IP y además por
        // cuenta, para que repartir el ataque entre muchas IPs no alcance. El
        // tope por cuenta es generoso porque desbloquear es local y no pasa por acá.
        RateLimiter::for('credenciales', function (Request $request) {
            $email = Str::lower((string) ($request->input('email') ?? $request->user()?->email ?? ''));

            return [
                Limit::perMinute(10)->by('cred-ip:'.$request->ip()),
                Limit::perHour(50)->by('cred-cuenta:'.sha1($email)),
            ];
        });
    }
}
