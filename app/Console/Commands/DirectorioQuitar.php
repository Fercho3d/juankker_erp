<?php

namespace App\Console\Commands;

use App\Models\DirectorioDespacho;
use App\Support\Herramientas\Directorio;
use Illuminate\Console\Command;

/**
 * Saca un despacho del directorio público (lo pidió por correo); con --regresar
 * lo vuelve a mostrar. Con un nombre en vez del número, lista los que coinciden.
 * Queda oculto aunque `directorio:traer` lo vuelva a leer del DENUE.
 */
class DirectorioQuitar extends Command
{
    protected $signature = 'directorio:quitar {despacho : Número del despacho, o parte de su nombre para buscarlo} {--regresar}';

    protected $description = 'Quita (o regresa) un despacho del directorio público de contadores';

    public function handle(): int
    {
        $busqueda = trim((string) $this->argument('despacho'));
        if (! ctype_digit($busqueda)) {
            $encontrados = DirectorioDespacho::where('nombre', 'like', '%'.$busqueda.'%')->orderBy('nombre')->limit(30)
                ->get(['id', 'nombre', 'direccion', 'municipio', 'estado', 'oculto_at']);
            $this->table(['Número', 'Nombre', 'Domicilio', 'Municipio', 'Estado', 'Oculto'], $encontrados->map(fn ($d) => [
                $d->id, $d->nombre, $d->direccion, $d->municipio, $d->estado, $d->oculto_at ? 'sí' : '',
            ]));
            $this->line('Vuelve a correrlo con el número.');

            return $encontrados->isEmpty() ? self::FAILURE : self::SUCCESS;
        }

        $despacho = DirectorioDespacho::find((int) $busqueda);
        if (! $despacho) {
            $this->error('Ese número no es de un despacho del directorio.');

            return self::FAILURE;
        }
        $despacho->update(['oculto_at' => $this->option('regresar') ? null : now()]);
        Directorio::olvidar();
        $this->info(($this->option('regresar') ? 'Regresó: ' : 'Quitado: ').$despacho->nombre.' ('.$despacho->municipio.', '.$despacho->estado.')');

        return self::SUCCESS;
    }
}
