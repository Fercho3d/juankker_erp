<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Resumen de pendientes del despacho: declaraciones por presentar y alertas de cada cliente. */
class ResumenDespachoMail extends Mailable
{
    /** @param  Collection<int, array{contribuyente: \App\Models\Contribuyente, declaracion: ?\App\Models\DeclaracionDespacho, alertas: array}>  $clientes */
    public function __construct(public User $user, public Collection $clientes, public int $ejercicio, public int $periodo, public Carbon $vence) {}

    public function build()
    {
        $faltan = $this->clientes->whereNull('declaracion')->count();

        return $this->subject($faltan
            ? ($faltan === 1 ? 'Falta 1 declaración del despacho' : "Faltan $faltan declaraciones del despacho").' · vencen el '.$this->vence->format('d/m')
            : 'Pendientes del despacho')
            ->view('emails.resumen-despacho');
    }
}
