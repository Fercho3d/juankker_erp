<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Aviso al usuario de un cambio sensible en su cuenta (e.firma, dos pasos). */
class AvisoSeguridadMail extends Mailable
{
    use Queueable;

    public function __construct(public readonly string $texto) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Aviso de seguridad de tu cuenta'));
    }

    public function content(): Content
    {
        return new Content(text: 'emails.aviso-seguridad');
    }
}
