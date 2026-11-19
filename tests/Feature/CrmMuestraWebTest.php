<?php

namespace Tests\Feature;

use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CrmMuestraWebTest extends TestCase
{
    use DatabaseTransactions;

    public function test_arma_la_muestra_con_los_datos_del_prospecto(): void
    {
        $org = User::find(1)->organization_id;
        config(['services.crm_envio.organizacion' => $org]);
        $lead = Lead::create([
            'organization_id' => $org, 'stage_id' => CrmStage::paraOrganizacion($org)->first()->id,
            'nombre' => 'TALLER MECANICO LOPEZ', 'empresa' => 'TALLER MECANICO LOPEZ', 'email' => 'tallerlopez@gmail.com',
            'telefono' => '449 123 4567', 'sector' => 'Talleres y reparación', 'origen' => 'prospeccion',
            'giro' => 'Reparación y mantenimiento de automóviles y camiones',
            'notas' => "Giro: x\nDirección: AV CONVENCION 100 CENTRO 20000, Aguascalientes\nFuente: DENUE",
        ]);

        $this->artisan('crm:muestra-web', ['lead' => $lead->id])->assertSuccessful();

        $archivo = public_path("muestras/taller-mecanico-lopez-{$lead->id}.html");
        $html = File::get($archivo);
        File::delete($archivo);
        $this->assertStringContainsString('Lo dejamos funcionando como nuevo', $html);
        $this->assertStringContainsString('Automóviles y camiones', $html);
        $this->assertStringContainsString('https://wa.me/524491234567', $html);
        $this->assertStringContainsString('contacto@tallermecanico.com', $html);
        $this->assertStringContainsString('Av Convencion 100 Centro 20000, Aguascalientes', $html);
        $this->assertStringContainsString('noindex', $html);
    }

    public function test_no_arma_muestras_de_prospectos_de_otra_empresa(): void
    {
        config(['services.crm_envio.organizacion' => 999999]);

        $this->artisan('crm:muestra-web', ['lead' => Lead::value('id') ?? 1])->assertFailed();
    }
}
