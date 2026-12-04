<?php

namespace App\Support\Contable;

use App\Exceptions\AvisoSat;
use App\Models\AuditLog;
use App\Models\Contribuyente;
use App\Models\ContribuyenteDescarga;
use App\Models\ContribuyenteEfirma;
use App\Models\User;
use App\Support\AvisoSeguridad;
use Carbon\Carbon;
use Closure;
use PhpCfdi\Credentials\Certificate;
use PhpCfdi\SatWsDescargaMasiva\RequestBuilder\FielRequestBuilder\Fiel;
use PhpCfdi\SatWsDescargaMasiva\RequestBuilder\FielRequestBuilder\FielRequestBuilder;
use PhpCfdi\SatWsDescargaMasiva\Service;
use PhpCfdi\SatWsDescargaMasiva\Services\Query\QueryParameters;
use PhpCfdi\SatWsDescargaMasiva\Shared\DateTimePeriod;
use PhpCfdi\SatWsDescargaMasiva\Shared\DocumentStatus;
use PhpCfdi\SatWsDescargaMasiva\Shared\DownloadType;
use PhpCfdi\SatWsDescargaMasiva\Shared\RequestType;
use PhpCfdi\SatWsDescargaMasiva\WebClient\GuzzleWebClient;

/**
 * Descarga masiva del SAT de un contribuyente del despacho, con su propia
 * e.firma: solicitar, verificar y, cuando el SAT termina, bajar los paquetes,
 * importarlos y contabilizar.
 */
class DescargaSat
{
    /** Pruebas: fn (Fiel $fiel) => objeto con query/verify/download como el Service del SAT. */
    public static ?Closure $fabrica = null;

    public function __construct(private Contribuyente $contribuyente) {}

    /** Valida la e.firma, que sea del RFC del contribuyente, y la guarda en la bóveda. */
    public static function guardarEfirma(Contribuyente $c, string $cer, string $llave, string $clave, User $user, ?string $ip): ContribuyenteEfirma
    {
        try {
            $fiel = Fiel::create($cer, $llave, $clave);
            $valida = $fiel->isValid();
        } catch (\Throwable) {
            $valida = false;
        }
        if (! $valida) {
            throw new AvisoSat(__('La e.firma no es válida, está vencida o la contraseña es incorrecta.'));
        }
        $cert = new Certificate($cer);
        if (strtoupper($cert->rfc()) !== $c->rfc) {
            throw new AvisoSat(__('Esa e.firma es del RFC :a, no de :b.', ['a' => $cert->rfc(), 'b' => $c->rfc]));
        }

        $efirma = ContribuyenteEfirma::updateOrCreate(['contribuyente_id' => $c->id], [
            'organization_id' => $c->organization_id, 'rfc' => $c->rfc, 'nombre' => $cert->legalName() ?: null,
            'cer' => $cer, 'llave' => $llave, 'clave' => $clave,
            'vigencia' => Carbon::instance($cert->validToDateTime())->toDateString(),
            'user_id' => $user->id, 'consentimiento_at' => now(), 'consentimiento_ip' => $ip,
        ]);
        AuditLog::record('efirma_contribuyente_guardada', $efirma);
        self::avisar($user, __('Se guardó la e.firma del RFC :rfc en el despacho', ['rfc' => $c->rfc]));

        return $efirma;
    }

    public static function borrarEfirma(Contribuyente $c, User $user): void
    {
        if ($efirma = $c->efirma) {
            $efirma->delete();
            AuditLog::record('efirma_contribuyente_eliminada', $c);
            self::avisar($user, __('Se eliminó la e.firma del RFC :rfc del despacho', ['rfc' => $c->rfc]));
        }
    }

    /** Al que la movió y al dueño de la organización. */
    private static function avisar(User $user, string $que): void
    {
        AvisoSeguridad::enviar($user, $que);
        $dueño = $user->organization?->owner;
        if ($dueño && $dueño->id !== $user->id) {
            AvisoSeguridad::enviar($dueño, $que);
        }
    }

