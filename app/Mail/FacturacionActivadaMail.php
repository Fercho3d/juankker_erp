<?php

namespace App\Mail;

use App\Models\PacCuenta;
use Illuminate\Mail\Mailable;

/** Al cliente: su facturación ya está activa. */
class FacturacionActivadaMail extends Mailable
{
    public function __construct(public PacCuenta $cuenta, public string $encargado)
    {
    }

    public function build()
    {
        $texto = __('Hola :nombre,', ['nombre' => $this->encargado])."\n\n"
            .__('La facturación de :rfc ya está activa en ERP Juancker. Tienes :n timbres disponibles.', ['rfc' => $this->cuenta->rfc, 'n' => number_format($this->cuenta->timbresRestantes())])."\n\n"
            .__('Ya puedes timbrar tus facturas aquí: :url', ['url' => route('cfdi.index')]);

        return $this->subject(__('Tu facturación ya está activa'))->text('emails.texto', ['texto' => $texto]);
    }
}
