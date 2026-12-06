<?php

namespace Tests\Feature;

use App\Models\BitacoraContable;
use App\Models\Contribuyente;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Respaldo del ejercicio de un contribuyente en ZIP. */
class DespachoRespaldoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_zip_con_xml_polizas_y_catalogo_que_queda_en_la_bitacora(): void
    {
        Storage::fake('local');
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($user)->post('/despacho', ['rfc' => 'CACX7605101P8', 'razon_social' => 'Patrón']);
        $c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
        $xml = DespachoNominaTest::recibo(['001' => [4000, 0]], ['002' => 200]);
        $this->post("/despacho/{$c->id}/importar", ['archivos' => [UploadedFile::fake()->createWithContent('n.xml', $xml)]]);
        $uuid = $c->cfdis()->value('uuid');

        $this->get("/despacho/{$c->id}?ver=apertura&mes=2026-11")->assertSee(__('Descargar respaldo'));
        $r = $this->get("/despacho/{$c->id}/respaldo?ejercicio=2026")->assertOk();
        $this->assertStringContainsString('Respaldo_CACX7605101P8_2026.zip', $r->headers->get('Content-Disposition'));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($r->baseResponse->getFile()->getPathname()));
        $this->assertSame($xml, $zip->getFromName("xml/2026-11/emitidos/$uuid.xml"));
        $this->assertStringContainsString('E,1,2026-11-15', $zip->getFromName('polizas.csv'));
        $this->assertStringContainsString('216.01', $zip->getFromName('catalogo.csv'));
        $this->assertStringContainsString($uuid, $zip->getFromName('cfdi.csv'));
        foreach (['LEEME.txt', 'bancos.csv', 'cuotas_patronales.csv', 'bitacora.csv'] as $f) {
            $this->assertNotFalse($zip->getFromName($f), $f);
        }
        $zip->close();
        $this->assertSame('despacho.respaldo', BitacoraContable::where('contribuyente_id', $c->id)->latest('id')->value('accion'));

        // Otro despacho no lo descarga
        $otro = User::create(['name' => 'Otra', 'email' => uniqid().'@otro.test', 'password' => bcrypt('x'),
            'organization_id' => Organization::create(['name' => 'Otro '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active'])->id, 'activo' => true]);
        $this->actingAs($otro)->get("/despacho/{$c->id}/respaldo?ejercicio=2026")->assertNotFound();
    }
}
