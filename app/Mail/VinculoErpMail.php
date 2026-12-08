<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;

/** Invitación y avisos de la conexión entre un despacho y el ERP de su cliente. */
class VinculoErpMail extends Mailable
{
    public function __construct(public string $asunto, public string $texto, public ?User $responderA = null) {}

    public function build()
    {
        $correo = $this->subject($this->asunto)->text('emails.texto', ['texto' => $this->texto]);

        return $this->responderA ? $correo->replyTo($this->responderA->email, $this->responderA->name) : $correo;
    }
}
