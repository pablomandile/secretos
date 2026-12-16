<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Las tareas programadas corren en el mismo proceso (`Schedule::call`): en el
 * hosting compartido, lanzar otro PHP con `Schedule::command` falla cada tanto por
 * el límite de procesos, y la tarea no llega a arrancar.
 */
class ProgramadorTest extends TestCase
{
    public function test_el_reset_de_la_demo_corre_en_el_mismo_proceso_y_solo_en_la_demo(): void
    {
        $tareas = app(Schedule::class)->events();

        $this->assertCount(1, $tareas);
        $this->assertInstanceOf(CallbackEvent::class, $tareas[0]);
        $this->assertSame('demo:reset', $tareas[0]->description);
        $this->assertSame('0 4 * * *', $tareas[0]->expression);

        config(['demo.enabled' => false]);
        $this->assertFalse($tareas[0]->filtersPass(app()));

        config(['demo.enabled' => true]);
        $this->assertTrue($tareas[0]->filtersPass(app()));
    }

    public function test_marca_la_tarea_como_fallida_si_el_comando_falla(): void
    {
        Artisan::shouldReceive('call')->once()->with('demo:reset')->andReturn(1);

        $tarea = app(Schedule::class)->events()[0];
        $tarea->run(app());

        $this->assertSame(1, $tarea->exitCode);
    }
}
