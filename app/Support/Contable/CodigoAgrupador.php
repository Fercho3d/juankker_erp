<?php

namespace App\Support\Contable;

/**
 * Código agrupador de cuentas del SAT (Anexo 24 de la RMF 2024), tomado del
 * DOF del 22/01/2024 a resources/data/codigo_agrupador_sat.json.
 */
class CodigoAgrupador
{
    private static ?array $catalogo = null;

    /** Cuentas que restan a su grupo: estimaciones, depreciaciones y amortizaciones acumuladas. */
    private const ACREEDORAS_DEL_ACTIVO = ['108', '116', '171', '172', '183', '189'];

    public static function todos(): array
    {
        return self::$catalogo ??= json_decode(file_get_contents(resource_path('data/codigo_agrupador_sat.json')), true);
    }

    public static function existe(?string $codigo): bool
    {
        return $codigo !== null && isset(self::todos()[$codigo]);
    }

    public static function nombre(string $codigo): ?string
    {
        return self::todos()[$codigo] ?? null;
    }

    /** D (deudora) o A (acreedora), según el grupo al que pertenece el código. */
    public static function naturaleza(string $codigo): string
    {
        $mayor = substr($codigo, 0, 3);

        return match (true) {
            in_array($mayor, self::ACREEDORAS_DEL_ACTIVO, true) => 'A',
            $mayor[0] === '1' => 'D',
            in_array($mayor[0], ['2', '3'], true) => 'A',
            $mayor === '402' => 'D',
            $mayor[0] === '4' => 'A',
            $mayor === '503' => 'A',
            in_array($mayor, ['702', '704'], true) => 'A',
            default => 'D',
        };
    }
}
