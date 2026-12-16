<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CrmController;
use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\CrmStage;
use App\Models\Lead;
use App\Support\EnvioDeCorreos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * API del CRM sobre tokens de Sanctum.
 *
 * Pensada para operar el embudo desde fuera del navegador: dar de alta
 * prospectos en lote, consultar qué hay pendiente y registrar seguimiento
 * sin abrir la aplicación. Todo queda acotado a la organización del token.
 */
class CrmApiController extends Controller
{
    private const TOPE_SIN_ACCION = 50;

    private function orgId(Request $request): int
    {
        return (int) $request->user()->organization_id;
    }

    private function buscar(Request $request, int $id): Lead
    {
        return Lead::visiblesPara($request->user())->findOrFail($id);
    }

    /**
     * Cifras del embudo: qué hay en la mesa, qué está vencido, cómo va el mes.
     */
    public function resumen(Request $request): JsonResponse
    {
        return response()->json(CrmController::resumen($request->user()));
    }

    public function etapas(Request $request): JsonResponse
    {
        return response()->json(
            CrmStage::paraOrganizacion($this->orgId($request))
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'nombre' => $e->nombre,
                    'orden' => $e->orden,
                    'es_ganada' => $e->es_ganada,
                    'es_perdida' => $e->es_perdida,
                ])
        );
    }

    /**
     * Lista de leads. Filtros: search, stage_id, abiertos=1, pendientes=1.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Lead::visiblesPara($request->user())
            ->with('stage')
            ->filtrar($request->only(['search', 'sector', 'municipio']));

        if ($request->filled('stage_id')) {
            $query->where('stage_id', $request->integer('stage_id'));
        }

        if ($request->boolean('abiertos')) {
            $query->abiertos();
        }

        if ($request->boolean('pendientes')) {
            $query->pendientes();
        }

        if ($request->boolean('con_web')) {
            $query->conPresenciaWeb();
        }

        if ($request->boolean('con_email')) {
            $query->whereNotNull('email');
        }

        if ($request->boolean('sin_seguimiento')) {
            $query->abiertos()->whereNull('proxima_accion_at');
        }

        $leads = $query
            ->when($request->input('orden') === 'mejores', fn ($q) => $q->mejoresPrimero($this->orgId($request)))
            ->orderByDesc('valor_estimado')
            // La página va explícita: el MCP llama a este método por dentro.
            ->paginate(min(max($request->integer('per_page', 50), 1), 200), ['*'], 'page', max($request->integer('page', 1), 1));

        return response()->json([
            'data' => collect($leads->items())->map(fn ($l) => $this->serializar($l)),
            'total' => $leads->total(),
            'pagina' => $leads->currentPage(),
            'ultima_pagina' => $leads->lastPage(),
        ]);
    }

    public function show(Request $request, int $lead): JsonResponse
    {
        $modelo = $this->buscar($request, $lead);

        return response()->json(
            $this->serializar($modelo->load('stage')) + [
                'notas' => $modelo->notas,
                'actividades' => $modelo->activities()->with('user')->limit(50)->get()
                    ->map(fn ($a) => [
                        'id' => $a->id,
                        'tipo' => $a->tipo,
                        'descripcion' => $a->descripcion,
                        'programada_at' => $a->programada_at?->toDateTimeString(),
                        'completada_at' => $a->completada_at?->toDateTimeString(),
                        'usuario' => $a->user?->name,
                    ]),
            ]
        );
    }

    public function store(Request $request): JsonResponse
    {
        $orgId = $this->orgId($request);
        $validated = $request->validate($this->reglas());

        $validated['organization_id'] = $orgId;
        $validated['owner_id'] = $request->user()->id;
        $validated['stage_id'] = $validated['stage_id']
            ?? CrmStage::paraOrganizacion($orgId)->first()->id;

        $lead = Lead::create($validated);

        return response()->json($this->serializar($lead->load('stage')), 201);
    }

    public function update(Request $request, int $lead): JsonResponse
    {
        $modelo = $this->buscar($request, $lead);
        $modelo->update($request->validate($this->reglas(false)));

        return response()->json($this->serializar($modelo->fresh()->load('stage')));
    }

    /**
     * Alta en lote. Espera {"leads": [{empresa, nombre, telefono, email, ...}, ...]}
     * y omite lo que ya exista por empresa, teléfono o correo.
     */
    public function importar(Request $request): JsonResponse
    {
        $orgId = $this->orgId($request);

        $validated = $request->validate([
            'leads' => 'required|array|min:1|max:500',
            'leads.*.empresa' => 'required|string|max:255',
            'leads.*.nombre' => 'nullable|string|max:255',
            'leads.*.email' => 'nullable|email|max:255',
            'leads.*.telefono' => 'nullable|string|max:30',
            'leads.*.origen' => 'nullable|string|max:50',
            'leads.*.valor_estimado' => 'nullable|numeric|min:0',
            'leads.*.valor_mensual' => 'nullable|numeric|min:0',
            'leads.*.notas' => 'nullable|string',
            'leads.*.municipio' => 'nullable|string|max:100',
            'leads.*.giro' => 'nullable|string|max:255',
            'leads.*.sector' => 'nullable|string|max:100',
            'leads.*.sitio_web' => 'nullable|string|max:255',
            'stage_id' => ['nullable', 'integer', Rule::exists('crm_stages', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);

        $etapa = $validated['stage_id'] ?? CrmStage::paraOrganizacion($orgId)->first()->id;
        $creados = [];
        $omitidos = [];

        DB::transaction(function () use ($validated, $orgId, $etapa, $request, &$creados, &$omitidos) {
            foreach ($validated['leads'] as $fila) {
                $duplicado = Lead::withTrashed()->deOrganizacion($orgId)
                    ->where(function ($q) use ($fila) {
                        $q->where('empresa', $fila['empresa']);
                        if (! empty($fila['telefono'])) {
                            $q->orWhere('telefono', $fila['telefono']);
                        }
                        if (! empty($fila['email'])) {
                            $q->orWhere('email', $fila['email']);
                        }
                    })
                    ->first();

                if ($duplicado) {
                    $omitidos[] = ['empresa' => $fila['empresa'], 'lead_id' => $duplicado->id];
                    continue;
                }

                $lead = Lead::create([
                    'organization_id' => $orgId,
                    'stage_id' => $etapa,
                    'owner_id' => $request->user()->id,
                    'nombre' => $fila['nombre'] ?? $fila['empresa'],
                    'empresa' => $fila['empresa'],
                    'email' => $fila['email'] ?? null,
                    'telefono' => $fila['telefono'] ?? null,
                    'origen' => $fila['origen'] ?? 'prospeccion',
                    'valor_estimado' => $fila['valor_estimado'] ?? 0,
                    'valor_mensual' => $fila['valor_mensual'] ?? 0,
                    'probabilidad' => 10,
                    'notas' => $fila['notas'] ?? null,
                    'municipio' => $fila['municipio'] ?? null,
                    'giro' => $fila['giro'] ?? null,
                    'sector' => $fila['sector'] ?? null,
                    'sitio_web' => $fila['sitio_web'] ?? null,
                ]);

                $creados[] = ['id' => $lead->id, 'empresa' => $lead->empresa];
            }
        });

        return response()->json([
            'creados' => count($creados),
            'omitidos' => count($omitidos),
            'leads' => $creados,
            'duplicados' => $omitidos,
        ], 201);
    }

    public function mover(Request $request, int $lead): JsonResponse
    {
        $modelo = $this->buscar($request, $lead);

        $validated = $request->validate([
            'stage_id' => 'required|integer|exists:crm_stages,id',
        ]);

        $etapa = CrmStage::where('organization_id', $this->orgId($request))
            ->findOrFail($validated['stage_id']);

        CrmController::aplicarEtapa($modelo, $etapa, $modelo->stage->nombre ?? '—');

        return response()->json($this->serializar($modelo->fresh()->load('stage')));
    }

    /**
     * Deja un correo listo en la bandeja /crm/correos para que el vendedor lo
     * revise y lo mande desde su buzón.
     */
    public function borrador(Request $request, int $lead): JsonResponse
    {
        $modelo = $this->buscar($request, $lead);
        $validated = $request->validate([
            'asunto' => 'required|string|max:255',
            'cuerpo' => 'required|string|max:10000',
        ]);

        $borrador = CrmBorrador::create($validated + [
            'organization_id' => $modelo->organization_id,
            'lead_id' => $modelo->id,
            'user_id' => $request->user()->id,
        ]);

        return response()->json(['borrador_id' => $borrador->id], 201);
    }

    /**
     * Manda un borrador de la bandeja al prospecto desde el buzón de la empresa
     * (igual que el botón "Enviar" de /crm/correos) y lo deja en su bitácora.
     */
    public function enviarBorrador(Request $request, int $borrador): JsonResponse
    {
        $modelo = CrmBorrador::where('organization_id', $this->orgId($request))->whereNull('enviado_at')->findOrFail($borrador);
        $lead = $modelo->lead;
        abort_unless($lead?->visiblePara($request->user()), 404);
        abort_unless($lead->email, 422, 'El prospecto no tiene correo.');
        abort_unless(EnvioDeCorreos::cupoDelDia($modelo->organization_id, true), 429, 'Ya se mandaron los correos de hoy. Mañana hay más.');

        if (! EnvioDeCorreos::mandar($modelo, strtolower($lead->email), true, $request->user())) {
            abort(502, 'No se pudo enviar el correo. Intenta en un momento.');
        }
        EnvioDeCorreos::registrarEnviado($modelo, $request->user());

        return response()->json([
            'enviado' => true,
            'para' => $lead->email,
            'desde' => EnvioDeCorreos::remitente($request->user()),
            'lead_id' => $lead->id,
        ]);
    }

    /**
     * Corrige un borrador que todavía no se manda.
     */
    public function actualizarBorrador(Request $request, int $borrador): JsonResponse
    {
        $modelo = CrmBorrador::where('organization_id', $this->orgId($request))->whereNull('enviado_at')->findOrFail($borrador);
        abort_unless($modelo->lead?->visiblePara($request->user()), 404);

        $modelo->update($request->validate([
            'asunto' => 'sometimes|required|string|max:255',
            'cuerpo' => 'sometimes|required|string|max:10000',
        ]));

        return response()->json(['borrador_id' => $modelo->id]);
    }

    public function actividad(Request $request, int $lead): JsonResponse
    {
        $modelo = $this->buscar($request, $lead);

        $validated = $request->validate([
            'tipo' => 'required|in:llamada,whatsapp,email,visita,nota',
            'descripcion' => 'required|string|max:5000',
            'completada' => 'nullable|boolean',
            'proxima_accion' => 'nullable|string|max:255',
            'proxima_accion_at' => 'nullable|date',
        ]);

        $completada = $request->boolean('completada', true);

        $actividad = CrmActivity::create([
            'organization_id' => $modelo->organization_id,
            'lead_id' => $modelo->id,
            'user_id' => $request->user()->id,
            'tipo' => $validated['tipo'],
            'descripcion' => $validated['descripcion'],
            'completada_at' => $completada ? now() : null,
        ]);

        $cambios = [];
        if ($completada && $validated['tipo'] !== 'nota') {
            $cambios['ultimo_contacto_at'] = now();
        }
        if (! empty($validated['proxima_accion_at'])) {
            $cambios['proxima_accion_at'] = $validated['proxima_accion_at'];
            $cambios['proxima_accion'] = $validated['proxima_accion'] ?? 'Dar seguimiento';
        }
        if ($cambios) {
            $modelo->update($cambios);
        }

        return response()->json([
            'actividad_id' => $actividad->id,
            'lead' => $this->serializar($modelo->fresh()->load('stage')),
        ], 201);
    }

    /**
     * Lo que hay que atender hoy: acciones vencidas, de hoy, y leads sin seguimiento.
     */
    public function pendientes(Request $request): JsonResponse
    {
        $orgId = $this->orgId($request);

        $sinAccion = Lead::visiblesPara($request->user())->abiertos()->whereNull('proxima_accion_at');
        $leads = Lead::visiblesPara($request->user())->pendientes()->with('stage')
            ->orderBy('proxima_accion_at')->get();

        return response()->json([
            'vencidos' => $leads->filter(fn ($l) => $l->estaVencido())
                ->map(fn ($l) => $this->serializar($l))->values(),
            'hoy' => $leads->filter(fn ($l) => $l->proxima_accion_at?->isToday())
                ->map(fn ($l) => $this->serializar($l))->values(),
            // Con miles de prospectos importados, sólo los mejores y el total.
            'sin_proxima_accion' => (clone $sinAccion)->with('stage')->mejoresPrimero($orgId)
                ->limit(self::TOPE_SIN_ACCION)->get()
                ->map(fn ($l) => $this->serializar($l))->values(),
            'total_sin_proxima_accion' => $sinAccion->count(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializar(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'nombre' => $lead->nombre,
            'empresa' => $lead->empresa,
            'email' => $lead->email,
            'sitio_web' => $lead->sitio_web,
            'telefono' => $lead->telefono,
            'giro' => $lead->giro,
            'sector' => $lead->sector,
            'personal' => $lead->rangoPersonal(),
            'municipio' => $lead->municipio,
            'etapa' => $lead->stage?->nombre,
            'stage_id' => $lead->stage_id,
            'origen' => $lead->origen,
            'valor_estimado' => (float) $lead->valor_estimado,
            'valor_mensual' => (float) $lead->valor_mensual,
            'probabilidad' => $lead->probabilidad,
            'valor_ponderado' => $lead->valorPonderado(),
            'proxima_accion' => $lead->proxima_accion,
            'proxima_accion_at' => $lead->proxima_accion_at?->toDateTimeString(),
            'vencido' => $lead->estaVencido(),
            'dias_sin_contacto' => $lead->diasSinContacto(),
            'client_id' => $lead->client_id,
            'cerrado_at' => $lead->cerrado_at?->toDateTimeString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reglas(bool $crear = true): array
    {
        $req = $crear ? 'required' : 'sometimes|required';

        return [
            'nombre' => "{$req}|string|max:255",
            'empresa' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'telefono' => 'nullable|string|max:30',
            'stage_id' => ['nullable', 'integer', Rule::exists('crm_stages', 'id')->where('organization_id', auth()->user()->organization_id)],
            'client_id' => ['nullable', 'integer', Rule::exists('clients', 'id')->where('organization_id', auth()->user()->organization_id)],
            'origen' => 'nullable|string|max:50',
            'valor_estimado' => 'nullable|numeric|min:0|max:99999999',
            'valor_mensual' => 'nullable|numeric|min:0|max:99999999',
            'probabilidad' => 'nullable|integer|min:0|max:100',
            'proxima_accion' => 'nullable|string|max:255',
            'proxima_accion_at' => 'nullable|date',
            'motivo_perdida' => 'nullable|string|max:255',
            'notas' => 'nullable|string',
        ];
    }
}
