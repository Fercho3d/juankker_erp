<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Catalogo;
use App\Support\Contable\CodigoAgrupador;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Plantillas de catálogo por giro: al dar de alta y sobre un catálogo que ya existe. */
class DespachoGirosTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($this->user);
    }

    private function alta(string $rfc, ?string $giro): Contribuyente
    {
        $this->post('/despacho', ['rfc' => $rfc, 'razon_social' => 'Cliente '.$giro, 'giro' => $giro])->assertSessionHasNoErrors();

        return Contribuyente::where('organization_id', $this->user->organization_id)->where('rfc', $rfc)->firstOrFail();
    }

    public function test_cada_giro_usa_codigos_agrupadores_oficiales_y_cada_subcuenta_tiene_su_mayor(): void
    {
        foreach (array_keys(Catalogo::GIROS) as $giro) {
            $codigos = array_column(Catalogo::plantillaDe($giro), 0);
            $this->assertSame(count($codigos), count(array_unique($codigos)), $giro);
            foreach (Catalogo::plantillaDe($giro) as [$codigo, , $agrupador, $rol]) {
                $this->assertTrue(CodigoAgrupador::existe($agrupador), "$giro: $agrupador");
                if (str_contains($codigo, '-')) {
                    $this->assertContains(explode('-', $codigo)[0], $codigos, "$giro: $codigo sin mayor");
                }
            }
            $roles = array_filter(array_column(Catalogo::plantillaDe($giro), 3));
            $this->assertSame(count($roles), count(array_unique($roles)), "$giro: un rol en dos cuentas");
        }
    }

    public function test_un_profesionista_registra_sus_ingresos_en_servicios_profesionales(): void
    {
        $c = $this->alta(DespachoContableTest::RFC, 'servicios');
        $this->assertSame('servicios', $c->giro);
        $this->assertSame('401-19', (new Catalogo($c))->rol('ingresos')->codigo);
        $this->assertTrue($c->cuentas()->where('codigo', '601-60')->exists());

        $this->post("/despacho/{$c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('a.xml',
            DespachoContableTest::cfdi(['emisor' => DespachoContableTest::RFC, 'receptor' => 'BBB010101BBB']))]])->assertSessionHasNoErrors();
        $this->assertEquals(1000, (float) $c->cuentas()->where('codigo', '401-19')->first()->movimientos()->sum('abono'));
    }

    public function test_agregar_un_giro_a_un_catalogo_existente_no_toca_lo_que_hay(): void
    {
        $c = $this->alta('EMP010101AB1', null);
        $antes = $c->cuentas()->count();
        $this->assertSame('401-01', (new Catalogo($c))->rol('ingresos')->codigo);

        $this->post("/despacho/{$c->id}/catalogo/giro", ['giro' => 'arrendamiento'])->assertSessionHasNoErrors();
        $agregadas = count(Catalogo::GIROS['arrendamiento'][2]);
        $this->assertSame($antes + $agregadas, $c->cuentas()->count());
        $this->assertSame('401-22', (new Catalogo($c->fresh()))->rol('ingresos')->codigo);
        $this->assertSame('arrendamiento', $c->fresh()->giro);
        $this->assertSame($c->cuentas()->where('codigo', '152')->value('id'), $c->cuentas()->where('codigo', '152-01')->value('padre_id'));

        // Otra vez: ya están todas
        $this->post("/despacho/{$c->id}/catalogo/giro", ['giro' => 'arrendamiento'])->assertSessionHas('status', fn ($s) => str_contains($s, 'ya tenía'));
        $this->assertSame($antes + $agregadas, $c->cuentas()->count());
        $this->post("/despacho/{$c->id}/catalogo/giro", ['giro' => 'inventado'])->assertSessionHasErrors('giro');
        $this->assertDatabaseHas('bitacora_contable', ['contribuyente_id' => $c->id, 'accion' => 'despacho.catalogo.giro']);
    }
}
