<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DespachoController;
use App\Http\Controllers\DespachoImpuestosController;
use App\Models\BitacoraContable;
use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\CuentaContable;
use App\Models\DeclaracionDespacho;
use App\Models\Poliza;
use App\Support\Contable\Balanza;
use App\Support\Contable\Cartera;
use App\Support\Contable\Contabilizador;
use App\Support\Contable\Depreciacion;
use App\Support\Contable\Diot;
use App\Support\Contable\Estados;
use App\Support\Contable\FlujoEfectivo;
use App\Support\Contable\ImportadorCfdi;
use App\Support\Contable\Pendientes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * API del despacho (sólo con tokens de `despacho:leer` / `despacho:escribir`).
 * Todo se busca a través del contribuyente de la organización del token,
 * igual que en las pantallas. Documentación en docs/api-despacho.md.
 */
class DespachoApiController extends Controller
{
    public const REPORTES = ['resultados', 'balance', 'flujo', 'margenes', 'centros', 'cartera_clientes', 'cartera_proveedores', 'diot', 'activos'];

    public function index()
    {
        $contribuyentes = Contribuyente::deOrganizacion(Auth::user()->organization_id)->orderBy('razon_social')->get();

        return ['data' => $contribuyentes->map(fn ($c) => $this->contribuyente($c))->values()];
    }

    public function show(int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        [$ej, $per] = Pendientes::mesPorDeclarar();
        $estado = Pendientes::de(collect([$c]), $ej, $per)[$c->id];
        $decl = $estado['declaracion'];

        return ['data' => $this->contribuyente($c) + [
            'mes_por_declarar' => sprintf('%04d-%02d', $ej, $per),
            'vence' => DeclaracionDespacho::vence($ej, $per)->toDateString(),
            'declaracion' => $decl ? ['presentada_el' => $decl->presentada_el?->toDateString(), 'operacion' => $decl->operacion,
                'isr' => (float) $decl->isr, 'iva' => (float) $decl->iva] : null,
            'alertas' => collect($estado['alertas'])->map(fn ($a) => ['nivel' => $a['nivel'], 'texto' => $a['texto'], 'pestaña' => $a['ver']])->values(),
        ]];
    }

    public function cfdi(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate($this->reglasMes() + [
            'estado' => 'nullable|in:pendiente,contabilizado,ignorado',
            'direccion' => 'nullable|in:emitida,recibida',
            'tipo' => 'nullable|in:I,E,P,N,T',
            'per_page' => 'nullable|integer|min:1|max:200',
        ]);
        [$ej, $per] = $this->mes($request, $c);
        $cfdis = $c->cfdis()->with('poliza:id,tipo,numero,ejercicio,periodo')
            ->whereYear('fecha', $ej)->whereMonth('fecha', min($per, 12))
            ->when($request->input('estado'), fn ($q, $v) => $q->where('estado', $v))
            ->when($request->input('direccion'), fn ($q, $v) => $q->where('direccion', $v))
            ->when($request->input('tipo'), fn ($q, $v) => $q->where('tipo_comprobante', $v))
            ->orderBy('fecha')->orderBy('id')
            ->paginate((int) $request->input('per_page', 50))->withQueryString();

        return $this->pagina($cfdis, fn (CfdiContable $x) => [
            'id' => $x->id, 'uuid' => $x->uuid, 'direccion' => $x->direccion, 'tipo' => $x->tipo_comprobante,
            'fecha' => $x->fecha?->toDateString(), 'rfc_emisor' => $x->rfc_emisor, 'nombre_emisor' => $x->nombre_emisor,
            'rfc_receptor' => $x->rfc_receptor, 'nombre_receptor' => $x->nombre_receptor, 'uso_cfdi' => $x->uso_cfdi,
            'metodo_pago' => $x->metodo_pago, 'forma_pago' => $x->forma_pago, 'moneda' => $x->moneda, 'tipo_cambio' => $x->tipo_cambio,
            'subtotal' => $x->subtotal, 'descuento' => $x->descuento, 'iva_trasladado' => $x->iva_trasladado,
            'iva_retenido' => $x->iva_retenido, 'isr_retenido' => $x->isr_retenido, 'total' => $x->total,
            'estado' => $x->estado, 'motivo' => $x->motivo, 'estatus_sat' => $x->estatus_sat, 'destino_iva' => $x->destino_iva,
            'poliza' => $x->poliza ? $this->refPoliza($x->poliza) : null,
        ], ['mes' => sprintf('%04d-%02d', $ej, $per)]);
    }

