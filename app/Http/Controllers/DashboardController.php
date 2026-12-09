<?php

namespace App\Http\Controllers;

use App\Models\CfdiContable;
use App\Models\Client;
use App\Models\Contribuyente;
use App\Models\CrmActivity;
use App\Models\CrmStage;
use App\Models\Factura;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Inicio del ERP: lo más importante de cada módulo al que el usuario tiene
 * acceso (y que su plan incluye). Una sección sin permiso no se calcula.
 */
class DashboardController extends Controller
{
    public const DIAS = 30;

    /**
     * La app guarda en UTC: "hoy" y "este mes" se cortan en hora del centro de
     * México (sin horario de verano desde 2022, por eso el -06:00 fijo en SQL).
     */
    public const ZONA = 'America/Mexico_City';

    private const DESFASE = '-06:00';

    /** Tono 500 de Tailwind de los colores de las etapas del CRM, para la gráfica. */
    private const COLORES = [
        'slate' => '#64748b', 'gray' => '#6b7280', 'zinc' => '#71717a', 'stone' => '#78716c', 'red' => '#ef4444',
        'orange' => '#f97316', 'amber' => '#f59e0b', 'yellow' => '#eab308', 'lime' => '#84cc16', 'green' => '#22c55e',
        'emerald' => '#10b981', 'teal' => '#14b8a6', 'cyan' => '#06b6d4', 'sky' => '#0ea5e9', 'blue' => '#3b82f6',
        'indigo' => '#6366f1', 'violet' => '#8b5cf6', 'purple' => '#a855f7', 'fuchsia' => '#d946ef', 'pink' => '#ec4899', 'rose' => '#f43f5e',
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->organization, 404);

