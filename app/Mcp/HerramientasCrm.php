<?php

namespace App\Mcp;

use App\Http\Controllers\Api\CrmApiController;
use App\Http\Controllers\Api\CrmProspeccionApiController;
use App\Models\User;
use App\Support\TokenDelCrm;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Servidor MCP de `/api/mcp`: herramientas del CRM (aquí) y del resto del ERP
 * (`HerramientasNegocio`), filtradas por plan y perfil con `disponible()`.
 * Las del CRM llaman al método de la API que ya
 * existe, con el usuario del token: el alcance por organización, lo que el
 * perfil puede ver y las validaciones son los mismos que en la API.
 *
 * La única que manda correos es enviar_borrador, y sólo el borrador que se le
 * indica; los demás envíos los hacen las campañas programadas.
 */
class HerramientasCrm
{
    public static function info(): array
    {
        return [
            'serverInfo' => ['name' => 'juancker-crm', 'title' => 'Juancker: ERP y CRM', 'version' => '1.1.0'],
            'instructions' => 'ERP de una empresa en México: ventas, productos, inventario, clientes, proveedores, facturas emitidas y CRM, '
                .'según lo que incluyan su plan y el perfil del usuario (sólo verás esas herramientas). Fechas en hora de la Ciudad de México; importes en pesos. '
                .'Empieza con resumen_del_negocio. Nada timbra, cancela ni cobra. En el CRM, sólo enviar_borrador manda un correo, y sólo el que se le indica: '
                .'los demás envíos salen solos de lunes a sábado y dejar_borrador sólo deja el texto para revisarlo. Antes de cambiar un prospecto, revisa su ficha con ver_prospecto. '
                .'La contabilidad de un despacho va en otro conector (/api/despacho/mcp).',
        ];
    }

    /** @return array<int, array<string, mixed>> Definiciones para tools/list. */
    public static function lista(User $user): array
    {
        return collect(self::todas())
            ->filter(fn ($d) => self::disponible($user, $d['modulo']))
            ->reject(fn ($d) => $d['escribe'] && TokenDelCrm::soloLectura($user))
            ->map(fn ($d, $nombre) => [
                'name' => $nombre,
                'description' => $d['descripcion'],
                'inputSchema' => ['type' => 'object', 'properties' => (object) $d['campos'], 'required' => $d['requeridos'] ?? []],
                'annotations' => ['readOnlyHint' => ! $d['escribe'], 'destructiveHint' => false, 'openWorldHint' => $d['externo'] ?? false],
            ])->values()->all();
    }

    public static function existe(string $nombre): bool
    {
        return array_key_exists($nombre, self::todas());
    }

    /**
     * El módulo (o alguno de la lista) lo trae el plan y lo tiene el perfil, con
     * la cuenta al corriente; igual que `premium:<módulo>` + `acceso:<módulo>`.
     */
    public static function disponible(User $user, string|array $modulos): bool
    {
        $org = $user->organization;
        if (! $user->activo || ! $org || (! $user->isSuperadmin() && (! $org->isActive() || ! $org->esPremium()))) {
            return false;
        }

        return collect((array) $modulos)->contains(fn ($m) => $user->puede($m)
            && ($user->isSuperadmin() || $org->allowsModule($m === 'pos' ? 'ventas' : $m)));
    }

    /** Las del CRM y las del resto del ERP, cada una con su módulo. */
    private static function todas(): array
    {
        return array_map(fn ($d) => $d + ['modulo' => 'crm'], self::definiciones()) + HerramientasNegocio::definiciones();
    }

