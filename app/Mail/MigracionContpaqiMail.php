<?php

namespace App\Mail;

use App\Models\MigracionContpaqi;
use Illuminate\Mail\Mailable;

/** A soporte: un despacho mandó su respaldo de CONTPAQi para migrarlo. */
class MigracionContpaqiMail extends Mailable
{
    public function __construct(public MigracionContpaqi $m) {}

    public function build()
    {
        $m = $this->m;
        $texto = __('El despacho :o mandó un respaldo de CONTPAQi para migrar la contabilidad de :n (:rfc).', [
            'o' => $m->organization->name, 'n' => $m->contribuyente->razon_social, 'rfc' => $m->contribuyente->rfc])."\n\n"
            .__('Archivo').': '.$m->nombre_archivo.' ('.MigracionContpaqi::humano($m->tamano).', '.$m->tipo.")\n"
            .__('Lo mandó').': '.($m->user?->name ?? '—').' <'.($m->user?->email ?? '—').">\n"
            .($m->comentario ? __('Comentario').': '.$m->comentario."\n" : '')
            ."\n".__('Descárgalo y lleva el seguimiento aquí: :url', ['url' => route('superadmin.contpaqi')])."\n"
            .__('El procedimiento está en docs/contpaqi-bak.md.');

        $correo = $this->subject(__('Migración de CONTPAQi: :rfc', ['rfc' => $m->contribuyente->rfc]))->text('emails.texto', ['texto' => $texto]);

        return $m->user?->email ? $correo->replyTo($m->user->email, $m->user->name) : $correo;
    }
}
