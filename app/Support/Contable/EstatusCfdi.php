<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Support\Pac\ConsultaSat;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Estatus de los CFDI del despacho en el servicio público de consulta del SAT
 * (el del QR, sin credenciales).
 *
 * - Cancelado y pendiente: se marca ignorado (no hay póliza que tocar).
 * - Cancelado y contabilizado: se avisa y deja de contar en el papel de trabajo,
 *   la DIOT y la cartera; el contador lo quita de su póliza.
 * - Se pregunta primero por los que nunca se revisaron; los vigentes del
 *   ejercicio actual y el anterior se vuelven a revisar cada semana (se pueden
 *   cancelar después) y los "no encontrados" (recién timbrados) al día siguiente.
 */
class EstatusCfdi
{
    public const DIAS_VIGENTES = 7;

    /** Pausa entre consultas, en microsegundos, para no saturar el servicio. */
    public static int $pausa = 100000;

    /** @return array{vigentes: int, cancelados: int, no_encontrados: int, errores: int, nuevos_cancelados: int} */
    public static function revisar(iterable $cfdis): array
    {
        $r = ['vigentes' => 0, 'cancelados' => 0, 'no_encontrados' => 0, 'errores' => 0, 'nuevos_cancelados' => 0];
        $sat = app(ConsultaSat::class);
        $seguidos = 0;
        foreach ($cfdis as $i => $cfdi) {
            if ($seguidos >= 5) {
                $r['errores']++; // el servicio no está contestando: no se insiste con el resto

                continue;
            }
            if ($i > 0 && self::$pausa) {
                usleep(self::$pausa);
            }
            try {
                $estado = $sat->estado($cfdi->rfc_emisor, $cfdi->rfc_receptor, (float) $cfdi->total, $cfdi->uuid);
            } catch (Throwable) {
                $r['errores']++;
                $seguidos++;

                continue;
            }
            $seguidos = 0;
            $estatus = match (mb_strtolower(trim($estado))) {
                'vigente' => CfdiContable::VIGENTE,
                'cancelado' => CfdiContable::CANCELADO,
                default => CfdiContable::NO_ENCONTRADO,
            };
            $cambios = ['estatus_sat' => $estatus, 'estatus_sat_at' => now()];
            if ($estatus === CfdiContable::CANCELADO && $cfdi->estatus_sat !== CfdiContable::CANCELADO) {
                $r['nuevos_cancelados']++;
                if ($cfdi->estado === 'pendiente') {
                    $cambios += ['estado' => 'ignorado', 'motivo' => __('Cancelado en el SAT.')];
                }
            }
            $cfdi->update($cambios);
            $r[match ($estatus) {
                CfdiContable::VIGENTE => 'vigentes', CfdiContable::CANCELADO => 'cancelados', default => 'no_encontrados'
            }]++;
        }

        return $r;
    }

    /** Los que toca revisar, del más urgente al menos. */
    public static function porRevisar(Builder $q): Builder
    {
        $desde = now()->subYear()->startOfYear()->toDateString();

        return $q->whereNotNull('uuid')->where(fn ($q) => $q->whereNull('estatus_sat')
            ->orWhere(fn ($q) => $q->where('estatus_sat', CfdiContable::NO_ENCONTRADO)->where('estatus_sat_at', '<', now()->subDay()))
            ->orWhere(fn ($q) => $q->where('estatus_sat', CfdiContable::VIGENTE)->where('fecha', '>=', $desde)
                ->where('estatus_sat_at', '<', now()->subDays(self::DIAS_VIGENTES))))
            ->orderByRaw('estatus_sat IS NOT NULL')->orderByDesc('fecha');
    }

    /** Revisa los CFDI de un mes del contribuyente (hasta `$tope`), primero los que no se han revisado. */
    public static function delMes(Contribuyente $c, int $ejercicio, int $periodo, int $tope = 100): array
    {
        $cfdis = $c->cfdis()->whereNotNull('uuid')->whereYear('fecha', $ejercicio)->whereMonth('fecha', $periodo)
            ->orderByRaw('estatus_sat IS NOT NULL')->orderBy('estatus_sat_at')->limit($tope)->get();

        return self::revisar($cfdis->values()) + ['revisados' => $cfdis->count(),
            'faltan' => max(0, $c->cfdis()->whereNotNull('uuid')->whereYear('fecha', $ejercicio)->whereMonth('fecha', $periodo)->count() - $cfdis->count())];
    }

    /** Contabilizados que el SAT reporta cancelados. */
    public static function canceladosContabilizados(Contribuyente $c, ?int $ejercicio = null): Builder
    {
        return CfdiContable::where('contribuyente_id', $c->id)->where('estado', 'contabilizado')->where('estatus_sat', CfdiContable::CANCELADO)
            ->when($ejercicio, fn ($q) => $q->whereHas('poliza', fn ($p) => $p->where('ejercicio', $ejercicio)));
    }
}
