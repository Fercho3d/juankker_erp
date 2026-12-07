<?php

namespace App\Support\Contable;

use App\Models\ActivoFijo;
use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Poliza;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Activos fijos de un contribuyente y su depreciación en línea recta.
 *
 * - Tasas máximas de los arts. 34 y 35 LISR por tipo (se pueden bajar por activo);
 *   RESICO de personas morales, las del art. 209 (duplicadas desde 2027).
 * - Se deprecia por meses completos de uso (art. 31): empieza el mes en que se
 *   usa si fue el día 1, si no el siguiente, y para el mes anterior a la baja.
 * - Fiscal: el monto original de la inversión con el tope del art. 36 para
 *   automóviles; sin actualizar por INPC (la actualización va en la anual). Lo
 *   que falta por deducir se deduce en el mes de la baja (venta o desuso).
 * - Contable: el monto original completo, misma tasa. Póliza de diario al último
 *   día de cada mes (origen `activos`): cargo a 613.xx contra 171.xx.
 */
class Depreciacion
{
    use ArmaPolizas;

    public const ORIGEN = 'activos';

    /**
     * clave => [nombre, tasa %, activo, depreciación acumulada, gasto, tope del MOI
     * deducible, usos del CFDI, tasas de RESICO PM (art. 209) [hasta 2026, desde 2027]].
     */
    public const TIPOS = [
        'edificios' => ['Construcciones', 5, '152.01', '171.01', '613.01', null, ['I01'], [13, 26]],
        'adaptaciones' => ['Adaptaciones y mejoras', 5, '170.01', '171.17', '613.17', null, [], [13, 26]],
        'mobiliario' => ['Mobiliario y equipo de oficina', 10, '155.01', '171.04', '613.04', null, ['I02'], [25, 50]],
        'automovil' => ['Automóvil', 25, '154.01', '171.03', '613.03', 175000, ['I03'], [25, 50]],
        'automovil_electrico' => ['Automóvil eléctrico o híbrido', 25, '154.01', '171.03', '613.03', 250000, [], [25, 50]],
        'transporte' => ['Camiones de carga, tractocamiones, montacargas y remolques', 25, '154.01', '171.03', '613.03', null, [], [25, 50]],
        'computo' => ['Equipo de cómputo', 30, '156.01', '171.05', '613.05', null, ['I04'], [50, 100]],
        'troqueles' => ['Dados, troqueles, moldes, matrices y herramental', 35, '164.01', '171.12', '613.12', null, ['I05'], [50, 100]],
        'telefonia' => ['Equipo de comunicaciones telefónicas', 10, '165.01', '171.13', '613.13', null, ['I06'], [20, 40]],
        'satelital' => ['Equipo de comunicación satelital', 10, '166.01', '171.14', '613.14', null, ['I07'], [20, 40]],
        'comunicacion' => ['Otro equipo de comunicación', 10, '157.01', '171.06', '613.06', null, [], [20, 40]],
        'maquinaria' => ['Maquinaria y equipo', 10, '153.01', '171.02', '613.02', null, [], [20, 40]],
        'otra_maquinaria' => ['Otra maquinaria y equipo', 10, '169.01', '171.18', '613.18', null, ['I08'], [20, 40]],
        'otros' => ['Otros activos fijos', 10, '160.01', '171.08', '613.08', null, [], [20, 40]],
    ];

    private Catalogo $catalogo;

    public function __construct(private Contribuyente $c)
    {
        $this->catalogo = new Catalogo($c);
    }

    /** @return Collection<int, ActivoFijo> */
    public function activos(): Collection
    {
        return ActivoFijo::where('contribuyente_id', $this->c->id)->orderBy('inicio_uso')->orderBy('id')->get();
    }

    /** Monto de inversiones del ejercicio hasta el que RESICO PM usa las tasas del art. 209. */
    public const TOPE_RESICO = 3000000;

