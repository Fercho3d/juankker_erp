<?php

namespace App\Support\Pac;

use App\Models\PacCuenta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use SoapClient;
use SoapFault;
use Throwable;

/**
 * Dinvbox (Facturación Moderna): servicio SOAP `requestTimbrarCFDI` /
 * `requestCancelarCFDI`. Misma petición que FregoLaravel, que ya timbra en
 * producción con este PAC.
 *
 * Modo `txt`: se manda el layout de texto (secciones tipo INI) y el PAC sella
 * con el CSD que tiene dado de alta del RFC. El modo `xml` (sellar nosotros)
 * no está implementado.
 *
 * En `pruebas` se usan las credenciales públicas del demo de Facturación
 * Moderna (no generan documentos fiscales); en `produccion`, las de la cuenta.
 * `soap()` es lo único que sale a la red: las pruebas lo sustituyen.
 */
class DinvboxPac implements ProveedorPac
{
    private const TIEMPO_LIMITE = 60;

    public function timbrar(PacCuenta $cuenta, ComprobanteCfdi $cfdi): ResultadoTimbrado
    {
        if ($cuenta->modo !== 'txt') {
            throw new PacError(__('Con Dinvbox sólo está disponible el modo TXT (el PAC sella con tu CSD).'));
        }

        $respuesta = $this->soap('requestTimbrarCFDI', ['text2CFDI' => base64_encode(LayoutDinvbox::de($cfdi)),
            'generarCBB' => false, 'generarPDF' => false, 'generarTXT' => false] + $this->credenciales($cuenta), $this->endpoint($cuenta), $this->opciones($cuenta));

        $xml = isset($respuesta->xml) ? base64_decode((string) $respuesta->xml) : '';
        if ($xml === '') {
            throw new PacError(__('El servicio de timbrado no devolvió el XML del comprobante.'));
        }

        return $this->leerTimbre($xml);
    }

    /** UUID, sellos y fecha del TimbreFiscalDigital que agregó el PAC. */
    private function leerTimbre(string $xml): ResultadoTimbrado
    {
        $doc = @simplexml_load_string($xml);
        $tfd = $doc ? ($doc->xpath('//*[local-name()="TimbreFiscalDigital"]')[0] ?? null) : null;
        if (! $tfd || ! isset($tfd['UUID'])) {
            throw new PacError(__('El comprobante llegó sin folio fiscal (UUID).'));
        }

        return new ResultadoTimbrado(strtoupper((string) $tfd['UUID']), $xml, (string) $tfd['SelloSAT'], (string) $tfd['NoCertificadoSAT'],
            Carbon::parse((string) $tfd['FechaTimbrado'], 'America/Mexico_City'));
    }

    /**
     * El PAC casi nunca da la factura por cancelada: responde que recibió la
     * solicitud (GT11, falta que el receptor la autorice) o que ya estaba en
     * cola (402). Lo definitivo lo dice el SAT con `consultarEstatus()`.
     */
    public function cancelar(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total, string $motivo, ?string $folioSustitucion = null): ResultadoCancelacion
    {
        $peticion = ['Motivo' => $motivo] + ($motivo === '01' ? ['FolioSustitucion' => strtolower((string) $folioSustitucion)] : []) + ['uuid' => strtolower($uuid)];

        try {
            $respuesta = $this->soap('requestCancelarCFDI', $peticion + $this->credenciales($cuenta), $this->endpoint($cuenta), $this->opciones($cuenta));
        } catch (PacError $e) {
            if ($e->getCode() === 402) {
                return new ResultadoCancelacion('cancelacion_pendiente', __('Ya había una solicitud de cancelación en curso ante el SAT.'));
            }
            throw $e;
        }

        return new ResultadoCancelacion('cancelacion_pendiente', trim(((string) ($respuesta->Code ?? '')).' '.((string) ($respuesta->Message ?? ''))) ?: null);
    }

    public function consultarEstatus(PacCuenta $cuenta, string $uuid, string $rfcReceptor, float $total): string
    {
        return app(ConsultaSat::class)->estado($cuenta->rfc, $rfcReceptor, $total, $uuid);
    }

    public function saldo(PacCuenta $cuenta): ?int
    {
        return null; // El servicio no informa saldo: el ERP lleva la cuenta en `timbres_usados`.
    }

