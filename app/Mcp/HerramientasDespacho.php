<?php

namespace App\Mcp;

use App\Http\Controllers\Api\DespachoApiController;
use App\Models\User;
use App\Support\TokenDespacho;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Herramientas del despacho contable para el MCP (`/api/despacho/mcp`). Cada
 * una llama al método de `DespachoApiController` con el usuario del token, así
 * que el alcance por organización, las validaciones y la bitácora son los
 * mismos que en la API. Las que escriben piden `despacho:escribir`.
 */
class HerramientasDespacho
{
    public static function info(): array
    {
        return [
            'serverInfo' => ['name' => 'juancker-despacho', 'title' => 'Despacho contable de Juancker', 'version' => '1.0.0'],
            'instructions' => 'Contabilidad de los clientes (RFC) de un despacho contable en México. Los importes van en pesos. '
                .'Los meses van como AAAA-MM (13 = periodo de cierre). Empieza con pendientes_del_despacho o listar_clientes para obtener el ID de cada cliente. '
                .'Para clasificar un CFDI pendiente: ver_cfdi con estado=pendiente, ver_catalogo para elegir una cuenta afectable, y elegir_cuenta; '
                .'usa recordar sólo cuando el mismo proveedor o uso siempre va a esa cuenta, y confirma con el usuario antes de dejar una regla. '
                .'Nada de esto presenta declaraciones ni manda nada al SAT.',
        ];
    }

    /** @return array<int, array<string, mixed>> Definiciones para tools/list. */
    public static function lista(User $user): array
    {
        $escribe = TokenDespacho::puede($user, TokenDespacho::ESCRIBIR);

        return collect(self::definiciones())
            ->reject(fn ($d) => $d['escribe'] && ! $escribe)
            ->map(fn ($d, $nombre) => [
                'name' => $nombre,
                'description' => $d['descripcion'],
                'inputSchema' => ['type' => 'object', 'properties' => (object) $d['campos'], 'required' => $d['requeridos'] ?? []],
                'annotations' => ['readOnlyHint' => ! $d['escribe'], 'destructiveHint' => false, 'openWorldHint' => false],
            ])->values()->all();
    }

    public static function existe(string $nombre): bool
    {
        return array_key_exists($nombre, self::definiciones());
    }

