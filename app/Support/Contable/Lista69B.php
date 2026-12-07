<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Lista del artículo 69-B del CFF: contribuyentes que facturan operaciones
 * presuntamente inexistentes (EFOS). Se baja completa del SAT y se reemplaza.
 *
 * - Presunto: el SAT ya lo notificó; conviene no seguir operando con él.
 * - Definitivo: sus CFDI no tienen efectos fiscales; quien los dedujo tiene que
 *   acreditar que la operación existió o autocorregirse (no se deducen ni se
 *   acredita su IVA).
 * - Desvirtuado y sentencia favorable: salió de la lista; sólo se informa.
 */
class Lista69B
{
    /** La liga de "Datos abiertos → Contribuyentes publicados" (sat.gob.mx/minisitio/DatosAbiertos). */
    public const URL = 'https://wu1agsprosta001.blob.core.windows.net/agsc-publicaciones/Datos_abiertos/Documents_AGAFF/Listado_completo_69-B.csv';

    public const RIESGO = ['Presunto', 'Definitivo'];

    private const COLUMNAS = ['No', 'RFC', 'Nombre del Contribuyente', 'Situación del contribuyente'];

    /** Baja la lista y la reemplaza; regresa cuántos RFC quedaron. */
    public static function actualizar(?string $csv = null): int
    {
        $csv ??= self::descargar();
        $texto = mb_check_encoding($csv, 'UTF-8') ? $csv : mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        $lineas = fopen('php://temp', 'w+');
        fwrite($lineas, $texto);
        rewind($lineas);

        $actualizada = null;
        $encabezado = null;
        $filas = [];
        while (($r = fgetcsv($lineas)) !== false) {
            if ($encabezado === null) {
                if (array_slice(array_map('trim', $r), 0, 4) === self::COLUMNAS) {
                    $encabezado = $r;
                } elseif ($actualizada === null && preg_match('/actualizada al ([^;,.]+)/iu', (string) $r[0], $m)) {
                    $actualizada = trim($m[1]);
                }

                continue;
            }
            $rfc = strtoupper(trim((string) ($r[1] ?? '')));
            if (! preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/u', $rfc)) {
                continue;
            }
            $filas[$rfc] = ['rfc' => $rfc, 'nombre' => mb_substr(trim((string) $r[2]), 0, 300), 'situacion' => mb_substr(trim((string) $r[3]), 0, 30),
                'presunto_at' => self::fecha($r[5] ?? null), 'desvirtuado_at' => self::fecha($r[9] ?? null),
                'definitivo_at' => self::fecha($r[13] ?? null), 'sentencia_at' => self::fecha($r[17] ?? null)];
        }
        fclose($lineas);
        // Una descarga cortada o una página de error no debe vaciar la lista
        if (! $encabezado || count($filas) < 1000) {
            throw new RuntimeException('La lista 69-B no trae el formato esperado ('.count($filas).' RFC).');
        }

        DB::transaction(function () use ($filas, $actualizada) {
            DB::table('sat_lista_69b')->delete();
            foreach (array_chunk(array_values($filas), 1000) as $bloque) {
                DB::table('sat_lista_69b')->insert($bloque);
            }
            DB::table('sat_listas')->updateOrInsert(['lista' => '69b'],
                ['actualizada_al' => $actualizada, 'registros' => count($filas), 'descargada_at' => now()]);
        });

        return count($filas);
    }

    private static function descargar(): string
    {
        $r = Http::timeout(120)->retry(2, 5000)->get(self::URL);
        if (! $r->successful()) {
            throw new RuntimeException('El SAT no entregó la lista 69-B (HTTP '.$r->status().').');
        }

        return $r->body();
    }

    private static function fecha(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        return preg_match('#^\d{2}/\d{2}/\d{4}$#', $valor) ? Carbon::createFromFormat('d/m/Y', $valor)->toDateString() : null;
    }

    /** @return object{actualizada_al: ?string, registros: int, descargada_at: ?string}|null */
    public static function estado(): ?object
    {
        return DB::table('sat_listas')->where('lista', '69b')->first();
    }

    /**
     * RFC de la lista entre los dados, con su situación y fechas.
     *
     * @param  iterable<string>  $rfcs
     * @return Collection<string, object>
     */
    public static function buscar(iterable $rfcs): Collection
    {
        $rfcs = collect($rfcs)->filter()->map(fn ($r) => strtoupper($r))->unique()->values();

        return $rfcs->isEmpty() ? collect() : $rfcs->chunk(1000)
            ->flatMap(fn ($bloque) => DB::table('sat_lista_69b')->whereIn('rfc', $bloque->all())->get())->keyBy('rfc');
    }

    /**
     * Proveedores del contribuyente en la lista como presuntos o definitivos,
     * con las facturas que les recibió en el ejercicio.
     *
     * @return Collection<int, object{rfc: string, nombre: string, situacion: string, presunto_at: ?string, definitivo_at: ?string, cfdis: int, total: float}>
     */
    public static function proveedores(Contribuyente $c, int $ejercicio): Collection
    {
        return DB::table('cfdis_contables as x')->join('sat_lista_69b as l', 'l.rfc', '=', 'x.rfc_emisor')
            ->where('x.contribuyente_id', $c->id)->where('x.direccion', 'recibida')->where('x.tipo_comprobante', 'I')
            ->whereYear('x.fecha', $ejercicio)->whereIn('l.situacion', self::RIESGO)
            ->groupBy('l.rfc', 'l.nombre', 'l.situacion', 'l.presunto_at', 'l.definitivo_at')
            ->selectRaw('l.rfc, l.nombre, l.situacion, l.presunto_at, l.definitivo_at, COUNT(*) cfdis, SUM(x.total * COALESCE(NULLIF(x.tipo_cambio, 0), 1)) total')
            ->orderByRaw("l.situacion = 'Definitivo' DESC")->orderByDesc('total')->get();
    }

    /**
     * Gasto del mes (CFDI recibidos contabilizados en ese periodo) con
     * proveedores definitivos: no tiene efectos fiscales.
     */
    public static function gastoDefinitivo(Contribuyente $c, int $ejercicio, int $periodo): float
    {
        return round((float) DB::table('cfdis_contables as x')->join('sat_lista_69b as l', 'l.rfc', '=', 'x.rfc_emisor')
            ->join('polizas as p', 'p.id', '=', 'x.poliza_id')
            ->where('x.contribuyente_id', $c->id)->where('x.direccion', 'recibida')->whereIn('x.tipo_comprobante', ['I', 'P'])
            ->where('x.estado', 'contabilizado')->where('p.ejercicio', $ejercicio)->where('p.periodo', $periodo)->where('l.situacion', 'Definitivo')
            ->sum(DB::raw("CASE WHEN x.tipo_comprobante = 'P' THEN 0 ELSE x.total * COALESCE(NULLIF(x.tipo_cambio, 0), 1) END")), 2);
    }

    public static function esRiesgo(?object $registro): bool
    {
        return $registro !== null && in_array($registro->situacion, self::RIESGO, true);
    }
}
