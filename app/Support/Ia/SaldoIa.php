<?php

namespace App\Support\Ia;

use App\Models\IaMovimiento;
use App\Models\Organization;
use App\Models\User;
use App\Support\Contable\TipoCambio;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * El saldo de IA de cada empresa, en pesos: el cupo del mes que trae su plan
 * (no se acumula) más lo que recargó (no vence). Cada respuesta del asistente
 * cobra lo que costó en AWS por el tipo de cambio y por el margen.
 */
class SaldoIa
{
    public const ZONA = 'America/Mexico_City';

    /** Cupo + saldo disponibles hoy, renovando el cupo si empezó otro mes. */
    public static function disponible(Organization $org): float
    {
        $org = self::renovarCupo($org);

        return round((float) $org->ia_cupo + (float) $org->ia_saldo, 4);
    }

    public static function cupoDelPlan(Organization $org): float
    {
        return (float) (config('ia.cupo_mensual')[$org->plan] ?? 0);
    }

    /** Al empezar el mes, el cupo vuelve a lo que trae el plan; lo que sobró se pierde. */
    public static function renovarCupo(Organization $org): Organization
    {
        $periodo = now(self::ZONA)->format('Y-m');
        if ($org->ia_cupo_periodo === $periodo) {
            return $org;
        }

        return DB::transaction(function () use ($org, $periodo) {
            $fila = Organization::lockForUpdate()->find($org->id);
            if ($fila->ia_cupo_periodo !== $periodo) {
                $cupo = self::cupoDelPlan($fila);
                $fila->forceFill(['ia_cupo' => $cupo, 'ia_cupo_periodo' => $periodo])->save();
                if ($cupo > 0) {
                    IaMovimiento::create(['organization_id' => $fila->id, 'tipo' => 'cupo', 'monto' => $cupo, 'referencia' => 'cupo:'.$periodo]);
                }
            }

            return $org->forceFill($fila->only(['ia_cupo', 'ia_cupo_periodo', 'ia_saldo']));
        });
    }

    /** Precios en dólares por millón de tokens del modelo: entrada, salida, caché leída, caché escrita. */
    public static function precios(string $modelo, bool $largo = false): array
    {
        foreach ($largo ? (array) config('ia.precios_usd_largo') : [] as $familia => $precio) {
            if (str_contains($modelo, $familia)) {
                return $precio;
            }
        }
        foreach (config('ia.precios_usd') as $familia => $precio) {
            if (str_contains($modelo, $familia)) {
                return $precio;
            }
        }

        return config('ia.precios_usd.opus');
    }

    /** Lo que AWS cobra por una respuesta, en dólares. */
    public static function costoUsd(string $modelo, int $entrada, int $salida, int $cacheLeida = 0, int $cacheEscrita = 0): float
    {
        $largo = $entrada + $cacheLeida + $cacheEscrita > (int) config('ia.umbral_largo', PHP_INT_MAX);
        [$pe, $ps, $pcl, $pce] = self::precios($modelo, $largo);

        return ($entrada * $pe + $salida * $ps + $cacheLeida * $pcl + $cacheEscrita * $pce) / 1_000_000;
    }

    public static function tipoCambio(): float
    {
        return Cache::remember('ia-tipo-cambio:'.now(self::ZONA)->toDateString(), 3600, fn () => rescue(
            fn () => TipoCambio::dof('USD', now(self::ZONA)->startOfDay()), null, false,
        ) ?: (float) config('ia.tipo_cambio'));
    }

    /** Lo que se le cobra a la empresa por ese costo, en pesos. */
    public static function precioMxn(float $costoUsd, ?float $tipoCambio = null): float
    {
        return round($costoUsd * ($tipoCambio ?? self::tipoCambio()) * (float) config('ia.margen') * (float) config('ia.iva', 1), 4);
    }

    /**
     * Descuenta una respuesta: primero del cupo del mes, luego del saldo (que
     * puede quedar un poco abajo de cero; ya no se deja empezar otra).
     *
     * @return float lo cobrado en pesos
     */
    public static function cobrar(Organization $org, ?User $user, string $modelo, object $uso, string $origen, ?string $referencia = null): float
    {
        self::renovarCupo($org);
        $entrada = (int) ($uso->inputTokens ?? 0);
        $salida = (int) ($uso->outputTokens ?? 0);
        $leida = (int) ($uso->cacheReadInputTokens ?? 0);
        $escrita = (int) ($uso->cacheCreationInputTokens ?? 0);
        $tc = self::tipoCambio();
        $costo = self::costoUsd($modelo, $entrada, $salida, $leida, $escrita);
        $precio = self::precioMxn($costo, $tc);

        DB::transaction(function () use ($org, $user, $modelo, $origen, $referencia, $entrada, $salida, $leida, $escrita, $tc, $costo, $precio) {
            $fila = Organization::lockForUpdate()->find($org->id);
            $delCupo = min(max(0, (float) $fila->ia_cupo), $precio);
            $fila->forceFill([
                'ia_cupo' => round((float) $fila->ia_cupo - $delCupo, 4),
                'ia_saldo' => round((float) $fila->ia_saldo - ($precio - $delCupo), 4),
            ])->save();
            $org->forceFill($fila->only(['ia_cupo', 'ia_saldo']));

            IaMovimiento::create([
                'organization_id' => $fila->id, 'user_id' => $user?->id, 'tipo' => 'consumo', 'origen' => $origen,
                'monto' => -$precio, 'costo_usd' => $costo, 'tipo_cambio' => $tc, 'modelo' => $modelo,
                'tokens_entrada' => $entrada + $escrita, 'tokens_salida' => $salida, 'tokens_cache' => $leida,
                'referencia' => $referencia,
            ]);
        });

        return $precio;
    }

    /** Suma una recarga una sola vez por referencia (la sesión de Stripe). */
    public static function abonar(Organization $org, float $monto, string $referencia, ?User $user = null, string $tipo = 'recarga'): bool
    {
        return DB::transaction(function () use ($org, $monto, $referencia, $user, $tipo) {
            $fila = Organization::lockForUpdate()->find($org->id);
            if (IaMovimiento::where('referencia', $referencia)->where('tipo', $tipo)->exists()) {
                return false;
            }
            $fila->forceFill(['ia_saldo' => round((float) $fila->ia_saldo + $monto, 4)])->save();
            $org->forceFill(['ia_saldo' => $fila->ia_saldo]);
            IaMovimiento::create(['organization_id' => $fila->id, 'user_id' => $user?->id, 'tipo' => $tipo, 'monto' => $monto, 'referencia' => $referencia]);

            return true;
        });
    }
}
