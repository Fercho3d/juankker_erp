<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Factura;
use App\Models\PacCuenta;
use App\Models\Sale;
use App\Support\Pac\CatalogosSat;
use App\Support\Pac\PacError;
use App\Support\Pac\Timbrado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * CFDI 4.0 que la empresa emite desde el ERP: lista, nueva factura (desde una
 * venta o en blanco), timbrado, descarga y cancelación. Todo por organización.
 */
class CfdiController extends Controller
{
    public function __construct(private readonly Timbrado $timbrado)
    {
    }

    public function index(Request $request)
    {
        $org = $request->user()->organization;
        $cuenta = $org->pacCuenta;

        return view('cfdi.index', [
            'facturas' => Factura::emitidasDe($org->id)->latest('fecha_timbrado')->paginate(25),
            'cuenta' => $cuenta,
            'bloqueo' => $cuenta ? $cuenta->bloqueoParaTimbrar() : PacCuenta::bloqueoSinCuenta(),
            'solicitud' => \App\Models\PacSolicitud::pendienteDe($org->id),
        ]);
    }

    public function create(Request $request)
    {
        $orgId = $request->user()->organization_id;
        $venta = $request->filled('venta')
            ? Sale::where('organization_id', $orgId)->with('items.variant.product')->findOrFail($request->integer('venta'))
            : null;
        $cuenta = PacCuenta::where('organization_id', $orgId)->first();

        return view('cfdi.create', [
            'venta' => $venta,
            'clientes' => Client::where('organization_id', $orgId)->where('activo', true)->orderBy('razon_social')->get(['id', 'razon_social', 'rfc', 'uso_cfdi']),
            'conceptos' => $venta ? $this->conceptosDeVenta($venta) : [],
            'bloqueo' => $cuenta ? $cuenta->bloqueoParaTimbrar() : PacCuenta::bloqueoSinCuenta(),
        ]);
    }

    /** Conceptos de una venta: clave SAT y unidad del producto, precio sin IVA. */
    private function conceptosDeVenta(Sale $venta): array
    {
        return $venta->items->map(fn ($i) => [
            'clave_prod_serv' => $i->variant?->product?->codigo_sat ?: '',
            'cantidad' => (float) $i->cantidad,
            'clave_unidad' => CatalogosSat::claveUnidad($i->variant?->product?->unidad_medida),
            'unidad' => $i->variant?->product?->unidad_medida,
            'descripcion' => $i->producto_nombre_snapshot,
            'valor_unitario' => (float) $i->precio_unitario,
            'objeto_imp' => '02',
            'tasa_iva' => 0.16,
        ])->all();
    }

    public function store(Request $request)
    {
        $orgId = $request->user()->organization_id;
        $datos = $request->validate([
            'client_id' => ['required', Rule::exists('clients', 'id')->where('organization_id', $orgId)],
            'sale_id' => ['nullable', Rule::exists('sales', 'id')->where('organization_id', $orgId)],
            'uso_cfdi' => ['required', Rule::in(array_keys(CatalogosSat::USOS_CFDI))],
            'forma_pago' => ['required', Rule::in(array_keys(CatalogosSat::FORMAS_PAGO))],
            'metodo_pago' => ['required', Rule::in(array_keys(CatalogosSat::METODOS_PAGO))],
            'conceptos' => 'required|array|min:1|max:200',
            'conceptos.*.clave_prod_serv' => 'required|digits:8',
            'conceptos.*.cantidad' => 'required|numeric|gt:0',
            'conceptos.*.clave_unidad' => 'required|string|max:3',
            'conceptos.*.unidad' => 'nullable|string|max:20',
            'conceptos.*.descripcion' => 'required|string|max:1000',
            'conceptos.*.valor_unitario' => 'required|numeric|min:0',
            'conceptos.*.objeto_imp' => 'required|in:01,02',
            'conceptos.*.tasa_iva' => 'nullable|in:0,0.08,0.16',
        ]);
        if ($datos['metodo_pago'] === 'PPD' && $datos['forma_pago'] !== '99') {
            return back()->withInput()->withErrors(['forma_pago' => __('Con pago diferido (PPD) la forma de pago debe ser "99 Por definir".')]);
        }

        $cliente = Client::where('organization_id', $orgId)->findOrFail($datos['client_id']);
        $venta = isset($datos['sale_id']) ? Sale::where('organization_id', $orgId)->find($datos['sale_id']) : null;
        $receptor = ['rfc' => (string) $cliente->rfc, 'nombre' => (string) $cliente->razon_social, 'regimen' => (string) $cliente->regimen_fiscal,
            'cp' => (string) $cliente->codigo_postal, 'uso' => $datos['uso_cfdi']];

        try {
            $factura = $this->timbrado->timbrar($request->user()->organization, $request->user(), $receptor, $datos['conceptos'],
                $datos['forma_pago'], $datos['metodo_pago'], $cliente, $venta);
        } catch (PacError $e) {
            return back()->withInput()->withErrors(['pac' => $e->getMessage()]);
        }

        return redirect()->route('cfdi.show', $factura)->with('status', __('Factura :f timbrada.', ['f' => $factura->serie.$factura->folio]));
    }

    public function show(Request $request, Factura $factura)
    {
        $this->autorizar($request, $factura);

        return view('cfdi.show', ['factura' => $factura, 'motivos' => Factura::MOTIVOS_CANCELACION]);
    }

    public function descargar(Request $request, Factura $factura, string $tipo)
    {
        $this->autorizar($request, $factura);
        $ruta = $tipo === 'xml' ? $factura->xml_path : $factura->pdf_path;
        abort_unless($ruta && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, "{$factura->serie}{$factura->folio}-{$factura->uuid}.{$tipo}");
    }

    public function cancelar(Request $request, Factura $factura)
    {
        $this->autorizar($request, $factura);
        abort_if($factura->estatus_cfdi === 'cancelada', 422);
        $datos = $request->validate([
            'motivo' => ['required', Rule::in(array_keys(Factura::MOTIVOS_CANCELACION))],
            'folio_sustitucion' => 'nullable|required_if:motivo,01|uuid',
        ]);

        try {
            $this->timbrado->cancelar($factura, $datos['motivo'], $datos['folio_sustitucion'] ?? null);
        } catch (PacError $e) {
            return back()->withErrors(['pac' => $e->getMessage()]);
        }

        return back()->with('status', $factura->estatus_cfdi === 'cancelada'
            ? __('La factura quedó cancelada.')
            : __('Se pidió la cancelación; falta que el cliente la acepte.'));
    }

    /** Pregunta al SAT en qué quedó una cancelación pendiente. */
    public function estatus(Request $request, Factura $factura)
    {
        $this->autorizar($request, $factura);

        try {
            $estado = $this->timbrado->actualizarEstatus($factura);
        } catch (PacError $e) {
            return back()->withErrors(['pac' => $e->getMessage()]);
        }

        return back()->with('status', __('El SAT dice: :estado.', ['estado' => $estado]));
    }

    /** Sólo las facturas que esta empresa timbró desde el ERP. */
    private function autorizar(Request $request, Factura $factura): void
    {
        abort_unless($factura->organization_id === $request->user()->organization_id && $factura->origen === 'erp', 404);
    }
}
