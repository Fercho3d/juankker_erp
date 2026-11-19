<?php

namespace App\Http\Controllers;

use App\Models\CrmActivity;
use App\Models\CrmStage;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CrmController extends Controller
{
    /** Más tarjetas que esto por columna ya no se trabajan: se afinan los filtros. */
    private const TOPE_POR_LISTA = 50;

    /**
     * Pendientes de hoy: la primera pantalla que se abre en la mañana.
     */
    public function pendientes()
    {
        $user = Auth::user();

        $actividades = CrmActivity::deOrganizacion($user->organization_id)
            ->whereHas('lead', fn ($q) => $q->visiblesPara($user))
            ->pendientes()
            ->where('programada_at', '<=', now()->endOfDay())
            ->with('lead')
            ->orderBy('programada_at')
            ->get();

        $leads = Lead::visiblesPara($user)
            ->pendientes()
            ->with('stage')
            ->orderBy('proxima_accion_at')
            ->get();

        $sinSeguimiento = Lead::visiblesPara($user)->abiertos()->whereNull('proxima_accion_at');

        return view('crm.pendientes', [
            'actividades' => $actividades,
            'leads' => $leads,
            'sinSeguimiento' => (clone $sinSeguimiento)->with('stage')
                ->mejoresPrimero($user->organization_id)->orderBy('updated_at')
                ->limit(self::TOPE_POR_LISTA)->get(),
            'totalSinSeguimiento' => $sinSeguimiento->count(),
            'resumen' => self::resumen($user),
        ]);
    }

    /**
     * Tablero Kanban del embudo.
     */
    public function tablero(Request $request)
    {
        $user = Auth::user();
        $orgId = $user->organization_id;
        $filtros = self::filtrosDe($request);

        $etapas = CrmStage::paraOrganizacion($orgId);
        $base = fn () => Lead::visiblesPara($user)->filtrar($filtros);
        // Con miles de prospectos sólo se cargan las tarjetas que se ven; los
        // totales de cada columna salen de la base.
        $conteos = $base()->selectRaw('stage_id, COUNT(*) as n, COALESCE(SUM(valor_estimado), 0) as valor')
            ->groupBy('stage_id')->get()->keyBy('stage_id');
        $leads = $etapas->mapWithKeys(fn ($etapa) => [$etapa->id => $base()->where('stage_id', $etapa->id)
            ->with('owner:id,name')
            ->orderBy('orden')
            ->orderByDesc('valor_estimado')
            ->orderByDesc('personal_min')
            ->limit(self::TOPE_POR_LISTA)
            ->get()]);

        return view('crm.tablero', [
            'etapas' => $etapas,
            'leadsPorEtapa' => $leads,
            'conteos' => $conteos,
            'filtros' => $filtros,
            'opciones' => $this->opcionesDeFiltro($user),
            'tope' => self::TOPE_POR_LISTA,
            'enPapelera' => Lead::onlyTrashed()->visiblesPara($user)->count(),
            'resumen' => self::resumen($user),
            'veTodo' => ! $user->veSoloSusProspectos(),
            'responsables' => $user->veSoloSusProspectos() ? collect() : $user->organization->vendedores(),
        ]);
    }

    /** Filtros del tablero. Sin array_filter a secas: descartaría el rango "0 a 5". */
    private static function filtrosDe(Request $request): array
    {
        $claves = ['search', 'sector', 'tamano', 'municipio', 'contacto'];
        if (! Auth::user()->veSoloSusProspectos()) {
            $claves[] = 'responsable';
        }

        return array_filter($request->only($claves), fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Reparte en un solo paso los prospectos que coinciden con los filtros del
     * tablero (no sólo los que caben en pantalla). Sólo para quien ve todo.
     */
    public function asignarEnBloque(Request $request)
    {
        $user = Auth::user();
        abort_if($user->veSoloSusProspectos(), 403);

        $destino = $request->validate(['owner_id' => ['required', 'integer']])['owner_id'];
        abort_unless($user->organization->vendedores()->contains('id', $destino), 422);

        $total = Lead::visiblesPara($user)->filtrar(self::filtrosDe($request))->update(['owner_id' => $destino]);

        return back()->with('status', trans_choice(':n prospecto asignado.|:n prospectos asignados.', $total, ['n' => number_format($total)]));
    }

    /**
     * Valores que existen de verdad en el embudo, con cuántos leads tiene cada uno.
     *
     * @return array<string, \Illuminate\Support\Collection<string, int>>
     */
    private function opcionesDeFiltro(\App\Models\User $user): array
    {
        $conteo = fn (string $campo) => Lead::visiblesPara($user)->whereNotNull($campo)
            ->selectRaw("{$campo} as valor, count(*) as n")->groupBy($campo)
            ->orderByDesc('n')->pluck('n', 'valor');

        return [
            'sectores' => $conteo('sector'),
            'municipios' => $conteo('municipio'),
            'tamanos' => $conteo('personal_min'),
        ];
    }

    /**
     * Mueve un lead de etapa (drag & drop del tablero).
     */
    public function mover(Request $request, Lead $lead)
    {
        $this->autorizar($lead);

        $validated = $request->validate([
            'stage_id' => 'required|integer|exists:crm_stages,id',
        ]);

        $etapa = CrmStage::where('organization_id', Auth::user()->organization_id)
            ->findOrFail($validated['stage_id']);

        $anterior = $lead->stage->nombre ?? '—';
        self::aplicarEtapa($lead, $etapa, $anterior);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'lead' => $lead->fresh()->load('stage'),
                'resumen' => self::resumen(Auth::user()),
            ]);
        }

        return back()->with('status', 'lead-movido');
    }

    /**
     * Cambia la etapa de un lead y registra el movimiento en la bitácora.
     * Compartido entre el tablero web y la API.
     */
    public static function aplicarEtapa(Lead $lead, CrmStage $etapa, string $etapaAnterior): void
    {
        $lead->stage_id = $etapa->id;
        $lead->cerrado_at = $etapa->esAbierta() ? null : now();

        if ($etapa->es_ganada) {
            $lead->probabilidad = 100;
            $lead->proxima_accion = null;
            $lead->proxima_accion_at = null;
        } elseif ($etapa->es_perdida) {
            $lead->probabilidad = 0;
            $lead->proxima_accion = null;
            $lead->proxima_accion_at = null;
        }

        $lead->save();

        CrmActivity::create([
            'organization_id' => $lead->organization_id,
            'lead_id' => $lead->id,
            'user_id' => Auth::id(),
            'tipo' => 'etapa',
            'descripcion' => "De «{$etapaAnterior}» a «{$etapa->nombre}»",
            'completada_at' => now(),
        ]);
    }

    /**
     * Cifras del embudo. Las consume el tablero, los pendientes y la API.
     *
     * @return array<string, mixed>
     */
    public static function resumen(\App\Models\User $user): array
    {
        // Sumas en la base: con miles de prospectos no se cargan uno por uno.
        $abiertos = Lead::visiblesPara($user)->abiertos()->toBase()->selectRaw(
            'COUNT(*) as n, COALESCE(SUM(valor_estimado), 0) as valor, COALESCE(SUM(valor_estimado * probabilidad / 100), 0) as ponderado,'
            .' COALESCE(SUM(valor_mensual), 0) as mrr, SUM(proxima_accion_at IS NULL) as sin_accion,'
            .' SUM(proxima_accion_at < ?) as vencidos', [today()]
        )->first();

        $inicioMes = now()->startOfMonth();
        $ganadosMes = Lead::visiblesPara($user)
            ->whereHas('stage', fn ($q) => $q->where('es_ganada', true))
            ->where('cerrado_at', '>=', $inicioMes)
            ->get();

        $perdidosMes = Lead::visiblesPara($user)
            ->whereHas('stage', fn ($q) => $q->where('es_perdida', true))
            ->where('cerrado_at', '>=', $inicioMes)
            ->count();

        $cerradosMes = $ganadosMes->count() + $perdidosMes;

        return [
            'leads_abiertos' => (int) $abiertos->n,
            'valor_en_mesa' => round((float) $abiertos->valor, 2),
            'valor_ponderado' => round((float) $abiertos->ponderado, 2),
            'mrr_en_mesa' => round((float) $abiertos->mrr, 2),
            'vencidos' => (int) $abiertos->vencidos,
            'sin_proxima_accion' => (int) $abiertos->sin_accion,
            'ganados_mes' => $ganadosMes->count(),
            'ganado_mes_monto' => round((float) $ganadosMes->sum('valor_estimado'), 2),
            'mrr_ganado_mes' => round((float) $ganadosMes->sum('valor_mensual'), 2),
            'tasa_cierre_mes' => $cerradosMes > 0
                ? round($ganadosMes->count() / $cerradosMes * 100, 1)
                : null,
        ];
    }

    private function autorizar(Lead $lead): void
    {
        if (! $lead->visiblePara(Auth::user())) {
            abort(403);
        }
    }
}