    /** Resultado de tools/call: el error de negocio va como isError, no como error del protocolo. */
    public static function llamar(User $user, string $nombre, array $args): array
    {
        $definicion = self::todas()[$nombre];
        if (! self::disponible($user, $definicion['modulo'])) {
            return self::texto('Tu plan o tu perfil no incluye este módulo.', true);
        }
        if ($definicion['escribe'] && TokenDelCrm::soloLectura($user)) {
            return self::texto('Este token es de solo lectura: no puede hacer cambios.', true);
        }

        try {
            $datos = ($definicion['accion'])($args, $user);

            return self::texto(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (ValidationException $e) {
            return self::texto('Datos inválidos: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE), true);
        } catch (ModelNotFoundException) {
            return self::texto('No encontré ese registro, o este usuario no lo puede ver.', true);
        } catch (HttpExceptionInterface $e) {
            return self::texto($e->getMessage() ?: 'No tienes permiso para esto.', true);
        } catch (Throwable $e) {
            report($e);

            return self::texto('Falló la herramienta; el detalle quedó en el log del servidor.', true);
        }
    }

    private static function texto(string $texto, bool $error = false): array
    {
        return ['content' => [['type' => 'text', 'text' => $texto]], 'isError' => $error];
    }

    /** Llama a un método de la API como si llegara por HTTP, con el usuario actual. */
    private static function api(string $controlador, string $metodo, array $args = [], ?int $id = null, string $verbo = 'GET'): mixed
    {
        $request = Request::create('/', $verbo, $args);
        $request->setUserResolver(fn () => auth()->user());
        $controlador = app($controlador);
        $respuesta = $id === null ? $controlador->{$metodo}($request) : $controlador->{$metodo}($request, $id);

        return $respuesta instanceof JsonResponse ? $respuesta->getData(true) : $respuesta;
    }

    /** Quita los argumentos que no vinieron, y traduce nombres a los de la API. */
    private static function args(array $args, array $mapa): array
    {
        $fuera = [];
        foreach ($mapa as $mcp => $api) {
            if (array_key_exists($mcp, $args) && $args[$mcp] !== null && $args[$mcp] !== '') {
                $fuera[$api] = is_bool($args[$mcp]) ? (int) $args[$mcp] : $args[$mcp];
            }
        }

        return $fuera;
    }

    private static function definiciones(): array
    {
        $api = CrmApiController::class;
        $prospeccion = CrmProspeccionApiController::class;
        $id = ['id' => ['type' => 'integer', 'description' => 'ID del prospecto']];
        $fecha = ['type' => 'string', 'description' => 'Fecha y hora, AAAA-MM-DD HH:MM (hora de la Ciudad de México)'];

        return [
            'resumen_embudo' => [
                'descripcion' => 'Cifras del embudo: prospectos abiertos, valor en la mesa, vencidos, sin próxima acción y cómo va el mes (ganados, tasa de cierre).',
                'escribe' => false, 'campos' => [],
                'accion' => fn () => self::api($api, 'resumen'),
            ],
            'pendientes_de_hoy' => [
                'descripcion' => 'Lo que toca atender: acciones vencidas, las de hoy y los mejores 50 prospectos sin próxima acción (con el total).',
                'escribe' => false, 'campos' => [],
                'accion' => fn () => self::api($api, 'pendientes'),
            ],
            'listar_etapas' => [
                'descripcion' => 'Etapas del embudo con su ID (para mover_etapa y buscar_prospectos).',
                'escribe' => false, 'campos' => [],
                'accion' => fn () => self::api($api, 'etapas'),
            ],
            'buscar_prospectos' => [
                'descripcion' => 'Busca prospectos por nombre, empresa, correo o teléfono, con filtros de ciudad, sector y etapa. Devuelve 20 por página.',
                'escribe' => false,
                'campos' => [
                    'buscar' => ['type' => 'string', 'description' => 'Texto a buscar'],
                    'municipio' => ['type' => 'string', 'description' => 'Ciudad exacta, p. ej. "León" o "Aguascalientes"'],
                    'sector' => ['type' => 'string', 'description' => 'Sector exacto como aparece en el prospecto'],
                    'etapa_id' => ['type' => 'integer'],
                    'solo_abiertos' => ['type' => 'boolean'],
                    'con_correo' => ['type' => 'boolean'],
                    'mejores_primero' => ['type' => 'boolean', 'description' => 'Ordena por los que más conviene trabajar'],
                    'pagina' => ['type' => 'integer', 'minimum' => 1],
                    'por_pagina' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
                'accion' => fn ($a) => self::api($api, 'index', self::args($a, [
                    'buscar' => 'search', 'municipio' => 'municipio', 'sector' => 'sector', 'etapa_id' => 'stage_id',
                    'solo_abiertos' => 'abiertos', 'con_correo' => 'con_email', 'pagina' => 'page',
                ]) + ['per_page' => min((int) ($a['por_pagina'] ?? 20), 50)] + (! empty($a['mejores_primero']) ? ['orden' => 'mejores'] : [])),
            ],
            'ver_prospecto' => [
                'descripcion' => 'Ficha completa de un prospecto: datos, notas y bitácora (correos enviados, respuestas, llamadas, cambios de etapa).',
                'escribe' => false, 'campos' => $id, 'requeridos' => ['id'],
                'accion' => fn ($a) => self::api($api, 'show', [], (int) $a['id']),
            ],
            'respuestas_recientes' => [
                'descripcion' => 'Correos que contestaron los prospectos, del más reciente al más antiguo, con su texto. Por omisión omite los fuera de oficina.',
                'escribe' => false,
                'campos' => [
                    'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    'desde' => ['type' => 'string', 'description' => 'Sólo desde esta fecha (AAAA-MM-DD)'],
                    'incluir_automaticas' => ['type' => 'boolean', 'description' => 'Incluye fuera de oficina y rebotes'],
                ],
                'accion' => fn ($a) => self::api($prospeccion, 'respuestas', self::args($a, ['limite' => 'limite', 'desde' => 'desde', 'incluir_automaticas' => 'incluir_automaticas'])),
            ],
            'estadisticas_campanas' => [
                'descripcion' => 'Cómo van las campañas de correo (software, página web, WhatsApp): primeros correos, seguimientos y cuántos contestaron, por campaña y por ciudad.',
                'escribe' => false,
                'campos' => ['dias' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'description' => 'Ventana en días (30 por omisión)']],
                'accion' => fn ($a) => self::api($prospeccion, 'estadisticas', self::args($a, ['dias' => 'dias'])),
            ],
            'registrar_actividad' => [
                'descripcion' => 'Anota en la bitácora una llamada, WhatsApp, correo, visita o nota, y opcionalmente programa la próxima acción. Registrar actividad detiene los correos de seguimiento automáticos a ese prospecto.',
                'escribe' => true,
                'campos' => $id + [
                    'tipo' => ['type' => 'string', 'enum' => ['llamada', 'whatsapp', 'email', 'visita', 'nota']],
                    'descripcion' => ['type' => 'string'],
                    'proxima_accion' => ['type' => 'string', 'description' => 'Qué sigue, p. ej. "Mandar cotización"'],
                    'proxima_accion_at' => $fecha,
                ],
                'requeridos' => ['id', 'tipo', 'descripcion'],
                'accion' => fn ($a) => self::api($api, 'actividad', self::args($a, ['tipo' => 'tipo', 'descripcion' => 'descripcion', 'proxima_accion' => 'proxima_accion', 'proxima_accion_at' => 'proxima_accion_at']), (int) $a['id'], 'POST'),
            ],
            'mover_etapa' => [
                'descripcion' => 'Cambia la etapa de un prospecto (usa listar_etapas para el ID). Al moverlo a Perdido, manda también el motivo.',
                'escribe' => true,
                'campos' => $id + ['etapa_id' => ['type' => 'integer'], 'motivo_perdida' => ['type' => 'string']],
                'requeridos' => ['id', 'etapa_id'],
                'accion' => function ($a) use ($api) {
                    $lead = self::api($api, 'mover', ['stage_id' => $a['etapa_id']], (int) $a['id'], 'POST');
                    if (! empty($a['motivo_perdida'])) {
                        $lead = self::api($api, 'update', ['motivo_perdida' => $a['motivo_perdida']], (int) $a['id'], 'PUT');
                    }

                    return $lead;
                },
            ],
            'actualizar_prospecto' => [
                'descripcion' => 'Corrige datos de un prospecto: contacto, valor, probabilidad o próxima acción. Las notas no se tocan aquí: usa registrar_actividad con tipo nota.',
                'escribe' => true,
                'campos' => $id + [
                    'nombre' => ['type' => 'string', 'description' => 'Persona de contacto'],
                    'email' => ['type' => 'string'],
                    'telefono' => ['type' => 'string'],
                    'valor_estimado' => ['type' => 'number', 'description' => 'Pago único, MXN'],
                    'valor_mensual' => ['type' => 'number', 'description' => 'Mensualidad, MXN'],
                    'probabilidad' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 100],
                    'proxima_accion' => ['type' => 'string'],
                    'proxima_accion_at' => $fecha,
                ],
                'requeridos' => ['id'],
                'accion' => fn ($a) => self::api($api, 'update', self::args($a, array_combine($c = ['nombre', 'email', 'telefono', 'valor_estimado', 'valor_mensual', 'probabilidad', 'proxima_accion', 'proxima_accion_at'], $c)), (int) $a['id'], 'PUT'),
            ],
            'dejar_borrador' => [
                'descripcion' => 'Deja un correo para el prospecto en la bandeja /crm/correos. NO se envía: ahí se revisa y se manda a mano.',
                'escribe' => true,
                'campos' => $id + ['asunto' => ['type' => 'string'], 'cuerpo' => ['type' => 'string']],
                'requeridos' => ['id', 'asunto', 'cuerpo'],
                'accion' => fn ($a) => self::api($api, 'borrador', self::args($a, ['asunto' => 'asunto', 'cuerpo' => 'cuerpo']), (int) $a['id'], 'POST'),
            ],
            'crear_prospecto' => [
                'descripcion' => 'Da de alta un prospecto nuevo en la primera etapa del embudo. Si ya existe uno con la misma empresa, teléfono o correo, no lo duplica y devuelve el que ya estaba.',
                'escribe' => true,
                'campos' => [
                    'empresa' => ['type' => 'string', 'description' => 'Nombre del negocio'],
                    'nombre' => ['type' => 'string', 'description' => 'Persona de contacto (si no se sabe, se usa la empresa)'],
                    'telefono' => ['type' => 'string'],
                    'email' => ['type' => 'string'],
                    'municipio' => ['type' => 'string', 'description' => 'Ciudad, p. ej. "Aguascalientes"'],
                    'giro' => ['type' => 'string', 'description' => 'A qué se dedica, p. ej. "Despacho contable"'],
                    'sector' => ['type' => 'string'],
                    'sitio_web' => ['type' => 'string'],
                    'origen' => ['type' => 'string', 'description' => 'De dónde salió, p. ej. "Google Maps" (prospeccion por omisión)'],
                    'notas' => ['type' => 'string'],
                ],
                'requeridos' => ['empresa'],
                'accion' => function ($a) use ($api) {
                    $r = self::api($api, 'importar', ['leads' => [self::args($a, array_combine($c = ['empresa', 'nombre', 'telefono', 'email', 'municipio', 'giro', 'sector', 'sitio_web', 'origen', 'notas'], $c))]], null, 'POST');

                    return $r['creados']
                        ? ['creado' => true, 'id' => $r['leads'][0]['id'], 'empresa' => $r['leads'][0]['empresa']]
                        : ['creado' => false, 'ya_existia' => $r['duplicados'][0]];
                },
            ],
            'enviar_borrador' => [
                'descripcion' => 'ENVÍA DE VERDAD al prospecto un borrador de /crm/correos, desde el buzón de la empresa, y lo anota en su bitácora. Confirma con el usuario el destinatario y el texto antes de usarla. Respeta el cupo diario de envíos.',
                'escribe' => true, 'externo' => true,
                'campos' => ['borrador_id' => ['type' => 'integer', 'description' => 'ID que devolvió dejar_borrador']],
                'requeridos' => ['borrador_id'],
                'accion' => fn ($a) => self::api($api, 'enviarBorrador', [], (int) $a['borrador_id'], 'POST'),
            ],
            'preparar_muestra_web' => [
                'descripcion' => 'Arma la página web de muestra para un prospecto que la pidió y devuelve el enlace. Queda pública (sin indexar): úsala sólo si el prospecto la pidió.',
                'escribe' => true,
                'campos' => $id + [
                    'dominio' => ['type' => 'string', 'description' => 'Dominio sugerido, p. ej. ferreteriaruiz.com'],
                    'horario' => ['type' => 'string'],
                ],
                'requeridos' => ['id'],
                'accion' => fn ($a) => self::api($prospeccion, 'muestraWeb', self::args($a, ['dominio' => 'dominio', 'horario' => 'horario']), (int) $a['id'], 'POST'),
            ],
        ];
    }
}
