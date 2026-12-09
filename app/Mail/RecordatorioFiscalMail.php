<?php

namespace App\Mail;

use App\Models\RecordatorioFiscal;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Calendario fiscal por correo: sin $confirmar es el del mes (con sus
 * obligaciones); con $confirmar, el que pide confirmar la suscripción.
 */
class RecordatorioFiscalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public RecordatorioFiscal $recordatorio, public ?array $obligaciones = null,
        public ?string $confirmar = null, public ?string $mes = null) {}

    public function headers(): Headers
    {
        return new Headers(text: $this->confirmar ? [] : [
            'List-Unsubscribe' => '<'.route('herramientas.recordatorio.baja', $this->recordatorio->token_baja).'>',
        ]);
    }

    public function build()
    {
        return $this->subject($this->confirmar ? __('Confirma tu calendario fiscal') : __('Lo que vence en :mes', ['mes' => $this->mes]))
            ->view('emails.recordatorio-fiscal', ['baja' => route('herramientas.recordatorio.baja', $this->recordatorio->token_baja)]);
    }
}
