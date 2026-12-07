<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;

/**
 * Participación de los trabajadores en las utilidades (PTU) de un ejercicio.
 *
 * - 10% de la renta gravable. En 612 es la utilidad fiscal (art. 109 LISR) y en
 *   RESICO de personas morales la del art. 9 (sin PTU ni pérdidas, menos la
 *   nómina exenta no deducible): se estima con el papel de trabajo. En los demás
 *   (y para corregir) se captura la de la declaración anual.
 * - Mitad por días trabajados y mitad por sueldos (art. 123 LFT), con los recibos
 *   de nómina (régimen 02) del ejercicio. Los eventuales con menos de 60 días no
 *   participan (art. 127 fr. VII); directores, administradores y gerentes
 *   generales tampoco (fr. I): se marcan a mano.
 * - Tope por trabajador (art. 127 fr. VIII): tres meses de su salario, o el
 *   promedio de los últimos tres años si fuera mayor (eso no lo sabemos: se
 *   avisa). Lo que pasa del tope no se reparte.
 */
class Ptu
{
    public const TASA = 10;

    /** Tipos de contrato del catálogo del SAT que son eventuales (obra, tiempo determinado, temporada, por hora). */
    private const EVENTUALES = ['02', '03', '04', '07'];

    public const DIAS_EVENTUALES = 60;

    public function __construct(private Contribuyente $c) {}

    /** @return array<string, mixed> */
    public function calcular(int $ejercicio): array
    {
        $papel = new PapelTrabajo($this->c);
        $p = $papel->parametros($ejercicio);
        $estimada = null;
        if (in_array($papel->regimen(), ['612', '626'], true)) {
            $estimada = $papel->hojas($ejercicio, 12)[12]['isr']['renta_gravable'] ?? null;
        }
        $renta = $p['renta_gravable'] ?? $estimada;
        $ptu = $renta !== null ? round(max(0, $renta) * self::TASA / 100, 2) : null;

        $trabajadores = $this->trabajadores($ejercicio, $p['ptu_excluidos']);
        $participan = array_filter($trabajadores, fn ($t) => $t['motivo'] === null);
        $dias = array_sum(array_column($participan, 'dias'));
        $sueldos = array_sum(array_column($participan, 'sueldo'));
        foreach ($trabajadores as &$t) {
            $t['por_dias'] = $t['por_sueldo'] = $t['antes_del_tope'] = $t['a_pagar'] = 0.0;
            if ($t['motivo'] !== null || ! $ptu) {
                continue;
            }
            $t['por_dias'] = $dias > 0 ? round($ptu / 2 * $t['dias'] / $dias, 2) : 0.0;
            $t['por_sueldo'] = $sueldos > 0 ? round($ptu / 2 * $t['sueldo'] / $sueldos, 2) : 0.0;
            $t['antes_del_tope'] = round($t['por_dias'] + $t['por_sueldo'], 2);
            $t['a_pagar'] = min($t['antes_del_tope'], $t['tope']);
        }
        unset($t);
        $aPagar = round(array_sum(array_column($trabajadores, 'a_pagar')), 2);

        return ['ejercicio' => $ejercicio, 'renta_gravable' => $renta, 'estimada' => $estimada, 'capturada' => $p['renta_gravable'] !== null,
            'ptu' => $ptu, 'trabajadores' => $trabajadores, 'a_pagar' => $aPagar,
            'por_tope' => $ptu ? round(array_sum(array_column($trabajadores, 'antes_del_tope')) - $aPagar, 2) : 0.0,
            'limite' => sprintf('%04d-%s', $ejercicio + 1, strlen($this->c->rfc) === 12 ? '05-30' : '06-29')];
    }

    /**
     * Trabajadores con recibo de nómina en el ejercicio: días pagados, sueldo
     * (percepción 001) y tope.
     *
     * @return list<array<string, mixed>>
     */
    private function trabajadores(int $ejercicio, array $excluidos): array
    {
        $porRfc = [];
        $this->c->cfdis()->where('tipo_comprobante', 'N')->where('direccion', 'emitida')->where('estado', '!=', 'ignorado')
            ->whereYear('fecha', $ejercicio)->orderBy('fecha')->get()->each(function ($cfdi) use (&$porRfc) {
                $n = PolizaNomina::resumen($cfdi);
                if (! $n || ($n['regimen'] ?? '') !== '02') {
                    return; // asimilados, jubilados y demás no son trabajadores para la PTU
                }
                $t = &$porRfc[$cfdi->rfc_receptor];
                $t ??= ['rfc' => $cfdi->rfc_receptor, 'nombre' => $cfdi->nombre_receptor, 'dias' => 0.0, 'sueldo' => 0.0, 'contrato' => null];
                $t['dias'] += (float) ($n['dias'] ?? 0);
                $t['sueldo'] += (float) ($n['sueldo'] ?? 0);
                $t['contrato'] = ($n['contrato'] ?? '') ?: $t['contrato'];
                $t['nombre'] = $cfdi->nombre_receptor ?: $t['nombre'];
                unset($t);
            });

        return collect($porRfc)->map(function ($t) use ($excluidos) {
            $t['dias'] = round($t['dias'], 2);
            $t['sueldo'] = round($t['sueldo'], 2);
            $t['tope'] = $t['dias'] > 0 ? round($t['sueldo'] / $t['dias'] * 90, 2) : 0.0;
            $t['motivo'] = match (true) {
                in_array($t['rfc'], $excluidos, true) => 'excluido',
                in_array($t['contrato'], self::EVENTUALES, true) && $t['dias'] < self::DIAS_EVENTUALES => 'eventual',
                default => null,
            };

            return $t;
        })->sortBy('nombre')->values()->all();
    }
}
