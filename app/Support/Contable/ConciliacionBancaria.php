<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\MovimientoBancario;
use App\Models\Poliza;
use App\Models\PolizaMovimiento;
use App\Models\SaldoBancario;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Conciliación bancaria de un contribuyente del despacho: se sube el estado de
 * cuenta de una cuenta de bancos, cada renglón se liga con el o los movimientos
 * de póliza que lo explican (solo, por importe y fecha cercana, o a mano) y lo
 * que el banco trae y la contabilidad no (comisiones, intereses) se registra
 * con una póliza. El reporte parte del saldo en libros y llega al del banco.
 *
 * Signos: depósito = cargo a la cuenta de bancos; retiro = abono.
 */
class ConciliacionBancaria
{
    /** Pólizas que no son dinero que pasó por el banco. */
    public const SIN_BANCO = ['apertura', 'cierre', 'traspaso', RevaluacionCambiaria::ORIGEN];

    /** Días de diferencia que acepta el emparejado automático. */
    public const DIAS = 10;

    /** Días alrededor del movimiento para sugerir pólizas a mano. */
    public const DIAS_SUGERENCIAS = 45;

    public function __construct(private Contribuyente $c) {}

    /** Cuentas que se concilian: afectables, de bancos (agrupador 102 o rol bancos). */
    public function cuentas(): Collection
    {
        return $this->c->cuentas()->where('afectable', true)->whereNull('rfc_tercero')
            ->where(fn ($q) => $q->where('codigo_agrupador', 'like', '102.%')->orWhere('rol', 'bancos'))
            ->orderBy('codigo')->get();
    }

    public function cuenta(int $id): CuentaContable
    {
        $cuenta = $this->cuentas()->firstWhere('id', $id);
        if (! $cuenta) {
            throw ValidationException::withMessages(['cuenta' => __('Elige una cuenta de bancos del catálogo.')]);
        }

        return $cuenta;
    }

    // ---------------------------------------------------------------- lectura

    /**
     * Lee un estado de cuenta (CSV, TSV, separado por ";" o "|", o XLSX) y
     * reconoce las columnas por su encabezado.
     *
     * @return array{filas: array<int, array{fecha: string, descripcion: string, referencia: ?string, deposito: float, retiro: float, saldo: ?float}>, errores: array<int, string>}
     */
    public static function leer(string $contenido, bool $xlsx = false): array
    {
        $tablas = $xlsx ? [self::xlsx($contenido)] : array_map(fn ($sep) => self::texto($contenido, $sep), ["\t", ';', '|', ',']);
        foreach ($tablas as $tabla) {
            foreach (array_slice($tabla, 0, 20, true) as $i => $fila) {
                if ($columnas = self::columnas($fila)) {
                    return self::filas(array_slice($tabla, $i + 1), $columnas, $i + 1);
                }
            }
        }

        return ['filas' => [], 'errores' => [__('No encontré los encabezados. El archivo necesita columnas de fecha, descripción y depósitos y retiros (o una de importe con signo).')]];
    }

    /** @return array<int, array<int, string>> */
    private static function texto(string $texto, string $sep): array
    {
        $texto = preg_replace('/^\xEF\xBB\xBF/', '', $texto);
        if (! mb_check_encoding($texto, 'UTF-8')) {
            $texto = mb_convert_encoding($texto, 'UTF-8', 'Windows-1252');
        }

        return array_map(fn ($l) => array_map('trim', str_getcsv($l, $sep)), preg_split('/\r\n|\r|\n/', trim($texto)));
    }

