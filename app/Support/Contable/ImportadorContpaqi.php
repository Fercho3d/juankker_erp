<?php

namespace App\Support\Contable;

use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\Poliza;
use Illuminate\Support\Facades\DB;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Migración desde CONTPAQi (o cualquier sistema) con los XML de contabilidad
 * electrónica que ya genera para el SAT, versiones 1.1 y 1.3, sueltos o en ZIP:
 *
 * - Catálogo (CT): da de alta o corrige las cuentas, con su naturaleza.
 * - Balanza (BN/BC): su saldo final queda como saldos iniciales del mes siguiente.
 * - Pólizas (PL): pólizas históricas (origen `importada`); volver a subir un mes
 *   lo reemplaza. Sus UUID marcan como contabilizados esos CFDI, para no
 *   registrarlos dos veces.
 *
 * Se procesan en ese orden, sin importar cómo vengan.
 */
class ImportadorContpaqi
{
    private const ORDEN = ['Catalogo' => 1, 'Balanza' => 2, 'Polizas' => 3];

    /** @var array<int, array{0: string, 1: SimpleXMLElement}> */
    private array $documentos = [];

    /** @var array<int, string> */
    public array $errores = [];

    public array $resumen = ['cuentas_nuevas' => 0, 'cuentas_actualizadas' => 0, 'plantilla_quitada' => 0, 'roles' => 0,
        'saldos' => null, 'polizas' => 0, 'cfdis_ligados' => 0];

    public function __construct(private Contribuyente $contribuyente) {}

    public function archivo(string $ruta, string $nombre): void
    {
        if (str_ends_with(strtolower($nombre), '.zip')) {
            $zip = new ZipArchive;
            if ($zip->open($ruta) !== true) {
                $this->errores[] = __(':f: no se pudo abrir el ZIP.', ['f' => $nombre]);

                return;
            }
            for ($i = 0; $i < min($zip->numFiles, 200); $i++) {
                $interno = $zip->getNameIndex($i);
                if (str_ends_with(strtolower($interno), '.xml') && ($zip->statIndex($i)['size'] ?? 0) <= 100 * 1024 * 1024) {
                    $this->agregar((string) $zip->getFromIndex($i), basename($interno));
                }
            }
            $zip->close();

            return;
        }
        $this->agregar((string) file_get_contents($ruta), $nombre);
    }

    private function agregar(string $xml, string $nombre): void
    {
        try {
            $doc = new SimpleXMLElement($xml, LIBXML_NONET);
        } catch (Throwable) {
            $this->errores[] = __(':f: no es un XML válido.', ['f' => $nombre]);

            return;
        }
        $raiz = $doc->getName();
        $espacios = $doc->getNamespaces();
        if (! isset(self::ORDEN[$raiz]) || ! str_contains((string) reset($espacios), 'ContabilidadE')) {
            $this->errores[] = __(':f: no es catálogo, balanza ni pólizas de contabilidad electrónica.', ['f' => $nombre]);

            return;
        }
        if (strtoupper((string) $doc['RFC']) !== $this->contribuyente->rfc) {
            $this->errores[] = __(':f: es del RFC :r, no de este contribuyente.', ['f' => $nombre, 'r' => (string) $doc['RFC']]);

            return;
        }
        $this->documentos[] = [$raiz, $doc];
    }

    public function procesar(bool $quitarPlantilla = false): void
    {
        usort($this->documentos, fn ($a, $b) => [self::ORDEN[$a[0]], (int) $a[1]['Anio'], (int) $a[1]['Mes']]
            <=> [self::ORDEN[$b[0]], (int) $b[1]['Anio'], (int) $b[1]['Mes']]);
        $hubo = array_count_values(array_column($this->documentos, 0));
        $balanza = $this->balanzaParaSaldos();

        foreach ($this->documentos as [$tipo, $doc]) {
            if ($tipo === 'Balanza' && $doc !== $balanza) {
                continue;
            }
            match ($tipo) {
                'Catalogo' => $this->catalogo($doc),
                'Balanza' => $this->balanza($doc),
                'Polizas' => $this->polizas($doc),
            };
        }

        if (isset($hubo['Catalogo'])) {
            $catalogo = new Catalogo($this->contribuyente);
            if ($quitarPlantilla) {
                $this->resumen['plantilla_quitada'] = $catalogo->quitarPlantillaSinUso();
            }
            $this->resumen['roles'] = $catalogo->asignarRolesPorAgrupador();
        }
    }