    public function polizas(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate($this->reglasMes() + ['per_page' => 'nullable|integer|min:1|max:100']);
        [$ej, $per] = $this->mes($request, $c);
        $polizas = $c->polizas()->where('ejercicio', $ej)->where('periodo', $per)
            ->with(['movimientos' => fn ($q) => $q->orderBy('orden')->orderBy('id'), 'movimientos.cuenta:id,codigo,nombre'])
            ->orderBy('fecha')->orderBy('tipo')->orderBy('numero')
            ->paginate((int) $request->input('per_page', 50))->withQueryString();

        return $this->pagina($polizas, fn (Poliza $p) => $this->refPoliza($p) + [
            'fecha' => $p->fecha?->toDateString(), 'concepto' => $p->concepto, 'origen' => $p->origen,
            'movimientos' => $p->movimientos->map(fn ($m) => [
                'cuenta' => $m->cuenta?->codigo, 'nombre_cuenta' => $m->cuenta?->nombre, 'concepto' => $m->concepto,
                'cargo' => (float) $m->cargo, 'abono' => (float) $m->abono, 'uuid' => $m->uuid, 'rfc' => $m->rfc,
            ])->values(),
        ], ['mes' => sprintf('%04d-%02d', $ej, $per)]);
    }

    public function catalogo(int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $cuentas = $c->cuentas()->orderBy('codigo')->get();
        $codigos = $cuentas->pluck('codigo', 'id');

        return ['data' => $cuentas->map(fn (CuentaContable $x) => $this->cuenta($x) + [
            'padre' => $codigos[$x->padre_id] ?? null, 'nivel' => $x->nivel, 'naturaleza' => $x->naturaleza,
            'afectable' => (bool) $x->afectable, 'rol' => $x->rol, 'rfc_tercero' => $x->rfc_tercero,
        ])->values()];
    }

    public function balanza(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate($this->reglasMes());
        [$ej, $per] = $this->mes($request, $c);

        return ['mes' => sprintf('%04d-%02d', $ej, $per), 'data' => Balanza::del($c, $ej, $per)->map(fn ($r) => $this->cuenta($r->cuenta) + [
            'nivel' => $r->cuenta->nivel, 'naturaleza' => $r->cuenta->naturaleza,
            'inicial' => $r->inicial, 'cargos' => $r->cargos, 'abonos' => $r->abonos, 'final' => $r->final,
        ])->values()];
    }

    public function impuestos(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate($this->reglasMes());
        [$ej, $per] = $this->mes($request, $c);
        $d = DespachoImpuestosController::datos($c, $ej, min($per, 12));

        return ['mes' => sprintf('%04d-%02d', $ej, min($per, 12)), 'regimen' => $d['regimenIsr'],
            'hoja' => $this->limpio($d['hoja'] ?: null), 'avisos' => array_values($d['avisosImpuestos']),
            'declaracion' => $d['declaracion'] ? ['presentada_el' => $d['declaracion']->presentada_el?->toDateString(),
                'operacion' => $d['declaracion']->operacion, 'isr' => (float) $d['declaracion']->isr, 'iva' => (float) $d['declaracion']->iva] : null];
    }

    public function reporte(Request $request, int $contribuyente, string $reporte)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate($this->reglasMes() + ['acumulado' => 'nullable|boolean']);
        [$ej, $per] = $this->mes($request, $c);
        $estados = new Estados($c);
        $datos = match ($reporte) {
            'resultados' => $estados->resultados($ej, $request->boolean('acumulado', true) ? 1 : min($per, 12), $per),
            'balance' => $estados->balance($ej, $per),
            'flujo' => (new FlujoEfectivo($c))->delEjercicio($ej, min($per, 12)),
            'margenes' => $estados->margenes($ej, min($per, 12)),
            'centros' => $estados->resultadosPorCentro($ej, $request->boolean('acumulado', true) ? 1 : min($per, 12), $per),
            'cartera_clientes', 'cartera_proveedores' => (new Cartera($c))->al(substr($reporte, 8), $ej, $per),
            'diot' => ['proveedores' => $diot = (new Diot($c))->del($ej, min($per, 12)), 'totales' => Diot::totales($diot)],
            'activos' => (new Depreciacion($c))->resumen($ej, min($per, 12)),
        };

