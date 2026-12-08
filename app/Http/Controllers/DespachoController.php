<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CfdiContable;
use App\Models\Contribuyente;
use App\Models\DeclaracionDespacho;
use App\Support\Contable\Balanza;
use App\Support\Contable\Catalogo;
use App\Support\Contable\Cierre;
use App\Support\Contable\ContabilidadElectronica;
use App\Support\Contable\Contabilizador;
use App\Support\Contable\DestinoIva;
use App\Support\Contable\Diot;
use App\Support\Contable\Estados;
use App\Support\Contable\EstatusCfdi;
use App\Support\Contable\ImportadorCfdi;
use App\Support\Contable\OperacionErp;
use App\Support\Contable\Pendientes;
use App\Support\Contable\SaldosIniciales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Contabilidad para despachos: los contribuyentes (RFC) que lleva la
 * organización, sus CFDI y la contabilización automática.
 */
class DespachoController extends Controller
{
    public const PESTAÑAS = ['cfdi', 'polizas', 'catalogo', 'balanza', 'reportes', 'bancos', 'impuestos', 'activos', 'ptu', 'apertura', 'sat', 'bitacora', 'portal'];

    public static function contribuyente(int $id): Contribuyente
    {
        return Contribuyente::deOrganizacion(Auth::user()->organization_id)->findOrFail($id);
    }

    /**
     * Tablero del despacho: por cliente, si ya se presentó la declaración del mes
     * (por omisión el anterior, el que vence el 17) y lo que falta para cerrarlo.
     */
    public function index(Request $request)
    {
        [$ejercicio, $periodo] = Pendientes::mesPorDeclarar();
        if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', (string) $request->input('mes'), $m)) {
            [$ejercicio, $periodo] = [(int) $m[1], (int) $m[2]];
        }
        $contribuyentes = Contribuyente::deOrganizacion(Auth::user()->organization_id)
            ->withCount(['cfdis as cfdis_count', 'cfdis as cfdis_mes_count' => fn ($q) => $q->whereYear('fecha', $ejercicio)->whereMonth('fecha', $periodo)])
            ->with('efirma:id,contribuyente_id,vigencia')->orderBy('razon_social')->get();
        $estado = Pendientes::de($contribuyentes, $ejercicio, $periodo);

