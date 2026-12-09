<?php

namespace App\Models;

use App\Mail\DirectorioSolicitudResueltaMail;
use App\Support\Herramientas\CalendarioFiscal;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Mail;

/**
 * Solicitud de baja del directorio de contadores (derechos ARCO de la LFPDPPP):
 * ocultar la ficha o eliminar sus datos. Se conserva como acuse. Si nadie la
 * atiende en DIAS_HABILES (lo que promete el aviso de privacidad), se aplica sola.
 */
class DirectorioSolicitud extends Model
{
    protected $table = 'directorio_solicitudes';

    public const DIAS_HABILES = 2;

    public const TIPOS = ['ocultar' => 'Ocultar la ficha', 'eliminar' => 'Eliminar sus datos'];

    /** Motivos del formulario público. */
    public const MOTIVOS = [
        'no_aparecer' => 'Soy el titular y no quiero aparecer',
        'cerrado' => 'El despacho cerró o ya no existe',
        'incorrectos' => 'Los datos están mal (nombre o domicilio)',
        'datos_ajenos' => 'El domicilio es mío, no del despacho',
        'otro' => 'Otro / prefiero no decir',
    ];

    protected $guarded = ['id'];

    protected $casts = ['resuelta_at' => 'datetime'];

    public function directorioDespacho(): BelongsTo
    {
        return $this->belongsTo(DirectorioDespacho::class);
    }

    public function scopePendientes($q)
    {
        return $q->where('estado', 'pendiente');
    }

    /** Fecha límite: DIAS_HABILES días hábiles después de recibirla (sin fines de semana ni días inhábiles). */
    public function vence(): Carbon
    {
        $dia = $this->created_at->copy()->timezone('America/Mexico_City');
        for ($n = 0; $n < self::DIAS_HABILES;) {
            $dia->addDay();
            if (! $dia->isWeekend() && ! CalendarioFiscal::esFestivo($dia)) {
                $n++;
            }
        }

        return $dia;
    }

    /** Oculta o elimina la ficha, cierra la solicitud y avisa al solicitante. */
    public function aplicar(string $tipo, string $resolucion): void
    {
        $this->directorioDespacho?->retirar($tipo === 'eliminar');
        $this->cerrar('aprobada', $resolucion, $tipo);
    }

    public function rechazar(string $resolucion): void
    {
        $this->cerrar('rechazada', $resolucion);
    }

    private function cerrar(string $estado, string $resolucion, ?string $tipo = null): void
    {
        $this->update(['estado' => $estado, 'resolucion' => $resolucion, 'resuelta_at' => now()] + ($tipo ? ['tipo' => $tipo] : []));
        \App\Support\Herramientas\Directorio::olvidar();
        try {
            Mail::to($this->solicitante_correo)->send(new DirectorioSolicitudResueltaMail($this));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