    /** Primera hoja de un XLSX, sin librerías: sharedStrings + sheet. @return array<int, array<int, string>> */
    private static function xlsx(string $contenido): array
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($ruta, $contenido);
        $zip = new ZipArchive;
        try {
            if ($zip->open($ruta) !== true) {
                return [];
            }
            $compartidas = [];
            if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
                foreach (simplexml_load_string($xml, options: LIBXML_NONET)->si as $si) {
                    $compartidas[] = isset($si->t) ? (string) $si->t : implode('', array_map('strval', iterator_to_array($si->r->t ?? [], false)));
                }
            }
            $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
            for ($i = 0; $hoja === false && $i < $zip->numFiles; $i++) {
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $zip->getNameIndex($i))) {
                    $hoja = $zip->getFromIndex($i);
                }
            }
            if ($hoja === false) {
                return [];
            }
            $tabla = [];
            foreach (simplexml_load_string($hoja, options: LIBXML_NONET)->sheetData->row as $row) {
                $fila = [];
                foreach ($row->c as $celda) {
                    preg_match('/^[A-Z]+/', (string) $celda['r'], $m);
                    $col = 0;
                    foreach (str_split($m[0] ?? 'A') as $letra) {
                        $col = $col * 26 + ord($letra) - 64;
                    }
                    $t = (string) $celda['t'];
                    $valor = match ($t) {
                        's' => $compartidas[(int) $celda->v] ?? '',
                        'inlineStr' => (string) ($celda->is->t ?? ''),
                        default => (string) $celda->v,
                    };
                    $fila[$col - 1] = trim($valor);
                }
                if ($fila) {
                    $tabla[] = array_replace(array_fill(0, max(array_keys($fila)) + 1, ''), $fila);
                }
            }

            return $tabla;
        } finally {
            $zip->close();
            @unlink($ruta);
        }
    }

    /** Qué columna es qué, por el texto del encabezado. @return array<string, int>|null */
    private static function columnas(array $fila): ?array
    {
        $claves = [
            'saldo' => ['saldo'],
            'fecha' => ['fecha'],
            'retiro' => ['retiro', 'cargo', 'debito', 'debe', 'egreso', 'salida'],
            'deposito' => ['deposito', 'abono', 'credito', 'haber', 'ingreso', 'entrada'],
            'importe' => ['importe', 'monto', 'cantidad'],
            'referencia' => ['referencia', 'folio', 'rastreo', 'autorizacion'],
            'descripcion' => ['descrip', 'concepto', 'detalle', 'movimiento', 'leyenda', 'transaccion', 'operacion'],
        ];
        $columnas = [];
        foreach ($fila as $i => $texto) {
            $t = strtolower(strtr(trim((string) $texto), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
            if ($t === '' || preg_match('/^[\d\s$.,\/-]+$/', $t)) {
                continue;
            }
            foreach ($claves as $rol => $palabras) {
                if (! isset($columnas[$rol]) && array_filter($palabras, fn ($p) => str_contains($t, $p))) {
                    $columnas[$rol] = $i;
                    break;
                }
            }
        }
        $importes = (isset($columnas['retiro']) && isset($columnas['deposito'])) || isset($columnas['importe']);

        return isset($columnas['fecha']) && $importes ? $columnas : null;
    }

    private static function filas(array $tabla, array $col, int $saltadas): array
    {
        $filas = [];
        $errores = [];
        foreach ($tabla as $n => $c) {
            $valor = fn (string $rol) => isset($col[$rol]) ? trim((string) ($c[$col[$rol]] ?? '')) : '';
            if (implode('', $c) === '') {
                continue;
            }
            $fecha = self::fecha($valor('fecha'));
            if (! $fecha) {
                if (preg_match('/total|saldo|resumen/i', implode(' ', $c)) || $valor('fecha') === '') {
                    continue; // renglones de totales o de saldo inicial
                }
                $errores[] = __('Renglón :n: no entiendo la fecha ":f".', ['n' => $n + $saltadas + 1, 'f' => mb_substr($valor('fecha'), 0, 30)]);

                continue;
            }
            if (isset($col['retiro'], $col['deposito'])) {
                [$deposito, $retiro] = [abs(self::monto($valor('deposito')) ?? 0), abs(self::monto($valor('retiro')) ?? 0)];
            } else {
                $importe = self::monto($valor('importe')) ?? 0;
                [$deposito, $retiro] = [max($importe, 0), max(-$importe, 0)];
            }
            if ($deposito == 0 && $retiro == 0) {
                continue;
            }
            $filas[] = [
                'fecha' => $fecha, 'descripcion' => mb_substr(preg_replace('/\s+/u', ' ', $valor('descripcion')) ?: '-', 0, 300),
                'referencia' => mb_substr($valor('referencia'), 0, 60) ?: null,
                'deposito' => round($deposito, 2), 'retiro' => round($retiro, 2),
                'saldo' => isset($col['saldo']) ? self::monto($valor('saldo')) : null,
            ];
        }

        return compact('filas', 'errores');
    }

    /** dd/mm/aaaa, dd-mm-aa, aaaa-mm-dd, 05/NOV/2026, 5 nov 2026 o número de serie de Excel. */
    public static function fecha(string $texto): ?string
    {
        $texto = trim($texto);
        if (is_numeric($texto) && $texto > 20000 && $texto < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $texto)->toDateString();
        }
        $meses = ['ene' => 1, 'jan' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7,
            'ago' => 8, 'aug' => 8, 'sep' => 9, 'set' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12, 'dec' => 12];
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $texto, $m)) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/', $texto, $m)) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.\-\s]+([a-zA-Z]{3})[a-zA-Z]*\.?[\/.\-\s]+(\d{2,4})\b/u', $texto, $m) && isset($meses[strtolower($m[2])])) {
            [$d, $mes, $a] = [(int) $m[1], $meses[strtolower($m[2])], (int) $m[3]];
        } else {
            return null;
        }
        $a += $a < 100 ? 2000 : 0;

        return checkdate($mes, $d, $a) ? sprintf('%04d-%02d-%02d', $a, $mes, $d) : null;
    }

    /** "$1,234.56", "(1,234.56)", "1234,56", "100.00-" → número; vacío o "-" → null. */
    public static function monto(string $texto): ?float
    {
        $t = str_replace(['$', ' ', "\u{00A0}", 'MXN', 'USD'], '', trim($texto));
        if ($t === '' || $t === '-') {
            return null;
        }
        $negativo = (bool) preg_match('/^\(.*\)$|-$|^-/', $t);
        $t = trim($t, '()-+');
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $t)) {
            $t = str_replace(',', '', $t);
        } elseif (preg_match('/^\d+,\d{1,2}$/', $t)) {
            $t = str_replace(',', '.', $t);
        } else {
            $t = str_replace(',', '', $t);
        }

        return is_numeric($t) ? ($negativo ? -1 : 1) * (float) $t : null;
    }

    // ------------------------------------------------------------- operación

    /**
     * Guarda los renglones (los repetidos de una subida anterior no se
     * duplican) y el saldo final de cada mes si el archivo trae saldo.
     *
     * @return array{nuevos: int, repetidos: int, avisos: array<int, string>}
     */
    public function importar(CuentaContable $cuenta, array $filas, ?int $userId): array
    {
        if (count($filas) > 1 && $filas[0]['fecha'] > end($filas)['fecha']) {
            $filas = array_reverse($filas); // del más reciente al más antiguo
        }
        [$nuevos, $repetidos, $vistos, $saldos, $descuadres, $anterior] = [0, 0, [], [], 0, null];

        DB::transaction(function () use ($cuenta, $filas, $userId, &$nuevos, &$repetidos, &$vistos, &$saldos, &$descuadres, &$anterior) {
            foreach ($filas as $f) {
                $base = implode('|', [$cuenta->id, $f['fecha'], mb_strtolower($f['descripcion']), $f['referencia'],
                    number_format($f['deposito'], 2, '.', ''), number_format($f['retiro'], 2, '.', ''), $f['saldo'] === null ? '' : number_format($f['saldo'], 2, '.', '')]);
                $vistos[$base] = ($vistos[$base] ?? 0) + 1;
                $m = MovimientoBancario::firstOrCreate(['contribuyente_id' => $this->c->id, 'huella' => sha1($base.'|'.$vistos[$base])], [
                    'organization_id' => $this->c->organization_id, 'cuenta_contable_id' => $cuenta->id, 'user_id' => $userId,
                ] + $f);
                $m->wasRecentlyCreated ? $nuevos++ : $repetidos++;

                if ($f['saldo'] !== null) {
                    if ($anterior !== null && abs($anterior + $f['deposito'] - $f['retiro'] - $f['saldo']) >= 0.01) {
                        $descuadres++;
                    }
                    $anterior = $f['saldo'];
                    $saldos[substr($f['fecha'], 0, 7)] = $f['saldo'];
                }
            }
            foreach ($saldos as $mes => $saldo) {
                $this->guardarSaldo($cuenta, (int) substr($mes, 0, 4), (int) substr($mes, 5, 2), $saldo);
            }
        });

        $avisos = $descuadres ? [__('En :n renglones el saldo del archivo no cuadra con el anterior más depósitos menos retiros: revisa que las columnas de depósito y retiro no estén al revés.', ['n' => $descuadres])] : [];

        return compact('nuevos', 'repetidos', 'avisos');
    }

    public function guardarSaldo(CuentaContable $cuenta, int $ejercicio, int $periodo, float $saldo): void
    {
        SaldoBancario::updateOrCreate(['cuenta_contable_id' => $cuenta->id, 'ejercicio' => $ejercicio, 'periodo' => $periodo],
            ['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'saldo' => round($saldo, 2)]);
    }

    /** Movimientos de póliza de la cuenta que todavía no están ligados al banco. */
    public function libres(CuentaContable $cuenta): Builder
    {
        return PolizaMovimiento::query()->join('polizas as p', 'p.id', '=', 'poliza_movimientos.poliza_id')
            ->where('p.contribuyente_id', $this->c->id)->where('poliza_movimientos.cuenta_contable_id', $cuenta->id)
            ->whereNull('poliza_movimientos.movimiento_bancario_id')->whereNotIn('p.origen', self::SIN_BANCO)
            ->select('poliza_movimientos.*', 'p.fecha as fecha_poliza', 'p.tipo as tipo_poliza', 'p.numero as numero_poliza',
                'p.periodo as periodo_poliza', 'p.concepto as concepto_poliza');
    }

    /** Liga solo lo que coincide en importe exacto y con fecha a menos de DIAS días; el más cercano primero. */
    public function emparejar(CuentaContable $cuenta): int
    {
        $pendientes = MovimientoBancario::where('contribuyente_id', $this->c->id)->where('cuenta_contable_id', $cuenta->id)
            ->whereNull('conciliacion')->orderBy('fecha')->orderBy('id')->get();
        if ($pendientes->isEmpty()) {
            return 0;
        }
        // En una cuenta en divisas se compara el importe en divisas; sin él no se puede emparejar
        $libres = $this->libres($cuenta)
            ->whereBetween('p.fecha', [$pendientes->min('fecha')->copy()->subDays(self::DIAS), $pendientes->max('fecha')->copy()->addDays(self::DIAS)])
            ->get()->filter(fn ($m) => BancosDivisas::importe($m, $cuenta) !== null)
            ->groupBy(fn ($m) => self::centavos(BancosDivisas::importe($m, $cuenta)));

        $ligados = 0;
        DB::transaction(function () use ($pendientes, $libres, &$ligados) {
            $usados = [];
            foreach ($pendientes as $b) {
                $candidato = ($libres[self::centavos($b->importe())] ?? collect())
                    ->reject(fn ($m) => isset($usados[$m->id]))
                    ->map(fn ($m) => [$m, abs(Carbon::parse($m->fecha_poliza)->diffInDays($b->fecha))])
                    ->filter(fn ($par) => $par[1] <= self::DIAS)
                    ->sortBy([fn ($a, $z) => $a[1] <=> $z[1], fn ($a, $z) => $a[0]->id <=> $z[0]->id])->first();
                if ($candidato) {
                    $usados[$candidato[0]->id] = true;
                    PolizaMovimiento::whereKey($candidato[0]->id)->update(['movimiento_bancario_id' => $b->id]);
                    $b->update(['conciliacion' => 'auto']);
                    $ligados++;
                }
            }
        });

        return $ligados;
    }

    /** A mano: uno o varios movimientos de póliza que juntos suman el renglón del banco. */
    public function vincular(MovimientoBancario $b, array $ids): void
    {
        if ($b->conciliacion) {
            throw ValidationException::withMessages(['conciliacion' => __('Ese movimiento ya está conciliado.')]);
        }
        $movs = $this->libres($b->cuenta)->whereIn('poliza_movimientos.id', array_map('intval', $ids))->get();
        if ($movs->isEmpty() || $movs->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['conciliacion' => __('Elige movimientos de póliza de esta cuenta que no estén ligados.')]);
        }
        if ($movs->contains(fn ($m) => BancosDivisas::importe($m, $b->cuenta) === null)) {
            throw ValidationException::withMessages(['conciliacion' => __('Algún movimiento elegido no trae su importe en :m: captúralo abajo, en "Movimientos sin importe en divisas".', ['m' => $b->cuenta->moneda])]);
        }
        $suma = $movs->sum(fn ($m) => BancosDivisas::importe($m, $b->cuenta));
        if (self::centavos($suma) !== self::centavos($b->importe())) {
            throw ValidationException::withMessages(['conciliacion' => __('Los movimientos elegidos suman :s y el banco dice :b.',
                ['s' => number_format($suma, 2), 'b' => number_format($b->importe(), 2)])]);
        }
        DB::transaction(function () use ($b, $movs) {
            PolizaMovimiento::whereKey($movs->pluck('id'))->update(['movimiento_bancario_id' => $b->id]);
            $b->update(['conciliacion' => 'manual']);
        });
    }

    public function desvincular(MovimientoBancario $b): void
    {
        DB::transaction(function () use ($b) {
            PolizaMovimiento::where('movimiento_bancario_id', $b->id)->update(['movimiento_bancario_id' => null]);
            $b->update(['conciliacion' => null]);
        });
    }

    /**
     * Lo que el banco trae y la contabilidad no (comisiones, intereses): póliza
     * de ingresos o egresos contra la cuenta elegida, opcionalmente con IVA 16%
     * incluido (acreditable en retiros, trasladado en depósitos).
     */
    public function registrar(MovimientoBancario $b, CuentaContable $contra, bool $conIva, string $concepto, ?float $tipoCambio = null): Poliza
    {
        if ($b->conciliacion) {
            throw ValidationException::withMessages(['conciliacion' => __('Ese movimiento ya está conciliado.')]);
        }
        if (! $contra->afectable || (int) $contra->contribuyente_id !== (int) $this->c->id || (int) $contra->id === (int) $b->cuenta_contable_id) {
            throw ValidationException::withMessages(['conciliacion' => __('Elige otra cuenta que reciba movimientos.')]);
        }
        $entra = $b->importe() > 0;
        $total = abs($b->importe());
        // En una cuenta en divisas el renglón viene en divisas: la póliza va en pesos al tipo de cambio del día
        $divisa = null;
        if (BancosDivisas::enDivisas($b->cuenta)) {
            if (! $tipoCambio || $tipoCambio <= 0) {
                throw ValidationException::withMessages(['conciliacion' => __('Escribe el tipo de cambio de :m de ese día.', ['m' => $b->cuenta->moneda])]);
            }
            $divisa = [$b->cuenta->moneda, $total, $tipoCambio];
            $total = round($total * $tipoCambio, 2);
        }
        $base = $conIva ? round($total / 1.16, 2) : $total;
        $ivaCuenta = $conIva ? (new Catalogo($this->c))->rol($entra ? 'iva_trasladado_cobrado' : 'iva_acreditable_pagado') : null;
        if ($conIva && ! $ivaCuenta) {
            throw ValidationException::withMessages(['conciliacion' => __('Asigna en el catálogo la cuenta de IVA para el rol :r.', ['r' => __(Catalogo::ROLES[$entra ? 'iva_trasladado_cobrado' : 'iva_acreditable_pagado'])])]);
        }
        $concepto = mb_substr(trim($concepto) ?: $b->descripcion, 0, 300);
        // [cuenta, cargo, abono, ligado al banco, divisas]
        $lineas = $entra
            ? [[$b->cuenta, $total, 0, true, $divisa], [$contra, 0, $base, false, null]]
            : [[$contra, $base, 0, false, null], [$b->cuenta, 0, $total, true, $divisa]];
        if ($conIva) {
            array_splice($lineas, 1, 0, [[$ivaCuenta, $entra ? 0 : round($total - $base, 2), $entra ? round($total - $base, 2) : 0, false, null]]);
        }

        return DB::transaction(function () use ($b, $entra, $concepto, $lineas) {
            $fecha = $b->fecha->toDateString();
            [$ejercicio, $periodo] = [(int) $b->fecha->year, (int) $b->fecha->month];
            $tipo = $entra ? 'I' : 'E';
            $numero = (int) Poliza::where(['contribuyente_id' => $this->c->id, 'ejercicio' => $ejercicio, 'periodo' => $periodo, 'tipo' => $tipo])
                ->lockForUpdate()->max('numero') + 1;
            $poliza = Poliza::create(['organization_id' => $this->c->organization_id, 'contribuyente_id' => $this->c->id, 'tipo' => $tipo,
                'numero' => $numero, 'fecha' => $fecha, 'ejercicio' => $ejercicio, 'periodo' => $periodo, 'concepto' => $concepto, 'origen' => 'banco']);
            foreach ($lineas as $i => [$cuenta, $cargo, $abono, $ligado, $divisa]) {
                $poliza->movimientos()->create(['cuenta_contable_id' => $cuenta->id, 'orden' => $i + 1, 'concepto' => $concepto,
                    'cargo' => $cargo, 'abono' => $abono, 'movimiento_bancario_id' => $ligado ? $b->id : null,
                    'moneda' => $divisa[0] ?? null, 'importe_me' => $divisa[1] ?? null, 'tipo_cambio' => $divisa[2] ?? null]);
            }
            $b->update(['conciliacion' => 'registrada']);

            return $poliza;
        });
    }

    // --------------------------------------------------------------- reporte

    /**
     * Conciliación al cierre del mes: saldo en libros, partidas en tránsito y
     * lo del banco sin registrar; debe llegar al saldo del estado de cuenta.
     * Se concilia desde el mes del primer renglón del estado de cuenta: lo
     * registrado antes se da por cobrado.
     */
    public function reporte(CuentaContable $cuenta, int $ejercicio, int $periodo): array
    {
        $periodo = min($periodo, 12);
        $fin = Carbon::create($ejercicio, $periodo, 1)->endOfMonth()->toDateString();
        $primero = MovimientoBancario::where('contribuyente_id', $this->c->id)->where('cuenta_contable_id', $cuenta->id)->min('fecha');
        $inicio = $primero ? Carbon::parse($primero)->startOfMonth()->toDateString() : null; // los estados de cuenta son mensuales
        $hastaPeriodo = fn ($q, string $p = '') => $q->where(fn ($q) => $q->where($p.'ejercicio', '<', $ejercicio)
            ->orWhere(fn ($q) => $q->where($p.'ejercicio', $ejercicio)->where($p.'periodo', '<=', $periodo)));

        $fila = Balanza::del($this->c, $ejercicio, $periodo)->first(fn ($r) => $r->cuenta->id === $cuenta->id);
        $librosPesos = round(($fila->final ?? 0) * ($cuenta->naturaleza === 'A' ? -1 : 1), 2);
        // En divisas se concilia en la moneda de la cuenta (el estado de cuenta viene en esa moneda)
        $divisas = BancosDivisas::enDivisas($cuenta) ? (new BancosDivisas($this->c))->saldos($cuenta, $ejercicio, $periodo) : null;
        $libros = $divisas ? $divisas['divisas'] : $librosPesos;
        $banco = SaldoBancario::where('cuenta_contable_id', $cuenta->id)->where('ejercicio', $ejercicio)->where('periodo', $periodo)->value('saldo');

        // En libros y no en el banco (al cierre): sin ligar, o ligado a un renglón posterior
        $enTransito = $inicio ? PolizaMovimiento::query()->join('polizas as p', 'p.id', '=', 'poliza_movimientos.poliza_id')
            ->leftJoin('movimientos_bancarios as b', 'b.id', '=', 'poliza_movimientos.movimiento_bancario_id')
            ->where('p.contribuyente_id', $this->c->id)->where('poliza_movimientos.cuenta_contable_id', $cuenta->id)
            ->whereNotIn('p.origen', self::SIN_BANCO)->where('p.fecha', '>=', $inicio)
            ->where(fn ($q) => $hastaPeriodo($q, 'p.'))
            ->where(fn ($q) => $q->whereNull('b.id')->orWhere('b.fecha', '>', $fin))
            ->orderBy('p.fecha')->get(['poliza_movimientos.*', 'p.fecha as fecha_poliza', 'p.tipo as tipo_poliza', 'p.numero as numero_poliza', 'p.periodo as periodo_poliza'])
            : collect();

        // En el banco y no en libros (al cierre): sin ligar, o ligado sólo a pólizas de un periodo posterior
        $sinRegistrar = MovimientoBancario::where('contribuyente_id', $this->c->id)->where('cuenta_contable_id', $cuenta->id)
            ->where('fecha', '<=', $fin)
            ->where(fn ($q) => $q->whereNull('conciliacion')->orWhereDoesntHave('movimientos', fn ($m) => $m->whereHas('poliza', fn ($p) => $hastaPeriodo($p))))
            ->orderBy('fecha')->orderBy('id')->get();

        $depositosTransito = round($enTransito->sum(fn ($m) => max(BancosDivisas::importe($m, $cuenta) ?? 0, 0)), 2);
        $retirosTransito = round($enTransito->sum(fn ($m) => max(-(BancosDivisas::importe($m, $cuenta) ?? 0), 0)), 2);
        $depositosBanco = round($sinRegistrar->sum('deposito'), 2);
        $retirosBanco = round($sinRegistrar->sum('retiro'), 2);
        $calculado = round($libros - $depositosTransito + $retirosTransito + $depositosBanco - $retirosBanco, 2);

        return compact('libros', 'librosPesos', 'banco', 'enTransito', 'sinRegistrar', 'depositosTransito', 'retirosTransito', 'depositosBanco', 'retirosBanco', 'calculado', 'inicio') + [
            'moneda' => $divisas ? $cuenta->moneda : null, 'sinDivisas' => $divisas['sin_divisas'] ?? 0,
            'diferencia' => $banco === null ? null : round((float) $banco - $calculado, 2),
        ];
    }

    private static function centavos(float|string $n): int
    {
        return (int) round((float) $n * 100);
    }
}
