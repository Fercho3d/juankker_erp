<?php

namespace App\Mcp;

use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Models\Client;
use App\Models\Factura;
use App\Models\PacCuenta;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Herramientas del ERP (ventas, productos, inventario, clientes, proveedores y
 * facturas emitidas) para el MCP de `/api/mcp`, junto a las del CRM. Cada una
 * lleva su módulo: sólo aparece si el plan lo trae y el perfil lo tiene
 * (`HerramientasCrm::disponible`). Todo filtra por la organización del token.
 * Ninguna timbra, cancela ni cobra.
 */
class HerramientasNegocio
{
    private const ZONA = DashboardController::ZONA;

    public static function definiciones(): array
    {
        $texto = fn (string $d) => ['type' => 'string', 'description' => $d];
        $periodo = [
            'desde' => $texto('AAAA-MM-DD; por omisión el día 1 del mes'),
            'hasta' => $texto('AAAA-MM-DD; por omisión hoy'),
        ];

        return [
            'resumen_del_negocio' => [
                'modulo' => ['ventas', 'pos', 'productos', 'inventario', 'cfdi', 'clientes'],
                'descripcion' => 'El tablero de inicio: ventas de hoy y del mes contra el mismo tramo del mes pasado, ticket promedio, lo más vendido, existencias bajas, facturado del mes y clientes. Sólo trae las secciones que tu plan y tu perfil permiten.',
                'escribe' => false, 'campos' => [],
                'accion' => fn ($a, User $u) => array_filter(DashboardController::datos($u), fn ($v) => $v !== null),
            ],
            'reporte_ventas' => [
                'modulo' => 'ventas',
                'descripcion' => 'Ventas cobradas en un periodo (hora de México): total, número de ventas, ticket promedio, por forma de pago, por día, los 10 productos más vendidos y las últimas 20 ventas.',
                'escribe' => false,
                'campos' => $periodo + ['cliente_id' => ['type' => 'integer', 'description' => 'Sólo las de este cliente (de buscar_clientes)']],
                'accion' => fn ($a, User $u) => self::reporteVentas($u, $a),
            ],
            'ver_venta' => [
                'modulo' => 'ventas',
                'descripcion' => 'Una venta con sus partidas, por folio o ID.',
                'escribe' => false,
                'campos' => ['folio' => $texto('Folio de la venta'), 'id' => ['type' => 'integer']],
                'accion' => fn ($a, User $u) => self::verVenta($u, $a),
            ],
            'buscar_productos' => [
                'modulo' => 'productos',
                'descripcion' => 'Busca productos por nombre, código, SKU o código de barras. Devuelve precio, existencias y variantes (25 como máximo).',
                'escribe' => false,
                'campos' => ['buscar' => $texto('Texto a buscar'), 'incluir_inactivos' => ['type' => 'boolean']],
                'accion' => fn ($a, User $u) => self::productos($u, $a),
            ],
            'existencias_bajas' => [
                'modulo' => 'inventario',
                'descripcion' => 'Productos agotados o en su existencia mínima o debajo (sin servicios), del más escaso al menos.',
                'escribe' => false, 'campos' => [],
                'accion' => fn ($a, User $u) => self::existenciasBajas($u),
            ],
            'buscar_clientes' => [
                'modulo' => 'clientes',
                'descripcion' => 'Busca clientes por razón social, RFC, correo o teléfono (25 como máximo). Con el módulo de ventas, trae también cuánto han comprado.',
                'escribe' => false,
                'campos' => ['buscar' => $texto('Texto a buscar')],
                'accion' => fn ($a, User $u) => self::clientes($u, $a),
            ],
            'crear_cliente' => [
                'modulo' => 'clientes',
                'descripcion' => 'Da de alta un cliente con sus datos fiscales (los que pide la factura 4.0). Confirma los datos con el usuario antes de usarla. No repite un RFC que ya existe.',
                'escribe' => true,
                'campos' => [
                    'tipo_persona' => ['type' => 'string', 'enum' => ['Física', 'Moral']],
                    'razon_social' => $texto('Como aparece en la constancia de situación fiscal'),
                    'rfc' => $texto('12 o 13 caracteres'),
                    'regimen_fiscal' => $texto('Clave del SAT, p. ej. 601 o 612'),
                    'uso_cfdi' => $texto('Clave del SAT, p. ej. G03'),
                    'email' => $texto('Correo'),
                    'telefono' => $texto('Teléfono'),
                    'calle' => $texto('Calle'), 'num_exterior' => $texto('Número exterior'), 'num_interior' => $texto('Número interior'),
                    'colonia' => $texto('Colonia'), 'codigo_postal' => $texto('5 dígitos'),
                    'ciudad' => $texto('Ciudad o municipio'), 'estado' => $texto('Estado'),
                ],
                'requeridos' => ['tipo_persona', 'razon_social', 'rfc', 'regimen_fiscal', 'uso_cfdi', 'email', 'calle', 'num_exterior', 'colonia', 'codigo_postal', 'ciudad', 'estado'],
                'accion' => fn ($a, User $u) => self::crearCliente($u, $a),
            ],
            'buscar_proveedores' => [
                'modulo' => 'proveedores',
                'descripcion' => 'Busca proveedores por razón social, RFC, contacto, correo o teléfono (25 como máximo).',
                'escribe' => false,
                'campos' => ['buscar' => $texto('Texto a buscar')],
                'accion' => fn ($a, User $u) => self::proveedores($u, $a),
            ],
            'buscar_facturas' => [
                'modulo' => 'cfdi',
                'descripcion' => 'Facturas (CFDI) timbradas desde el ERP en un periodo: totales por estatus, las últimas 50 y los timbres que quedan. No timbra ni cancela.',
                'escribe' => false,
                'campos' => $periodo + [
                    'buscar' => $texto('RFC o nombre del receptor, o UUID'),
                    'estatus' => ['type' => 'string', 'enum' => ['timbrada', 'cancelada', 'cancelacion_pendiente']],
                ],
                'accion' => fn ($a, User $u) => self::facturas($u, $a),
            ],
        ];
    }

