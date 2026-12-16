<?php

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Resiembra SOLO la cuenta demo: la instancia pública tiene además cuentas reales,
// así que nada de migrate:fresh. Se niega si la instancia no es la demo.
Artisan::command('demo:reset', function () {
    if (! config('demo.enabled')) {
        $this->error('Esta instancia no es la demo (APP_DEMO no está activo). No se tocó nada.');

        return 1;
    }

    $demo = User::where('email', config('demo.email'))->first();
    if ($demo) {
        DB::table('sessions')->where('user_id', $demo->id)->delete();
        $demo->tokens()->delete();
        $demo->delete(); // carpetas, entradas, etiquetas, campos y versiones caen en cascada
    }

    $this->callSilently('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
    $this->info('Cuenta demo resembrada.');
})->purpose('Vuelve la cuenta demo a su bóveda de ejemplo');

/*
 * Las tareas corren con `Schedule::call()` y no con `Schedule::command()`:
 * `command()` lanza otro PHP con proc_open, y en el hosting compartido el límite
 * de procesos lo rechaza cada tanto (`posix_spawn() failed: Operation not
 * permitted`): el log dice que la tarea falló, pero nunca arrancó. `call()` corre
 * en el mismo proceso. El `name()` es obligatorio para `withoutOverlapping()` y
 * es lo que muestra `schedule:list`.
 */
$tarea = fn (string $comando): Closure => fn (): bool => Artisan::call($comando) === Command::SUCCESS;

Schedule::call($tarea('demo:reset'))->name('demo:reset')->dailyAt('04:00')->when(fn () => config('demo.enabled'));
