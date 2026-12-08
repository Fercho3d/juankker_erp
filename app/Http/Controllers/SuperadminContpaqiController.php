<?php

namespace App\Http\Controllers;

use App\Mail\MigracionContpaqiEstadoMail;
use App\Models\AuditLog;
use App\Models\MigracionContpaqi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

/** Respaldos de CONTPAQi que mandaron los despachos: descarga, seguimiento y aviso al terminar. */
class SuperadminContpaqiController extends Controller
{
    public function index()
    {
        return view('superadmin.contpaqi', [
            'migraciones' => MigracionContpaqi::with(['organization:id,name', 'contribuyente:id,rfc,razon_social', 'user:id,name,email'])
                ->where('estado', '!=', 'subiendo')
                ->orderByRaw("FIELD(estado, 'recibida', 'en_proceso', 'terminada', 'rechazada')")->latest()->limit(200)->get(),
        ]);
    }

    public function descargar(Request $request, MigracionContpaqi $migracion)
    {
        abort_unless($migracion->estado !== 'subiendo' && $migracion->tieneArchivo(), 404);
        $this->bitacora('contpaqi_respaldo_descargado', $migracion);

        return Storage::disk('local')->download($migracion->ruta, $migracion->nombre_archivo);
    }

    public function update(Request $request, MigracionContpaqi $migracion)
    {
        abort_if($migracion->estado === 'subiendo', 404);
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['recibida', 'en_proceso', 'terminada', 'rechazada'])],
            'nota' => ['nullable', 'string', 'max:2000'],
        ]);
        $cierra = in_array($datos['estado'], ['terminada', 'rechazada'], true) && $migracion->abierta();
        $migracion->update($datos + ($cierra ? ['terminada_at' => now()] : []));
        $this->bitacora('contpaqi_migracion_'.$datos['estado'], $migracion);
        if ($cierra && $migracion->user?->email) {
            try {
                Mail::to($migracion->user->email)->send(new MigracionContpaqiEstadoMail($migracion));
            } catch (Throwable $e) {
                Log::error('Aviso de migración CONTPAQi al despacho no enviado', ['migracion' => $migracion->id, 'error' => $e->getMessage()]);
            }
        }

        return back()->with('status', $cierra ? __('Guardado y avisamos al despacho por correo.') : __('Guardado.'));
    }

    public function borrarArchivo(MigracionContpaqi $migracion)
    {
        $migracion->borrarArchivo();
        $this->bitacora('contpaqi_respaldo_borrado', $migracion);

        return back()->with('status', __('Borramos el archivo del respaldo.'));
    }

    /** En la actividad de la empresa del respaldo, no en la del superadmin. */
    private function bitacora(string $accion, MigracionContpaqi $m): void
    {
        AuditLog::create(['organization_id' => $m->organization_id, 'user_id' => Auth::id(), 'action' => $accion,
            'subject_type' => $m->getMorphClass(), 'subject_id' => $m->id, 'ip' => request()->ip()]);
    }
}