    /** @return array{0: Carbon, 1: Carbon} Inicio y fin del periodo en UTC. */
    private static function periodo(array $a): array
    {
        $fecha = fn (string $campo, Carbon $omision) => isset($a[$campo]) && $a[$campo] !== ''
            ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $a[$campo]) ? Carbon::parse($a[$campo], self::ZONA)
                : throw ValidationException::withMessages([$campo => 'Usa el formato AAAA-MM-DD.']))
            : $omision;
        $desde = $fecha('desde', now(self::ZONA)->startOfMonth())->startOfDay();
        $hasta = $fecha('hasta', now(self::ZONA))->endOfDay();
        if ($desde->gt($hasta) || $desde->diffInDays($hasta) > 366) {
            throw ValidationException::withMessages(['desde' => 'El periodo va de desde a hasta y no pasa de un año.']);
        }

        return [$desde->utc(), $hasta->utc()];
    }

    private static function reporteVentas(User $u, array $a): array
    {
        [$desde, $hasta] = self::periodo($a);
        $base = fn () => Sale::where('sales.organization_id', $u->organization_id)->where('sales.estatus', 'completada')
            ->whereBetween('sales.completada_at', [$desde, $hasta])
            ->when(isset($a['cliente_id']), fn ($q) => $q->where('sales.client_id', (int) $a['cliente_id']));
        $n = $base()->count();
        $total = (float) $base()->sum('total');
        $dia = DB::connection()->getDriverName() === 'sqlite' ? "date(sales.completada_at, '-6 hours')" : "DATE(CONVERT_TZ(sales.completada_at, '+00:00', '-06:00'))";

        return [
            'desde' => $desde->copy()->setTimezone(self::ZONA)->toDateString(),
            'hasta' => $hasta->copy()->setTimezone(self::ZONA)->toDateString(),
            'ventas' => $n,
            'total' => round($total, 2),
            'ticket_promedio' => $n ? round($total / $n, 2) : 0,
            'por_forma_de_pago' => $base()->groupBy('metodo_pago')->selectRaw('metodo_pago, COUNT(*) as ventas, SUM(total) as total')->get(),
            'por_dia' => $base()->groupByRaw($dia)->orderByRaw($dia)->selectRaw("$dia as dia, COUNT(*) as ventas, SUM(total) as total")->get(),
            'mas_vendidos' => $base()->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
                ->groupBy('sale_items.producto_nombre_snapshot')
                ->selectRaw('sale_items.producto_nombre_snapshot as producto, SUM(sale_items.cantidad) as cantidad, SUM(sale_items.importe) as importe')
                ->orderByDesc('importe')->limit(10)->get(),
            'ultimas' => $base()->with('client:id,razon_social')->latest('completada_at')->limit(20)
                ->get(['id', 'folio', 'client_id', 'total', 'metodo_pago', 'completada_at'])
                ->map(fn ($s) => ['id' => $s->id, 'folio' => $s->folio, 'cliente' => $s->client?->razon_social, 'total' => (float) $s->total,
                    'forma_de_pago' => $s->metodo_pago, 'fecha' => $s->completada_at?->setTimezone(self::ZONA)->format('Y-m-d H:i')]),
        ];
    }

    private static function verVenta(User $u, array $a): array
    {
        abort_unless(isset($a['folio']) || isset($a['id']), 422, 'Indica el folio o el ID de la venta.');
        $venta = Sale::where('organization_id', $u->organization_id)
            ->when(isset($a['id']), fn ($q) => $q->whereKey((int) $a['id']), fn ($q) => $q->where('folio', (string) $a['folio']))
            ->with(['client:id,razon_social,rfc', 'items:id,sale_id,producto_nombre_snapshot,cantidad,precio_unitario,importe', 'user:id,name'])
            ->firstOrFail();

        return [
            'id' => $venta->id, 'folio' => $venta->folio, 'estatus' => $venta->estatus,
            'fecha' => ($venta->completada_at ?? $venta->created_at)?->setTimezone(self::ZONA)->format('Y-m-d H:i'),
            'cliente' => $venta->client?->only(['id', 'razon_social', 'rfc']), 'vendedor' => $venta->user?->name,
            'subtotal' => (float) $venta->subtotal, 'impuesto' => (float) $venta->impuesto, 'total' => (float) $venta->total,
            'forma_de_pago' => $venta->metodo_pago, 'notas' => $venta->notas,
            'partidas' => $venta->items->map(fn ($i) => ['producto' => $i->producto_nombre_snapshot, 'cantidad' => (float) $i->cantidad,
                'precio' => (float) $i->precio_unitario, 'importe' => (float) $i->importe]),
        ];
    }

    private static function productos(User $u, array $a): array
    {
        $buscar = trim((string) ($a['buscar'] ?? ''));

        return Product::where('organization_id', $u->organization_id)
            ->when(empty($a['incluir_inactivos']), fn ($q) => $q->where('activo', true))
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'like', "%{$buscar}%")->orWhere('codigo', 'like', "%{$buscar}%")
                ->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', "%{$buscar}%")->orWhere('codigo_barras', $buscar))))
            ->with(['category:id,nombre', 'variants' => fn ($v) => $v->where('activo', true)->select('id', 'product_id', 'sku', 'codigo_barras', 'precio_venta', 'precio_mayoreo', 'stock_actual')])
            ->orderBy('nombre')->limit(25)->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'nombre' => $p->nombre, 'codigo' => $p->codigo, 'categoria' => $p->category?->nombre,
                'unidad' => $p->unidad_medida, 'precio_venta' => (float) $p->precio_venta, 'stock_minimo' => (float) $p->stock_minimo,
                'activo' => (bool) $p->activo,
                'variantes' => $p->variants->map(fn ($v) => ['sku' => $v->sku, 'codigo_barras' => $v->codigo_barras,
                    'precio_venta' => (float) $v->precio_venta, 'precio_mayoreo' => (float) $v->precio_mayoreo, 'existencia' => (float) $v->stock_actual]),
            ])->all();
    }

    private static function existenciasBajas(User $u): array
    {
        $q = ProductVariant::query()->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.organization_id', $u->organization_id)->where('products.activo', true)->where('product_variants.activo', true)
            ->where('products.unidad_medida', '!=', 'servicio')
            ->where(fn ($w) => $w->where('product_variants.stock_actual', '<=', 0)
                ->orWhere(fn ($m) => $m->where('products.stock_minimo', '>', 0)->whereColumn('product_variants.stock_actual', '<=', 'products.stock_minimo')));

        return [
            'total' => (clone $q)->count(),
            'productos' => $q->orderBy('product_variants.stock_actual')->limit(50)
                ->get(['products.id', 'products.nombre', 'product_variants.sku', 'product_variants.stock_actual as existencia', 'products.stock_minimo']),
        ];
    }

    private static function clientes(User $u, array $a): array
    {
        $buscar = trim((string) ($a['buscar'] ?? ''));
        $conVentas = $u->puede('ventas') && $u->organization?->allowsModule('ventas');

        return Client::where('clients.organization_id', $u->organization_id)
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('razon_social', 'like', "%{$buscar}%")->orWhere('rfc', 'like', "%{$buscar}%")
                ->orWhere('email', 'like', "%{$buscar}%")->orWhere('telefono', 'like', "%{$buscar}%")))
            ->when($conVentas, fn ($q) => $q->withCount(['sales as compras' => fn ($s) => $s->where('estatus', 'completada')])
                ->withSum(['sales as comprado' => fn ($s) => $s->where('estatus', 'completada')], 'total'))
            ->orderBy('razon_social')->limit(25)
            ->get()->map(fn ($c) => array_filter([
                'id' => $c->id, 'razon_social' => $c->razon_social, 'rfc' => $c->rfc, 'regimen_fiscal' => $c->regimen_fiscal,
                'uso_cfdi' => $c->uso_cfdi, 'email' => $c->email, 'telefono' => $c->telefono, 'codigo_postal' => $c->codigo_postal,
                'ciudad' => $c->ciudad, 'activo' => (bool) $c->activo,
                'compras' => $conVentas ? (int) $c->compras : null, 'comprado' => $conVentas ? round((float) $c->comprado, 2) : null,
            ], fn ($v) => $v !== null))->all();
    }

    private static function crearCliente(User $u, array $a): array
    {
        $request = Request::create('/', 'POST', $a + ['activo' => 1]);
        $request->setUserResolver(fn () => $u);
        app(ClientController::class)->store($request);
        $cliente = Client::where('organization_id', $u->organization_id)->where('rfc', $a['rfc'])->latest('id')->firstOrFail();

        return ['creado' => true, 'id' => $cliente->id, 'razon_social' => $cliente->razon_social, 'rfc' => $cliente->rfc];
    }

    private static function proveedores(User $u, array $a): array
    {
        $buscar = trim((string) ($a['buscar'] ?? ''));

        return Supplier::where('organization_id', $u->organization_id)
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('razon_social', 'like', "%{$buscar}%")->orWhere('rfc', 'like', "%{$buscar}%")
                ->orWhere('contacto_nombre', 'like', "%{$buscar}%")->orWhere('email', 'like', "%{$buscar}%")->orWhere('telefono', 'like', "%{$buscar}%")))
            ->orderBy('razon_social')->limit(25)
            ->get(['id', 'razon_social', 'rfc', 'contacto_nombre', 'email', 'telefono', 'ciudad', 'activo'])->all();
    }

    private static function facturas(User $u, array $a): array
    {
        [$desde, $hasta] = self::periodo($a);
        $buscar = trim((string) ($a['buscar'] ?? ''));
        $base = fn () => Factura::emitidasDe($u->organization_id)->whereBetween('fecha_emision', [$desde, $hasta])
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->where('rfc_receptor', 'like', "%{$buscar}%")
                ->orWhere('nombre_receptor', 'like', "%{$buscar}%")->orWhere('uuid', $buscar)))
            ->when(isset($a['estatus']), fn ($q) => $q->where('estatus_cfdi', $a['estatus']));
        $cuenta = PacCuenta::where('organization_id', $u->organization_id)->first();

        return [
            'por_estatus' => $base()->groupBy('estatus_cfdi')->selectRaw('estatus_cfdi as estatus, COUNT(*) as facturas, SUM(total) as total')->get(),
            'facturas' => $base()->latest('fecha_emision')->limit(50)
                ->get(['id', 'uuid', 'serie', 'folio', 'fecha_emision', 'rfc_receptor', 'nombre_receptor', 'tipo_comprobante', 'metodo_pago', 'total', 'estatus_cfdi'])
                ->map(fn ($f) => ['id' => $f->id, 'uuid' => $f->uuid, 'folio' => trim($f->serie.' '.$f->folio), 'fecha' => Carbon::parse($f->fecha_emision)->format('Y-m-d'),
                    'receptor' => $f->nombre_receptor, 'rfc_receptor' => $f->rfc_receptor, 'tipo' => $f->tipo_comprobante,
                    'metodo_pago' => $f->metodo_pago, 'total' => (float) $f->total, 'estatus' => $f->estatus_cfdi]),
            'timbres' => $cuenta ? [
                'habilitado' => (bool) $cuenta->activo,
                'disponibles' => max(0, (int) $cuenta->timbres_contratados - (int) $cuenta->timbres_usados),
                'vigencia' => $cuenta->vigencia_hasta ? Carbon::parse($cuenta->vigencia_hasta)->toDateString() : null,
            ] : ['habilitado' => false],
        ];
    }
}
