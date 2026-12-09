<?php

namespace App\Mail;

use App\Models\SolicitudCotizacion;
use Illuminate\Mail\Mailable;

/** A soporte: piden una cotización desde el sitio. Responder le llega al solicitante. */
class SolicitudCotizacionMail extends Mailable
{
    public function __construct(public SolicitudCotizacion $s) {}

    public function build()
    {
        $s = $this->s;
        $texto = 'Nueva solicitud de cotización: '.SolicitudCotizacion::TIPOS[$s->tipo]."\n\n"
            .'Nombre: '.$s->nombre."\n"
            .'Empresa: '.($s->empresa ?: '—')."\n"
            .'Correo: '.$s->correo."\n"
            .'Teléfono: '.($s->telefono ?: '—')."\n\n"
            .$s->mensaje."\n\n"
            .'Todas en '.route('superadmin.cotizaciones');

        return $this->subject(SolicitudCotizacion::TIPOS[$s->tipo].': '.($s->empresa ?: $s->nombre))
            ->text('emails.texto', ['texto' => $texto])->replyTo($s->correo, $s->nombre);
    }
}
