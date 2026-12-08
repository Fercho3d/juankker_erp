<?php

namespace App\Http\Controllers;

use App\Mail\MigracionContpaqiMail;
use App\Models\BitacoraContable;
use App\Models\MigracionContpaqi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * El despacho manda el respaldo (.bak) de CONTPAQi para que soporte haga la
 * migración. Se sube en partes de 5 MB (el servidor no acepta archivos
 * grandes de una vez) y se arma en el disco local.
 */
class DespachoContpaqiBakController extends Controller
{
    public function iniciar(Request $request, int $contribuyente): JsonResponse
    {
        $c = DespachoController::contribuyente($contribuyente);
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:200', 'regex:/\.('.implode('|', MigracionContpaqi::EXTENSIONES).')$/i'],
            'tamano' => ['required', 'integer', 'min:1', 'max:'.MigracionContpaqi::TOPE_BYTES],
            'comentario' => ['nullable', 'string', 'max:1000'],
            'acepto' => ['accepted'],
        ], [
            'nombre.regex' => __('Sube el respaldo .bak de CONTPAQi (o comprimido en .zip, .7z o .rar).'),
            'tamano.max' => __('El respaldo pasa de 2 GB: comprímelo en .zip o .7z.'),
            'acepto.accepted' => __('Necesitamos tu autorización para usar el respaldo en la migración.'),
        ]);
        if (MigracionContpaqi::where('contribuyente_id', $c->id)->whereIn('estado', ['recibida', 'en_proceso'])->exists()) {
            return response()->json(['message' => __('Ya hay un respaldo de este RFC en migración. Espera a que termine o cancélalo.')], 422);
        }
        // Una subida que se quedó a medias se descarta
        MigracionContpaqi::where('contribuyente_id', $c->id)->where('estado', 'subiendo')->get()->each(fn ($m) => $this->descartar($m));

        $m = MigracionContpaqi::create([
            'organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'user_id' => $request->user()->id,
            'nombre_archivo' => basename($datos['nombre']), 'tamano' => $datos['tamano'], 'ruta' => '',
            'comentario' => $datos['comentario'] ?? null, 'consentimiento_at' => now(), 'consentimiento_ip' => $request->ip(),
        ]);
        $m->update(['ruta' => "contpaqi/{$c->organization_id}/{$m->id}.respaldo"]);
        Storage::disk('local')->put($m->ruta, '');

        return response()->json(['id' => $m->id, 'parte' => MigracionContpaqi::PARTE_BYTES,
            'parte_url' => route('despacho.contpaqi.bak.parte', [$c->id, $m->id]), 'listo_url' => route('despacho.contpaqi.bak.listo', [$c->id, $m->id])]);
    }

    public function parte(Request $request, int $contribuyente, int $migracion): JsonResponse
    {
        $m = $this->migracion($contribuyente, $migracion, 'subiendo');
        $request->validate([
            'indice' => ['required', 'integer', 'min:0'],
            'parte' => ['required', 'file', 'max:'.(MigracionContpaqi::PARTE_BYTES / 1024 + 1)],
        ]);
        $esperada = intdiv($m->recibido, MigracionContpaqi::PARTE_BYTES);
        $indice = (int) $request->input('indice');
        if ($indice < $esperada) {
            return response()->json(['recibido' => $m->recibido]); // reintento de una parte que ya llegó
        }
        if ($indice > $esperada) {
            return response()->json(['message' => __('Falta una parte del archivo: vuelve a intentarlo.'), 'recibido' => $m->recibido], 409);
        }
        $tam = $request->file('parte')->getSize();
        $ultima = $m->recibido + $tam >= $m->tamano;
        if ($m->recibido + $tam > $m->tamano || (! $ultima && $tam !== MigracionContpaqi::PARTE_BYTES)) {
            $this->descartar($m);

            return response()->json(['message' => __('El archivo cambió mientras se subía: vuelve a empezar.')], 422);
        }
        $destino = fopen(Storage::disk('local')->path($m->ruta), 'ab');
        $origen = fopen($request->file('parte')->getRealPath(), 'rb');
        stream_copy_to_stream($origen, $destino);
        fclose($origen);
        fclose($destino);
        $m->increment('recibido', $tam);

        return response()->json(['recibido' => $m->recibido]);
    }

    public function listo(Request $request, int $contribuyente, int $migracion): JsonResponse
    {
        $m = $this->migracion($contribuyente, $migracion, 'subiendo');
        $ruta = Storage::disk('local')->path($m->ruta);
        clearstatcache(true, $ruta);
        if ($m->recibido !== $m->tamano || filesize($ruta) !== $m->tamano) {
            return response()->json(['message' => __('El archivo no llegó completo: vuelve a subirlo.')], 422);
        }
        $f = fopen($ruta, 'rb');
        $tipo = MigracionContpaqi::detectarTipo((string) fread($f, 8));
        fclose($f);
        $m->update(['estado' => 'recibida', 'tipo' => $tipo]);

        $mensaje = __('Recibimos el respaldo :a (:t). Te avisamos por correo cuando la contabilidad esté migrada.', ['a' => $m->nombre_archivo, 't' => MigracionContpaqi::humano($m->tamano)]);
        BitacoraContable::create(['organization_id' => $m->organization_id, 'contribuyente_id' => $m->contribuyente_id, 'user_id' => $request->user()->id,
            'accion' => 'despacho.contpaqi.bak.listo', 'detalle' => $mensaje, 'ip' => $request->ip()]);
        try {
            Mail::to(config('legal.correo'))->send(new MigracionContpaqiMail($m));
        } catch (Throwable $e) {
            Log::error('Aviso de migración CONTPAQi no enviado', ['migracion' => $m->id, 'error' => $e->getMessage()]);
        }
        session()->flash('status', $mensaje);

        return response()->json(['url' => route('despacho.show', [$m->contribuyente_id, 'ver' => 'catalogo'])]);
    }

    public function cancelar(int $contribuyente, int $migracion)
    {
        $m = $this->migracion($contribuyente, $migracion, ['subiendo', 'recibida']);
        $this->descartar($m);

        return back()->with('status', __('Cancelaste la migración de :a y borramos el archivo.', ['a' => $m->nombre_archivo]));
    }

    /** @param string|list<string> $estados */
    private function migracion(int $contribuyente, int $migracion, string|array $estados): MigracionContpaqi
    {
        $c = DespachoController::contribuyente($contribuyente);

        return MigracionContpaqi::where('contribuyente_id', $c->id)->whereIn('estado', (array) $estados)->findOrFail($migracion);
    }

    private function descartar(MigracionContpaqi $m): void
    {
        Storage::disk('local')->delete($m->ruta);
        $m->delete();
    }
}
