<?php

namespace App\Mail;

use App\Models\TareaEjecucion;
use Illuminate\Mail\Mailable;

/** Al usuario: lo que dio una tarea programada (reporte, recordatorio o IA). */
class ResultadoTareaMail extends Mailable
{
    public function __construct(public TareaEjecucion $ejecucion)
    {
    }

    public function build()
    {
        $tarea = $this->ejecucion->tarea;
        $prefijo = $this->ejecucion->estado === 'error' ? __('No se pudo') : ($tarea->tipo === 'recordatorio' ? __('Recordatorio') : __('Tarea'));

        return $this->subject($prefijo.': '.$tarea->nombre)
            ->view('emails.resultado-tarea', ['ejecucion' => $this->ejecucion, 'tarea' => $tarea, 'datos' => json_decode((string) $this->ejecucion->resultado, true)]);
    }
}
