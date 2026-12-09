<?php

namespace App\Support\Herramientas;

use App\Services\DeclaracionSat;

/**
 * Cálculos de las herramientas públicas: aguinaldo con su ISR y la declaración
 * anual de quien sólo tiene sueldo. Son estimaciones (no incluyen el subsidio
 * para el empleo ni casos especiales) y así se presentan en la pantalla.
 */
class CalculosFiscales
{
    /** @return array{diaria: float, mensual: float, anual: float} */
    public static function uma(int $año): array
    {
        $umas = config('fiscal.uma');
        $año = max(array_filter(array_keys($umas), fn ($a) => $a <= $año) ?: [min(array_keys($umas))]);

        return $umas[$año];
    }

    /**
     * Aguinaldo (art. 87 LFT: 15 días mínimo, proporcional a lo trabajado),
     * exento hasta 30 UMA (art. 93 fr. XIV LISR) y la retención por los dos
     * métodos: art. 96 LISR y art. 174 RLISR (el patrón puede elegir).
     */
    public static function aguinaldo(float $sueldoMensual, int $dias, int $diasTrabajados, int $año): array
    {
        $dias = max(15, $dias);
        $diasTrabajados = min(365, max(1, $diasTrabajados));
        $diario = $sueldoMensual / 30;
        $aguinaldo = round($diario * $dias * $diasTrabajados / 365, 2);
        $exento = round(min($aguinaldo, 30 * self::uma($año)['diaria']), 2);
        $gravado = round($aguinaldo - $exento, 2);
        $isr = fn (float $base) => DeclaracionSat::isrTarifa($base, $año, 1);

        $ley = $gravado > 0 ? round($isr($sueldoMensual + $gravado) - $isr($sueldoMensual), 2) : 0.0;

        // Art. 174 RLISR: gravado / 365 × 30.4, ISR de la diferencia, tasa y se aplica al gravado
        $proporcional = $gravado / 365 * 30.4;
        $tasa = $proporcional > 0 ? ($isr($sueldoMensual + $proporcional) - $isr($sueldoMensual)) / $proporcional : 0.0;
        $reglamento = round($gravado * $tasa, 2);

        return [
            'diario' => round($diario, 2), 'dias' => $dias, 'dias_trabajados' => $diasTrabajados,
            'aguinaldo' => $aguinaldo, 'exento' => $exento, 'gravado' => $gravado,
            'isr_ley' => max(0.0, $ley), 'isr_reglamento' => max(0.0, $reglamento),
            'neto_ley' => round($aguinaldo - max(0.0, $ley), 2), 'neto_reglamento' => round($aguinaldo - max(0.0, $reglamento), 2),
            'tope_exento' => round(30 * self::uma($año)['diaria'], 2),
        ];
    }

    /**
     * Declaración anual de sueldos (art. 152 LISR): base = ingresos gravados −
     * deducciones personales con su tope (art. 151: 5 UMA anuales o 15% de los
     * ingresos totales, lo menor). Positivo = a cargo; negativo = saldo a favor.
     */
    public static function anual(float $gravados, float $exentos, float $retenido, float $deducciones, int $ejercicio): array
    {
        $tope = round(min(5 * self::uma($ejercicio)['anual'], 0.15 * ($gravados + $exentos)), 2);
        $deducible = round(min(max(0, $deducciones), $tope), 2);
        $base = round(max(0, $gravados - $deducible), 2);
        $isr = DeclaracionSat::isrTarifa($base, $ejercicio, 12);
        $sinDeducciones = DeclaracionSat::isrTarifa($gravados, $ejercicio, 12);

        return [
            'tope' => $tope, 'deducible' => $deducible, 'base' => $base, 'isr' => $isr,
            'retenido' => round($retenido, 2), 'resultado' => round($isr - $retenido, 2),
            'ahorro' => round($sinDeducciones - $isr, 2),
        ];
    }
}
