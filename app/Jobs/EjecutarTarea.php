<?php

namespace App\Jobs;

use App\Mail\ResultadoTareaMail;
use App\Models\TareaEjecucion;
use App\Support\Ia\Agente;
use App\Support\Tareas\Programador;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Una ejecución de una tarea programada, en la cola `tareas`. */
class EjecutarTarea implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public readonly int $ejecucionId)
    {
    }

    public function handle(Agente $agente): void
    {
        $ejecucion = TareaEjecucion::with('tarea.user.organization')->find($this->ejecucionId);
        $tarea = $ejecucion?->tarea;
        if (! $tarea || ! $tarea->user?->activo) {
            $ejecucion?->update(['estado' => 'error', 'resultado' => json_encode('El usuario de la tarea ya no está activo.'), 'termino_at' => now()]);

            return;
        }
        $user = $tarea->user;
        Auth::setUser($user);
        $ejecucion->update(['estado' => 'corriendo', 'empezo_at' => now()]);

        try {
            [$resultado, $error, $costo] = match ($tarea->tipo) {
                'reporte' => [...Programador::reporte($user, $tarea), null],
                'recordatorio' => [$tarea->instrucciones, false, null],
                'ia' => (function () use ($agente, $user, $tarea, $ejecucion) {
                    $r = $agente->correr($user, [['role' => 'user', 'content' => $tarea->instrucciones]], true, 'tarea:'.$ejecucion->id);

                    return [$r['texto'], $r['error'] !== null, $r['costo']];
                })(),
            };
        } catch (Throwable $e) {
            report($e);
            [$resultado, $error, $costo] = ['Falló la tarea; el detalle quedó en el log del servidor.', true, null];
        }

        $ejecucion->update([
            'estado' => $error ? 'error' : 'ok',
            'resultado' => json_encode($resultado, JSON_UNESCAPED_UNICODE),
            'costo' => $costo,
            'termino_at' => now(),
        ]);

        if ($tarea->avisar_correo && $user->email) {
            rescue(fn () => Mail::to($user->email)->send(new ResultadoTareaMail($ejecucion->fresh('tarea'))), null, true);
        }
    }

    public function failed(Throwable $e): void
    {
        TareaEjecucion::whereKey($this->ejecucionId)->where('estado', '!=', 'ok')
            ->update(['estado' => 'error', 'resultado' => json_encode('La tarea se detuvo: '.$e->getMessage()), 'termino_at' => now()]);
    }
}
