<?php

namespace App\Mail;

use App\Models\PortalAcceso;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Enlace de entrada al portal del cliente (o la invitación del despacho, con su primer enlace). */
class PortalEnlaceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $enlace, public ?PortalAcceso $invitacion, public int $vigencia) {}

    public function build()
    {
        $despacho = $this->invitacion?->organization?->name;

        return $this->subject($this->invitacion
            ? __(':d te dio acceso a tu contabilidad', ['d' => $despacho])
            : __('Tu enlace para entrar al portal de tu contabilidad'))
            ->view('emails.portal-enlace', ['despacho' => $despacho]);
    }
}
