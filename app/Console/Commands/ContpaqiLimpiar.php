<?php

namespace App\Console\Commands;

use App\Models\MigracionContpaqi;
use Illuminate\Console\Command;

/** Borra los respaldos de CONTPAQi ya migrados (o rechazados) y las subidas abandonadas. */
class ContpaqiLimpiar extends Command
{
    protected $signature = 'contpaqi:limpiar';

    protected $description = 'Borra los respaldos de CONTPAQi a los 30 días de cerrar la migración y las subidas que quedaron a medias';

    public function handle(): int
    {
        $n = 0;
        MigracionContpaqi::whereIn('estado', ['terminada', 'rechazada'])->whereNull('archivo_borrado_at')
            ->where('terminada_at', '<', now()->subDays(MigracionContpaqi::DIAS_ARCHIVO))
            ->each(function (MigracionContpaqi $m) use (&$n) {
                $m->borrarArchivo();
                $n++;
            });
        MigracionContpaqi::where('estado', 'subiendo')->where('updated_at', '<', now()->subDays(2))
            ->each(function (MigracionContpaqi $m) use (&$n) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($m->ruta);
                $m->delete();
                $n++;
            });
        $this->info("Respaldos borrados: $n");

        return self::SUCCESS;
    }
}