        return ['reporte' => $reporte, 'mes' => sprintf('%04d-%02d', $ej, $per), 'data' => $this->limpio($datos)];
    }

    /** Tablero del despacho: por cliente, la declaración del mes a declarar y lo que falta para cerrarlo. */
    public function pendientes(Request $request)
    {
        $request->validate(['mes' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        [$ej, $per] = $request->filled('mes') ? array_map('intval', explode('-', $request->input('mes'))) : Pendientes::mesPorDeclarar();
        $contribuyentes = Contribuyente::deOrganizacion(Auth::user()->organization_id)->orderBy('razon_social')->get();
        $estado = Pendientes::de($contribuyentes, $ej, $per);

        return ['mes' => sprintf('%04d-%02d', $ej, $per), 'vence' => DeclaracionDespacho::vence($ej, $per)->toDateString(),
            'data' => $contribuyentes->map(fn ($c) => $this->contribuyente($c) + [
                'declaracion_presentada' => (bool) $estado[$c->id]['declaracion'],
                'alertas' => collect($estado[$c->id]['alertas'])->map(fn ($a) => ['nivel' => $a['nivel'], 'texto' => $a['texto'], 'pestaña' => $a['ver']])->values(),
            ])->values()];
    }

    /**
     * Elige la cuenta de un CFDI pendiente (por código) y, si se pide, deja la
     * regla para los siguientes del mismo RFC o del mismo uso, como en la pantalla.
     */
    public function asignarCuenta(Request $request, int $contribuyente, int $cfdi)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $modelo = $c->cfdis()->where('estado', 'pendiente')->findOrFail($cfdi);
        $datos = $request->validate([
            'cuenta' => ['required', 'string', 'max:50'],
            'recordar' => 'nullable|in:tercero,uso',
            'centro_costo' => ['nullable', 'string', 'max:30'],
        ]);
        $cuenta = $c->cuentas()->where('codigo', $datos['cuenta'])->first();
        if (! $cuenta || ! $cuenta->afectable) {
            throw ValidationException::withMessages(['cuenta' => __('No existe la cuenta :c o es de mayor: elige una subcuenta.', ['c' => $datos['cuenta']])]);
        }
        $centro = null;
        if ($datos['centro_costo'] ?? null) {
            $centro = $c->centros()->where('codigo', $datos['centro_costo'])->where('activo', true)->first()
                ?? throw ValidationException::withMessages(['centro_costo' => __('No existe el centro de costo :c.', ['c' => $datos['centro_costo']])]);
        }
        if ($recordar = $datos['recordar'] ?? null) {
            $c->reglas()->updateOrCreate([
                'organization_id' => $c->organization_id, 'direccion' => $modelo->direccion,
                'rfc_tercero' => $recordar === 'tercero' ? $modelo->rfcTercero() : null,
                'uso_cfdi' => $recordar === 'uso' ? $modelo->uso_cfdi : null,
            ], ['cuenta_contable_id' => $cuenta->id, 'centro_costo_id' => $centro?->id]);
        }
        $contabilizador = new Contabilizador($c);
        $poliza = $contabilizador->contabilizar($modelo, $cuenta, $centro);
        $mas = $recordar ? $contabilizador->pendientes()['contabilizados'] : 0;
        $this->bitacora($request, $c, 'api.despacho.cfdi.cuenta', $poliza
            ? __('Por la API: :u a :c, póliza :t-:n.', ['u' => $modelo->uuid, 'c' => $cuenta->codigo, 't' => $poliza->tipo, 'n' => $poliza->numero]).($mas ? ' '.__('Con la regla salieron :n más.', ['n' => $mas]) : '')
            : __('Por la API: :u sigue pendiente.', ['u' => $modelo->uuid]));

        return ['data' => ['contabilizado' => (bool) $poliza, 'poliza' => $poliza ? $this->refPoliza($poliza) : null,
            'motivo' => $poliza ? null : $modelo->fresh()->motivo, 'regla' => $recordar, 'contabilizados_con_la_regla' => $mas]];
    }

    /** Reintenta los CFDI pendientes (después de agregar cuentas o reglas). */
    public function contabilizar(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $r = (new Contabilizador($c))->pendientes();
        $this->bitacora($request, $c, 'api.despacho.contabilizar', __('Por la API: :n pólizas hechas. Quedan :p por revisar.', ['n' => $r['contabilizados'], 'p' => $r['pendientes']]));

        return ['data' => $r];
    }

    private function bitacora(Request $request, Contribuyente $c, string $accion, string $detalle): void
    {
        BitacoraContable::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'user_id' => $request->user()->id,
            'accion' => $accion, 'ip' => $request->ip(), 'detalle' => mb_substr($detalle, 0, 500)]);
    }

    /** Sube XML o ZIP de CFDI y contabiliza lo que se pueda, como "Subir XML" en la pantalla. */
    public function subirCfdi(Request $request, int $contribuyente)
    {
        $c = DespachoController::contribuyente($contribuyente);
        $request->validate([
            'archivos' => 'required|array|max:200',
            'archivos.*' => 'file|max:51200|mimes:xml,zip,txt',
        ], ['archivos.required' => __('Manda los XML o el ZIP en archivos[].')]);

        $imp = new ImportadorCfdi($c);
        foreach ($request->file('archivos') as $archivo) {
            $imp->archivo($archivo->getRealPath(), $archivo->getClientOriginalName());
        }
        $r = (new Contabilizador($c))->pendientes();
        $resumen = ['nuevos' => $imp->nuevos, 'repetidos' => $imp->repetidos, 'ajenos' => $imp->ajenos,
            'contabilizados' => $r['contabilizados'], 'errores' => array_values($imp->errores)];

        BitacoraContable::create(['organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'user_id' => $request->user()->id,
            'accion' => 'api.despacho.cfdi.store', 'ip' => $request->ip(),
            'detalle' => __('Por la API: :n CFDI nuevos, :p pólizas hechas.', ['n' => $imp->nuevos, 'p' => $r['contabilizados']])]);

        return response()->json(['data' => $resumen], $imp->nuevos ? 201 : 200);
    }

    private function reglasMes(): array
    {
        return ['mes' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-3])$/']];
    }

    /** Mes pedido (AAAA-MM) o, sin él, el del último CFDI, como en las pantallas. */
    private function mes(Request $request, Contribuyente $c): array
    {
        return DespachoController::periodo($request, $c);
    }

    private function contribuyente(Contribuyente $c): array
    {
        return ['id' => $c->id, 'rfc' => $c->rfc, 'razon_social' => $c->razon_social, 'regimen_fiscal' => $c->regimen_fiscal,
            'persona' => $c->esMoral() ? 'moral' : 'fisica', 'activo' => (bool) ($c->activo ?? true)];
    }

    private function cuenta(CuentaContable $x): array
    {
        return ['codigo' => $x->codigo, 'nombre' => $x->nombre, 'agrupador' => $x->codigo_agrupador];
    }

    private function refPoliza(Poliza $p): array
    {
        return ['id' => $p->id, 'tipo' => $p->tipo, 'numero' => $p->numero, 'ejercicio' => $p->ejercicio, 'periodo' => $p->periodo];
    }

    /** Respuesta paginada: los renglones ya armados y los datos de la página. */
    private function pagina($paginador, callable $fila, array $extra = []): array
    {
        return $extra + ['data' => collect($paginador->items())->map($fila)->values(), 'meta' => [
            'pagina' => $paginador->currentPage(), 'por_pagina' => $paginador->perPage(),
            'total' => $paginador->total(), 'ultima_pagina' => $paginador->lastPage(),
        ], 'links' => ['siguiente' => $paginador->nextPageUrl(), 'anterior' => $paginador->previousPageUrl()]];
    }

    /** Los reportes traen modelos de cuentas: sólo salen su código, nombre y agrupador. */
    private function limpio(mixed $valor): mixed
    {
        return match (true) {
            $valor instanceof CuentaContable => $this->cuenta($valor),
            $valor instanceof \DateTimeInterface => $valor->format('Y-m-d'),
            $valor instanceof CfdiContable => $this->limpio($valor->only(['id', 'uuid', 'tipo_comprobante', 'fecha', 'rfc_emisor', 'nombre_emisor',
                'rfc_receptor', 'nombre_receptor', 'metodo_pago', 'moneda', 'total', 'estado'])),
            $valor instanceof \App\Models\ActivoFijo => $this->limpio($valor->only(['id', 'descripcion', 'tipo', 'tasa', 'moi', 'fecha_adquisicion', 'inicio_uso', 'baja_at'])),
            $valor instanceof \Illuminate\Support\Collection => $valor->map(fn ($v) => $this->limpio($v))->all(),
            $valor instanceof \Illuminate\Database\Eloquent\Model => null,
            is_object($valor) => $this->limpio((array) $valor),
            is_array($valor) => array_map(fn ($v) => $this->limpio($v), $valor),
            is_float($valor) => round($valor, 2),
            default => $valor,
        };
    }
}
