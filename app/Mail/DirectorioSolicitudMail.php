<?php

namespace App\Mail;

use App\Models\DirectorioSolicitud;
use Illuminate\Mail\Mailable;

/** A soporte: alguien pidió quitar o corregir un despacho del directorio. */
class DirectorioSolicitudMail extends Mailable
{
    public function __construct(public DirectorioSolicitud $s) {}

    public function build()
    {
        $s = $this->s;
        $d = $s->directorioDespacho;
        $texto = 'Nueva solicitud de baja del directorio de contadores.'."\n\n"
            .'Despacho: '.$s->despacho.' (#'.$s->directorio_despacho_id.')'.($d ? ' · '.$d->municipio.', '.$d->estado : '')."\n"
            .'Pide: '.(DirectorioSolicitud::TIPOS[$s->tipo] ?? $s->tipo)."\n"
            .'Motivo: '.(DirectorioSolicitud::MOTIVOS[$s->motivo] ?? $s->motivo).($s->motivo_detalle ? ' — '.$s->motivo_detalle : '')."\n"
            .'Solicitante: '.$s->solicitante_nombre.' <'.$s->solicitante_correo.">\n\n"
            .'Revísala en '.route('superadmin.directorio')."\n"
            .'Si nadie la atiende, se aplica sola el '.$s->vence()->format('d/m/Y').' ('.DirectorioSolicitud::DIAS_HABILES.' días hábiles, como promete el aviso de privacidad).';

        return $this->subject('Baja del directorio: '.$s->despacho)->text('emails.texto', ['texto' => $texto])
            ->replyTo($s->solicitante_correo, $s->solicitante_nombre);
    }
}
