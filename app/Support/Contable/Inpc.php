<?php

namespace App\Support\Contable;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Índice Nacional de Precios al Consumidor por mes. Los históricos están en
 * config/inpc.php; los nuevos los baja `inpc:traer` del DOF, donde el INEGI
 * publica cada mes una nota "Índice nacional de precios al consumidor." (por
 * el día 10 del mes siguiente). La nota trae también el índice del mes
 * anterior: si no coincide con el que ya tenemos, no se guarda nada.
 */
class Inpc
{
    public const NOTAS = 'https://sidof.segob.gob.mx/dof/sidof/notas/%s';

    public const NOTA = 'https://sidof.segob.gob.mx/dof/sidof/notas/nota/%d';

    /** Hasta qué día del mes siguiente se busca la publicación. */
    public const DIA_LIMITE = 20;

    private const MESES = ['enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6,
        'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12];

    private static ?array $todos = null;

    /** @return array<string, float> 'AAAA-MM' => índice, en orden. */
    public static function todos(): array
    {
        if (self::$todos === null) {
            $guardados = Cache::remember('inpc:guardados', now()->addHour(), fn () => DB::table('inpc')->pluck('valor', 'periodo')
                ->map(fn ($v) => (float) $v)->all());
            self::$todos = array_merge(config('inpc', []), $guardados);
            ksort(self::$todos);
        }

        return self::$todos;
    }

    public static function ultimo(): ?string
    {
        return array_key_last(self::todos());
    }

    public static function olvidar(): void
    {
        self::$todos = null;
        Cache::forget('inpc:guardados');
    }

    /**
     * Busca en el DOF los meses que faltan (del siguiente al último que
     * tenemos en adelante). Devuelve lo que guardó: ['2026-11' => 147.9].
     */
    public static function traer(?Carbon $hoy = null): array
    {
        $hoy = ($hoy ?? now('America/Mexico_City'))->copy()->startOfDay();
        $nuevos = [];
        while ($ultimo = self::ultimo()) {
            $mes = Carbon::createFromFormat('!Y-m', $ultimo)->addMonth();
            $publicacion = $mes->copy()->addMonth();
            if ($publicacion->gt($hoy)) {
                break; // todavía no le toca salir
            }
            $hasta = $hoy->copy()->min($publicacion->copy()->day(self::DIA_LIMITE));
            $encontrado = self::buscar($mes, $publicacion, $hasta, $hoy);
            if ($encontrado === null) {
                if ($hoy->gt($publicacion->copy()->day(self::DIA_LIMITE))) {
                    Log::warning("El INPC de {$mes->format('m/Y')} no apareció en el DOF hasta el día ".self::DIA_LIMITE.'; agrégalo a mano en config/inpc.php.');
                }

                break;
            }
            $nuevos[$mes->format('Y-m')] = $encontrado;
        }

        return $nuevos;
    }

    /** Recorre los diarios hábiles de `$desde` a `$hasta`; un día ya pasado sin la nota no se vuelve a consultar. */
    private static function buscar(Carbon $mes, Carbon $desde, Carbon $hasta, Carbon $hoy): ?float
    {
        for ($dia = $desde->copy(); $dia->lte($hasta); $dia->addDay()) {
            $llave = 'inpc:revisado:'.$dia->toDateString();
            if ($dia->isWeekend() || Cache::has($llave)) {
                continue;
            }
            $nota = self::notaDelDia($dia);
            if ($nota === null) {
                if ($dia->lt($hoy)) {
                    Cache::put($llave, true, now()->addDays(45));
                }

                continue;
            }
            $valor = self::leer($nota, $mes);
            DB::table('inpc')->upsert([[
                'periodo' => $mes->format('Y-m'), 'valor' => $valor, 'nota_dof' => $nota, 'publicado_el' => $dia->toDateString(),
                'created_at' => now(), 'updated_at' => now(),
            ]], ['periodo'], ['valor', 'nota_dof', 'publicado_el', 'updated_at']);
            self::olvidar();
            Log::info("INPC {$mes->format('Y-m')} = {$valor} (DOF {$dia->format('d/m/Y')}, nota {$nota})");

            return $valor;
        }

        return null;
    }

    /** Clave de la nota del INPC en el diario de ese día, si la hay. */
    private static function notaDelDia(Carbon $dia): ?int
    {
        $r = Http::timeout(15)->retry(2, 500, throw: false)->get(sprintf(self::NOTAS, $dia->format('d-m-Y')));
        if (! $r->successful()) {
            throw new RuntimeException("El DOF no contestó para el {$dia->format('d/m/Y')} (HTTP {$r->status()}).");
        }
        $notas = collect(['NotasMatutinas', 'NotasVespertinas', 'NotasExtraordinarias'])->flatMap(fn ($k) => $r->json($k) ?? []);
        $nota = $notas->first(fn ($n) => self::esLaNota((string) ($n['titulo'] ?? '')));

        return $nota ? (int) $nota['codNota'] : null;
    }

    /** Sólo la nota del índice (no "Encadenamiento de productos del índice…" ni las quincenales). */
    private static function esLaNota(string $titulo): bool
    {
        return (bool) preg_match('/^\s*[íi]ndice nacional de precios al consumidor\.?\s*$/iu', $titulo);
    }

    /** El índice del mes, revisado contra el del mes anterior que ya tenemos. */
    private static function leer(int $nota, Carbon $mes): float
    {
        $html = (string) Http::timeout(15)->retry(2, 500)->get(sprintf(self::NOTA, $nota))->json('Nota.cadenaContenido');
        $texto = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (! preg_match('/Consumidor del mes de (\p{L}+) de (\d{4}) es (\d+\.\d+)/u', $texto, $m)
            || (self::MESES[mb_strtolower($m[1])] ?? 0) !== $mes->month || (int) $m[2] !== $mes->year) {
            throw new RuntimeException("La nota {$nota} del DOF no trae el INPC de {$mes->format('m/Y')}.");
        }
        $anterior = $mes->copy()->subMonth()->format('Y-m');
        if (preg_match('/que fue de (\d+\.\d+)/u', $texto, $a) && abs((float) $a[1] - (self::todos()[$anterior] ?? 0)) > 0.0005) {
            throw new RuntimeException("La nota {$nota} dice que el INPC de {$anterior} fue {$a[1]}, pero tenemos ".(self::todos()[$anterior] ?? '—').'.');
        }

        return (float) $m[3];
    }
}
