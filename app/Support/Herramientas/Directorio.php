<?php

namespace App\Support\Herramientas;

use App\Models\Lead;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Directorio público de despachos contables, armado con los datos públicos del
 * DENUE (INEGI) que ya están en el CRM de Juancker (giro de contabilidad). Sólo
 * nombre, domicilio y tamaño; nunca correo ni teléfono. Fuera quedan los que
 * pidieron no ser contactados o salir del directorio, y los de datos malos.
 */
class Directorio
{
    /** Primeros dos dígitos del código postal → estado. */
    private const CP = [
        [1, 16, 'Ciudad de México'], [20, 20, 'Aguascalientes'], [21, 22, 'Baja California'], [23, 23, 'Baja California Sur'],
        [24, 24, 'Campeche'], [25, 27, 'Coahuila'], [28, 28, 'Colima'], [29, 30, 'Chiapas'], [31, 33, 'Chihuahua'],
        [34, 35, 'Durango'], [36, 38, 'Guanajuato'], [39, 41, 'Guerrero'], [42, 43, 'Hidalgo'], [44, 49, 'Jalisco'],
        [50, 57, 'Estado de México'], [58, 61, 'Michoacán'], [62, 62, 'Morelos'], [63, 63, 'Nayarit'], [64, 67, 'Nuevo León'],
        [68, 71, 'Oaxaca'], [72, 75, 'Puebla'], [76, 76, 'Querétaro'], [77, 77, 'Quintana Roo'], [78, 79, 'San Luis Potosí'],
        [80, 82, 'Sinaloa'], [83, 85, 'Sonora'], [86, 86, 'Tabasco'], [87, 89, 'Tamaulipas'], [90, 90, 'Tlaxcala'],
        [91, 96, 'Veracruz'], [97, 97, 'Yucatán'], [98, 99, 'Zacatecas'],
    ];

    private const MINUSCULAS = ['y', 'e', 'de', 'del', 'la', 'las', 'los', 'el', 'en'];

    public static function estadoPorCp(?string $cp): ?string
    {
        if (! $cp || ! preg_match('/^\d{5}$/', $cp)) {
            return null;
        }
        $dos = (int) substr($cp, 0, 2);
        foreach (self::CP as [$desde, $hasta, $estado]) {
            if ($dos >= $desde && $dos <= $hasta) {
                return $estado;
            }
        }

        return null;
    }

    /**
     * Estados → municipios → despachos, ordenado. Se guarda una hora.
     *
     * @return array<string, array{nombre: string, total: int, municipios: array<string, array{nombre: string, despachos: list<array>}>}>
     */
    public static function todo(): array
    {
        return Cache::remember('directorio:contadores', now()->addHour(), function () {
            $estados = [];
            self::consulta()->get(['id', 'empresa', 'nombre', 'municipio', 'notas'])->each(function (Lead $l) use (&$estados) {
                $direccion = preg_match('/^Dirección: (.+)$/mu', (string) $l->notas, $m) ? trim($m[1]) : null;
                $cp = $direccion && preg_match('/\b(\d{5})\b/', $direccion, $c) ? $c[1] : null;
                $estado = self::estadoPorCp($cp);
                if (! $estado || ! $l->municipio) {
                    return;
                }
                $personal = preg_match('/^Personal: (.+)$/mu', (string) $l->notas, $p) ? trim($p[1]) : null;
                $e = Str::slug($estado);
                $mu = Str::slug($l->municipio);
                $estados[$e]['nombre'] = $estado;
                $estados[$e]['municipios'][$mu]['nombre'] = $l->municipio;
                $estados[$e]['municipios'][$mu]['despachos'][] = [
                    'id' => $l->id, 'nombre' => self::nombre($l->empresa ?: $l->nombre),
                    'direccion' => $direccion ? self::nombre($direccion) : null, 'personal' => $personal,
                ];
            });
            foreach ($estados as &$e) {
                foreach ($e['municipios'] as &$m) {
                    usort($m['despachos'], fn ($a, $b) => strcmp(Str::ascii($a['nombre']), Str::ascii($b['nombre'])));
                }
                uasort($e['municipios'], fn ($a, $b) => count($b['despachos']) <=> count($a['despachos']));
                $e['total'] = array_sum(array_map(fn ($m) => count($m['despachos']), $e['municipios']));
            }
            uasort($estados, fn ($a, $b) => strcmp(Str::ascii($a['nombre']), Str::ascii($b['nombre'])));

            return $estados;
        });
    }

    public static function olvidar(): void
    {
        Cache::forget('directorio:contadores');
    }

    /** Los despachos del CRM de Juancker, estén o no visibles. */
    public static function consultaBase()
    {
        return Lead::where('organization_id', (int) config('services.crm_envio.organizacion'))->where('giro', 'like', '%contab%');
    }

    public static function consulta()
    {
        return self::consultaBase()->whereNull('fuera_del_directorio_at')
            ->where(fn ($q) => $q->whereNull('motivo_descarte')->orWhereNotIn('motivo_descarte', ['no_contactar', 'datos_malos']));
    }

    /** "TERAN BATRES Y COMPAÑIA" → "Teran Batres y Compañia"; deja las siglas cortas (SC, RFC). */
    public static function nombre(string $texto): string
    {
        $palabras = preg_split('/\s+/u', trim($texto));

        return implode(' ', array_map(function ($p, $i) {
            $min = mb_strtolower($p);
            if ($i > 0 && in_array($min, self::MINUSCULAS, true)) {
                return $min;
            }
            if (preg_match('/^(S\.?C\.?|S\.?A\.?|C\.?V\.?|SC|SA|CV|SAS|RL|S\.?C\.?P\.?)[,.]?$/u', $p)) {
                return $p;
            }

            return mb_convert_case($min, MB_CASE_TITLE);
        }, $palabras, array_keys($palabras)));
    }
}
