<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Balanza de comprobación de un mes: saldo inicial, cargos, abonos y saldo
 * final de cada cuenta, con las de mayor sumando a sus subcuentas. El saldo va
 * con el signo de la naturaleza de la cuenta (positivo = saldo normal).
 */
class Balanza
{
    /** @return Collection<int, object> */
    public static function del(Contribuyente $c, int $ejercicio, int $periodo): Collection
    {
        // Antes del periodo, o la apertura: saldo inicial. Del periodo: cargos y abonos.
        // El periodo 13 es el de la póliza de cierre del ejercicio.
        $previo = '(p.ejercicio < ? OR (p.ejercicio = ? AND p.periodo < ?) OR p.origen = \'apertura\')';
        $movs = DB::table('poliza_movimientos as m')
            ->join('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->where('p.contribuyente_id', $c->id)
            ->where(fn ($q) => $q->where('p.ejercicio', '<', $ejercicio)
                ->orWhere(fn ($q) => $q->where('p.ejercicio', $ejercicio)->where('p.periodo', '<=', $periodo)))
            ->groupBy('m.cuenta_contable_id')
            ->selectRaw("m.cuenta_contable_id id,
                SUM(CASE WHEN $previo THEN m.cargo - m.abono ELSE 0 END) previo,
                SUM(CASE WHEN $previo THEN 0 ELSE m.cargo END) cargos,
                SUM(CASE WHEN $previo THEN 0 ELSE m.abono END) abonos", array_merge(...array_fill(0, 3, [$ejercicio, $ejercicio, $periodo])))
            ->get()->keyBy('id');

        $cuentas = $c->cuentas()->orderBy('codigo')->get();
        $suma = [];
        foreach ($cuentas as $cuenta) {
            $suma[$cuenta->id] = ['previo' => 0.0, 'cargos' => 0.0, 'abonos' => 0.0];
        }
        $porId = $cuentas->keyBy('id');
        foreach ($movs as $id => $m) {
            // Cada movimiento suma a su cuenta y a todas las de arriba
            for ($cta = $porId[$id] ?? null; $cta; $cta = $porId[$cta->padre_id] ?? null) {
                $suma[$cta->id]['previo'] += (float) $m->previo;
                $suma[$cta->id]['cargos'] += (float) $m->cargos;
                $suma[$cta->id]['abonos'] += (float) $m->abonos;
            }
        }

        return $cuentas->map(function ($cuenta) use ($suma) {
            $s = $suma[$cuenta->id];
            $signo = $cuenta->naturaleza === 'A' ? -1 : 1;
            $inicial = round($s['previo'] * $signo, 2);

            return (object) [
                'cuenta' => $cuenta, 'inicial' => $inicial,
                'cargos' => round($s['cargos'], 2), 'abonos' => round($s['abonos'], 2),
                'final' => round($inicial + ($s['cargos'] - $s['abonos']) * $signo, 2),
            ];
        })->filter(fn ($r) => $r->inicial != 0 || $r->cargos != 0 || $r->abonos != 0)->values();
    }
}
