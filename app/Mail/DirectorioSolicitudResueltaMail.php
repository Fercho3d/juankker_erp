<?php

namespace App\Mail;

use App\Models\DirectorioSolicitud;
use Illuminate\Mail\Mailable;

/** Al solicitante: cómo se resolvió su solicitud de baja del directorio. */
class DirectorioSolicitudResueltaMail extends Mailable
{
    public function __construct(public DirectorioSolicitud $s) {}

    public function build()
    {
        $s = $this->s;
        $resultado = match (true) {
            $s->estado === 'rechazada' => __('no procedió. Motivo: :m', ['m' => $s->resolucion]),
            $s->tipo === 'eliminar' => __('borramos sus datos y ya no aparece en el directorio.'),
            default => __('la ficha se ocultó y ya no aparece en el directorio.'),
        };
        $texto = __('Hola :n:', ['n' => $s->solicitante_nombre])."\n\n"
            .__('Atendimos tu solicitud sobre «:d» en el directorio de contadores de Juancker: :r', ['d' => $s->despacho, 'r' => $resultado])."\n\n"
            .__('Cualquier duda, responde a este correo o escríbenos a :c.', ['c' => config('legal.correo')])."\n\n"
            .'Juancker';

        return $this->subject(__('Tu solicitud sobre el directorio de contadores fue atendida'))->text('emails.texto', ['texto' => $texto])
            ->replyTo(config('legal.correo'));
    }
}
