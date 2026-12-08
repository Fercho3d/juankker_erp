<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class PreciosPublicosTest extends TestCase
{
    // Transacciones, no RefreshDatabase: las pruebas corren sobre la base de desarrollo.
    use DatabaseTransactions;

    public function test_la_facturacion_es_un_adicional_de_cada_plan_y_no_un_plan(): void
    {
        $this->get(route('pricing'))->assertOk()
            ->assertSee('Adicional: facturación electrónica, 3,001 timbres por $5,899 al año, IVA incluido')
            ->assertDontSee('3,001 facturas electrónicas al año');

        // En la portada va debajo de cada plan; sin bloque aparte y sin mencionar al PAC.
        $portada = $this->get('/')->assertOk()->assertDontSee('Contratar timbres')->assertSee('Integración de IA')
            ->assertDontSee('PAC')->assertDontSee('MCP');
        $dePago = \App\Models\Plan::where('activo', true)->where('visible', true)->where('solo_anual', false)->get()->reject->isFree()->count();
        $this->assertSame($dePago, substr_count($portada->getContent(), 'class="lp-plan-adicional"'));
    }

    public function test_la_portada_y_la_barra_de_visitante_enlazan_los_planes(): void
    {
        $this->get('/')->assertOk()->assertSee(route('pricing'));
        $this->get(route('login'))->assertOk()->assertSee(route('pricing'));
    }
}
