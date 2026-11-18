<?php

namespace App\Mail;

use App\Models\Lead;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso interno: un prospecto contestó en persona (no una respuesta automática).
 */
class RespuestaProspectoMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Lead $lead, public string $de, public string $asunto, public string $texto)
    {
    }

    public function build()
    {
        return $this->subject('Contestó un prospecto: '.($this->lead->empresa ?: $this->lead->nombre))
            ->view('emails.respuesta-prospecto');
    }
}
