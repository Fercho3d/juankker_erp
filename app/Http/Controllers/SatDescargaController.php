<?php

namespace App\Http\Controllers;

use App\Exceptions\AvisoSat;
use App\Models\AuditLog;
use App\Models\Factura;
use App\Models\SatCredencial;
use App\Models\SatSolicitud;
use App\Rules\Turnstile;
use App\Services\FacturaSATParser;
use App\Support\AvisoSeguridad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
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
use ZipArchive;

class SatDescargaController extends Controller
{
    public function index()
    {
        $credencial = SatCredencial::where('user_id', Auth::id())->first();

        // Auto-procesar si hay credenciales guardadas
        if ($credencial) {
            $resultado = $this->autoProcesar($credencial);
            if ($resultado['importadas'] > 0) {
                $msg = "Auto-importación: {$resultado['importadas']} facturas nuevas, {$resultado['duplicadas']} duplicadas omitidas.";

                return redirect()->route('facturas.index')->with('success', $msg);
            }
            if ($resultado['verificadas'] > 0) {
                session()->flash('info', "Se verificaron {$resultado['verificadas']} solicitud(es). El SAT aún las está procesando.");
            }
        }

        $solicitudes = SatSolicitud::where('user_id', Auth::id())->orderByDesc('created_at')->paginate(15);
        $añosDisponibles = range(now()->year, 2017);

        return view('sat-descarga.index', compact('solicitudes', 'credencial', 'añosDisponibles'));
    }

    /**
     * Auto-verifica solicitudes en_proceso y auto-descarga las que estén listas.
     */
    private function autoProcesar(SatCredencial $credencial): array
    {
        $importadas = 0;
        $duplicadas = 0;
        $verificadas = 0;

        try {
            $service = $this->buildService(
                $credencial->getCerContents(),
                $credencial->getKeyContents(),
                $credencial->getPassword()
            );
        } catch (\Throwable) {
            return compact('importadas', 'duplicadas', 'verificadas');
        }

        // Verificar solicitudes pendientes
        $pendientes = SatSolicitud::where('user_id', Auth::id())
            ->whereIn('estado', ['en_proceso', 'pendiente'])
            ->get();

        foreach ($pendientes as $sol) {
            try {
                $result = $service->verify($sol->id_solicitud);
                $status = $result->getStatusRequest();

                if ($status->isFinished()) {
                    $sol->update([
                        'estado' => 'lista',
                        'total_cfdis' => $result->getNumberCfdis(),
                        'paquetes_ids' => $result->getPackagesIds(),
                    ]);
                } elseif (! $status->isInProgress() && ! $status->isAccepted()) {
                    $sol->update(['estado' => 'rechazada', 'mensaje_error' => $status->label()]);
                }

                $verificadas++;
            } catch (\Throwable) {
                // Si falla una verificación, seguir con las demás
            }
        }

        // Descargar las que estén listas
        $listas = SatSolicitud::where('user_id', Auth::id())->where('estado', 'lista')->get();

        foreach ($listas as $sol) {
            try {
                [$imp, $dup, $errs] = $this->importarPaquetes($sol, $service);
                $importadas += $imp;
                $duplicadas += $dup;
                $sol->update([
                    'estado' => 'descargada',
                    'facturas_importadas' => $imp,
                    'facturas_duplicadas' => $dup,
                    'mensaje_error' => $errs ? implode(' | ', array_slice($errs, 0, 5)) : null,
                ]);
            } catch (\Throwable $e) {
                report($e);
                $sol->update(['mensaje_error' => 'No se pudo descargar automáticamente; intenta con el botón.']);
            }
        }

        return compact('importadas', 'duplicadas', 'verificadas');
    }

    /**
     * Confirma la identidad (código de la app + captcha) antes de usar o subir la
     * e.firma; vale EfirmaProtegida::MINUTOS.
     */
    public function confirmar(Request $request)
    {
        $request->validate([
            'codigo' => 'required|string|max:10',
            'cf-turnstile-response' => [new Turnstile(estricto: true)],
        ]);

        $clave = 'efirma-confirmar:'.Auth::id();
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return back()->withErrors(['codigo' => __('Demasiados intentos. Espera :min min.', ['min' => ceil(RateLimiter::availableIn($clave) / 60)])]);
        }
        if (! Auth::user()->codigoDosPasosValido($request->codigo)) {
            RateLimiter::hit($clave, 300);

            return back()->withErrors(['codigo' => __('El código no es correcto o ya se usó. Usa el que muestra tu app ahora.')]);
        }

