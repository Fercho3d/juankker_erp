<?php

namespace App\Console\Commands;

use App\Models\MigracionContpaqi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Para soporte: qué trae un respaldo de CONTPAQi antes de restaurarlo
 * (tipo, tamaño, contenido del ZIP y, si es un .bak de SQL Server, el nombre
 * de la base que viene en el encabezado). Ver docs/contpaqi-bak.md.
 */
class ContpaqiRespaldo extends Command
{
    protected $signature = 'contpaqi:respaldo {migracion : ID de la migración}';

    protected $description = 'Muestra qué trae un respaldo de CONTPAQi que mandó un despacho';

    public function handle(): int
    {
        $m = MigracionContpaqi::with(['organization', 'contribuyente'])->find($this->argument('migracion'));
        if (! $m || ! $m->tieneArchivo()) {
            $this->error('No existe esa migración o ya no tiene archivo.');

            return self::FAILURE;
        }
        $ruta = Storage::disk('local')->path($m->ruta);
        $this->line("Despacho: {$m->organization->name}");
        $this->line("Contribuyente: {$m->contribuyente->razon_social} ({$m->contribuyente->rfc})");
        $this->line("Archivo: {$m->nombre_archivo} — ".MigracionContpaqi::humano($m->tamano)." — tipo {$m->tipo} — estado {$m->estado}");
        $this->line("Ruta: $ruta");
        if ($m->comentario) {
            $this->line("Comentario: {$m->comentario}");
        }

        if ($m->tipo === 'zip') {
            $zip = new ZipArchive;
            if ($zip->open($ruta) === true) {
                $this->line('Contenido del ZIP:');
                for ($i = 0; $i < min($zip->numFiles, 50); $i++) {
                    $s = $zip->statIndex($i);
                    $this->line('  '.$s['name'].' ('.MigracionContpaqi::humano((int) $s['size']).')');
                }
                $zip->close();
            }
        } elseif ($m->tipo === 'sqlserver') {
            foreach (self::nombresEnEncabezado($ruta) as $nombre) {
                $this->line("En el encabezado: $nombre");
            }
        }

        return self::SUCCESS;
    }

    /**
     * Textos UTF-16 del primer MB del .bak (formato MTF): ahí vienen el
     * nombre de la base y el del servidor. Sirve para el RESTORE … WITH MOVE.
     *
     * @return list<string>
     */
    public static function nombresEnEncabezado(string $ruta): array
    {
        $f = fopen($ruta, 'rb');
        $bloque = (string) fread($f, 1024 * 1024);
        fclose($f);
        preg_match_all('/(?:[\x20-\x7E]\x00){4,}/', $bloque, $m);
        $textos = array_map(fn ($t) => str_replace("\x00", '', $t), $m[0]);

        return array_values(array_slice(array_unique($textos), 0, 15));
    }
}
