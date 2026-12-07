<?php

namespace App\Support\Contable;

use App\Models\Poliza;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pólizas automáticas armadas por código agrupador (cuotas, depreciación).
 * Quien lo usa tiene `$c` (Contribuyente) y `$catalogo` (Catalogo).
 */
trait ArmaPolizas
{
    /**
     * @param  list<array{0: string, 1: float, 2: float}>  $renglones  [agrupador, cargo, abono]
     * @return list<array{0: \App\Models\CuentaContable, 1: float, 2: float}>
     */
    private function cuentas(array $renglones, string $campo): array
    {
        $lineas = [];
        foreach ($renglones as [$agrupador, $cargo, $abono]) {
            if (round($cargo, 2) == 0 && round($abono, 2) == 0) {
                continue;
            }
            $cuenta = $this->catalogo->porAgrupador($agrupador) ?? throw ValidationException::withMessages([$campo => __(
                'La cuenta del código agrupador :a tiene movimientos y no admite subcuentas: crea una subcuenta con ese código.', ['a' => $agrupador])]);
            $lineas[] = [$cuenta, round($cargo, 2), round($abono, 2)];
        }

        return $lineas;
    }

    private function nuevaPoliza(string $origen, string $tipo, Carbon $fecha, string $concepto, array $lineas): Poliza
    {
        Poliza::where(['contribuyente_id' => $this->c->id, 'ejercicio' => $fecha->year, 'periodo' => $fecha->month, 'tipo' => $tipo])->lockForUpdate()->get(['id']);
        $poliza = Poliza::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => $tipo,
            'numero' => Poliza::siguienteNumero($this->c->id, $fecha->year, $fecha->month, $tipo), 'fecha' => $fecha->toDateString(),
            'ejercicio' => $fecha->year, 'periodo' => $fecha->month, 'concepto' => mb_substr($concepto, 0, 300), 'origen' => $origen]);
        foreach ($lineas as $i => [$cuenta, $cargo, $abono]) {
            $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => $i + 1, 'concepto' => mb_substr($concepto, 0, 300),
                'cargo' => $cargo, 'abono' => $abono]);
        }

        return $poliza;
    }
}
