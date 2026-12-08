<?php

namespace App\Mail;

use App\Models\MigracionContpaqi;
use Illuminate\Mail\Mailable;

/** Al despacho: la migración de su respaldo de CONTPAQi terminó o no se pudo hacer. */
class MigracionContpaqiEstadoMail extends Mailable
{
    public function __construct(public MigracionContpaqi $m) {}

    public function build()
    {
        $m = $this->m;
        $terminada = $m->estado === 'terminada';
        $texto = ($terminada
            ? __('Terminamos de migrar la contabilidad de :n desde tu respaldo de CONTPAQi. Revisa el catálogo, los saldos y las pólizas:', ['n' => $m->contribuyente->razon_social])
            : __('No pudimos migrar la contabilidad de :n desde el respaldo que mandaste.', ['n' => $m->contribuyente->razon_social]))
            .($m->nota ? "\n\n".$m->nota : '')
            ."\n\n".route('despacho.show', [$m->contribuyente_id, 'ver' => 'catalogo'])."\n\n"
            .__('Borramos el archivo del respaldo a los :d días.', ['d' => MigracionContpaqi::DIAS_ARCHIVO]);

        return $this->subject($terminada ? __('Tu contabilidad de CONTPAQi ya está migrada') : __('Sobre tu respaldo de CONTPAQi'))
            ->text('emails.texto', ['texto' => $texto]);
    }
}
