<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_up_responde_200_con_la_base_arriba(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_up_responde_500_si_la_base_falla(): void
    {
        config(['app.debug' => false]);

        DB::shouldReceive('select')->once()->with('select 1')->andThrow(new RuntimeException('Base no disponible'));

        $this->get('/up')->assertStatus(500);
    }
}
