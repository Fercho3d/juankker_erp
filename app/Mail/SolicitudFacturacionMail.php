<?php

namespace App\Mail;

use App\Models\PacSolicitud;
use Illuminate\Mail\Mailable;

/** A soporte: una empresa pidió activar su facturación, con los datos para el PAC. */
class SolicitudFacturacionMail extends Mailable
{
    public function __construct(public PacSolicitud $solicitud)
    {
    }

    public function build()
    {
        $s = $this->solicitud;
        $texto = __('La empresa :empresa pidió activar su facturación. Datos para darla de alta con el PAC:', ['empresa' => $s->organization->name])."\n\n"
            .'RFC: '.$s->rfc."\n".__('Razón social').': '.$s->razon_social."\n".__('Correo electrónico').': '.$s->correo."\n"
            .__('Teléfono').': '.$s->telefono."\n".__('Persona encargada').': '.$s->encargado."\n\n"
            .__('Cuando la des de alta, habilítala aquí: :url', ['url' => route('superadmin.timbrado', $s->organization_id)]);

        return $this->subject(__('Solicitud de facturación: :rfc', ['rfc' => $s->rfc]))->replyTo($s->correo, $s->encargado)
            ->text('emails.texto', ['texto' => $texto]);
    }
}
