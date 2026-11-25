<?php

namespace Tests\Feature;

use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\User;
use App\Support\EnvioDeCorreos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class CrmTarjetaCorreoTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::find(1);
        config([
            'services.crm_envio.organizacion' => $this->user->organization_id,
            'services.crm_envio.remitente' => 'contacto@empresa.test',
            'mail.mailers.prospeccion' => ['transport' => 'array', 'password' => 'secreta'],
            'crm.tarjeta.activa' => false,
        ]);
    }

    private function borrador(array $datos = []): CrmBorrador
    {
        $lead = Lead::create([
            'organization_id' => $this->user->organization_id, 'stage_id' => CrmStage::paraOrganizacion($this->user->organization_id)->first()->id,
            'nombre' => 'Fábrica', 'empresa' => 'Fábrica', 'email' => 'fabrica@prospecto.test', 'origen' => 'prospeccion',
        ]);

        return CrmBorrador::create($datos + [
            'organization_id' => $lead->organization_id, 'lead_id' => $lead->id, 'user_id' => $this->user->id,
            'asunto' => 'Juancker · Desarrollo de software a la medida', 'campana' => 'software', 'toque' => 1,
            'cuerpo' => "Buen día, equipo <Fábrica>:\n\nLes escribo por esto:\n\n- Inventario\n- Facturación\n\nSaludos,\nFernando Salas",
        ]);
    }

    private function ultimo(bool $definitivo, CrmBorrador $borrador): Email
    {
        $this->assertTrue(EnvioDeCorreos::mandar($borrador, 'fabrica@prospecto.test', $definitivo, $this->user));

        return Mail::mailer('prospeccion')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }

    public function test_apagada_el_correo_real_sale_solo_en_texto(): void
    {
        $correo = $this->ultimo(true, $this->borrador());

        $this->assertNull($correo->getHtmlBody());
        $this->assertStringContainsString('- Inventario', $correo->getTextBody());
    }

    public function test_la_prueba_trae_la_tarjeta_para_verla_antes_de_encenderla(): void
    {
        $correo = $this->ultimo(false, $this->borrador());

        $html = $correo->getHtmlBody();
        $this->assertStringContainsString('Ciberseguridad', $html);
        $this->assertStringContainsString('<li style="margin:0 0 4px;">Inventario</li>', $html);
        $this->assertStringContainsString('equipo &lt;Fábrica&gt;', $html); // el texto va escapado
        $this->assertStringContainsString('- Inventario', $correo->getTextBody()); // y el texto plano igual
    }

    public function test_encendida_va_solo_en_el_primer_correo_y_no_en_pagina_web(): void
    {
        config(['crm.tarjeta.activa' => true]);

        $this->assertStringContainsString('Ciberseguridad', $this->ultimo(true, $this->borrador())->getHtmlBody());
        $this->assertNull($this->ultimo(true, $this->borrador(['toque' => 2]))->getHtmlBody());
        $this->assertNull($this->ultimo(true, $this->borrador(['campana' => 'pagina_web']))->getHtmlBody());
    }
}