    /**
     * Tasa máxima para el contribuyente: la del art. 209 si es RESICO persona moral
     * y sus inversiones del ejercicio no pasan de 3 millones; si no, la general.
     */
    public static function tasaMaxima(string $tipo, Contribuyente $c, int $ejercicio, float $inversionesDelEjercicio = 0): float
    {
        $t = self::TIPOS[$tipo];
        $resico = $c->regimen_fiscal === '626' && strlen($c->rfc) === 12 && $inversionesDelEjercicio <= self::TOPE_RESICO;

        return (float) ($resico ? $t[7][$ejercicio >= 2027 ? 1 : 0] : $t[1]);
    }

    public function inversionesDelEjercicio(int $ejercicio): float
    {
        return (float) ActivoFijo::where('contribuyente_id', $this->c->id)->whereYear('fecha_adquisicion', $ejercicio)->sum('moi');
    }

    public static function tipoDelUso(?string $uso): string
    {
        foreach (self::TIPOS as $clave => $t) {
            if (in_array($uso, $t[6], true)) {
                return $clave;
            }
        }

        return 'otros';
    }

    /** Monto original deducible: con el tope del art. 36 para automóviles. */
    public static function baseFiscal(ActivoFijo $a): float
    {
        $tope = self::TIPOS[$a->tipo][5] ?? null;

        return $tope ? min($a->moi, $tope) : $a->moi;
    }

    /** Mes (año×12 + mes−1) del primer mes completo de uso. */
    private static function primerMes(ActivoFijo $a): int
    {
        $u = $a->inicio_uso;

        return $u->year * 12 + $u->month - 1 + ($u->day > 1 ? 1 : 0);
    }

    /** Mes (exclusivo) en que deja de depreciarse por la baja. */
    private static function finMes(ActivoFijo $a): int
    {
        return $a->baja_at ? $a->baja_at->year * 12 + $a->baja_at->month - 1 : PHP_INT_MAX;
    }

    /** Depreciación de un mes del activo sobre la base dada. */
    public static function delMes(ActivoFijo $a, float $base, int $ejercicio, int $mes): float
    {
        $i = $ejercicio * 12 + $mes - 1;
        $desde = self::primerMes($a);
        if ($i < $desde || $i >= self::finMes($a)) {
            return 0.0;
        }
        $mensual = round($base * $a->tasa / 1200, 2);

        return max(0.0, round(min($mensual, $base - $mensual * ($i - $desde)), 2));
    }

    /** Depreciación acumulada desde que se empezó a usar hasta el mes dado (incluido). */
    public static function acumulada(ActivoFijo $a, float $base, int $ejercicio, int $mes): float
    {
        $meses = min($ejercicio * 12 + $mes - 1, self::finMes($a) - 1) - self::primerMes($a) + 1;

        return $meses > 0 ? round(min($base, round($base * $a->tasa / 1200, 2) * $meses), 2) : 0.0;
    }

    /** Deducción fiscal del mes: la depreciación o, en el mes de la baja, lo que faltaba. */
    public static function fiscalDelMes(ActivoFijo $a, int $ejercicio, int $mes): float
    {
        $base = self::baseFiscal($a);
        if ($a->baja_at && $a->baja_at->year === $ejercicio && $a->baja_at->month === $mes) {
            return max(0.0, round($base - self::acumulada($a, $base, $ejercicio, $mes), 2));
        }

        return self::delMes($a, $base, $ejercicio, $mes);
    }

    /**
     * Deducción fiscal de inversiones de cada mes del ejercicio.
     *
     * @return array<int, float>
     */
    public function fiscalPorMes(int $ejercicio): array
    {
        $meses = array_fill(1, 12, 0.0);
        foreach ($this->activos() as $a) {
            for ($m = 1; $m <= 12; $m++) {
                $meses[$m] += self::fiscalDelMes($a, $ejercicio, $m);
            }
        }

        return array_map(fn ($v) => round($v, 2), $meses);
    }

