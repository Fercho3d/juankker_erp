<?php

namespace Tests\Feature;

use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Models\User;
use App\Support\AgendaDeLlamadas;
use App\Support\EnvioDeCorreos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CrmLlamadasTest extends TestCase
{
    use DatabaseTransactions;

    private int $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = User::find(1)->organization_id;
        config(['services.crm_envio.organizacion' => $this->org, 'crm.llamadas.activas' => true]);
        Lead::where('organization_id', $this->org)->where('proxima_accion', EnvioDeCorreos::LLAMAR)->update(['proxima_accion' => null, 'proxima_accion_at' => null]);
    }

    private function lead(array $datos = []): Lead
    {
        return Lead::create($datos + [
            'organization_id' => $this->org, 'stage_id' => CrmStage::paraOrganizacion($this->org)->skip(1)->first()->id,
            'nombre' => 'Transportes Prueba', 'empresa' => 'TRANSPORTES PRUEBA LLAMADAS', 'origen' => 'prospeccion',
            'telefono' => '4491234567', 'municipio' => 'Aguascalientes', 'sector' => 'Transporte', 'personal_min' => 51,
        ]);
    }

    public function test_el_perfil_para_llamar(): void
    {
        $this->assertTrue($this->lead()->esParaLlamar());
        $this->assertFalse($this->lead(['personal_min' => 251])->esParaLlamar());
        $this->assertFalse($this->lead(['municipio' => 'León'])->esParaLlamar());
        $this->assertFalse($this->lead(['sector' => 'Manufactura'])->esParaLlamar());
        $this->assertFalse($this->lead(['telefono' => null])->esParaLlamar());
    }

    public function test_la_agenda_usa_martes_miercoles_y_viernes_con_diez_a_la_semana(): void
    {
        Carbon::setTestNow('2026-11-23 08:00'); // lunes
        $agenda = new AgendaDeLlamadas(today());
        $citas = collect(range(1, 11))->map(fn () => $agenda->siguiente());

        $this->assertSame([2, 3, 5], $citas->map->dayOfWeekIso->unique()->values()->all());
        $this->assertSame('2026-11-24 11:00', $citas[0]->format('Y-m-d H:i'));
        $this->assertSame([4, 3, 3], $citas->take(10)->countBy(fn ($c) => $c->toDateString())->values()->all());
        $this->assertSame('2026-12-01 11:00', $citas[10]->format('Y-m-d H:i'));
        Carbon::setTestNow();
    }

    public function test_salta_las_horas_que_ya_pasaron_y_los_feriados(): void
    {
        Carbon::setTestNow('2026-11-24 11:45'); // martes, ya pasaron las 11:00 y las 11:30
        $agenda = new AgendaDeLlamadas(today());
        $this->assertSame('2026-11-24 12:00', $agenda->siguiente()->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-12-24 08:00'); // jueves 24; el viernes 25 no se llama
        $this->assertSame('2026-12-29 11:00', AgendaDeLlamadas::primerDiaDesde(today())->format('Y-m-d H:i'));
        Carbon::setTestNow();
    }

    public function test_al_enviar_solo_agenda_llamada_a_quien_vale_la_pena(): void
    {
        Carbon::setTestNow('2026-11-24 09:30'); // martes
        $usuario = User::find(1);
        foreach ([$this->lead(), $this->lead(['sector' => 'Manufactura', 'empresa' => 'FABRICA PRUEBA LLAMADAS'])] as $lead) {
            EnvioDeCorreos::registrarEnviado(CrmBorrador::create(['organization_id' => $this->org, 'lead_id' => $lead->id,
                'user_id' => $usuario->id, 'asunto' => 'Hola', 'cuerpo' => '…']), $usuario);
        }
        [$transporte, $fabrica] = Lead::where('empresa', 'like', '%PRUEBA LLAMADAS')->orderBy('id')->get();

        $this->assertSame(EnvioDeCorreos::LLAMAR, $transporte->proxima_accion);
        $this->assertSame('2026-12-08 11:00', $transporte->proxima_accion_at->format('Y-m-d H:i')); // 10 días hábiles: martes 8, día de llamadas
        $this->assertNull($fabrica->proxima_accion);
        $this->assertNull($fabrica->proxima_accion_at);
        Carbon::setTestNow();
    }

    public function test_depurar_reagenda_las_buenas_y_quita_las_demas(): void
    {
        $buena = $this->lead(['proxima_accion' => EnvioDeCorreos::LLAMAR, 'proxima_accion_at' => now()->subWeek()]);
        $otra = $this->lead(['sector' => 'Manufactura', 'proxima_accion' => EnvioDeCorreos::LLAMAR, 'proxima_accion_at' => now()->subWeek()]);
        $ajena = $this->lead(['proxima_accion' => 'Mandar cotización', 'proxima_accion_at' => now()->subWeek()]);

        $this->artisan('crm:depurar-llamadas', ['--simular' => true])->assertSuccessful();
        $this->assertTrue($buena->fresh()->proxima_accion_at->isPast());

        $this->artisan('crm:depurar-llamadas')->assertSuccessful();
        $this->assertTrue($buena->fresh()->proxima_accion_at->gte(today()));
        $this->assertContains($buena->fresh()->proxima_accion_at->dayOfWeekIso, [2, 3, 5]);
        $this->assertNull($otra->fresh()->proxima_accion);
        $this->assertSame('Mandar cotización', $ajena->fresh()->proxima_accion);
    }

    public function test_con_las_llamadas_apagadas_no_agenda_y_depurar_quita_todas(): void
    {
        config(['crm.llamadas.activas' => false]);
        $usuario = User::find(1);
        $nuevo = $this->lead();
        EnvioDeCorreos::registrarEnviado(CrmBorrador::create(['organization_id' => $this->org, 'lead_id' => $nuevo->id,
            'user_id' => $usuario->id, 'asunto' => 'Hola', 'cuerpo' => '…']), $usuario);
        $agendada = $this->lead(['proxima_accion' => EnvioDeCorreos::LLAMAR, 'proxima_accion_at' => now()->addWeek()]);
        $reunion = $this->lead(['proxima_accion' => 'Reunión confirmada: llamar para confirmar', 'proxima_accion_at' => now()->addDay()]);

        $this->artisan('crm:depurar-llamadas')->assertSuccessful();

        $this->assertNull($nuevo->fresh()->proxima_accion);
        $this->assertNull($agendada->fresh()->proxima_accion_at);
        $this->assertNotNull($reunion->fresh()->proxima_accion_at);
    }
}