    /** Sin timbrar: que el WSDL conteste con sus métodos y que haya credenciales. */
    public function probarConexion(PacCuenta $cuenta): string
    {
        $this->credenciales($cuenta);
        try {
            $metodos = implode(' ', (new SoapClient($this->endpoint($cuenta), $this->opciones($cuenta)))->__getFunctions() ?? []);
        } catch (Throwable $e) {
            Log::warning('Dinvbox no contestó', ['error' => $e->getMessage()]);
            throw new PacError(__('Dinvbox no contestó en :url.', ['url' => $this->endpoint($cuenta)]));
        }
        if (! str_contains($metodos, 'requestTimbrarCFDI')) {
            throw new PacError(__('Dinvbox contestó, pero sin el servicio de timbrado.'));
        }

        return $cuenta->ambiente === 'produccion'
            ? __('Dinvbox contesta en producción. Las credenciales se validan con el primer timbrado.')
            : __('Dinvbox contesta en pruebas (cuenta demo, sin validez fiscal).');
    }

    /** @return array{emisorRFC:string,UserID:string,UserPass:string} */
    private function credenciales(PacCuenta $cuenta): array
    {
        if ($cuenta->ambiente !== 'produccion') {
            $demo = config('services.pac.dinvbox.demo');

            return ['emisorRFC' => $demo['rfc'], 'UserID' => $demo['usuario'], 'UserPass' => $demo['password']];
        }
        if (blank($cuenta->usuario) || blank($cuenta->secreto)) {
            throw new PacError(__('Faltan el usuario y la contraseña de Dinvbox de esta empresa.'));
        }

        return ['emisorRFC' => $cuenta->rfc, 'UserID' => $cuenta->usuario, 'UserPass' => $cuenta->secreto];
    }

    private function endpoint(PacCuenta $cuenta): string
    {
        return config('services.pac.dinvbox.'.($cuenta->ambiente === 'produccion' ? 'produccion' : 'pruebas'));
    }

    /**
     * En producción el certificado del PAC siempre se verifica (son documentos
     * fiscales). El del demo está vencido: en pruebas no se verifica, salvo que
     * se encienda `services.pac.dinvbox.verificar_tls_pruebas`; ahí sólo viajan
     * las credenciales públicas del demo y documentos sin validez fiscal.
     * (Autorizado por el dueño, igual que en FregoLaravel.)
     */
    private function opciones(PacCuenta $cuenta): array
    {
        $verificar = $cuenta->ambiente === 'produccion' || (bool) config('services.pac.dinvbox.verificar_tls_pruebas');

        return [
            'exceptions' => true, 'cache_wsdl' => WSDL_CACHE_NONE, 'keep_alive' => false, 'connection_timeout' => self::TIEMPO_LIMITE,
            'stream_context' => stream_context_create([
                // El demo además usa un cifrado viejo que OpenSSL 3 rechaza: sólo ahí se baja el nivel.
                'ssl' => ['verify_peer' => $verificar, 'verify_peer_name' => $verificar] + ($verificar ? [] : ['ciphers' => 'DEFAULT@SECLEVEL=0']),
                'http' => ['timeout' => self::TIEMPO_LIMITE, 'user_agent' => 'ERP-Juancker/1.0'],
            ]),
        ];
    }

    /**
     * La llamada SOAP. El rechazo del PAC trae su clave (CFDI40211, 300, 402…),
     * que es lo que hay que repetirle al PAC; las credenciales no se registran.
     */
    protected function soap(string $metodo, array $peticion, string $endpoint, array $opciones): object
    {
        try {
            return (object) (new SoapClient($endpoint, $opciones))->{$metodo}((object) $peticion);
        } catch (SoapFault $e) {
            $codigo = (string) preg_replace('/^.*:/', '', trim((string) ($e->faultcode ?? '')));
            Log::warning('El PAC rechazó la operación', ['metodo' => $metodo, 'codigo' => $codigo, 'error' => $e->getMessage()]);

            throw new PacError(__('El servicio de timbrado respondió: :m', ['m' => trim(($codigo !== '' && ! str_contains($e->getMessage(), $codigo) ? "[{$codigo}] " : '').$e->getMessage())]),
                ctype_digit($codigo) ? (int) $codigo : 0, $e);
        } catch (Throwable $e) {
            Log::error('No se pudo hablar con el PAC', ['metodo' => $metodo, 'error' => $e->getMessage()]);

            throw new PacError(__('No se pudo conectar con el servicio de timbrado. Intenta de nuevo en unos minutos.'), 0, $e);
        }
    }
}
