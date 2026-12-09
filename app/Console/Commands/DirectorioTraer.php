<?php

namespace App\Console\Commands;

use App\Models\DirectorioDespacho;
use App\Support\Herramientas\Directorio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Llena el directorio de contadores con todos los despachos del país que tiene
 * el DENUE (clases 541211 y 541219, todos los tamaños), estado por estado. Lo
 * que ya no aparece en un estado que se leyó completo se borra (cerró). Nunca
 * guarda correo ni teléfono.
 */
class DirectorioTraer extends Command
{
    protected $signature = 'directorio:traer {--entidad=* : Sólo estos estados (01 a 32); sin ella, todo el país}';

    protected $description = 'Trae del DENUE los despachos contables de todo México al directorio público';

    public const CLASES = ['541211', '541219'];

    private const LOTE = 5000;

    /** Claves de los que pidieron borrar sus datos: se quedan como están. */
    private array $eliminados = [];

    public function handle(): int
    {
        $token = config('services.denue.token');
        if (! $token) {
            $this->error('Falta DENUE_TOKEN en .env.');

            return self::FAILURE;
        }

        $fallas = 0;
        $this->eliminados = DirectorioDespacho::whereNotNull('eliminado_at')->pluck('clee')->flip()->all();
        foreach ($this->option('entidad') ?: array_keys(Directorio::ENTIDADES) as $entidad) {
            $entidad = str_pad((string) $entidad, 2, '0', STR_PAD_LEFT);
            if (! isset(Directorio::ENTIDADES[$entidad])) {
                $this->error("No existe la entidad {$entidad}.");
                $fallas++;

                continue;
            }
            $inicio = now();
            $n = $this->entidad($entidad, $token);
            if ($n === null) {
                $this->warn(Directorio::ENTIDADES[$entidad].': el DENUE no respondió; se dejó lo que había.');
                $fallas++;

                continue;
            }
            $cerrados = DirectorioDespacho::where('entidad', $entidad)->whereNull('eliminado_at')->where(fn ($q) => $q->whereNull('visto_at')->orWhere('visto_at', '<', $inicio))->delete();
            $this->info(Directorio::ENTIDADES[$entidad].": {$n} despachos".($cerrados ? ", {$cerrados} ya no están" : '').'.');
        }
        Directorio::olvidar();

        return $fallas ? self::FAILURE : self::SUCCESS;
    }

    /** Guarda los de un estado; null si alguna página no llegó (para no borrar de más). */
    private function entidad(string $entidad, string $token): ?int
    {
        $n = 0;
        foreach (self::CLASES as $clase) {
            $actividad = implode('/', [substr($clase, 0, 2), substr($clase, 0, 3), substr($clase, 0, 4), $clase]);
            foreach (range(1, 7) as $estrato) {
                for ($desde = 1; ; $desde += self::LOTE) {
                    $filas = $this->pagina("https://www.inegi.org.mx/app/api/denue/v1/consulta/BuscarAreaActEstr/{$entidad}/0/0/0/0/{$actividad}/0/{$desde}/"
                        .($desde + self::LOTE - 1)."/0/{$estrato}/{$token}");
                    if ($filas === null) {
                        return null;
                    }
                    foreach ($filas as $r) {
                        $n += $this->guardar($entidad, $r) ? 1 : 0;
                    }
                    if (count($filas) < self::LOTE) {
                        break;
                    }
                }
            }
        }

        return $n;
    }

    private function guardar(string $entidad, array $r): bool
    {
        $clee = trim((string) ($r['CLEE'] ?? ''));
        $municipio = trim(explode(',', (string) ($r['Ubicacion'] ?? ''))[1] ?? '');
        if ($clee === '' || $municipio === '' || trim((string) ($r['Nombre'] ?? '')) === '') {
            return false;
        }
        $cp = preg_match('/^\d{5}$/', trim((string) ($r['CP'] ?? ''))) ? trim($r['CP']) : null;
        $calle = trim(preg_replace('/\s+/', ' ', ($r['Tipo_vialidad'] ?? '').' '.($r['Calle'] ?? '').' '.($r['Num_Exterior'] ?? '')));
        $direccion = implode(', ', array_filter([$calle, trim((string) ($r['Colonia'] ?? '')), $cp]));
        $coordenada = fn ($v) => is_numeric($v) && (float) $v != 0.0 ? (float) $v : null;

        if (isset($this->eliminados[$clee])) {
            return false; // pidió que se borraran sus datos
        }
        DirectorioDespacho::updateOrCreate(['clee' => $clee], [
            'nombre' => mb_substr(trim($r['Nombre']), 0, 255), 'direccion' => $direccion !== '' ? mb_substr($direccion, 0, 255) : null,
            'cp' => $cp, 'municipio' => mb_substr($municipio, 0, 120), 'estado' => Directorio::ENTIDADES[$entidad],
            'entidad' => $entidad, 'latitud' => $coordenada($r['Latitud'] ?? null), 'longitud' => $coordenada($r['Longitud'] ?? null),
            'visto_at' => now(),
        ]);

        return true;
    }

    /** El DENUE contesta "No hay resultados." al terminar y a veces se cae: se reintenta. */
    private function pagina(string $url): ?array
    {
        for ($intento = 1; $intento <= 6; $intento++) {
            try {
                $respuesta = Http::timeout(180)->get($url);
                if (is_array($filas = $respuesta->json())) {
                    return $filas;
                }
                if (str_contains($respuesta->body(), 'No hay resultados')) {
                    return [];
                }
            } catch (\Throwable) {
                // Se reintenta abajo.
            }
            if (! app()->runningUnitTests()) {
                sleep($intento * 5);
            }
        }

        return null;
    }
}