    /**
     * Una sola balanza da los saldos iniciales: con pólizas, la del mes anterior
     * a la primera; sin pólizas, la más reciente.
     */
    private function balanzaParaSaldos(): ?SimpleXMLElement
    {
        $periodo = fn ($d) => (int) $d['Anio'] * 100 + min((int) $d['Mes'], 12);
        $balanzas = array_column(array_filter($this->documentos, fn ($d) => $d[0] === 'Balanza'), 1);
        $polizas = array_column(array_filter($this->documentos, fn ($d) => $d[0] === 'Polizas'), 1);
        if (! $balanzas) {
            return null;
        }
        if (! $polizas) {
            return end($balanzas); // ya vienen ordenadas por año y mes
        }
        $primera = min(array_map($periodo, $polizas));
        $antes = intdiv($primera, 100) * 100 + $primera % 100 - 1;
        $antes = $primera % 100 === 1 ? (intdiv($primera, 100) - 1) * 100 + 12 : $antes;
        foreach (array_reverse($balanzas) as $b) {
            if ($periodo($b) === $antes) {
                return $b;
            }
        }
        $this->errores[] = __('Para los saldos iniciales sube la balanza del mes anterior a las primeras pólizas (:m).', ['m' => sprintf('%02d/%04d', $antes % 100, intdiv($antes, 100))]);

        return null;
    }

    private function catalogo(SimpleXMLElement $doc): void
    {
        $filas = [];
        foreach ($this->hijos($doc, 'Ctas') as $c) {
            $a = self::atributos($c);
            $agrupador = $a['CodAgrup'] ?? '';
            $filas[] = [
                'codigo' => $a['NumCta'] ?? '', 'nombre' => mb_substr($a['Desc'] ?? '', 0, 255), 'padre' => $a['SubCtaDe'] ?? '',
                'agrupador' => CodigoAgrupador::existe($agrupador) ? $agrupador : '',
                'naturaleza' => in_array($a['Natur'] ?? '', ['D', 'A'], true) ? $a['Natur'] : null, 'nivel' => (int) ($a['Nivel'] ?? 1),
            ];
            if ($agrupador !== '' && ! CodigoAgrupador::existe($agrupador)) {
                $this->errores[] = __('La cuenta :c trae el código agrupador :a, que no existe en el catálogo vigente del SAT.', ['c' => $a['NumCta'] ?? '', 'a' => $agrupador]);
            }
        }
        // Los padres antes que sus hijas
        usort($filas, fn ($a, $b) => [$a['nivel'], $a['codigo']] <=> [$b['nivel'], $b['codigo']]);
        $r = (new Catalogo($this->contribuyente))->importarFilas(array_filter($filas, fn ($f) => $f['codigo'] !== '' && $f['nombre'] !== ''));
        $this->resumen['cuentas_nuevas'] += $r['nuevas'];
        $this->resumen['cuentas_actualizadas'] += $r['actualizadas'];
        array_push($this->errores, ...$r['errores']);
    }

    /** El saldo final del mes es el inicial del siguiente. */
    private function balanza(SimpleXMLElement $doc): void
    {
        [$anio, $mes] = [(int) $doc['Anio'], (int) $doc['Mes']];
        [$anio, $mes] = $mes >= 12 ? [$anio + 1, 1] : [$anio, $mes + 1];
        $renglones = [];
        foreach ($this->hijos($doc, 'Ctas') as $c) {
            $a = self::atributos($c);
            $renglones[] = ($a['NumCta'] ?? '')."\t".($a['SaldoFin'] ?? '0');
        }

        try {
            (new SaldosIniciales($this->contribuyente))->guardar(implode("\n", $renglones), $anio, $mes);
            $this->resumen['saldos'] = sprintf('%02d/%04d', $mes, $anio);
        } catch (\Illuminate\Validation\ValidationException $e) {
            array_push($this->errores, ...array_merge(...array_values($e->errors())));
        }
    }