    /**
     * Cada activo con su depreciación fiscal del ejercicio (enero al mes),
     * acumulada y lo que falta por deducir.
     *
     * @return list<array<string, mixed>>
     */
    public function resumen(int $ejercicio, int $hasta): array
    {
        return $this->activos()->map(function (ActivoFijo $a) use ($ejercicio, $hasta) {
            $base = self::baseFiscal($a);
            $delAnio = 0.0;
            for ($m = 1; $m <= $hasta; $m++) {
                $delAnio += self::fiscalDelMes($a, $ejercicio, $m);
            }
            $dadoDeBaja = $a->baja_at && $a->baja_at->year * 12 + $a->baja_at->month <= $ejercicio * 12 + $hasta;
            $acumulada = $dadoDeBaja ? $base : self::acumulada($a, $base, $ejercicio, $hasta);

            return ['activo' => $a, 'base' => $base, 'del_ejercicio' => round($delAnio, 2), 'acumulada' => $acumulada,
                'pendiente' => round($base - $acumulada, 2), 'contable' => self::acumulada($a, $a->moi, $ejercicio, $hasta)];
        })->all();
    }

    /**
     * Facturas de inversión (uso I01 a I08) del ejercicio que todavía no son activo.
     *
     * @return Collection<int, CfdiContable>
     */
    public function facturasSinActivo(int $ejercicio): Collection
    {
        return $this->c->cfdis()->where('direccion', 'recibida')->where('tipo_comprobante', 'I')->where('uso_cfdi', 'like', 'I%')
            ->where('estado', '!=', 'ignorado')->whereYear('fecha', $ejercicio)
            ->whereNotIn('id', ActivoFijo::where('contribuyente_id', $this->c->id)->whereNotNull('cfdi_contable_id')->select('cfdi_contable_id'))
            ->orderBy('fecha')->get();
    }

    /** Monto de la inversión de una factura, sin IVA, en pesos. */
    public static function montoDeFactura(CfdiContable $cfdi): float
    {
        $d = $cfdi->impuestos;
        $base = $d ? ($d['base16'] ?? 0) + ($d['base8'] ?? 0) + ($d['base0'] ?? 0) + ($d['exento'] ?? 0) + ($d['no_objeto'] ?? 0)
            : $cfdi->subtotal - $cfdi->descuento;

        return round($base * ($cfdi->tipo_cambio ?: 1), 2);
    }

    /**
     * Rehace las pólizas de depreciación de enero al mes dado. Regresa cuántas quedaron.
     */
    public function registrar(int $ejercicio, int $hasta): int
    {
        $activos = $this->activos();

        return DB::transaction(function () use ($activos, $ejercicio, $hasta) {
            $hechas = 0;
            for ($m = 1; $m <= $hasta; $m++) {
                Poliza::where(['contribuyente_id' => $this->c->id, 'origen' => self::ORIGEN, 'ejercicio' => $ejercicio, 'periodo' => $m])->delete();
                $porTipo = [];
                foreach ($activos as $a) {
                    $porTipo[$a->tipo] = ($porTipo[$a->tipo] ?? 0) + self::delMes($a, $a->moi, $ejercicio, $m);
                }
                $renglones = [];
                foreach ($porTipo as $tipo => $monto) {
                    $renglones[] = [self::TIPOS[$tipo][4], $monto, 0.0];
                }
                foreach ($porTipo as $tipo => $monto) {
                    $renglones[] = [self::TIPOS[$tipo][3], 0.0, $monto];
                }
                if ($lineas = $this->cuentas($renglones, 'activos')) {
                    $fin = Carbon::create($ejercicio, $m)->endOfMonth();
                    $this->nuevaPoliza(self::ORIGEN, 'D', $fin, __('Depreciación de activos fijos de :mes', ['mes' => $fin->format('m/Y')]), $lineas);
                    $hechas++;
                }
            }

            return $hechas;
        });
    }
}