        return view('dashboard', self::datos($request->user()));
    }

    /** Cada sección sólo si el perfil tiene el módulo y el plan lo incluye (también lo usa el MCP). */
    public static function datos(User $user): array
    {
        $org = $user->organization;
        $plan = fn (?string $modulo) => $org->esPremium() && ($modulo === null || $org->allowsModule($modulo));
        $self = new self;

        return [
            'ventas' => ($user->puede('ventas') || $user->puede('pos')) && $plan(null) ? $self->ventas($org) : null,
            'stock' => $user->puede('productos') || $user->puede('inventario') ? $self->stockBajo($org) : null,
            'crm' => $user->puede('crm') && $plan('crm') ? $self->crm($user) : null,
            'facturacion' => $user->puede('cfdi') && $plan('cfdi') ? $self->facturacion($org) : null,
            'clientes' => $user->puede('clientes') ? $self->clientes($org) : null,
            'despacho' => $user->puede('contabilidad') && $plan('despacho') ? $self->despacho($org) : null,
        ];
    }

    private function ventas(Organization $org): array
    {
        $base = fn () => Sale::where('organization_id', $org->id)->completed();
        $ahora = now(self::ZONA);
        $inicioMes = $ahora->copy()->startOfMonth();
        $mes = $base()->where('completada_at', '>=', $inicioMes->copy()->utc());
        // Mismo tramo del mes pasado (del 1 al día de hoy), para comparar parejo
        $anterior = $base()->whereBetween('completada_at', [$inicioMes->copy()->subMonth()->utc(), $ahora->copy()->subMonthNoOverflow()->utc()]);
        $porDia = $base()->where('completada_at', '>=', $ahora->copy()->subDays(self::DIAS - 1)->startOfDay()->utc())
            ->selectRaw("DATE(CONVERT_TZ(completada_at, '+00:00', '".self::DESFASE."')) dia, SUM(total) total, COUNT(*) n")
            ->groupBy('dia')->get()->keyBy('dia');

        return [
            'hoy' => (float) $base()->where('completada_at', '>=', $ahora->copy()->startOfDay()->utc())->sum('total'),
            'mes' => $totalMes = (float) (clone $mes)->sum('total'),
            'n_mes' => $n = (clone $mes)->count(),
            'ticket' => $n ? $totalMes / $n : 0,
            'cambio' => $this->cambio($totalMes, (float) $anterior->sum('total')),
            'dias' => collect(range(self::DIAS - 1, 0))->map(function ($atras) use ($porDia, $ahora) {
                $d = $ahora->copy()->subDays($atras);

                return ['dia' => $d->format('d/m'), 'total' => round((float) ($porDia[$d->toDateString()]->total ?? 0), 2)];
            })->values(),
            'productos' => DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.organization_id', $org->id)->where('sales.estatus', 'completada')->where('sales.completada_at', '>=', $inicioMes->copy()->utc())
                ->selectRaw('producto_nombre_snapshot nombre, SUM(cantidad) cantidad, SUM(importe) importe')
                ->groupBy('producto_nombre_snapshot')->orderByDesc('importe')->limit(5)->get(),
            'recientes' => $base()->with('client:id,razon_social')->latest('completada_at')->limit(5)->get(),
        ];
    }

    /** Agotados o en su mínimo (los servicios no llevan existencias). */
    private function stockBajo(Organization $org): array
    {
        $q = ProductVariant::query()->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.organization_id', $org->id)->where('products.activo', true)->where('product_variants.activo', true)
            ->where('products.unidad_medida', '!=', 'servicio')
            ->where(fn ($w) => $w->where('product_variants.stock_actual', '<=', 0)
                ->orWhere(fn ($m) => $m->where('products.stock_minimo', '>', 0)->whereColumn('product_variants.stock_actual', '<=', 'products.stock_minimo')));

        return [
            'total' => (clone $q)->count(),
            'lista' => $q->orderBy('product_variants.stock_actual')->limit(8)
                ->get(['products.id as product_id', 'product_variants.sku', 'product_variants.stock_actual', 'products.nombre', 'products.stock_minimo']),
        ];
    }

    private function crm(User $user): array
    {
        $hoy = now(self::ZONA)->startOfDay();
        $abiertos = Lead::visiblesPara($user)->abiertos();
        $pendientes = CrmActivity::deOrganizacion($user->organization_id)->pendientes()
            ->whereHas('lead', fn ($q) => $q->visiblesPara($user));
        $porEtapa = (clone $abiertos)->selectRaw('stage_id, COUNT(*) n, SUM(valor_estimado) valor')->groupBy('stage_id')->get()->keyBy('stage_id');

        return [
            'hoy' => (clone $pendientes)->where('programada_at', '<=', $hoy->copy()->endOfDay()->utc())->count(),
            'vencidos' => (clone $pendientes)->where('programada_at', '<', $hoy->copy()->utc())->count(),
            'abiertos' => (clone $abiertos)->count(),
            'valor' => (float) (clone $abiertos)->sum('valor_estimado'),
            'ganados' => Lead::visiblesPara($user)->whereHas('stage', fn ($q) => $q->where('es_ganada', true))
                ->where('cerrado_at', '>=', $hoy->copy()->startOfMonth()->utc())->count(),
            'etapas' => CrmStage::where('organization_id', $user->organization_id)->where('es_ganada', false)->where('es_perdida', false)
                ->orderBy('orden')->get()->map(fn ($s) => ['nombre' => $s->nombre, 'color' => self::COLORES[$s->color] ?? null,
                    'n' => (int) ($porEtapa[$s->id]->n ?? 0), 'valor' => (float) ($porEtapa[$s->id]->valor ?? 0)]),
            'proximas' => (clone $pendientes)->with('lead:id,nombre,empresa')->orderBy('programada_at')->limit(6)->get(),
        ];
    }

    private function facturacion(Organization $org): array
    {
        $mes = Factura::emitidasDe($org->id)->where('estatus_cfdi', 'timbrada')->where('fecha_timbrado', '>=', now(self::ZONA)->startOfMonth()->utc());

        return [
            'n' => (clone $mes)->count(),
            'total' => (float) (clone $mes)->sum('total'),
            'recientes' => Factura::emitidasDe($org->id)->whereNotNull('fecha_timbrado')->latest('fecha_timbrado')->limit(5)
                ->get(['id', 'serie', 'folio', 'nombre_receptor', 'total', 'estatus_cfdi', 'fecha_timbrado']),
        ];
    }

    private function clientes(Organization $org): array
    {
        $q = Client::where('organization_id', $org->id);

        return ['total' => (clone $q)->count(), 'nuevos' => $q->where('created_at', '>=', now(self::ZONA)->startOfMonth()->utc())->count()];
    }

    private function despacho(Organization $org): array
    {
        $ids = Contribuyente::where('organization_id', $org->id)->pluck('id');

        [$ejercicio, $periodo] = \App\Support\Contable\Pendientes::mesPorDeclarar();

        return [
            'clientes' => $ids->count(),
            'pendientes' => $ids->isEmpty() ? 0 : CfdiContable::whereIn('contribuyente_id', $ids)->where('estado', 'pendiente')->count(),
            'presentadas' => $ids->isEmpty() ? 0 : \App\Models\DeclaracionDespacho::whereIn('contribuyente_id', $ids)->where('ejercicio', $ejercicio)->where('periodo', $periodo)->count(),
            'mes' => \Illuminate\Support\Carbon::create($ejercicio, $periodo, 1)->translatedFormat('F'),
        ];
    }

    /** % contra el periodo anterior; null si antes no hubo nada con qué comparar. */
    private function cambio(float $ahora, float $antes): ?float
    {
        return $antes > 0 ? round(($ahora - $antes) / $antes * 100, 1) : null;
    }
}