        RateLimiter::clear($clave);
        $request->session()->put('efirma.confirmada_at', now()->timestamp);

        return redirect()->intended(route('sat.index'));
    }

    /**
     * Guarda o actualiza la e.firma del usuario (cifrada con la bóveda).
     */
    public function guardarCredencial(Request $request)
    {
        $credencial = SatCredencial::where('user_id', Auth::id())->first();

        $request->validate([
            'key_password' => 'required|string|max:255',
            'acepto_resguardo' => 'accepted',
            'cer_file' => ($credencial ? 'nullable' : 'required').'|file|max:512',
            'key_file' => ($credencial ? 'nullable' : 'required').'|file|max:512',
        ]);

        $cerContents = $request->hasFile('cer_file') ? $request->file('cer_file')->get() : $credencial?->getCerContents();
        $keyContents = $request->hasFile('key_file') ? $request->file('key_file')->get() : $credencial?->getKeyContents();

        if (! $cerContents || ! $keyContents) {
            return back()->withErrors(['cer_file' => 'Debes subir el .cer y .key la primera vez.']);
        }

        try {
            $guardada = $this->guardarEfirma($cerContents, $keyContents, $request->key_password);
        } catch (\Throwable $e) {
            return back()->withErrors(['key_password' => $this->mensaje($e, 'La e.firma no es válida o la contraseña es incorrecta.')]);
        }

        return redirect()->route('sat.index')->with('success', "e.firma guardada. RFC: {$guardada->rfc}, vigente hasta: {$guardada->vigencia?->toDateString()}.");
    }

    /**
     * Elimina la e.firma guardada.
     */
    public function eliminarCredencial()
    {
        $credencial = SatCredencial::where('user_id', Auth::id())->first();
        if ($credencial) {
            $credencial->delete();
            AuditLog::record('efirma_eliminada');
            AvisoSeguridad::enviar(Auth::user(), __('Se eliminó la e.firma del RFC :rfc de tu cuenta', ['rfc' => $credencial->rfc]));
        }

        return redirect()->route('sat.index')->with('success', 'e.firma eliminada del servidor.');
    }

    /**
     * Solicitar descarga masiva al SAT.
     * Si hay credenciales guardadas, las usa automáticamente.
     */
    public function solicitar(Request $request)
    {
        $request->validate([
            'tipo_factura' => 'required|in:emitida,recibida',
            'modo_fecha' => 'required|in:año,rango',
            'año' => 'required_if:modo_fecha,año|nullable|integer|min:2010|max:'.now()->year,
            'fecha_inicio' => 'required_if:modo_fecha,rango|nullable|date',
            'fecha_fin' => 'required_if:modo_fecha,rango|nullable|date|after_or_equal:fecha_inicio',
        ]);

        try {
            [$cerContents, $keyContents, $password] = $this->resolveCredentials($request);
            $service = $this->buildService($cerContents, $keyContents, $password);

            $downloadType = $request->tipo_factura === 'emitida'
                ? DownloadType::issued()
                : DownloadType::received();

            if ($request->modo_fecha === 'año') {
                $inicio = $request->año.'-01-01T00:00:00';
                if ((int) $request->año >= now()->year) {
                    // Para el año actual (o futuro): usar ayer 23:59:59 en hora México
                    // para garantizar que la fecha fin siempre esté en el pasado para el SAT.
                    $fin = now('America/Mexico_City')->subDay()->format('Y-m-d').'T23:59:59';
                } else {
                    $fin = $request->año.'-12-31T23:59:59';
                }
            } else {
                $inicio = $request->fecha_inicio.'T00:00:00';
                $fin = $request->fecha_fin.'T23:59:59';
            }

            $period = DateTimePeriod::createFromValues($inicio, $fin);
            $params = QueryParameters::create(
                period: $period,
                downloadType: $downloadType,
                requestType: RequestType::xml(),
            )->withDocumentStatus(DocumentStatus::active());

            $result = $service->query($params);

            if (! $result->getStatus()->isAccepted()) {
                throw new AvisoSat('SAT rechazó la solicitud: '.$result->getStatus()->getMessage());
            }

            // Guardar credenciales si el usuario lo pidió
            $this->maybeSaveCredentials($request, $cerContents, $keyContents, $password);

            $fechaInicio = $request->modo_fecha === 'año' ? $request->año.'-01-01' : $request->fecha_inicio;
            $fechaFin = $request->modo_fecha === 'año' ? $request->año.'-12-31' : $request->fecha_fin;

            SatSolicitud::create([
                'id_solicitud' => $result->getRequestId(),
                'tipo_factura' => $request->tipo_factura,
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => $fechaFin,
                'estado' => 'en_proceso',
                'user_id' => Auth::id(),
            ]);

            return redirect()->route('sat.index')
                ->with('success', 'Solicitud enviada al SAT. Regresa en unos minutos a verificar.');

        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $this->mensaje($e, 'No pudimos enviar la solicitud al SAT. Intenta de nuevo en unos minutos.')])
                ->withInput($request->except('key_password', 'cer_file', 'key_file'));
        }
    }

    /**
     * Verificar si el SAT ya preparó el paquete.
     */
    public function verificar(Request $request, SatSolicitud $solicitud)
    {
        $this->checkOwner($solicitud);

        try {
            [$cerContents, $keyContents, $password] = $this->resolveCredentials($request);
            $service = $this->buildService($cerContents, $keyContents, $password);

            $result = $service->verify($solicitud->id_solicitud);
            $statusRequest = $result->getStatusRequest();

            if ($statusRequest->isFinished()) {
                $packagesIds = $result->getPackagesIds();
                $solicitud->update([
                    'estado' => 'lista',
                    'total_cfdis' => $result->getNumberCfdis(),
                    'paquetes_ids' => $packagesIds,
                ]);

                // Auto-descarga inmediata si hay credenciales guardadas
                $credencial = SatCredencial::where('user_id', Auth::id())->first();
                if ($credencial) {
                    [$importadas, $duplicadas] = $this->importarPaquetes($solicitud, $service);
                    $solicitud->update([
                        'estado' => 'descargada',
                        'facturas_importadas' => $importadas,
                        'facturas_duplicadas' => $duplicadas,
                    ]);
                    $msg = "¡Importación completa! {$importadas} facturas nuevas, {$duplicadas} duplicadas omitidas.";

                    return redirect()->route('facturas.index')->with('success', $msg);
                }

                return redirect()->route('sat.index')
                    ->with('success', "¡Listo! {$result->getNumberCfdis()} CFDIs listos. Haz clic en 'Descargar e importar'.");
            }

            if ($statusRequest->isInProgress() || $statusRequest->isAccepted()) {
                $solicitud->update(['estado' => 'en_proceso']);

                return redirect()->route('sat.index')
                    ->with('info', 'El SAT sigue procesando. Vuelve a verificar en unos minutos.');
            }

            $solicitud->update(['estado' => 'rechazada', 'mensaje_error' => $statusRequest->label()]);

            return redirect()->route('sat.index')
                ->with('error', 'Solicitud rechazada por el SAT: '.$statusRequest->label());

        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $this->mensaje($e, 'No pudimos conectar con el SAT. Intenta de nuevo en unos minutos.')]);
        }
    }

    /**
     * Re-importar una solicitud ya descargada (por si falló o salió en 0).
     */
    public function reimportar(Request $request, SatSolicitud $solicitud)
    {
        $this->checkOwner($solicitud);

        if (! in_array($solicitud->estado, ['descargada', 'lista'])) {
            return back()->with('error', 'Solo se pueden re-importar solicitudes ya descargadas o listas.');
        }

        // Si el estado es "descargada" pero tiene paquetes, regresamos a "lista" para re-descargar
        if (empty($solicitud->paquetes_ids)) {
            return back()->with('error', 'No hay paquetes guardados para re-importar. Haz una nueva solicitud.');
        }

        try {
            [$cerContents, $keyContents, $password] = $this->resolveCredentials($request);
            $service = $this->buildService($cerContents, $keyContents, $password);

            [$importadas, $duplicadas, $errores] = $this->importarPaquetes($solicitud, $service);

            $solicitud->update([
                'estado' => 'descargada',
                'facturas_importadas' => $solicitud->facturas_importadas + $importadas,
                'facturas_duplicadas' => $solicitud->facturas_duplicadas + $duplicadas,
                'mensaje_error' => $errores ? implode(' | ', array_slice($errores, 0, 5)) : null,
            ]);

            $msg = "Re-importación: {$importadas} facturas nuevas, {$duplicadas} ya existían.";
            if ($errores) {
                $msg .= ' Errores: '.implode(', ', array_slice($errores, 0, 3));
            }

            return redirect()->route('facturas.index', ['año' => $solicitud->fecha_inicio->year])
                ->with('success', $msg);

        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $this->mensaje($e, 'No pudimos conectar con el SAT. Intenta de nuevo en unos minutos.')]);
        }
    }

    /**
     * Descargar paquetes ZIP e importar XMLs a facturas.
     */
    public function descargar(Request $request, SatSolicitud $solicitud)
    {
        $this->checkOwner($solicitud);

        if ($solicitud->estado !== 'lista') {
            return back()->with('error', 'Esta solicitud no está lista para descarga.');
        }

        try {
            [$cerContents, $keyContents, $password] = $this->resolveCredentials($request);
            $service = $this->buildService($cerContents, $keyContents, $password);

            [$importadas, $duplicadas, $errores] = $this->importarPaquetes($solicitud, $service);

            $solicitud->update([
                'estado' => 'descargada',
                'facturas_importadas' => $importadas,
                'facturas_duplicadas' => $duplicadas,
                'mensaje_error' => $errores ? implode(' | ', $errores) : null,
            ]);

            $msg = "Importación completa: {$importadas} facturas nuevas, {$duplicadas} duplicadas omitidas.";
            if ($errores) {
                $msg .= ' Errores: '.implode(', ', array_slice($errores, 0, 3));
            }

            return redirect()->route('facturas.index')->with('success', $msg);

        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $this->mensaje($e, 'No pudimos descargar del SAT. Intenta de nuevo en unos minutos.')]);
        }
    }

    /**
     * Descarga los paquetes ZIP del SAT e importa los XMLs a la tabla facturas.
     * Retorna [$importadas, $duplicadas, $errores].
     */
    private function importarPaquetes(SatSolicitud $solicitud, Service $service): array
    {
        $parser = new FacturaSATParser;
        $importadas = 0;
        $duplicadas = 0;
        $errores = [];

        foreach ($solicitud->paquetes_ids as $packageId) {
            $downloadResult = $service->download($packageId);

            if (! $downloadResult->getStatus()->isAccepted()) {
                $errores[] = "Paquete {$packageId}: ".$downloadResult->getStatus()->getMessage();

                continue;
            }

            $tmpZip = tempnam(sys_get_temp_dir(), 'sat_').'.zip';
            file_put_contents($tmpZip, $downloadResult->getPackageContent());

            $zip = new ZipArchive;
            if ($zip->open($tmpZip) !== true) {
                $errores[] = "No se pudo abrir el paquete {$packageId}";
                @unlink($tmpZip);

                continue;
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                if (! str_ends_with(strtolower($filename), '.xml')) {
                    continue;
                }

                $xmlContent = $zip->getFromIndex($i);

                try {
                    $datos = $parser->parse($xmlContent, pathinfo($filename, PATHINFO_FILENAME));
                } catch (\Exception $e) {
                    $errores[] = "{$filename}: ".$e->getMessage();

                    continue;
                }

                $xmlPath = 'facturas/xml/'.$datos['uuid'].'.xml';
                $existente = Factura::where('uuid', $datos['uuid'])->first();

                if ($existente) {
                    // Facturas importadas sin su XML (p. ej. migradas de otro sistema) lo recuperan aquí
                    if ($existente->user_id === $solicitud->user_id && ! Storage::disk('local')->exists($xmlPath)) {
                        Storage::disk('local')->put($xmlPath, $xmlContent);
                        $existente->update(['xml_path' => $xmlPath]);
                    }
                    $duplicadas++;

                    continue;
                }

                Storage::disk('local')->put($xmlPath, $xmlContent);

                Factura::create(array_merge($datos, [
                    'tipo_factura' => $solicitud->tipo_factura,
                    'es_deducible' => ! Factura::noDeducibleEnElMes($datos['uso_cfdi'] ?? null),
                    'xml_path' => $xmlPath,
                    'user_id' => $solicitud->user_id,
                ]));

                $importadas++;
            }

            $zip->close();
            @unlink($tmpZip);
        }

        return [$importadas, $duplicadas, $errores];
    }

    // -------------------------------------------------------------------------

    /**
     * Resuelve las credenciales: usa las guardadas o las que vienen en el request.
     * Devuelve [$cerContents, $keyContents, $password].
     */
    private function resolveCredentials(Request $request): array
    {
        $credencial = SatCredencial::where('user_id', Auth::id())->first();

        if ($credencial) {
            // Usar las guardadas; pero si suben archivos nuevos, los combinamos
            $cerContents = $request->hasFile('cer_file')
                ? $request->file('cer_file')->get()
                : $credencial->getCerContents();

            $keyContents = $request->hasFile('key_file')
                ? $request->file('key_file')->get()
                : $credencial->getKeyContents();

            $password = $request->filled('key_password')
                ? $request->key_password
                : $credencial->getPassword();

            return [$cerContents, $keyContents, $password];
        }

        // Sin credenciales guardadas: los archivos son obligatorios
        $request->validate([
            'cer_file' => 'required|file|max:512',
            'key_file' => 'required|file|max:512',
            'key_password' => 'required|string',
        ]);

        return [
            $request->file('cer_file')->get(),
            $request->file('key_file')->get(),
            $request->key_password,
        ];
    }

    /**
     * Guarda las credenciales si el usuario marcó "guardar".
     */
    private function maybeSaveCredentials(Request $request, string $cer, string $key, string $password): void
    {
        if ($request->boolean('guardar_credencial')) {
            rescue(fn () => $this->guardarEfirma($cer, $key, $password)); // no bloquea la solicitud
        }
    }

    /**
     * Valida la e.firma y la guarda cifrada en la base: nunca en disco.
     */
    private function guardarEfirma(string $cer, string $key, string $password): SatCredencial
    {
        if (! Fiel::create($cer, $key, $password)->isValid()) {
            throw new AvisoSat('La e.firma no es válida, está vencida o la contraseña es incorrecta.');
        }

        $cert = new Certificate($cer);
        $credencial = SatCredencial::updateOrCreate(['user_id' => Auth::id()], [
            'consentimiento_at' => now(),
            'consentimiento_ip' => request()->ip(),
            'rfc' => $cert->rfc(),
            'nombre' => $cert->legalName(),
            'cer' => $cer,
            'llave' => $key,
            'key_password_encrypted' => $password,
            'vigencia' => \Carbon\Carbon::instance($cert->validToDateTime())->toDateString(),
        ]);
        AuditLog::record('efirma_guardada');
        AvisoSeguridad::enviar(Auth::user(), __('Se guardó la e.firma del RFC :rfc en tu cuenta', ['rfc' => $credencial->rfc]));

        return $credencial;
    }

    /** Mensaje para la pantalla: el de un aviso propio, o uno general (el detalle va al log). */
    private function mensaje(\Throwable $e, string $general): string
    {
        if ($e instanceof AvisoSat) {
            return $e->getMessage();
        }
        report($e);

        return $general;
    }

    private function buildService(string $cerContents, string $keyContents, string $password): Service
    {
        $fiel = Fiel::create($cerContents, $keyContents, $password);

        if (! $fiel->isValid()) {
            throw new AvisoSat('La e.firma no es válida o está vencida.');
        }

        $requestBuilder = new FielRequestBuilder($fiel);
        $webClient = new GuzzleWebClient;

        return new Service($requestBuilder, $webClient);
    }

    /**
     * Elimina una solicitud del historial (no cancela en SAT).
     */
    public function eliminarSolicitud(SatSolicitud $solicitud)
    {
        $this->checkOwner($solicitud);
        $solicitud->delete();

        return redirect()->route('sat.index')->with('success', 'Solicitud eliminada del historial.');
    }

    private function checkOwner(SatSolicitud $solicitud): void
    {
        if ($solicitud->user_id !== Auth::id()) {
            abort(403);
        }
    }
}
