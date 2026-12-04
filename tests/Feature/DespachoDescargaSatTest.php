<?php

namespace Tests\Feature;

use App\Models\Contribuyente;
use App\Models\ContribuyenteEfirma;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\DescargaSat;
use App\Support\Totp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpCfdi\SatWsDescargaMasiva\Services\Download\DownloadResult;
use PhpCfdi\SatWsDescargaMasiva\Services\Query\QueryResult;
use PhpCfdi\SatWsDescargaMasiva\Services\Verify\VerifyResult;
use PhpCfdi\SatWsDescargaMasiva\Shared\CodeRequest;
use PhpCfdi\SatWsDescargaMasiva\Shared\StatusCode;
use PhpCfdi\SatWsDescargaMasiva\Shared\StatusRequest;
use Tests\TestCase;
use ZipArchive;

/** e.firma de cada contribuyente del despacho y su descarga masiva (con el SAT simulado). */
class DespachoDescargaSatTest extends TestCase
{
    use DatabaseTransactions;

    private const RFC = 'CACX7605101P8';

    private User $user;

    private Contribuyente $c;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
        $plan = \App\Models\Plan::create(['key' => 'despacho-'.uniqid(), 'name' => 'Despacho prueba', 'modules' => ['despacho'],
            'activo' => false, 'visible' => false]);
        $org = Organization::create(['name' => 'Despacho '.uniqid(), 'plan' => $plan->key, 'subscription_status' => 'active']);
        $this->user = User::create(['name' => 'Contadora', 'email' => uniqid().'@despacho.test', 'password' => bcrypt('x'),
            'organization_id' => $org->id, 'activo' => true]);
        $this->user->forceFill(['dos_pasos_secreto' => Totp::nuevoSecreto(), 'dos_pasos_at' => now()])->save();
        $this->actingAs($this->user)->post('/despacho', ['rfc' => self::RFC, 'razon_social' => 'Cliente del despacho']);
        $this->c = Contribuyente::where('organization_id', $org->id)->firstOrFail();
    }

    protected function tearDown(): void
    {
        DescargaSat::$fabrica = null;
        parent::tearDown();
    }

    /** e.firma de prueba (autofirmada) con el RFC dado: [cer, key PEM cifrada, contraseña]. */
    public static function efirma(string $rfc = self::RFC): array
    {
        $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'CONTRIBUYENTE PRUEBA', 'x500UniqueIdentifier' => "$rfc / XAXX010101000"], $llave, ['digest_alg' => 'sha256']);
        openssl_x509_export(openssl_csr_sign($csr, null, $llave, 365, ['digest_alg' => 'sha256'], random_int(1, 99999)), $cer);
        openssl_pkey_export($llave, $key, 'clave123');

        return [$cer, $key, 'clave123'];
    }

    private function confirmado(): static
    {
        return $this->withSession(['efirma.confirmada_at' => now()->timestamp]);
    }

    private function subirEfirma(array $e, array $extra = [])
    {
        return $this->confirmado()->post("/despacho/{$this->c->id}/efirma", $extra + [
            'cer_file' => UploadedFile::fake()->createWithContent('a.cer', $e[0]),
            'key_file' => UploadedFile::fake()->createWithContent('a.key', $e[1]),
            'key_password' => $e[2], 'acepto_resguardo' => '1',
        ]);
    }

    public function test_sin_confirmar_pide_el_codigo_y_regresa_a_la_descarga(): void
    {
        $this->get("/despacho/{$this->c->id}/descarga-sat")->assertOk()->assertSee(__('Confirma que eres tú'));
        $this->assertSame(url("/despacho/{$this->c->id}/descarga-sat"), session('url.intended'));
        $this->post("/despacho/{$this->c->id}/efirma", [])->assertRedirect()->assertSessionHasErrors('codigo');

        // Sin dos pasos, ni eso
        $this->user->forceFill(['dos_pasos_at' => null])->save();
        $this->get("/despacho/{$this->c->id}/descarga-sat")->assertRedirect(route('dos-pasos.mostrar'));
    }

    public function test_guarda_la_efirma_cifrada_solo_si_es_del_mismo_rfc(): void
    {
        $this->subirEfirma(self::efirma('AAA010101AAA'))->assertSessionHasErrors('efirma');
        $this->subirEfirma(self::efirma(), ['acepto_resguardo' => null])->assertSessionHasErrors('acepto_resguardo');
        $this->assertNull($this->c->efirma()->first());

        $e = self::efirma();
        $this->subirEfirma($e)->assertSessionHasNoErrors();
        $guardada = $this->c->efirma()->firstOrFail();
        $this->assertSame($e[2], $guardada->clave);
        $crudo = DB::table('contribuyente_efirmas')->where('id', $guardada->id)->first();
        $this->assertStringStartsWith('bv1.', $crudo->clave);
        $this->assertStringNotContainsString('BEGIN', $crudo->cer.$crudo->llave);
        $this->assertNotNull($guardada->consentimiento_at);

        $this->confirmado()->get("/despacho/{$this->c->id}/descarga-sat")->assertOk()->assertSee(self::RFC)->assertDontSee($e[2]);
        $this->confirmado()->delete("/despacho/{$this->c->id}/efirma")->assertSessionHasNoErrors();
        $this->assertSame(0, ContribuyenteEfirma::where('contribuyente_id', $this->c->id)->count());
    }

    public function test_solicita_verifica_y_al_terminar_importa_y_contabiliza(): void
    {
        $this->subirEfirma(self::efirma());
        $zip = tempnam(sys_get_temp_dir(), 'pkg');
        $z = new ZipArchive;
        $z->open($zip, ZipArchive::OVERWRITE);
        $z->addFromString('a.xml', DespachoContableTest::cfdi());
        $z->addFromString('b.xml', DespachoContableTest::cfdi(['emisor' => self::RFC, 'receptor' => 'BBB010101BBB']));
        $z->close();
        $sat = new class(file_get_contents($zip))
        {
            public int $estado = 2;

            public function __construct(private string $paquete) {}

            public function query($p)
            {
                return new QueryResult(new StatusCode(5000, 'Solicitud Aceptada'), 'SOL-'.uniqid());
            }

            public function verify($id)
            {
                return new VerifyResult(new StatusCode(5000, 'ok'), new StatusRequest($this->estado), new CodeRequest(5000), 2, 'PKG-1');
            }

            public function download($id)
            {
                return new DownloadResult(new StatusCode(5000, 'ok'), $this->paquete);
            }
        };
        unlink($zip);
        DescargaSat::$fabrica = fn () => $sat;

        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat", ['tipo' => 'ambas', 'desde' => '2026-11-01', 'hasta' => '2099-01-01'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->c->descargas()->count());
        $d = $this->c->descargas()->where('tipo', 'recibida')->firstOrFail();
        $this->assertSame(now('America/Mexico_City')->subDay()->toDateString(), $d->hasta->toDateString()); // nunca futuro

        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat/{$d->id}/verificar")->assertSessionHasNoErrors();
        $this->assertSame('en_proceso', $d->fresh()->estado);

        $sat->estado = 3;
        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat/{$d->id}/verificar")->assertSessionHasNoErrors();
        $this->assertSame(['descargada', 2, 0], [$d->fresh()->estado, $d->fresh()->nuevos, $d->fresh()->repetidos]);
        $this->assertSame(2, $this->c->cfdis()->where('estado', 'contabilizado')->count());

        // Ya descargada no se vuelve a verificar
        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat/{$d->id}/verificar")->assertNotFound();
    }

    public function test_sin_efirma_no_solicita_y_el_rechazo_queda_registrado(): void
    {
        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat", ['tipo' => 'recibida', 'desde' => '2026-11-01', 'hasta' => '2026-11-30'])
            ->assertSessionHasErrors('descarga');

        $this->subirEfirma(self::efirma());
        DescargaSat::$fabrica = fn () => new class
        {
            public function query($p)
            {
                return new QueryResult(new StatusCode(5000, 'ok'), 'SOL-1');
            }

            public function verify($id)
            {
                return new VerifyResult(new StatusCode(5000, 'ok'), new StatusRequest(5), new CodeRequest(5004), 0);
            }
        };
        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat", ['tipo' => 'recibida', 'desde' => '2026-11-01', 'hasta' => '2026-11-30']);
        $d = $this->c->descargas()->firstOrFail();
        $this->confirmado()->post("/despacho/{$this->c->id}/descarga-sat/{$d->id}/verificar")->assertSessionHasErrors('descarga');
        $this->assertSame('rechazada', $d->fresh()->estado);
    }
}