    public static function llamar(User $user, string $nombre, array $args): array
    {
        $definicion = self::definiciones()[$nombre];
        if ($definicion['escribe'] && ! TokenDespacho::puede($user, TokenDespacho::ESCRIBIR)) {
            return self::texto('Este token es de solo lectura: no puede hacer cambios.', true);
        }

        try {
            return self::texto(json_encode(($definicion['accion'])($args), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (ValidationException $e) {
            return self::texto('Datos inválidos: '.json_encode($e->errors(), JSON_UNESCAPED_UNICODE), true);
        } catch (ModelNotFoundException) {
            return self::texto('No encontré ese registro en este despacho (revisa el ID del cliente o del CFDI; elegir_cuenta sólo acepta CFDI pendientes).', true);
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

    /**
     * Llama a un método de la API como si llegara por HTTP. La petición se pone
     * en el contenedor mientras tanto, para que la paginación lea su `page`.
     */
    private static function api(string $metodo, array $args = [], array $ids = [], string $verbo = 'GET', array $archivos = []): mixed
    {
        $request = Request::create('/', $verbo, $args, [], $archivos);
        $request->setUserResolver(fn () => auth()->user());
        $anterior = app('request');
        $request->server->set('REMOTE_ADDR', $anterior->ip());
        app()->instance('request', $request);
        try {
            $respuesta = app(DespachoApiController::class)->{$metodo}($request, ...$ids);
        } finally {
            app()->instance('request', $anterior);
        }

        return $respuesta instanceof JsonResponse ? $respuesta->getData(true) : $respuesta;
    }

    /** Quita los argumentos que no vinieron y traduce nombres a los de la API. */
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

    private static function id(array $a): int
    {
        return (int) ($a['cliente_id'] ?? 0);
    }

    /** Los XML que mandó Claude como texto, en archivos temporales que la API sube como cualquier otro. */
    private static function archivosXml(array $a): array
    {
        $xmls = array_values(array_filter((array) ($a['xmls'] ?? []), 'is_string'));
        if (isset($a['xml']) && is_string($a['xml'])) {
            $xmls[] = $a['xml'];
        }
        if (! $xmls || count($xmls) > 50) {
            throw ValidationException::withMessages(['xml' => 'Manda de 1 a 50 XML (en xml o xmls).']);
        }

        return array_map(function (string $xml, int $i) {
            $ruta = tempnam(sys_get_temp_dir(), 'mcpcfdi');
            file_put_contents($ruta, $xml);

            return new UploadedFile($ruta, "cfdi{$i}.xml", 'text/xml', null, true);
        }, $xmls, array_keys($xmls));
    }

    private static function definiciones(): array
    {
        $cliente = ['cliente_id' => ['type' => 'integer', 'description' => 'ID del cliente (contribuyente), de listar_clientes']];
        $mes = ['mes' => ['type' => 'string', 'description' => 'AAAA-MM; 13 es el periodo de cierre. Sin él, el mes del último CFDI']];

        return [
            'pendientes_del_despacho' => [
                'descripcion' => 'Tablero del despacho: por cliente, si ya se presentó la declaración del mes a declarar (por omisión el anterior, vence el 17) y sus alertas por nivel (CFDI por revisar, cancelados, 69-B, nómina sin cuotas, bancos sin conciliar…).',
                'escribe' => false,
                'campos' => ['mes' => ['type' => 'string', 'description' => 'Mes a declarar, AAAA-MM']],
                'accion' => fn ($a) => self::api('pendientes', self::args($a, ['mes' => 'mes'])),
            ],
            'listar_clientes' => [
                'descripcion' => 'Clientes (RFC) del despacho con su ID, razón social, régimen y si son persona física o moral.',
                'escribe' => false, 'campos' => [],
                'accion' => fn () => self::api('index'),
            ],
            'ver_cliente' => [
                'descripcion' => 'Un cliente: datos, mes por declarar, vencimiento, si ya se presentó y sus alertas.',
                'escribe' => false, 'campos' => $cliente, 'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('show', [], [self::id($a)]),
            ],
            'ver_cfdi' => [
                'descripcion' => 'CFDI de un mes del cliente con su estado (pendiente, contabilizado, ignorado), el motivo si está pendiente y su póliza. 50 por página.',
                'escribe' => false,
                'campos' => $cliente + $mes + [
                    'estado' => ['type' => 'string', 'enum' => ['pendiente', 'contabilizado', 'ignorado']],
                    'direccion' => ['type' => 'string', 'enum' => ['emitida', 'recibida']],
                    'tipo' => ['type' => 'string', 'enum' => ['I', 'E', 'P', 'N', 'T'], 'description' => 'I ingreso, E egreso (nota de crédito), P pago, N nómina, T traslado'],
                    'pagina' => ['type' => 'integer', 'minimum' => 1],
                ],
                'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('cfdi', self::args($a, ['mes' => 'mes', 'estado' => 'estado', 'direccion' => 'direccion', 'tipo' => 'tipo', 'pagina' => 'page']), [self::id($a)]),
            ],
            'ver_polizas' => [
                'descripcion' => 'Pólizas de un mes con sus movimientos (cuenta, cargo, abono, UUID). 50 por página.',
                'escribe' => false,
                'campos' => $cliente + $mes + ['pagina' => ['type' => 'integer', 'minimum' => 1]],
                'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('polizas', self::args($a, ['mes' => 'mes', 'pagina' => 'page']), [self::id($a)]),
            ],
            'ver_catalogo' => [
                'descripcion' => 'Catálogo de cuentas: código, nombre, código agrupador del SAT, nivel, naturaleza, si es afectable (sólo esas reciben movimientos) y el concepto automático (rol) que cubre.',
                'escribe' => false, 'campos' => $cliente, 'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('catalogo', [], [self::id($a)]),
            ],
            'ver_balanza' => [
                'descripcion' => 'Balanza de comprobación del mes: saldo inicial, cargos, abonos y saldo final por cuenta.',
                'escribe' => false, 'campos' => $cliente + $mes, 'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('balanza', self::args($a, ['mes' => 'mes']), [self::id($a)]),
            ],
            'ver_impuestos' => [
                'descripcion' => 'Papel de trabajo de ISR e IVA del mes (según el régimen), sus avisos y la declaración si ya se marcó presentada.',
                'escribe' => false, 'campos' => $cliente + $mes, 'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('impuestos', self::args($a, ['mes' => 'mes']), [self::id($a)]),
            ],
            'ver_reporte' => [
                'descripcion' => 'Reportes: resultados (acumulado o del mes), balance general, flujo de efectivo, márgenes por mes, resultados por centro de costo, '
                    .'cartera de clientes o de proveedores (saldo de facturas PPD por antigüedad), DIOT (papel de trabajo por proveedor) y activos fijos con su depreciación.',
                'escribe' => false,
                'campos' => $cliente + $mes + [
                    'reporte' => ['type' => 'string', 'enum' => DespachoApiController::REPORTES],
                    'acumulado' => ['type' => 'boolean', 'description' => 'Para resultados y centros: acumulado del ejercicio (por omisión) o sólo el mes'],
                ],
                'requeridos' => ['cliente_id', 'reporte'],
                'accion' => fn ($a) => self::api('reporte', self::args($a, ['mes' => 'mes', 'acumulado' => 'acumulado']), [self::id($a), (string) ($a['reporte'] ?? '')]),
            ],
            'elegir_cuenta' => [
                'descripcion' => 'Contabiliza un CFDI pendiente con la cuenta indicada (código de una cuenta afectable del catálogo). Con recordar="tercero" o "uso" deja la regla para los siguientes del mismo RFC o del mismo uso y reintenta los demás pendientes.',
                'escribe' => true,
                'campos' => $cliente + [
                    'cfdi_id' => ['type' => 'integer', 'description' => 'ID del CFDI, de ver_cfdi'],
                    'cuenta' => ['type' => 'string', 'description' => 'Código de la cuenta, p. ej. 601-84'],
                    'recordar' => ['type' => 'string', 'enum' => ['tercero', 'uso']],
                    'centro_costo' => ['type' => 'string', 'description' => 'Código del centro de costo (opcional; sólo cuentas de resultados)'],
                ],
                'requeridos' => ['cliente_id', 'cfdi_id', 'cuenta'],
                'accion' => fn ($a) => self::api('asignarCuenta', self::args($a, ['cuenta' => 'cuenta', 'recordar' => 'recordar', 'centro_costo' => 'centro_costo']),
                    [self::id($a), (int) ($a['cfdi_id'] ?? 0)], 'POST'),
            ],
            'contabilizar_pendientes' => [
                'descripcion' => 'Reintenta todos los CFDI pendientes del cliente (sirve después de agregar cuentas o reglas). Devuelve cuántas pólizas salieron y cuántos quedan.',
                'escribe' => true, 'campos' => $cliente, 'requeridos' => ['cliente_id'],
                'accion' => fn ($a) => self::api('contabilizar', [], [self::id($a)], 'POST'),
            ],
            'subir_cfdi' => [
                'descripcion' => 'Sube uno o varios XML de CFDI (el texto del XML) al cliente y contabiliza lo que se pueda. Los que no son de ese RFC o ya estaban se reportan aparte.',
                'escribe' => true,
                'campos' => $cliente + [
                    'xml' => ['type' => 'string', 'description' => 'Contenido de un XML de CFDI'],
                    'xmls' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 50, 'description' => 'Varios XML'],
                ],
                'requeridos' => ['cliente_id'],
                'accion' => function ($a) {
                    $archivos = self::archivosXml($a);
                    try {
                        return self::api('subirCfdi', [], [self::id($a)], 'POST', ['archivos' => $archivos]);
                    } finally {
                        array_map(fn (UploadedFile $f) => @unlink($f->getPathname()), $archivos);
                    }
                },
            ],
        ];
    }
}
