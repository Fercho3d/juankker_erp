<?php

namespace Tests\Feature;

use App\Mail\ResumenDespachoMail;
use App\Models\Contribuyente;
use App\Models\DeclaracionDespacho;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\Pendientes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tablero de pendientes del despacho: declaraciones presentadas, alertas por cliente y resumen por correo. */
class DespachoPendientesTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private User $user;

    private Contribuyente $pf;

    private Contribuyente $pm;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00', 'America/Mexico_City'));
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($this->user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Papelería']);
        $this->post('/despacho', ['rfc' => 'EMP010101AB1', 'razon_social' => 'Empresa SA']);
        $this->pf = Contribuyente::where('organization_id', $org->id)->where('rfc', self::RFC)->firstOrFail();
        $this->pm = Contribuyente::where('organization_id', $org->id)->where('rfc', 'EMP010101AB1')->firstOrFail();
        $this->post("/despacho/{$this->pf->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '612'])->assertSessionHasNoErrors();
        $this->post("/despacho/{$this->pm->id}/impuestos", ['ejercicio' => 2026, 'regimen_fiscal' => '601'])->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function subir(Contribuyente $c, array $xmls): void
    {
        $this->post("/despacho/{$c->id}/importar", ['archivos' => array_map(fn ($x, $i) => UploadedFile::fake()->createWithContent("f$i.xml", $x), $xmls, array_keys($xmls))])
            ->assertSessionHasNoErrors();
    }

    public function test_vence_el_17_o_el_lunes_siguiente(): void
    {
        $this->assertSame([2026, 11], Pendientes::mesPorDeclarar());
        $this->assertSame('2026-12-17', DeclaracionDespacho::vence(2026, 11)->toDateString());
        $this->assertSame('2027-04-19', DeclaracionDespacho::vence(2027, 3)->toDateString());   // el 17 es sábado
    }

    public function test_tablero_con_alertas_y_declaracion_presentada(): void
    {
        $this->subir($this->pf, [
            DespachoContableTest::cfdi(['subtotal' => 30000, 'iva' => 4800, 'uso' => 'I04', 'fecha' => '2026-11-20T10:00:00']),   // inversión sin activo
            DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'CCC010101CCC', 'nombreReceptor' => 'ESCUELA', 'iva' => 0]),   // queda por revisar
        ]);
        // La PM sólo tiene CFDI de octubre y no tiene coeficiente
        $this->subir($this->pm, [DespachoContableTest::cfdi(['emisor' => 'EMP010101AB1', 'receptor' => 'BBB010101BBB', 'fecha' => '2026-10-10T10:00:00'])]);

        $r = $this->get('/despacho')->assertOk()
            ->assertSee(__('Por presentar'))->assertSee('17/12')
            ->assertSee(trans_choice('{1} 1 CFDI por revisar|[2,*] :n CFDI por revisar', 1, ['n' => 1]))
            ->assertSee(trans_choice('{1} 1 factura de inversión sin alta de activo fijo|[2,*] :n facturas de inversión sin alta de activo fijo', 1, ['n' => 1]))
            ->assertSee(__('Falta el coeficiente de utilidad de :a', ['a' => 2026]))
            ->assertSee(__('No hay CFDI de :mes: ¿falta descargarlos del SAT?', ['mes' => Carbon::create(2026, 11, 1)->translatedFormat('F Y')]));
        $this->assertSame(['clientes' => 2, 'presentadas' => 0], array_intersect_key($r->viewData('resumen'), ['clientes' => 1, 'presentadas' => 1]));
        $this->assertSame(Pendientes::ALTA, $r->viewData('estado')[$this->pm->id]['alertas'][0]['nivel'], 'lo que afecta los impuestos va primero');

        // Marcar la de noviembre como presentada guarda lo que daba el papel de trabajo
        $this->post("/despacho/{$this->pf->id}/declaracion", ['mes' => '2026-11', 'presentada_el' => '2026-12-20'])->assertSessionHasErrors('presentada_el');
        $this->post("/despacho/{$this->pf->id}/declaracion", ['mes' => '2026-11', 'presentada_el' => '2026-12-05', 'operacion' => '123456'])->assertSessionHasNoErrors();
        $d = DeclaracionDespacho::where('contribuyente_id', $this->pf->id)->firstOrFail();
        $this->assertSame([2026, 11, '2026-12-05', '123456', $this->user->id], [$d->ejercicio, $d->periodo, $d->presentada_el->toDateString(), $d->operacion, $d->user_id]);
        $this->assertNotNull($d->iva);
        $this->assertSame('despacho.declaracion.store', \App\Models\BitacoraContable::where('contribuyente_id', $this->pf->id)->latest('id')->value('accion'));

        $r = $this->get('/despacho')->assertOk()->assertSee(__('Presentada').' 05/12');
        $this->assertSame(1, $r->viewData('resumen')['presentadas']);
        $this->get("/despacho/{$this->pf->id}?ver=impuestos&mes=2026-11")->assertOk()->assertSee(__('Declaración presentada el :f', ['f' => '05/12/2026']))->assertSee('123456');

        // Otra empresa no la toca
        $otra = Organization::create(['name' => 'Otro '.uniqid(), 'plan' => $this->user->organization->plan, 'subscription_status' => 'active']);
        $intruso = User::create(['name' => 'Otro', 'email' => uniqid().'@otro.test', 'password' => bcrypt('x'), 'organization_id' => $otra->id, 'activo' => true]);
        $this->actingAs($intruso)->delete("/despacho/{$this->pf->id}/declaracion", ['mes' => '2026-11'])->assertNotFound();

        $this->actingAs($this->user)->delete("/despacho/{$this->pf->id}/declaracion", ['mes' => '2026-11'])->assertSessionHasNoErrors();
        $this->assertSame(0, DeclaracionDespacho::where('contribuyente_id', $this->pf->id)->count());
    }

    public function test_resumen_por_correo_solo_a_quien_lo_pide(): void
    {
        Mail::fake();
        $this->subir($this->pf, [DespachoContableTest::cfdi(['fecha' => '2026-11-12T10:00:00'])]);
        $this->artisan('despacho:resumen-pendientes')->assertSuccessful();
        Mail::assertNothingSent();

        $this->post('/despacho/resumen-correo', ['activo' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($this->user->fresh()->resumen_despacho);
        $this->artisan('despacho:resumen-pendientes --simular')->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('despacho:resumen-pendientes')->assertSuccessful();
        Mail::assertSent(ResumenDespachoMail::class, function (ResumenDespachoMail $m) {
            $html = $m->render();

            return $m->hasTo($this->user->email) && str_contains($m->build()->subject, 'Faltan 2 declaraciones') && str_contains($html, 'Empresa SA')
                && str_contains($html, '17/12/2026');
        });

        $this->post('/despacho/resumen-correo', ['activo' => 0]);
        $this->assertFalse($this->user->fresh()->resumen_despacho);
    }
}
