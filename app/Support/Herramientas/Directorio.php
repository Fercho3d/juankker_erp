<?php

namespace App\Support\Herramientas;

use App\Models\DirectorioDespacho;
use App\Models\Lead;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Directorio público y nacional de despachos contables, con los datos públicos
 * del DENUE (INEGI) en `directorio_despachos` (`directorio:traer`). Sólo nombre
 * y domicilio; nunca correo, teléfono ni tamaño. Fuera quedan los ocultos
 * (`directorio:quitar`) y los que en el CRM de Juancker pidieron no ser
 * contactados, salir del directorio o tienen datos malos.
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

    /** Claves de estado del INEGI, con los mismos nombres que `CP`. */
    public const ENTIDADES = [
        '01' => 'Aguascalientes', '02' => 'Baja California', '03' => 'Baja California Sur', '04' => 'Campeche', '05' => 'Coahuila',
        '06' => 'Colima', '07' => 'Chiapas', '08' => 'Chihuahua', '09' => 'Ciudad de México', '10' => 'Durango', '11' => 'Guanajuato',
        '12' => 'Guerrero', '13' => 'Hidalgo', '14' => 'Jalisco', '15' => 'Estado de México', '16' => 'Michoacán', '17' => 'Morelos',
        '18' => 'Nayarit', '19' => 'Nuevo León', '20' => 'Oaxaca', '21' => 'Puebla', '22' => 'Querétaro', '23' => 'Quintana Roo',
        '24' => 'San Luis Potosí', '25' => 'Sinaloa', '26' => 'Sonora', '27' => 'Tabasco', '28' => 'Tamaulipas', '29' => 'Tlaxcala',
        '30' => 'Veracruz', '31' => 'Yucatán', '32' => 'Zacatecas',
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

    private const LLAVE = 'directorio:contadores';

    /**
     * Estados → municipios con cuántos despachos tiene cada uno, ordenado. La
     * lista de cada municipio va en su propia llave (`despachos()`), para que
     * una página no cargue el país entero. Se rehace cada hora.
     *
     * @return array<string, array{nombre: string, total: int, municipios: array<string, array{nombre: string, total: int}>}>
     */
    public static function todo(): array
    {
        return Cache::get(self::LLAVE) ?? self::construir();
    }

    /** @return list<array{id: int, nombre: string, direccion: ?string}>|null null = no existe ese municipio */
    public static function despachos(string $estado, string $municipio): ?array
    {
        if (! isset(self::todo()[$estado]['municipios'][$municipio])) {
            return null;
        }

        return Cache::get(self::LLAVE.":{$estado}:{$municipio}") ?? (self::construir() ? Cache::get(self::LLAVE.":{$estado}:{$municipio}") : null);
    }

    /** Lee los despachos una vez y guarda el índice y la lista de cada municipio. */
    public static function construir(): array
    {
        $fuera = self::fueraPorElCrm();
        $estados = [];
        DirectorioDespacho::whereNull('oculto_at')->select(['id', 'nombre', 'direccion', 'cp', 'municipio', 'estado'])->lazyById(2000)
            ->each(function (DirectorioDespacho $d) use (&$estados, $fuera) {
                if (isset($fuera[self::huella($d->nombre, $d->cp)])) {
                    return;
                }
                $e = Str::slug($d->estado);
                $mu = Str::slug($d->municipio);
                $estados[$e]['nombre'] = $d->estado;
                $estados[$e]['municipios'][$mu]['nombre'] = $d->municipio;
                $estados[$e]['municipios'][$mu]['despachos'][] = [
                    'id' => $d->id, 'nombre' => self::nombre($d->nombre), 'direccion' => $d->direccion ? self::nombre($d->direccion) : null,
                ];
            });

        $hasta = now()->addHour();
        foreach ($estados as $e => &$estado) {
            foreach ($estado['municipios'] as $mu => &$m) {
                usort($m['despachos'], fn ($a, $b) => strcmp(Str::ascii($a['nombre']), Str::ascii($b['nombre'])));
                Cache::put(self::LLAVE.":{$e}:{$mu}", $m['despachos'], $hasta->copy()->addMinutes(5));
                $m = ['nombre' => $m['nombre'], 'total' => count($m['despachos'])];
            }
            unset($m);
            uasort($estado['municipios'], fn ($a, $b) => $b['total'] <=> $a['total']);
            $estado['total'] = array_sum(array_column($estado['municipios'], 'total'));
        }
        unset($estado);
        uasort($estados, fn ($a, $b) => strcmp(Str::ascii($a['nombre']), Str::ascii($b['nombre'])));
        Cache::put(self::LLAVE, $estados, $hasta);

        return $estados;
    }

    /** Sin el índice, la siguiente visita rehace todo, listas de municipios incluidas. */
    public static function olvidar(): void
    {
        Cache::forget(self::LLAVE);
    }

    /** Los despachos del CRM de Juancker (de ahí salen las bajas que pidieron por correo). */
    public static function consultaBase()
    {
        return Lead::where('organization_id', (int) config('services.crm_envio.organizacion'))->where('giro', 'like', '%contab%');
    }

    /** Huellas (nombre + CP) de los que en el CRM pidieron no ser contactados o salir, o tienen datos malos. */
    private static function fueraPorElCrm(): array
    {
        $fuera = [];
        self::consultaBase()->where(fn ($q) => $q->whereNotNull('fuera_del_directorio_at')->orWhereIn('motivo_descarte', ['no_contactar', 'datos_malos']))
            ->get(['empresa', 'nombre', 'notas'])->each(function (Lead $l) use (&$fuera) {
                $cp = preg_match('/^Dirección: .*\b(\d{5})\b/mu', (string) $l->notas, $m) ? $m[1] : null;
                $fuera[self::huella($l->empresa ?: $l->nombre, $cp)] = true;
            });

        return $fuera;
    }

    public static function huella(?string $nombre, ?string $cp): string
    {
        return Str::slug((string) $nombre).'|'.$cp;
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
