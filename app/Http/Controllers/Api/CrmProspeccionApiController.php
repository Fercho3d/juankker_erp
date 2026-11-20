<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CrmActivity;
use App\Models\CrmBorrador;
use App\Models\Lead;
use App\Support\Campanas;
use App\Support\MuestraWeb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Lo que devuelve la prospección por correo: quién contestó, cómo va cada
 * campaña y la muestra web para quien la pide. Lo consume también el MCP.
 */
class CrmProspeccionApiController extends Controller
{
    /** Respuesta de una persona, no un fuera de oficina (ver RespuestasDeProspectos). */
    private const DE_PERSONA = 'Respondió%';

    /** Correos que contestaron los prospectos, del más reciente al más antiguo. */
    public function respuestas(Request $request): JsonResponse
    {
        $user = $request->user();
        $respuestas = CrmActivity::deOrganizacion($user->organization_id)
            ->whereNotNull('mensaje_id')
            ->whereHas('lead', fn ($q) => $q->visiblesPara($user))
            ->unless($request->boolean('incluir_automaticas'), fn ($q) => $q->where('descripcion', 'like', self::DE_PERSONA))
            ->when($request->date('desde'), fn ($q, $desde) => $q->where('completada_at', '>=', $desde))
            ->with('lead.stage')
            ->latest('completada_at')
            ->limit(min(max($request->integer('limite', 20), 1), 50))
            ->get();

        return response()->json($respuestas->map(fn (CrmActivity $a) => [
            'fecha' => $a->completada_at?->toDateTimeString(),
            'lead_id' => $a->lead_id,
            'empresa' => $a->lead->nombreParaSaludo(),
            'municipio' => $a->lead->municipio,
            'etapa' => $a->lead->stage?->nombre,
            'texto' => Str::limit($a->descripcion, 2000),
        ]));
    }

    /**
     * Por campaña y por ciudad, de los primeros correos de los últimos `dias`:
     * cuántos salieron, cuántos seguimientos y cuántos contestaron.
     */
    public function estadisticas(Request $request): JsonResponse
    {
        $user = $request->user();
        $dias = min(max($request->integer('dias', 30), 1), 90);
        $desde = now()->subDays($dias)->startOfDay();

        $enviados = CrmBorrador::where('organization_id', $user->organization_id)
            ->whereNotNull('enviado_at')->where('enviado_at', '>=', $desde)
            ->whereHas('lead', fn ($q) => $q->visiblesPara($user))
            ->with('lead:id,municipio')
            ->get(['lead_id', 'toque', 'campana']);

        $primeros = $enviados->where('toque', 1);
        $contestaron = CrmActivity::deOrganizacion($user->organization_id)
            ->whereIn('lead_id', $primeros->pluck('lead_id'))
            ->whereNotNull('mensaje_id')->where('descripcion', 'like', self::DE_PERSONA)
            ->distinct()->pluck('lead_id')->flip();

        $cifras = function ($grupo) use ($contestaron) {
            $n = $grupo->filter(fn ($b) => $contestaron->has($b->lead_id))->count();

            return [
                'primeros_correos' => $grupo->count(),
                'contestaron' => $n,
                'tasa_respuesta' => $grupo->count() ? round($n / $grupo->count() * 100, 1) : null,
            ];
        };

        return response()->json([
            'dias' => $dias,
            'seguimientos_enviados' => $enviados->where('toque', '>', 1)->count(),
            'total' => $cifras($primeros),
            'por_campana' => $primeros->groupBy(fn ($b) => $b->campana ?? Campanas::ORIGINAL)->map($cifras),
            'por_ciudad' => $primeros->groupBy(fn ($b) => $b->lead->municipio ?? 'Sin ciudad')->map($cifras)
                ->sortByDesc('primeros_correos'),
        ]);
    }

    /** Arma la página de muestra para un prospecto que la pidió. */
    public function muestraWeb(Request $request, int $lead): JsonResponse
    {
        $modelo = Lead::visiblesPara($request->user())->findOrFail($lead);
        abort_unless(MuestraWeb::permitidaPara($modelo), 403, 'Las muestras sólo se arman para la empresa del buzón.');

        $datos = $request->validate([
            'dominio' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+(\.[a-z0-9-]+)+$/i'],
            'horario' => 'nullable|string|max:150',
        ]);

        return response()->json([
            'url' => MuestraWeb::generar($modelo, $datos['dominio'] ?? null, $datos['horario'] ?? null),
        ], 201);
    }
}
