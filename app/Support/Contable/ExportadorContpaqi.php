<?php

namespace App\Support\Contable;

use App\Models\Poliza;
use Illuminate\Support\Collection;

/**
 * Pólizas en el archivo de texto que importa CONTPAQi Contabilidad (Pólizas →
 * Cargar pólizas). Columnas fijas, Windows-1252 y fin de línea CRLF, según el
 * layout medido contra CONTPAQi 18.5 (github.com/svei00/importar_xml_a_contabilidad):
 *
 *   P  AAAAMMDD    T    FFFFFFFFF 1 0          Concepto(100) 11 0 0
 *   M1 Cuenta(31)Referencia(31)N Importe(21)0          0.0                  Concepto(106)
 *   AD UUID
 *
 * T: 1 ingresos, 2 egresos, 3 diario. N: 0 cargo, 1 abono. La cuenta va sin
 * guiones; tiene que existir igual en el catálogo de CONTPAQi.
 */
class ExportadorContpaqi
{
    private const TIPOS = ['I' => '1', 'E' => '2', 'D' => '3'];

    /** @param Collection<int, Poliza> $polizas */
    public static function texto(Collection $polizas): string
    {
        $lineas = [];
        foreach ($polizas as $p) {
            $lineas[] = 'P  '.$p->fecha->format('Ymd').'    '.self::TIPOS[$p->tipo]
                .str_pad((string) $p->numero, 10, ' ', STR_PAD_LEFT).' 1 0          '
                .self::campo($p->concepto, 100).' 11 0 0 ';
            foreach ($p->movimientos as $m) {
                $cargo = (float) $m->cargo != 0;
                $lineas[] = 'M1 '.self::campo(str_replace(['-', '.', ' '], '', $m->cuenta->codigo), 31)
                    .self::campo((string) $m->rfc, 31)
                    .($cargo ? '0' : '1').' '
                    .str_pad(number_format($cargo ? (float) $m->cargo : (float) $m->abono, 2, '.', ''), 21)
                    .'0          0.0                  '
                    .self::campo((string) ($m->concepto ?: $p->concepto), 106);
                if ($m->uuid && strlen($m->uuid) === 36) {
                    $lineas[] = 'AD '.strtoupper($m->uuid);
                }
            }
        }
        $texto = implode("\r\n", $lineas)."\r\n";

        return (string) iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
    }

    /** Recorta y rellena a lo ancho de la columna, contando caracteres y no bytes. */
    private static function campo(string $valor, int $ancho): string
    {
        $valor = trim(preg_replace('/\s+/', ' ', $valor));
        $valor = mb_substr($valor, 0, $ancho);

        return $valor.str_repeat(' ', $ancho - mb_strlen($valor));
    }
}
