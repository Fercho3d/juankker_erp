<?php

namespace Tests\Feature;

use App\Models\Plan;
use Tests\TestCase;

/** Un plan más caro nunca trae menos usuarios, sucursales, productos, espacio o RFC que uno más barato del mismo público. */
class PlanesCrecientesTest extends TestCase
{
    public function test_los_limites_crecen_con_el_precio(): void
    {
        $planes = Plan::where('activo', true)->where('visible', true)->orderBy('price')->get();
        $this->assertNotEmpty($planes);

        foreach ($planes->groupBy(fn ($p) => str_starts_with($p->key, 'despacho') ? 'despacho' : 'negocio') as $lista) {
            foreach (['max_users', 'max_branches', 'max_products', 'max_storage_gb', 'max_rfc'] as $campo) {
                // null = sin tope; sin el módulo de contabilidad no hay RFC que contar
                $valor = fn ($p) => $campo === 'max_rfc' && ! in_array('despacho', $p->modules ?? [], true) ? 0 : ($p->{$campo} ?? INF);
                foreach ($lista->values()->sliding(2) as $par) {
                    [$barato, $caro] = $par->values()->all();
                    $this->assertGreaterThanOrEqual($valor($barato), $valor($caro),
                        "{$caro->key} trae menos {$campo} que {$barato->key}");
                }
            }
        }
    }

    public function test_el_anual_es_once_mensualidades(): void
    {
        foreach (Plan::where('activo', true)->where('solo_anual', false)->where('price', '>', 0)->get() as $p) {
            $this->assertEquals(round($p->price * Plan::MESES_ANUAL), (float) $p->precio_anual, "{$p->key}: anual de lanzamiento");
            if ($p->precio_regular) {
                $this->assertEquals(round($p->precio_regular * Plan::MESES_ANUAL), (float) $p->precio_anual_regular, "{$p->key}: anual regular");
            }
        }
    }
}