    /** El SAT no acepta un periodo que termine en el futuro: a lo más, ayer. */
    public function solicitar(string $tipo, string $desde, string $hasta, int $userId): ContribuyenteDescarga
    {
        $ayer = now('America/Mexico_City')->subDay()->toDateString();
        $hasta = min($hasta, $ayer);
        if ($desde > $hasta) {
            throw new AvisoSat(__('El periodo tiene que terminar a más tardar ayer.'));
        }

        $params = QueryParameters::create(
            period: DateTimePeriod::createFromValues($desde.'T00:00:00', $hasta.'T23:59:59'),
            downloadType: $tipo === 'emitida' ? DownloadType::issued() : DownloadType::received(),
            requestType: RequestType::xml(),
        )->withDocumentStatus(DocumentStatus::active());

        $r = $this->servicio()->query($params);
        if (! $r->getStatus()->isAccepted()) {
            throw new AvisoSat(__('El SAT no aceptó la solicitud: :m', ['m' => $r->getStatus()->getMessage()]));
        }

        return $this->contribuyente->descargas()->create([
            'organization_id' => $this->contribuyente->organization_id, 'user_id' => $userId,
            'id_solicitud' => $r->getRequestId(), 'tipo' => $tipo, 'desde' => $desde, 'hasta' => $hasta,
        ]);
    }

    /**
     * Pregunta al SAT; si ya terminó, baja e importa los paquetes y contabiliza.
     *
     * @return array{nuevos: int, repetidos: int, pendientes: int}|null null si sigue en proceso
     */
    public function verificar(ContribuyenteDescarga $d): ?array
    {
        $servicio = $this->servicio();
        $r = $servicio->verify($d->id_solicitud);
        $estado = $r->getStatusRequest();

        if ($estado->isAccepted() || $estado->isInProgress()) {
            return null;
        }
        if (! $estado->isFinished()) {
            $d->update(['estado' => 'rechazada', 'mensaje' => mb_substr($estado->getMessage().' '.$r->getCodeRequest()->getMessage(), 0, 500)]);

            return ['nuevos' => 0, 'repetidos' => 0, 'pendientes' => 0];
        }

        $paquetes = $r->getPackagesIds();
        $d->update(['total_cfdis' => $r->getNumberCfdis(), 'paquetes' => $paquetes]);

        $imp = new ImportadorCfdi($this->contribuyente);
        $errores = [];
        foreach ($paquetes as $id) {
            $bajada = $servicio->download($id);
            if (! $bajada->getStatus()->isAccepted()) {
                $errores[] = __('Paquete :p: :m', ['p' => $id, 'm' => $bajada->getStatus()->getMessage()]);

                continue;
            }
            $ruta = tempnam(sys_get_temp_dir(), 'sat');
            file_put_contents($ruta, $bajada->getPackageContent());
            $imp->zip($ruta);
            @unlink($ruta);
        }
        $contabilidad = (new Contabilizador($this->contribuyente))->pendientes();

        $d->update([
            'estado' => $errores ? 'error' : 'descargada', 'nuevos' => $imp->nuevos, 'repetidos' => $imp->repetidos,
            'mensaje' => $errores ? mb_substr(implode(' | ', $errores), 0, 500) : null,
        ]);

        return ['nuevos' => $imp->nuevos, 'repetidos' => $imp->repetidos, 'pendientes' => $contabilidad['pendientes']];
    }

    private function servicio(): object
    {
        $e = $this->contribuyente->efirma;
        if (! $e) {
            throw new AvisoSat(__('Primero guarda la e.firma de este contribuyente.'));
        }
        if (! $e->vigente()) {
            throw new AvisoSat(__('La e.firma de :rfc venció el :f: sube la nueva.', ['rfc' => $e->rfc, 'f' => $e->vigencia->format('d/m/Y')]));
        }
        $fiel = Fiel::create($e->cer, $e->llave, $e->clave);

        return self::$fabrica ? (self::$fabrica)($fiel) : new Service(new FielRequestBuilder($fiel), new GuzzleWebClient);
    }
}