    private function polizas(SimpleXMLElement $doc): void
    {
        [$anio, $mes] = [(int) $doc['Anio'], (int) $doc['Mes']];
        $cuentas = $this->contribuyente->cuentas()->get(['id', 'codigo', 'afectable'])->keyBy('codigo');

        DB::transaction(function () use ($doc, $anio, $mes, $cuentas) {
            $viejas = $this->contribuyente->polizas()->where('origen', 'importada')->where('ejercicio', $anio)->where('periodo', $mes)->pluck('id');
            CfdiContable::whereIn('poliza_id', $viejas)->update(['estado' => 'pendiente', 'poliza_id' => null]);
            Poliza::whereIn('id', $viejas)->delete();

            foreach ($this->hijos($doc, 'Poliza') as $p) {
                $a = self::atributos($p);
                $lineas = [];
                $falta = null;
                foreach ($this->hijos($p, 'Transaccion') as $t) {
                    $ta = self::atributos($t);
                    $cuenta = $cuentas[$ta['NumCta'] ?? ''] ?? null;
                    if (! $cuenta) {
                        $falta = $ta['NumCta'] ?? '';

                        break;
                    }
                    $comp = $this->hijos($t, 'CompNal')[0] ?? null;
                    $ca = $comp ? self::atributos($comp) : [];
                    $lineas[] = ['cuenta_contable_id' => $cuenta->id, 'concepto' => mb_substr($ta['Concepto'] ?? '', 0, 255),
                        'cargo' => round((float) ($ta['Debe'] ?? 0), 2), 'abono' => round((float) ($ta['Haber'] ?? 0), 2),
                        'uuid' => isset($ca['UUID_CFDI']) ? strtoupper($ca['UUID_CFDI']) : null, 'rfc' => $ca['RFC'] ?? null];
                }
                $id = $a['NumUnIdenPol'] ?? '?';
                if ($falta !== null) {
                    $this->errores[] = __('Póliza :p de :m: la cuenta :c no está en el catálogo; no se importó.', ['p' => $id, 'm' => "$mes/$anio", 'c' => $falta]);

                    continue;
                }
                if (! $lineas || round(array_sum(array_column($lineas, 'cargo')) - array_sum(array_column($lineas, 'abono')), 2) != 0) {
                    $this->errores[] = __('Póliza :p de :m no cuadra; no se importó.', ['p' => $id, 'm' => "$mes/$anio"]);

                    continue;
                }
                $this->crearPoliza($a, $lineas, $anio, $mes);
            }
        });
    }

    private function crearPoliza(array $a, array $lineas, int $anio, int $mes): void
    {
        $tipo = self::tipo($a['NumUnIdenPol'] ?? '');
        $poliza = Poliza::create([
            'organization_id' => $this->contribuyente->organization_id, 'contribuyente_id' => $this->contribuyente->id,
            'tipo' => $tipo, 'numero' => Poliza::siguienteNumero($this->contribuyente->id, $anio, $mes, $tipo),
            'fecha' => $a['Fecha'] ?? sprintf('%04d-%02d-01', $anio, $mes), 'ejercicio' => $anio, 'periodo' => $mes,
            'origen' => 'importada', 'concepto' => mb_substr(trim(($a['Concepto'] ?? '').' ('.($a['NumUnIdenPol'] ?? '').')'), 0, 300),
        ]);
        foreach ($lineas as $i => $l) {
            $poliza->movimientos()->create($l + ['orden' => $i + 1, 'concepto' => $l['concepto'] ?: $poliza->concepto]);
        }
        $this->resumen['polizas']++;

        $uuids = array_filter(array_column($lineas, 'uuid'));
        if ($uuids) {
            $this->resumen['cfdis_ligados'] += $this->contribuyente->cfdis()->whereIn('uuid', $uuids)->where('estado', '!=', 'contabilizado')
                ->update(['estado' => 'contabilizado', 'poliza_id' => $poliza->id, 'motivo' => null]);
        }
    }

    /** "I 5", "Ingresos 5", "E-12", "Diario 3"…; si no se sabe, diario. */
    public static function tipo(string $numUnIden): string
    {
        return preg_match('/^\s*(I|E|D)(?![a-z])|^\s*(ingreso|egreso|diario)/i', $numUnIden, $m)
            ? strtoupper(substr($m[1] ?: $m[2], 0, 1)) : 'D';
    }

    /** Hijos por nombre local, de cualquier versión del esquema. */
    private function hijos(SimpleXMLElement $n, string $nombre): array
    {
        return $n->xpath('./*[local-name()="'.$nombre.'"]') ?: [];
    }

    private static function atributos(SimpleXMLElement $n): array
    {
        return array_map('strval', iterator_to_array($n->attributes()));
    }
}
