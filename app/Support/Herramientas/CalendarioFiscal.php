<?php

namespace App\Support\Herramientas;

use Illuminate\Support\Carbon;

/**
 * Fechas límite de las obligaciones más comunes (CFF, LISR, LIVA, LSS, LFT y la
 * RMF). Si el día cae en inhábil se corre al siguiente hábil (art. 12 CFF). No
 * incluye los periodos de vacaciones del SAT ni los impuestos estatales.
 */
class CalendarioFiscal
{
    /** Quién: pm (personas morales), pf (personas físicas con actividad), patrones, todos. */
    public const QUIEN = ['pm', 'pf', 'patrones', 'asalariados', 'todos'];

    /**
     * Obligaciones que vencen en el mes, ordenadas por fecha.
     *
     * @return list<array{fecha: Carbon, titulo: string, detalle: string, quien: list<string>}>
     */
    public static function delMes(int $año, int $mes): array
    {
        $anterior = Carbon::create($año, $mes, 1)->subMonth();
        $dosAtras = Carbon::create($año, $mes, 1)->subMonths(2);
        $nombre = fn (Carbon $f) => self::mes($f->month).' '.$f->year;
        $lista = [];
        $agregar = function (int $dia, string $titulo, string $detalle, array $quien, bool $ultimo = false) use (&$lista, $año, $mes) {
            $fecha = $ultimo ? Carbon::create($año, $mes, 1)->endOfMonth()->startOfDay() : Carbon::create($año, $mes, $dia);
            $lista[] = ['fecha' => self::habil($fecha), 'titulo' => $titulo, 'detalle' => $detalle, 'quien' => $quien];
        };

        $agregar(3, __('Contabilidad electrónica: balanza de :mes', ['mes' => $nombre($dosAtras)]),
            __('Personas morales envían la balanza de comprobación al SAT (el catálogo de cuentas sólo si cambió).'), ['pm']);
        $agregar(5, __('Contabilidad electrónica: balanza de :mes', ['mes' => $nombre($dosAtras)]),
            __('Personas físicas obligadas a llevar contabilidad envían la balanza de comprobación.'), ['pf']);
        $agregar(17, __('Pagos provisionales de ISR e IVA de :mes', ['mes' => $nombre($anterior)]),
            __('Personas morales, personas físicas con actividad empresarial o profesional, arrendamiento y RESICO. Las personas físicas pueden tener de 1 a 5 días hábiles más según el sexto dígito numérico de su RFC.'), ['pm', 'pf']);
        $agregar(17, __('Retenciones de ISR e IVA de :mes', ['mes' => $nombre($anterior)]),
            __('Lo retenido por sueldos, honorarios, arrendamiento y fletes se entera junto con los pagos provisionales.'), ['pm', 'pf', 'patrones']);
        $agregar(17, __('Cuotas del IMSS de :mes', ['mes' => $nombre($anterior)]),
            __('Cuotas obrero-patronales mensuales (enfermedades y maternidad, invalidez y vida, riesgos de trabajo y guarderías).'), ['patrones']);
        if ($mes % 2 === 1) {
            $bimestre = $anterior->copy()->subMonth();
            $agregar(17, __('INFONAVIT y retiro del bimestre :desde–:hasta', ['desde' => self::mes($bimestre->month), 'hasta' => $nombre($anterior)]),
                __('Aportaciones de vivienda, amortización de créditos INFONAVIT y cuotas de retiro, cesantía y vejez.'), ['patrones']);
        }
        $agregar(0, __('DIOT de :mes', ['mes' => $nombre($anterior)]),
            __('Declaración informativa de operaciones con terceros: a quién le pagaste y cuánto IVA. Vence el último día del mes.'), ['pm', 'pf'], true);

        $especiales = [
            2 => [[0, __('Prima de riesgo de trabajo ante el IMSS'), __('Los patrones revisan su siniestralidad del año anterior y presentan la determinación de la prima durante febrero.'), ['patrones'], true]],
            3 => [[31, __('Declaración anual de personas morales :año', ['año' => $año - 1]), __('Declaración del ejercicio de ISR de las personas morales del régimen general.'), ['pm']]],
            4 => [[20, __('Balanza de cierre de personas morales'), __('Contabilidad electrónica: la balanza de comprobación con los ajustes del cierre del ejercicio anterior.'), ['pm']],
                [30, __('Declaración anual de personas físicas :año', ['año' => $año - 1]), __('Personas físicas con sueldos de más de $400,000, más de un patrón, actividad empresarial, honorarios, arrendamiento u otros ingresos; también quien quiera pedir su saldo a favor.'), ['pf', 'asalariados']]],
            5 => [[22, __('Balanza de cierre de personas físicas'), __('Contabilidad electrónica: la balanza con los ajustes del cierre, para las personas físicas obligadas.'), ['pf']],
                [30, __('Reparto de utilidades (PTU) de personas morales'), __('A más tardar 60 días después de la fecha límite de la declaración anual.'), ['pm', 'patrones']]],
            6 => [[29, __('Reparto de utilidades (PTU) de personas físicas'), __('Patrones personas físicas: 60 días después de la fecha límite de su declaración anual.'), ['pf', 'patrones']]],
            12 => [[20, __('Pago del aguinaldo'), __('Los patrones pagan al menos 15 días de salario antes del 20 de diciembre (art. 87 de la Ley Federal del Trabajo).'), ['patrones']]],
        ];
        foreach ($especiales[$mes] ?? [] as $e) {
            $agregar(...$e);
        }

        usort($lista, fn ($a, $b) => $a['fecha'] <=> $b['fecha']);

        return $lista;
    }

    /** Del día dado o el siguiente hábil (sin sábados, domingos ni días de descanso obligatorio). */
    public static function habil(Carbon $dia): Carbon
    {
        $dia = $dia->copy();
        while ($dia->isWeekend() || self::esFestivo($dia)) {
            $dia->addDay();
        }

        return $dia;
    }

    public static function esFestivo(Carbon $d): bool
    {
        $nLunes = fn (int $mes, int $n) => Carbon::create($d->year, $mes, 1)->modify(['', 'first', 'second', 'third'][$n].' monday of this month');

        return in_array($d->format('m-d'), ['01-01', '05-01', '09-16', '12-25'], true)
            || $d->isSameDay($nLunes(2, 1)) || $d->isSameDay($nLunes(3, 3)) || $d->isSameDay($nLunes(11, 3))
            || ($d->format('m-d') === '10-01' && ($d->year - 2024) % 6 === 0); // transmisión del Poder Ejecutivo
    }

    public static function mes(int $mes): string
    {
        return [1 => __('enero'), __('febrero'), __('marzo'), __('abril'), __('mayo'), __('junio'), __('julio'),
            __('agosto'), __('septiembre'), __('octubre'), __('noviembre'), __('diciembre')][$mes];
    }
}