        return view('despacho.index', [
            'contribuyentes' => $contribuyentes, 'estado' => $estado, 'ejercicio' => $ejercicio, 'periodo' => $periodo,
            'negocio' => self::negocioDelErp($contribuyentes),
            'topeRfc' => Auth::user()->organization?->topeRfc(),
            'rfcOcupados' => Contribuyente::where('organization_id', Auth::user()->organization_id)->count(),
            'vence' => DeclaracionDespacho::vence($ejercicio, $periodo), 'recibeResumen' => (bool) $request->user()->resumen_despacho,
            'resumen' => ['clientes' => $contribuyentes->count(), 'presentadas' => $estado->filter(fn ($e) => $e['declaracion'])->count(),
                'alertas' => $estado->sum(fn ($e) => count($e['alertas'])),
                'altas' => $estado->sum(fn ($e) => collect($e['alertas'])->where('nivel', Pendientes::ALTA)->count())],
        ]);
    }

    /** Resumen de pendientes por correo (`despacho:resumen-pendientes`), para quien lo pida. */
    public function resumenCorreo(Request $request)
    {
        $request->user()->forceFill(['resumen_despacho' => $request->boolean('activo')])->save();

        return back()->with('status', $request->boolean('activo')
            ? __('Te llegará el resumen de pendientes por correo los días 10 y 15 de cada mes.')
            : __('Ya no te llegará el resumen de pendientes por correo.'));
    }

    public function store(Request $request)
    {
        $orgId = Auth::user()->organization_id;
        $request->merge(['rfc' => strtoupper(trim((string) $request->input('rfc')))]);
        $datos = $request->validate([
            'rfc' => ['required', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/', Rule::unique('contribuyentes')->where('organization_id', $orgId)],
            'razon_social' => 'required|string|max:255',
            'regimen_fiscal' => 'nullable|digits:3',
            'giro' => ['nullable', Rule::in(array_keys(Catalogo::GIROS))],
            'operacion_erp' => 'nullable|boolean',
        ], ['rfc.regex' => __('El RFC no tiene el formato correcto.'), 'rfc.unique' => __('Ese RFC ya está en tu despacho.')]);

        $tope = Auth::user()->organization?->topeRfc();
        if ($tope !== null && Contribuyente::where('organization_id', $orgId)->count() >= $tope) {
            return back()->withInput()->withErrors(['rfc' => trans_choice('{1} Tu plan incluye la contabilidad de 1 RFC. Para llevar más, cambia de plan.|[2,*] Tu plan incluye :n RFC y ya están ocupados. Para llevar más, cambia de plan.', $tope, ['n' => $tope])]);
        }
        $esElNegocio = (bool) ($datos['operacion_erp'] ?? false);
        unset($datos['operacion_erp']);
        $c = DB::transaction(function () use ($datos, $orgId, $esElNegocio) {
            $c = Contribuyente::create($datos + ['organization_id' => $orgId]);
            Catalogo::crearPlantilla($c, $c->giro);
            if ($esElNegocio) {
                OperacionErp::marcar($c, true);
            }

            return $c;
        });
        AuditLog::record('contribuyente_alta', $c);

        return redirect()->route('despacho.show', $c->id)->with('status', __('Listo. :n ya tiene su catálogo de cuentas; sube sus XML para empezar.', ['n' => $c->razon_social]));
    }

    /**
     * El negocio que usa este ERP, para darlo de alta (o ligarlo) como
     * contribuyente y traer sus facturas y ventas. Null si ya está ligado.
     *
     * @return array{rfc: ?string, razon_social: string, regimen_fiscal: ?string, existente: ?Contribuyente}|null
     */
    private static function negocioDelErp($contribuyentes): ?array
    {
        if ($contribuyentes->contains('operacion_erp', true)) {
            return null;
        }
        $org = Auth::user()->organization;
        $pac = \App\Models\PacCuenta::where('organization_id', $org->id)->first(['rfc', 'razon_social', 'regimen_fiscal']);
        $rfc = $pac?->rfc ? strtoupper($pac->rfc) : null;

        return [
            'rfc' => $rfc, 'razon_social' => $pac?->razon_social ?: $org->name, 'regimen_fiscal' => $pac?->regimen_fiscal,
            'existente' => $rfc ? $contribuyentes->first(fn ($c) => strcasecmp($c->rfc, $rfc) === 0) : null,
        ];
    }

    public function show(Request $request, int $contribuyente)
    {
        $c = self::contribuyente($contribuyente);
        $pestaña = in_array($request->input('ver'), self::PESTAÑAS, true) ? $request->input('ver') : 'cfdi';
        [$ejercicio, $periodo] = self::periodo($request, $c);

        $datos = compact('c', 'pestaña', 'ejercicio', 'periodo') + [
            'pendientes' => $c->cfdis()->where('estado', 'pendiente')->count(),
            'conSat' => \App\Models\Factura::where('user_id', Auth::id())->where(fn ($q) => $q->where('rfc_emisor', $c->rfc)->orWhere('rfc_receptor', $c->rfc))->exists(),
            'rfcEmpresa' => \App\Support\Contable\OperacionErp::rfcDeLaEmpresa($c->organization_id),
        ];

        $datos += match ($pestaña) {
            'cfdi' => $this->datosCfdi($request, $c, $ejercicio, $periodo),
            'polizas' => ['polizas' => $c->polizas()->where('ejercicio', $ejercicio)->where('periodo', $periodo)
                ->with('movimientos.cuenta', 'movimientos.centro')->orderBy('tipo')->orderBy('numero')->paginate(30)->withQueryString(),
                'centros' => DespachoCentrosController::activos($c)],
            'catalogo' => ['cuentas' => $c->cuentas()->withCount('movimientos')->orderBy('codigo')->get(),
                'centrosCatalogo' => $c->centros()->withCount('movimientos')->get(),
                'migracionesBak' => \App\Models\MigracionContpaqi::where('contribuyente_id', $c->id)->where('estado', '!=', 'subiendo')->latest()->limit(3)->get()],
            'balanza' => ['balanza' => Balanza::del($c, $ejercicio, $periodo), 'cierre' => (new Cierre($c))->poliza($ejercicio)],
            'apertura' => $this->datosApertura($c, $ejercicio, $periodo),
            'sat' => $this->datosSat($c, $ejercicio, $periodo),
            'reportes' => self::datosReportes($request, $c, $ejercicio, $periodo),
            'bancos' => DespachoBancosController::datos($request, $c, $ejercicio, $periodo),
            'impuestos' => DespachoImpuestosController::datos($c, $ejercicio, $periodo),
            'activos' => DespachoActivosController::datos($c, $ejercicio, $periodo),
            'ptu' => ['ptu' => (new \App\Support\Contable\Ptu($c))->calcular($ejercicio)],
            'portal' => ['accesosPortal' => \App\Models\PortalAcceso::where('contribuyente_id', $c->id)->orderBy('nombre')->get()],
            'bitacora' => ['bitacora' => \App\Models\BitacoraContable::where('contribuyente_id', $c->id)
                ->whereBetween('created_at', [now()->setDate($ejercicio, min($periodo, 12), 1)->startOfDay(), now()->setDate($ejercicio, min($periodo, 12), 1)->endOfMonth()])
                ->with('user:id,name')->latest('id')->paginate(50)->withQueryString()],
        };

        return view('despacho.show', $datos);
    }

    private function datosCfdi(Request $request, Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $estado = in_array($request->input('estado'), ['pendiente', 'contabilizado', 'ignorado', 'cancelado', 'todos'], true)
            ? $request->input('estado') : 'todos';
        $q = $c->cfdis()->with('poliza')->orderBy('fecha')->orderBy('id');
        match ($estado) {
            'pendiente' => $q->where('estado', 'pendiente'),
            'cancelado' => $q->where('estatus_sat', CfdiContable::CANCELADO)->orderByRaw("estado = 'contabilizado' DESC"),
            default => $q->whereYear('fecha', $ejercicio)->whereMonth('fecha', $periodo)->when($estado !== 'todos', fn ($q) => $q->where('estado', $estado)),
        };

        $cfdis = $q->paginate(50)->withQueryString();

        return [
            'estado' => $estado,
            'cfdis' => $cfdis,
            // Lista 69-B del SAT: los proveedores del año en riesgo, cada CFDI de la página y el propio contribuyente
            'efos' => \App\Support\Contable\Lista69B::buscar(collect($cfdis->items())->map->rfcTercero()->push($c->rfc)),
            'proveedores69b' => \App\Support\Contable\Lista69B::proveedores($c, $ejercicio),
            'lista69b' => \App\Support\Contable\Lista69B::estado(),
            'centros' => DespachoCentrosController::activos($c),
            'afectables' => $c->cuentas()->where('afectable', true)->whereNull('rfc_tercero')->orderBy('codigo')->get(['id', 'codigo', 'nombre']),
            'vinculoErp' => \App\Models\VinculoErp::where('contribuyente_id', $c->id)->whereIn('estado', ['pendiente', 'activo'])->with(['cliente', 'aceptadoPor'])->latest('id')->first(),
            'nominaSinPoliza' => $c->cfdis()->where('tipo_comprobante', 'N')->where('direccion', 'emitida')->where('estado', 'ignorado')->sinCancelar()->count(),
            'canceladosContabilizados' => \App\Support\Contable\EstatusCfdi::canceladosContabilizados($c)->count(),
            'sinRevisarSat' => $c->cfdis()->whereNotNull('uuid')->whereNull('estatus_sat')->whereYear('fecha', $ejercicio)->whereMonth('fecha', $periodo)->count(),
            // Con actos exentos en el año (y sin la proporción fija del 5-B) se marca a qué actos va el IVA de cada gasto
            'marcarDestinoIva' => (new \App\Support\Contable\PapelTrabajo($c))->parametros($ejercicio)['factor_iva'] === null
                && $c->cfdis()->where('direccion', 'emitida')->whereYear('fecha', $ejercicio)->where('impuestos->exento', '>', 0)->exists(),
        ];
    }

    public const REPORTES = ['resultados', 'centros', 'balance', 'auxiliar', 'diario', 'mayor', 'cartera', 'flujo', 'margenes'];

    /** Estado de resultados, balance general, auxiliar de una cuenta, libro diario o mayor (también para su Excel). */
    public static function datosReportes(Request $request, Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $reporte = in_array($request->input('reporte'), self::REPORTES, true) ? $request->input('reporte') : 'resultados';
        $estados = new Estados($c);
        $datos = ['reporte' => $reporte];

        if ($reporte === 'resultados') {
            $acumulado = ! $request->has('acumulado') || $request->boolean('acumulado');

            return $datos + ['acumulado' => $acumulado, 'resultados' => $estados->resultados($ejercicio, $acumulado ? 1 : min($periodo, 12), $periodo)];
        }
        if ($reporte === 'centros') {
            $acumulado = ! $request->has('acumulado') || $request->boolean('acumulado');

            return $datos + ['acumulado' => $acumulado, 'porCentro' => $estados->resultadosPorCentro($ejercicio, $acumulado ? 1 : min($periodo, 12), $periodo)];
        }
        if ($reporte === 'balance') {
            return $datos + ['balance' => $estados->balance($ejercicio, $periodo)];
        }
        if ($reporte === 'flujo') {
            return $datos + ['flujo' => (new \App\Support\Contable\FlujoEfectivo($c))->delEjercicio($ejercicio, $periodo)];
        }
        if ($reporte === 'margenes') {
            return $datos + ['margenes' => $estados->margenes($ejercicio, $periodo)];
        }
        if ($reporte === 'cartera') {
            $lado = $request->input('lado') === 'proveedores' ? 'proveedores' : 'clientes';
            $cartera = new \App\Support\Contable\Cartera($c);

            return $datos + ['lado' => $lado, 'cartera' => $cartera->al($lado, $ejercicio, $periodo), 'carteraAvisos' => $cartera->avisos];
        }

        // Auxiliar, diario y mayor: de un mes inicial al elegido arriba

        $desde = max(1, min((int) $request->input('desde', $periodo), $periodo));
        $pantalla = $request->routeIs('despacho.show');
        $datos['desde'] = $desde;
        if ($reporte === 'diario') {
            $datos['diario'] = $estados->diario($ejercicio, $desde, $periodo, $pantalla ? 500 : null);
        } elseif ($reporte === 'mayor') {
            $datos['mayor'] = $estados->mayor($ejercicio, $desde, $periodo);
        } else {
            $cuenta = $request->filled('cuenta') ? $c->cuentas()->find((int) $request->input('cuenta')) : null;
            $datos += ['cuenta' => $cuenta,
                'cuentas' => $c->cuentas()->orderBy('codigo')->get(['id', 'codigo', 'nombre', 'nivel']),
                'auxiliar' => $cuenta ? $estados->auxiliar($cuenta, $ejercicio, $desde, $periodo, $pantalla ? 3000 : null) : null];
        }

        return $datos;
    }

    private function datosSat(Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $diot = new Diot($c);
        $renglones = $periodo <= 12 ? $diot->del($ejercicio, $periodo) : collect();

        return ['diot' => $renglones, 'diotAvisos' => $diot->avisos, 'sinAgrupador' => (new ContabilidadElectronica($c))->sinAgrupador(), 'efirma' => $c->efirma];
    }

    private function datosApertura(Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $cierre = new Cierre($c);
        $poliza = $cierre->poliza($ejercicio);

        return [
            'apertura' => (new SaldosIniciales($c))->poliza(),
            'cierre' => $poliza,
            'desactualizado' => $poliza && $cierre->desactualizado($poliza),
            'traspaso' => $c->polizas()->where('origen', 'traspaso')->where('ejercicio', $ejercicio + 1)->with('movimientos.cuenta')->first(),
        ] + $this->datosRevaluacion($c, $ejercicio, $periodo);
    }

    /** Saldos en otra moneda al cierre del mes elegido arriba, con el tipo de cambio usado o el del DOF. */
    private function datosRevaluacion(Contribuyente $c, int $ejercicio, int $periodo): array
    {
        $rev = new \App\Support\Contable\RevaluacionCambiaria($c);
        $periodo = min($periodo, 12);
        $monedas = $rev->calcular($ejercicio, $periodo, [])['monedas'];
        $guardada = $rev->guardada($ejercicio, $periodo)?->load('poliza.movimientos.cuenta');
        if (! $monedas && ! $guardada) {
            return ['revaluacion' => null];
        }
        $tipos = $rev->sugeridos($ejercicio, $periodo, $monedas);

        return ['revaluacion' => ['tipos' => $tipos, 'calculo' => $rev->calcular($ejercicio, $periodo, array_filter($tipos)),
            'guardada' => $guardada, 'corte' => \App\Support\Contable\RevaluacionCambiaria::corte($ejercicio, $periodo)]];
    }

    /** Mes que se muestra: el que piden (13 = cierre del ejercicio), o el último con movimiento. */
    public static function periodo(Request $request, Contribuyente $c): array
    {
        if ($request->filled('mes') && preg_match('/^(\d{4})-(\d{2})$/', $request->input('mes'), $m) && $m[2] >= 1 && $m[2] <= Cierre::PERIODO) {
            return [(int) $m[1], (int) $m[2]];
        }
        $ultima = $c->cfdis()->max('fecha');

        return $ultima ? [(int) substr($ultima, 0, 4), (int) substr($ultima, 5, 2)] : [now()->year, now()->month];
    }

    public function importar(Request $request, int $contribuyente)
    {
        $c = self::contribuyente($contribuyente);
        $request->validate([
            'archivos' => 'required|array|max:200',
            'archivos.*' => 'file|max:51200|mimes:xml,zip,txt',
        ], ['archivos.required' => __('Elige los XML o el ZIP.')]);

        $imp = new ImportadorCfdi($c);
        foreach ($request->file('archivos') as $archivo) {
            $imp->archivo($archivo->getRealPath(), $archivo->getClientOriginalName());
        }

        return $this->despuesDeImportar($c, $imp);
    }

    public function traerSat(int $contribuyente)
    {
        $c = self::contribuyente($contribuyente);
        $imp = new ImportadorCfdi($c);
        $imp->desdeDescargaSat(Auth::id());

        return $this->despuesDeImportar($c, $imp);
    }

    private function despuesDeImportar(Contribuyente $c, ImportadorCfdi $imp)
    {
        $r = (new Contabilizador($c))->pendientes();
        $aviso = __(':n CFDI nuevos, :p pólizas hechas.', ['n' => $imp->nuevos, 'p' => $r['contabilizados']])
            .($imp->repetidos ? ' '.__(':n ya estaban.', ['n' => $imp->repetidos]) : '')
            .($imp->ajenos ? ' '.__(':n no son de este RFC y se saltaron.', ['n' => $imp->ajenos]) : '')
            .($r['pendientes'] ? ' '.__('Quedan :n por revisar.', ['n' => $r['pendientes']]) : '');

        $respuesta = redirect()->route('despacho.show', [$c->id, 'estado' => $r['pendientes'] ? 'pendiente' : 'todos'])->with('status', $aviso);

        return $imp->errores ? $respuesta->withErrors(['archivos' => implode(' ', array_slice($imp->errores, 0, 5))]) : $respuesta;
    }

    /**
     * Recibos de nómina que entraron cuando todavía no se contabilizaban (o que
     * el contador había apartado): a su póliza de nómina.
     */
    public function contabilizarNomina(int $contribuyente)
    {
        $c = self::contribuyente($contribuyente);
        $c->cfdis()->where('tipo_comprobante', 'N')->where('direccion', 'emitida')->where('estado', 'ignorado')->sinCancelar()
            ->update(['estado' => 'pendiente', 'motivo' => null]);
        $r = (new Contabilizador($c))->pendientes();

        return back()->with('status', __(':n pólizas hechas. Quedan :p por revisar.', ['n' => $r['contabilizados'], 'p' => $r['pendientes']]));
    }

    public function contabilizar(int $contribuyente)
    {
        $c = self::contribuyente($contribuyente);
        $r = (new Contabilizador($c))->pendientes();

        return back()->with('status', __(':n pólizas hechas. Quedan :p por revisar.', ['n' => $r['contabilizados'], 'p' => $r['pendientes']]));
    }

    /**
     * El contador elige la cuenta de un CFDI pendiente y, si quiere, deja la
     * regla para los siguientes del mismo cliente/proveedor o del mismo uso.
     */
    public function asignar(Request $request, int $contribuyente, int $cfdi)
    {
        $c = self::contribuyente($contribuyente);
        $modelo = $c->cfdis()->where('estado', 'pendiente')->findOrFail($cfdi);
        $datos = $request->validate([
            'cuenta_id' => ['required', 'integer', Rule::exists('cuentas_contables', 'id')->where('contribuyente_id', $c->id)->where('afectable', true)],
            'recordar' => 'nullable|in:tercero,uso',
            'centro_costo_id' => ['nullable', 'integer', Rule::exists('centros_costo', 'id')->where('contribuyente_id', $c->id)->where('activo', true)],
        ]);
        $cuenta = $c->cuentas()->findOrFail($datos['cuenta_id']);
        $centro = ($datos['centro_costo_id'] ?? null) ? $c->centros()->find($datos['centro_costo_id']) : null;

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

        return back()->with('status', $poliza
            ? __('Póliza :t-:n hecha.', ['t' => $poliza->tipo, 'n' => $poliza->numero]).($mas ? ' '.__('Con la regla salieron :n más.', ['n' => $mas]) : '')
            : __('Sigue pendiente: :m', ['m' => $modelo->fresh()->motivo]));
    }

    public function ignorar(int $contribuyente, int $cfdi)
    {
        $modelo = self::contribuyente($contribuyente)->cfdis()->where('estado', 'pendiente')->findOrFail($cfdi);
        $modelo->update(['estado' => 'ignorado', 'motivo' => __('Lo marcó :n.', ['n' => Auth::user()->name])]);

        return back()->with('status', __('CFDI marcado como no contabilizable.'));
    }

    /** Pregunta al SAT por los CFDI del mes (hasta 100 por vez). */
    public function estatusSat(Request $request, int $contribuyente)
    {
        $c = self::contribuyente($contribuyente);
        [$ejercicio, $periodo] = self::periodo($request, $c);
        $r = EstatusCfdi::delMes($c, $ejercicio, min($periodo, 12));
        if ($r['revisados'] && $r['errores'] === $r['revisados']) {
            return back()->withErrors(['estatus' => __('El servicio de consulta del SAT no contestó. Intenta más tarde.')]);
        }

        return back()->with('status', __('Revisados en el SAT: :n CFDI de :mes (:v vigentes, :c cancelados, :x no encontrados).', [
            'n' => $r['revisados'] - $r['errores'], 'mes' => sprintf('%02d/%04d', min($periodo, 12), $ejercicio),
            'v' => $r['vigentes'], 'c' => $r['cancelados'], 'x' => $r['no_encontrados']]).($r['faltan'] ? ' '.__('Faltan :f: vuelve a dar clic.', ['f' => $r['faltan']]) : ''));
    }

    /** Quita de la contabilidad un CFDI que el SAT reporta cancelado: borra su póliza si es sólo suya. */
    public function quitarCancelado(int $contribuyente, int $cfdi)
    {
        $c = self::contribuyente($contribuyente);
        $modelo = $c->cfdis()->where('estatus_sat', CfdiContable::CANCELADO)->where('estado', 'contabilizado')->with('poliza')->findOrFail($cfdi);
        $poliza = $modelo->poliza;
        if ($poliza && ($poliza->cfdis()->count() > 1 || $poliza->origen !== 'cfdi')) {
            return back()->withErrors(['estatus' => __('La póliza :t :n tiene otros movimientos: quita a mano lo de este CFDI y márcalo como no contabilizable.', ['t' => $poliza->nombreTipo(), 'n' => $poliza->numero])]);
        }
        DB::transaction(function () use ($modelo, $poliza) {
            $modelo->update(['estado' => 'ignorado', 'motivo' => __('Cancelado en el SAT.'), 'poliza_id' => null]);
            $poliza?->delete();
        });

        return back()->with('status', $poliza
            ? __('CFDI cancelado :u quitado: se borró la póliza :t :n del :f.', ['u' => $modelo->uuid, 't' => $poliza->nombreTipo(), 'n' => $poliza->numero, 'f' => $poliza->fecha->format('d/m/Y')])
            : __('CFDI cancelado :u quitado de la contabilidad.', ['u' => $modelo->uuid]));
    }

    /**
     * A qué actos se destina el IVA de un CFDI recibido (art. 5 fr. V LIVA); con
     * `proveedor`, también los que vengan de ese RFC (los ya marcados uno por
     * uno conservan lo suyo).
     */
    public function destinoIva(Request $request, int $contribuyente, int $cfdi)
    {
        $c = self::contribuyente($contribuyente);
        $modelo = $c->cfdis()->where('direccion', 'recibida')->whereIn('tipo_comprobante', ['I', 'E'])->findOrFail($cfdi);
        $datos = $request->validate(['destino' => ['required', Rule::in(DestinoIva::OPCIONES)], 'proveedor' => ['nullable', 'boolean']]);
        $modelo->update(['destino_iva' => $datos['destino']]);
        $texto = [DestinoIva::INDISTINTO => __('a actos gravados y exentos (proporción)'), DestinoIva::GRAVADOS => __('sólo a actos gravados'), DestinoIva::EXENTOS => __('sólo a actos exentos')][$datos['destino']];
        if ($request->boolean('proveedor')) {
            $mapa = $c->destinos_iva ?? [];
            $rfc = strtoupper((string) $modelo->rfc_emisor);
            if ($datos['destino'] === DestinoIva::INDISTINTO) {
                unset($mapa[$rfc]);
            } else {
                $mapa[$rfc] = $datos['destino'];
            }
            $c->update(['destinos_iva' => $mapa ?: null]);

            return back()->with('status', __('El IVA de :rfc va :destino, en este CFDI y en los demás de ese proveedor.', ['rfc' => $rfc, 'destino' => $texto]));
        }

        return back()->with('status', __('El IVA del CFDI :u va :destino.', ['u' => substr((string) $modelo->uuid, 0, 8), 'destino' => $texto]));
    }

    /** Vuelve a pendiente un CFDI ignorado. */
    public function reactivar(int $contribuyente, int $cfdi)
    {
        $modelo = self::contribuyente($contribuyente)->cfdis()->where('estado', 'ignorado')->sinCancelar()->findOrFail($cfdi);
        $modelo->update(['estado' => 'pendiente', 'motivo' => __('Reactivado: elige la cuenta.')]);

        return back()->with('status', __('El CFDI volvió a pendientes.'));
    }
}
