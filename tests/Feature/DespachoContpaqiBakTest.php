<?php

namespace Tests\Feature;

use App\Mail\MigracionContpaqiEstadoMail;
use App\Mail\MigracionContpaqiMail;
use App\Models\BitacoraContable;
use App\Models\Contribuyente;
use App\Models\MigracionContpaqi;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Respaldo .bak de CONTPAQi: subida en partes, aviso a soporte y seguimiento en el superadmin. */
class DespachoContpaqiBakTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'], 'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'), 'organization_id' => $org->id, 'activo' => true]);
        $this->actingAs($this->user)->post('/despacho', ['rfc' => 'CONT010101AB1', 'razon_social' => 'Cliente CONTPAQi'])->assertSessionHasNoErrors();
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    private function iniciar(string $contenido, array $mas = [])
    {
        return $this->postJson("/despacho/{$this->c->id}/contpaqi/bak", $mas + ['nombre' => 'ctEMPRESA.bak', 'tamano' => strlen($contenido), 'acepto' => '1', 'comentario' => 'CONTPAQi 18']);
    }

    private function parte(int $id, int $indice, string $bytes)
    {
        return $this->post("/despacho/{$this->c->id}/contpaqi/bak/{$id}/parte",
            ['indice' => $indice, 'parte' => UploadedFile::fake()->createWithContent('parte', $bytes)], ['Accept' => 'application/json']);
    }

    /** Sube el archivo completo en partes y lo da por terminado. */
    private function subir(string $contenido): MigracionContpaqi
    {
        $id = $this->iniciar($contenido)->assertOk()->json('id');
        foreach (str_split($contenido, MigracionContpaqi::PARTE_BYTES) as $i => $bytes) {
            $this->parte($id, $i, $bytes)->assertOk();
        }
        $this->postJson("/despacho/{$this->c->id}/contpaqi/bak/{$id}/listo")->assertOk()->assertJsonPath('url', route('despacho.show', [$this->c->id, 'ver' => 'catalogo']));

        return MigracionContpaqi::findOrFail($id);
    }

    public function test_sube_en_partes_arma_el_archivo_y_avisa_a_soporte(): void
    {
        $contenido = 'TAPE'.str_repeat("\x00x", MigracionContpaqi::PARTE_BYTES / 2).'fin del respaldo';
        $id = $this->iniciar($contenido)->assertOk()->json('id');
        $primera = substr($contenido, 0, MigracionContpaqi::PARTE_BYTES);
        $this->parte($id, 0, $primera)->assertOk();
        $this->parte($id, 0, $primera)->assertOk(); // reintento: no se pega dos veces
        $this->parte($id, 2, 'x')->assertStatus(409);
        $this->postJson("/despacho/{$this->c->id}/contpaqi/bak/{$id}/listo")->assertStatus(422); // aún incompleto
        $this->parte($id, 1, substr($contenido, MigracionContpaqi::PARTE_BYTES))->assertOk();
        $this->postJson("/despacho/{$this->c->id}/contpaqi/bak/{$id}/listo")->assertOk();

        $m = MigracionContpaqi::findOrFail($id);
        $this->assertSame(['recibida', 'sqlserver'], [$m->estado, $m->tipo]);
        $this->assertSame($contenido, Storage::disk('local')->get($m->ruta));
        $this->assertNotNull($m->consentimiento_at);
        Mail::assertSent(MigracionContpaqiMail::class, fn ($mail) => $mail->hasTo(config('legal.correo')));
        $this->assertTrue(BitacoraContable::where('contribuyente_id', $this->c->id)->where('accion', 'despacho.contpaqi.bak.listo')->exists());
        $this->get("/despacho/{$this->c->id}?ver=catalogo")->assertOk()->assertSee('ctEMPRESA.bak')->assertSee(__('Recibida'))->assertDontSee('id="bak-contpaqi"', false);

        // Con una en migración no se puede mandar otra
        $this->iniciar('TAPE')->assertStatus(422);
    }

    public function test_pide_autorizacion_y_un_respaldo(): void
    {
        $this->iniciar('TAPE', ['acepto' => ''])->assertJsonValidationErrors('acepto');
        $this->iniciar('TAPE', ['nombre' => 'algo.exe'])->assertJsonValidationErrors('nombre');
        $this->iniciar('TAPE', ['tamano' => MigracionContpaqi::TOPE_BYTES + 1])->assertJsonValidationErrors('tamano');
        $this->assertSame(0, MigracionContpaqi::where('contribuyente_id', $this->c->id)->count());
    }

    public function test_cancelar_borra_el_archivo(): void
    {
        $m = $this->subir("PK\x03\x04zip");
        $this->assertSame('zip', $m->tipo);
        $this->delete("/despacho/{$this->c->id}/contpaqi/bak/{$m->id}")->assertRedirect();
        $this->assertNull(MigracionContpaqi::find($m->id));
        Storage::disk('local')->assertMissing($m->ruta);
    }

    public function test_superadmin_descarga_cierra_y_avisa_y_el_archivo_se_borra_despues(): void
    {
        $m = $this->subir('TAPEdatos');
        $super = User::create(['name' => 'Super', 'email' => uniqid().'@super.test', 'password' => bcrypt('x'), 'organization_id' => $this->user->organization_id, 'activo' => true, 'is_superadmin' => true]);

        $this->get('/superadmin/contpaqi')->assertForbidden(); // el despacho no entra
        $this->actingAs($super)->get('/superadmin/contpaqi')->assertOk()->assertSee('CONT010101AB1')->assertSee('CONTPAQi 18');
        $this->get("/superadmin/contpaqi/{$m->id}/descargar")->assertOk();

        $this->put("/superadmin/contpaqi/{$m->id}", ['estado' => 'terminada', 'nota' => 'Migramos 2024 y 2025.'])->assertSessionHasNoErrors();
        $m->refresh();
        $this->assertSame('terminada', $m->estado);
        $this->assertNotNull($m->terminada_at);
        Mail::assertSent(MigracionContpaqiEstadoMail::class, fn ($mail) => $mail->hasTo($this->user->email));
        $this->actingAs($this->user)->get("/despacho/{$this->c->id}?ver=catalogo")->assertSee('Migramos 2024 y 2025.')->assertSee('id="bak-contpaqi"', false);

        $this->artisan('contpaqi:limpiar');
        Storage::disk('local')->assertExists($m->ruta);
        $m->update(['terminada_at' => now()->subDays(MigracionContpaqi::DIAS_ARCHIVO + 1)]);
        $this->artisan('contpaqi:limpiar');
        Storage::disk('local')->assertMissing($m->ruta);
        $this->assertNotNull($m->fresh()->archivo_borrado_at);
    }

    public function test_detecta_el_tipo_por_los_primeros_bytes(): void
    {
        $this->assertSame('sqlserver', MigracionContpaqi::detectarTipo('TAPE....'));
        $this->assertSame('7z', MigracionContpaqi::detectarTipo("7z\xBC\xAF\x27\x1C"));
        $this->assertSame('rar', MigracionContpaqi::detectarTipo('Rar!'));
        $this->assertSame('desconocido', MigracionContpaqi::detectarTipo('hola'));
    }
}
