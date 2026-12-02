<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PreciosPublicosTest extends TestCase
{
    // Transacciones, no RefreshDatabase: las pruebas corren sobre la base de desarrollo.
    use DatabaseTransactions;

    public function test_un_visitante_ve_los_planes_con_el_de_facturacion(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('Facturación')
            ->assertSee('3,001 facturas electrónicas al año')
            ->assertSee(route('register'));

        // En la portada, los timbres van en su propio bloque y no se menciona al PAC.
        $this->get('/')->assertOk()->assertSee('Contratar timbres')->assertSee('Integración de IA')
            ->assertDontSee('PAC')->assertDontSee('MCP');
    }

    public function test_la_portada_y_la_barra_de_visitante_enlazan_los_planes(): void
    {
        $this->get('/')->assertOk()->assertSee(route('pricing'));
        $this->get(route('login'))->assertOk()->assertSee(route('pricing'));
    }
}
