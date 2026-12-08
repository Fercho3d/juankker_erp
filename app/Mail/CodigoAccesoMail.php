<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Código de un solo uso para entrar sin contraseña. */
class CodigoAccesoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $codigo, public int $minutos) {}

    public function build()
    {
        return $this->subject(__('Tu código para entrar: :c', ['c' => $this->codigo]))->view('emails.codigo-acceso');
    }
}
