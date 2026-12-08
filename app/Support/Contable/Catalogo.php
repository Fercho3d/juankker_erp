<?php

namespace App\Support\Contable;

use App\Models\Contribuyente;
use App\Models\CuentaContable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Catálogo de cuentas de un contribuyente: la plantilla con la que arranca,
 * las cuentas por rol que usa la contabilización automática y las subcuentas
 * por cliente o proveedor.
 */
class Catalogo
{
    /**
     * Plantilla: [código, nombre, código agrupador, rol]. Las de tres dígitos son de
     * mayor (no reciben movimientos); clientes y proveedores abren una subcuenta
     * por tercero.
     */
    public const PLANTILLA = [
        ['101', 'Caja', '101', null], ['101-01', 'Caja y efectivo', '101.01', 'caja'],
        ['102', 'Bancos', '102', null], ['102-01', 'Bancos nacionales', '102.01', 'bancos'],
        ['105', 'Clientes', '105', null], ['105-01', 'Clientes nacionales', '105.01', 'clientes'],
        ['107', 'Deudores diversos', '107', null], ['107-05', 'Otros deudores diversos', '107.05', null],
        ['113', 'Impuestos a favor', '113', null],
        ['113-01', 'IVA retenido por clientes', '113.01', 'iva_retenido_a_favor'],
        ['113-02', 'ISR retenido por clientes', '113.02', 'isr_retenido_a_favor'],
        ['115', 'Inventario', '115', null], ['115-01', 'Inventario', '115.01', null],
        ['118', 'Impuestos acreditables pagados', '118', null], ['118-01', 'IVA acreditable pagado', '118.01', 'iva_acreditable_pagado'],
        ['119', 'Impuestos acreditables por pagar', '119', null], ['119-01', 'IVA pendiente de pago', '119.01', 'iva_acreditable_por_pagar'],
        ['120', 'Anticipo a proveedores', '120', null], ['120-01', 'Anticipo a proveedores nacional', '120.01', null],
        ['155', 'Mobiliario y equipo de oficina', '155', null], ['155-01', 'Mobiliario y equipo de oficina', '155.01', 'activo_mobiliario'],
        ['156', 'Equipo de cómputo', '156', null], ['156-01', 'Equipo de cómputo', '156.01', 'activo_computo'],
        ['201', 'Proveedores', '201', null], ['201-01', 'Proveedores nacionales', '201.01', 'proveedores'],
        ['205', 'Acreedores diversos a corto plazo', '205', null], ['205-06', 'Otros acreedores diversos a corto plazo', '205.06', null],
        ['206', 'Anticipo de cliente', '206', null], ['206-01', 'Anticipo de cliente nacional', '206.01', null],
        ['208', 'Impuestos trasladados cobrados', '208', null], ['208-01', 'IVA trasladado cobrado', '208.01', 'iva_trasladado_cobrado'],
        ['209', 'Impuestos trasladados no cobrados', '209', null], ['209-01', 'IVA trasladado no cobrado', '209.01', 'iva_trasladado_no_cobrado'],
        ['213', 'Impuestos y derechos por pagar', '213', null], ['213-01', 'IVA por pagar', '213.01', null], ['213-03', 'ISR por pagar', '213.03', null],
        ['216', 'Impuestos retenidos', '216', null],
        ['216-03', 'ISR retenido por arrendamiento', '216.03', null],
        ['216-04', 'ISR retenido por servicios profesionales', '216.04', 'isr_retenido_por_pagar'],
        ['216-10', 'IVA retenido', '216.10', 'iva_retenido_por_pagar'],
        ['301', 'Capital social', '301', null], ['301-01', 'Capital fijo', '301.01', null],
        ['304', 'Resultado de ejercicios anteriores', '304', null],
        ['304-01', 'Utilidad de ejercicios anteriores', '304.01', 'utilidad_anteriores'], ['304-02', 'Pérdida de ejercicios anteriores', '304.02', 'perdida_anteriores'],
        ['305', 'Resultado del ejercicio', '305', null],
        ['305-01', 'Utilidad del ejercicio', '305.01', 'utilidad_ejercicio'], ['305-02', 'Pérdida del ejercicio', '305.02', 'perdida_ejercicio'],
        ['401', 'Ingresos', '401', null],
        ['401-01', 'Ventas y/o servicios gravados a la tasa general', '401.01', 'ingresos'],
        ['401-04', 'Ventas y/o servicios gravados al 0%', '401.04', null],
        ['401-07', 'Ventas y/o servicios exentos', '401.07', null],
        ['402', 'Devoluciones, descuentos o bonificaciones sobre ingresos', '402', null],
        ['402-01', 'Devoluciones, descuentos o bonificaciones sobre ventas', '402.01', 'devoluciones_ingresos'],
        ['501', 'Costo de venta y/o servicio', '501', null], ['501-01', 'Costo de venta', '501.01', null],
        ['502', 'Compras', '502', null], ['502-01', 'Compras nacionales', '502.01', 'compras'],
        ['503', 'Devoluciones, descuentos o bonificaciones sobre compras', '503', null],
        ['503-01', 'Devoluciones, descuentos o bonificaciones sobre compras', '503.01', 'devoluciones_compras'],
        ['601', 'Gastos generales', '601', null],
        ['601-34', 'Honorarios a personas físicas', '601.34', null],
        ['601-45', 'Arrendamiento a personas físicas', '601.45', null],
        ['601-48', 'Combustibles y lubricantes', '601.48', null],
        ['601-50', 'Teléfono, internet', '601.50', null],
        ['601-52', 'Energía eléctrica', '601.52', null],
        ['601-55', 'Papelería y artículos de oficina', '601.55', null],
        ['601-56', 'Mantenimiento y conservación', '601.56', null],
        ['601-61', 'Propaganda y publicidad', '601.61', null],
        ['601-83', 'Gastos no deducibles', '601.83', 'gastos_no_deducibles'],
        ['601-84', 'Otros gastos generales', '601.84', 'gastos'],
        ['701', 'Gastos financieros', '701', null], ['701-10', 'Comisiones bancarias', '701.10', null],
        ['702', 'Productos financieros', '702', null], ['702-04', 'Intereses a favor bancarios nacional', '702.04', null],
    ];

    /**
     * Plantillas por giro: [nombre, para quién, cuentas que se suman a la
     * plantilla base]. Cada cuenta es [código, nombre, código agrupador, rol];
     * si trae rol, esa cuenta toma el rol en lugar de la de la plantilla (p. ej.
     * los ingresos de un profesionista van a 401.19). Códigos agrupadores del
     * Anexo 24; las cuentas de mayor que falten van en la lista antes que sus
     * subcuentas.
     */
    public const GIROS = [
        'general' => ['General', 'Comercio y servicios en general: la plantilla base.', []],
        'comercio' => ['Comercio', 'Compra y venta de mercancía, con o sin importaciones.', [
            ['115-05', 'Mercancías en tránsito', '115.05', null],
            ['601-72', 'Fletes y acarreos', '601.72', null],
            ['601-73', 'Gastos de importación', '601.73', null],
            ['601-74', 'Comisiones sobre ventas', '601.74', null],
            ['601-75', 'Comisiones por tarjetas de crédito', '601.75', null],
        ]],
        'servicios' => ['Servicios profesionales', 'Profesionistas y empresas de servicios (honorarios, consultoría).', [
            ['401-19', 'Ingresos por servicios profesionales', '401.19', 'ingresos'],
            ['501-02', 'Costo de servicios (mano de obra)', '501.02', null],
            ['601-38', 'Honorarios a personas morales', '601.38', null],
            ['601-49', 'Viáticos y gastos de viaje', '601.49', null],
            ['601-60', 'Cuotas y suscripciones', '601.60', null],
            ['601-62', 'Capacitación al personal', '601.62', null],
        ]],
        'restaurante' => ['Restaurante', 'Alimentos y bebidas preparados.', [
            ['115-02', 'Insumos de alimentos y bebidas', '115.02', null],
            ['153', 'Maquinaria y equipo', '153', null], ['153-01', 'Equipo de cocina', '153.01', null],
            ['601-51', 'Agua', '601.51', null],
            ['601-54', 'Limpieza', '601.54', null],
            ['601-75', 'Comisiones por tarjetas de crédito', '601.75', null],
            ['601-77', 'Uniformes', '601.77', null],
        ]],
        'construccion' => ['Construcción', 'Obras, contratistas y subcontratistas.', [
            ['115-03', 'Obras en proceso', '115.03', null],
            ['153', 'Maquinaria y equipo', '153', null], ['153-01', 'Maquinaria y equipo de construcción', '153.01', null],
            ['184', 'Depósitos en garantía', '184', null], ['184-01', 'Depósitos de fianzas', '184.01', null],
            ['501-02', 'Mano de obra', '501.02', null],
            ['501-08', 'Subcontratos y otros costos de obra', '501.08', null],
            ['601-57', 'Seguros y fianzas', '601.57', null],
            ['601-80', 'Gastos generales de construcción', '601.80', null],
        ]],
        'transporte' => ['Transporte de carga', 'Autotransporte de carga y fletes.', [
            ['154', 'Equipo de transporte', '154', null], ['154-01', 'Camiones, tractocamiones y remolques', '154.01', null],
            ['171', 'Depreciación acumulada de activos fijos', '171', null], ['171-03', 'Depreciación acumulada de equipo de transporte', '171.03', null],
            ['613', 'Depreciación contable', '613', null], ['613-03', 'Depreciación de equipo de transporte', '613.03', null],
            ['601-49', 'Viáticos y gastos de viaje', '601.49', null],
            ['601-57', 'Seguros y fianzas', '601.57', null],
            ['601-72', 'Fletes y acarreos', '601.72', null],
        ]],
        'arrendamiento' => ['Arrendamiento de inmuebles', 'Renta de casas, locales y oficinas.', [
            ['401-22', 'Ingresos por arrendamiento', '401.22', 'ingresos'],
            ['151', 'Terrenos', '151', null], ['151-01', 'Terrenos', '151.01', null],
            ['152', 'Edificios', '152', null], ['152-01', 'Construcciones', '152.01', null],
            ['171', 'Depreciación acumulada de activos fijos', '171', null], ['171-01', 'Depreciación acumulada de edificios', '171.01', null],
            ['613', 'Depreciación contable', '613', null], ['613-01', 'Depreciación de edificios', '613.01', null],
            ['601-51', 'Agua', '601.51', null],
            ['601-57', 'Seguros y fianzas', '601.57', null],
            ['601-78', 'Prediales', '601.78', null],
        ]],
    ];

    /** Qué hace cada rol, para mostrarlo en el catálogo. */
    public const ROLES = [
        'caja' => 'Caja', 'bancos' => 'Bancos (cobros y pagos de contado)',
        'clientes' => 'Clientes', 'proveedores' => 'Proveedores',
        'ingresos' => 'Ingresos con IVA', 'devoluciones_ingresos' => 'Notas de crédito emitidas',
        'compras' => 'Compras de mercancía (G01)', 'devoluciones_compras' => 'Notas de crédito recibidas (G02)',
        'gastos' => 'Gastos en general (G03)', 'gastos_no_deducibles' => 'Sin efectos fiscales (S01)',
        'inventario' => 'Inventario (costo de lo vendido en el punto de venta)', 'costo_ventas' => 'Costo de venta (punto de venta)',
        'activo_mobiliario' => 'Mobiliario (I02)', 'activo_computo' => 'Equipo de cómputo (I04)',
        'iva_trasladado_cobrado' => 'IVA trasladado cobrado', 'iva_trasladado_no_cobrado' => 'IVA trasladado no cobrado',
        'iva_acreditable_pagado' => 'IVA acreditable pagado', 'iva_acreditable_por_pagar' => 'IVA acreditable por pagar',
        'iva_retenido_a_favor' => 'IVA que te retuvieron', 'isr_retenido_a_favor' => 'ISR que te retuvieron',
        'iva_retenido_por_pagar' => 'IVA que retuviste', 'isr_retenido_por_pagar' => 'ISR que retuviste',
        'utilidad_cambiaria' => 'Utilidad cambiaria', 'perdida_cambiaria' => 'Pérdida cambiaria',
        'utilidad_ejercicio' => 'Utilidad del ejercicio', 'perdida_ejercicio' => 'Pérdida del ejercicio',
        'utilidad_anteriores' => 'Utilidad de ejercicios anteriores', 'perdida_anteriores' => 'Pérdida de ejercicios anteriores',
    ];

    /** Roles cuya cuenta puede ser de mayor: ahí se abren las subcuentas por tercero. */
    public const ROLES_CON_SUBCUENTAS = ['clientes', 'proveedores'];

    /** @var array<string, CuentaContable|null> */
    private array $porRol = [];

    public function __construct(private Contribuyente $contribuyente) {}

    /**
     * La plantilla base más las cuentas del giro, en orden de código (cada
     * mayor antes que sus subcuentas). El rol que toma una cuenta del giro se
     * le quita a la de la plantilla.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: ?string}>
     */
    public static function plantillaDe(?string $giro): array
    {
        $extra = self::GIROS[$giro][2] ?? [];
        $roles = array_filter(array_column($extra, 3));
        $base = array_map(fn ($c) => in_array($c[3], $roles, true) ? [$c[0], $c[1], $c[2], null] : $c, self::PLANTILLA);
        $todas = array_values(array_column(array_merge($base, $extra), null, 0)); // sin repetir códigos
        usort($todas, fn ($a, $b) => strcmp($a[0], $b[0]));

        return $todas;
    }

    public static function crearPlantilla(Contribuyente $c, ?string $giro = null): void
    {
        DB::transaction(function () use ($c, $giro) {
            $mayores = [];
            foreach (self::plantillaDe($giro) as [$codigo, $nombre, $agrupador, $rol]) {
                $padre = str_contains($codigo, '-') ? $mayores[explode('-', $codigo)[0]] : null;
                $cuenta = CuentaContable::create([
                    'organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'padre_id' => $padre?->id,
                    'codigo' => $codigo, 'nombre' => $nombre, 'codigo_agrupador' => $agrupador,
                    'naturaleza' => CodigoAgrupador::naturaleza($agrupador), 'nivel' => $padre ? 2 : 1,
                    // Clientes y proveedores llevan subcuenta por tercero
                    'afectable' => $padre !== null && ! in_array($rol, ['clientes', 'proveedores'], true),
                    'rol' => $rol,
                ]);
                if (! $padre) {
                    $mayores[$codigo] = $cuenta;
                }
            }
        });
    }

    /**
     * Suma a un catálogo que ya existe las cuentas de un giro que le faltan
     * (por código); lo que ya está no se toca. Si una cuenta nueva trae rol,
     * desde ahora la contabilización usa esa. Devuelve cuántas se agregaron.
     */
    public function agregarGiro(string $giro): int
    {
        $agregadas = 0;
        DB::transaction(function () use ($giro, &$agregadas) {
            $c = $this->contribuyente;
            $existentes = $c->cuentas()->whereNull('rfc_tercero')->get()->keyBy('codigo');
            foreach (self::GIROS[$giro][2] ?? [] as [$codigo, $nombre, $agrupador, $rol]) {
                if (isset($existentes[$codigo])) {
                    continue;
                }
                $padre = str_contains($codigo, '-') ? ($existentes[explode('-', $codigo)[0]] ?? null) : null;
                if (str_contains($codigo, '-') && ! $padre) {
                    continue; // sin su cuenta de mayor (el catálogo usa otra numeración): no se adivina dónde va
                }
                if ($rol) {
                    $c->cuentas()->where('rol', $rol)->update(['rol' => null]);
                }
                $existentes[$codigo] = CuentaContable::create([
                    'organization_id' => $c->organization_id, 'contribuyente_id' => $c->id, 'padre_id' => $padre?->id,
                    'codigo' => $codigo, 'nombre' => $nombre, 'codigo_agrupador' => $agrupador,
                    'naturaleza' => CodigoAgrupador::naturaleza($agrupador), 'nivel' => $padre ? $padre->nivel + 1 : 1,
                    'afectable' => $padre !== null, 'rol' => $rol,
                ]);
                if ($padre && $padre->afectable && ! $padre->movimientos()->exists()) {
                    $padre->update(['afectable' => false]);
                }
                $agregadas++;
            }
            $c->update(['giro' => $giro]);
        });
        $this->porRol = [];

        return $agregadas;
    }

    /**
     * Cambia qué cuenta usa la contabilización para cada rol. Sólo cuentas que
     * reciben movimientos, salvo clientes y proveedores (abren subcuentas).
     *
     * @param  array<string, int|null>  $asignacion  rol => id de cuenta
     */
    public function asignarRoles(array $asignacion): void
    {
        DB::transaction(function () use ($asignacion) {
            foreach ($asignacion as $rol => $id) {
                if (! isset(self::ROLES[$rol])) {
                    continue;
                }
                $cuenta = $id ? $this->contribuyente->cuentas()->findOrFail($id) : null;
                if ($cuenta && ! $cuenta->afectable && ! in_array($rol, self::ROLES_CON_SUBCUENTAS, true)) {
                    throw ValidationException::withMessages(["roles.$rol" => __('La cuenta :c es de mayor: elige una subcuenta.', ['c' => $cuenta->codigo])]);
                }
                $this->contribuyente->cuentas()->where('rol', $rol)->update(['rol' => null]);
                $cuenta?->update(['rol' => $rol]);
                unset($this->porRol[$rol]);
            }
        });
    }

    public function rol(string $rol): ?CuentaContable
    {
        if (! array_key_exists($rol, $this->porRol)) {
            $this->porRol[$rol] = $this->contribuyente->cuentas()->where('rol', $rol)->first();
        }

        return $this->porRol[$rol];
    }

    /**
     * Cuenta del cliente o proveedor: si la de su rol recibe movimientos se usa
     * tal cual; si no, se busca (o se abre) su subcuenta.
     */
    public function tercero(string $rol, string $rfc, string $nombre): ?CuentaContable
    {
        $grupo = $this->rol($rol);
        if (! $grupo || $grupo->afectable) {
            return $grupo;
        }

        $existente = $grupo->hijas()->where('rfc_tercero', $rfc)->first();
        if ($existente) {
            return $existente;
        }

        // Mismo estilo de código que el resto: 105-01-0001, o 1050001 en un catálogo sin guiones
        $sep = str_contains($grupo->codigo, '-') || $grupo->hijas()->where('codigo', 'like', '%-%')->exists() ? '-' : '';
        $n = $grupo->hijas()->whereNotNull('rfc_tercero')->count() + 1;
        do {
            $codigo = $grupo->codigo.$sep.str_pad((string) $n++, 4, '0', STR_PAD_LEFT);
        } while ($this->contribuyente->cuentas()->where('codigo', $codigo)->exists());

        return CuentaContable::create([
            'organization_id' => $grupo->organization_id, 'contribuyente_id' => $grupo->contribuyente_id,
            'padre_id' => $grupo->id, 'codigo' => $codigo, 'nombre' => mb_substr($nombre ?: $rfc, 0, 255),
            'codigo_agrupador' => $grupo->codigo_agrupador, 'naturaleza' => $grupo->naturaleza,
            'nivel' => $grupo->nivel + 1, 'afectable' => true, 'rfc_tercero' => $rfc,
        ]);
    }

    /**
     * Cuenta que recibe movimientos con ese código agrupador (p. ej. 601.01). Si
     * el catálogo no la tiene, se abre con el nombre oficial bajo su mayor (y el
     * mayor también, si falta). Null si el mayor ya tiene movimientos propios.
     */
    /** Cuenta de pérdida (701.01) o utilidad cambiaria (702.01): la del rol o la del código agrupador. */
    public function cambiaria(bool $perdida): ?CuentaContable
    {
        return $this->rol($perdida ? 'perdida_cambiaria' : 'utilidad_cambiaria') ?? $this->porAgrupador($perdida ? '701.01' : '702.01');
    }

    public function porAgrupador(string $agrupador): ?CuentaContable
    {
        $cuentas = $this->contribuyente->cuentas()->whereNull('rfc_tercero');
        if ($cuenta = (clone $cuentas)->where('codigo_agrupador', $agrupador)->where('afectable', true)->orderBy('codigo')->first()) {
            return $cuenta;
        }
        [$mayorAgr, $sub] = explode('.', $agrupador) + [1 => '01'];
        $mayor = (clone $cuentas)->where('codigo_agrupador', $mayorAgr)->orderBy('nivel')->orderBy('codigo')->first()
            ?? $this->agregar(['codigo' => $this->codigoLibre($mayorAgr), 'nombre' => CodigoAgrupador::nombre($mayorAgr) ?? $mayorAgr, 'codigo_agrupador' => $mayorAgr]);
        if ($mayor->afectable && $mayor->movimientos()->exists()) {
            return null;
        }
        $sep = str_contains($mayor->codigo, '-') || $mayor->hijas()->where('codigo', 'like', '%-%')->exists() || ! $mayor->hijas()->exists() ? '-' : '';

        return $this->agregar(['padre_id' => $mayor->id, 'codigo' => $this->codigoLibre($mayor->codigo.$sep.$sub),
            'nombre' => CodigoAgrupador::nombre($agrupador) ?? $agrupador, 'codigo_agrupador' => $agrupador]);
    }

    private function codigoLibre(string $codigo): string
    {
        for ($n = 2, $libre = $codigo; $this->contribuyente->cuentas()->where('codigo', $libre)->exists(); $n++) {
            $libre = $codigo.'-'.$n;
        }

        return $libre;
    }

    /**
     * Alta de una cuenta. El padre deja de recibir movimientos; si ya los tiene,
     * no se le puede colgar nada.
     */
    public function agregar(array $datos): CuentaContable
    {
        $padre = isset($datos['padre_id']) ? $this->contribuyente->cuentas()->findOrFail($datos['padre_id']) : null;
        if ($padre && $padre->afectable && $padre->movimientos()->exists()) {
            throw ValidationException::withMessages(['padre_id' => __('La cuenta :c ya tiene movimientos: no puede tener subcuentas.', ['c' => $padre->codigo])]);
        }
        $agrupador = $datos['codigo_agrupador'] ?? $padre?->codigo_agrupador;

        return DB::transaction(function () use ($datos, $padre, $agrupador) {
            $padre?->update(['afectable' => false]);

            return CuentaContable::create([
                'organization_id' => $this->contribuyente->organization_id, 'contribuyente_id' => $this->contribuyente->id,
                'padre_id' => $padre?->id, 'codigo' => $datos['codigo'], 'nombre' => $datos['nombre'],
                'codigo_agrupador' => $agrupador,
                'naturaleza' => $datos['naturaleza'] ?? ($agrupador ? CodigoAgrupador::naturaleza($agrupador) : ($padre?->naturaleza ?? 'D')),
                'nivel' => $padre ? $padre->nivel + 1 : 1, 'afectable' => true,
            ]);
        });
    }

    /**
     * Importa un catálogo exportado de otro sistema: una cuenta por renglón con
     * código, nombre, código agrupador y (opcional) código de la cuenta padre,
     * separados por coma, punto y coma o tabulador. Agrega las nuevas y corrige
     * nombre y agrupador de las que ya existen.
     *
     * @return array{nuevas: int, actualizadas: int, errores: array<int, string>}
     */
    public function importar(string $texto): array
    {
        $errores = [];
        $filas = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($texto)) as $i => $linea) {
            if (trim($linea) === '') {
                continue;
            }
            $sep = str_contains($linea, "\t") ? "\t" : (substr_count($linea, ';') > substr_count($linea, ',') ? ';' : ',');
            $c = array_map('trim', str_getcsv($linea, $sep));
            [$codigo, $nombre, $agrupador, $padre] = array_pad($c, 4, '');
            if ($i === 0 && ! preg_match('/\d/', $codigo)) {
                continue; // encabezados
            }
            if ($codigo === '' || $nombre === '') {
                $errores[] = __('Renglón :n: falta el código o el nombre.', ['n' => $i + 1]);

                continue;
            }
            if ($agrupador !== '' && ! CodigoAgrupador::existe($agrupador)) {
                $errores[] = __('Renglón :n: el código agrupador :a no existe en el catálogo del SAT.', ['n' => $i + 1, 'a' => $agrupador]);
                $agrupador = '';
            }
            $filas[] = compact('codigo', 'nombre', 'agrupador', 'padre');
        }

        $r = $this->importarFilas($filas);

        return ['nuevas' => $r['nuevas'], 'actualizadas' => $r['actualizadas'], 'errores' => array_merge($errores, $r['errores'])];
    }

    /**
     * Alta o corrección de cuentas. Cada fila: codigo, nombre, agrupador, padre
     * (código) y, si se sabe, naturaleza (D/A). Los padres van antes que sus hijas.
     *
     * @return array{nuevas: int, actualizadas: int, errores: array<int, string>}
     */
    public function importarFilas(array $filas): array
    {
        $nuevas = $actualizadas = 0;
        $errores = [];
        DB::transaction(function () use ($filas, &$nuevas, &$actualizadas, &$errores) {
            $codigos = $this->contribuyente->cuentas()->pluck('id', 'codigo');
            foreach ($filas as $f) {
                $padreId = $f['padre'] !== '' ? ($codigos[$f['padre']] ?? null) : null;
                if ($f['padre'] !== '' && ! $padreId) {
                    $errores[] = __('La cuenta :c dice que su padre es :p, que no está antes en el archivo.', ['c' => $f['codigo'], 'p' => $f['padre']]);
                }
                $existente = $this->contribuyente->cuentas()->where('codigo', $f['codigo'])->first();
                if ($existente) {
                    $existente->update(['nombre' => $f['nombre']] + ($f['agrupador'] !== '' ? ['codigo_agrupador' => $f['agrupador'],
                        'naturaleza' => $f['naturaleza'] ?? CodigoAgrupador::naturaleza($f['agrupador'])] : []));
                    $actualizadas++;

                    continue;
                }
                $padre = $padreId ? CuentaContable::find($padreId) : null;
                $agrupador = $f['agrupador'] ?: $padre?->codigo_agrupador;
                $cuenta = CuentaContable::create([
                    'organization_id' => $this->contribuyente->organization_id, 'contribuyente_id' => $this->contribuyente->id,
                    'padre_id' => $padreId, 'codigo' => $f['codigo'], 'nombre' => $f['nombre'], 'codigo_agrupador' => $agrupador,
                    'naturaleza' => $f['naturaleza'] ?? ($agrupador ? CodigoAgrupador::naturaleza($agrupador) : ($padre?->naturaleza ?? 'D')),
                    'nivel' => $padre ? $padre->nivel + 1 : 1, 'afectable' => true,
                ]);
                $padre?->update(['afectable' => false]);
                $codigos[$f['codigo']] = $cuenta->id;
                $nuevas++;
            }
        });

        return compact('nuevas', 'actualizadas', 'errores');
    }

    /**
     * Quita las cuentas de la plantilla (y sus subcuentas por tercero) que no se
     * usan: sin movimientos, sin hijas que se queden. Para cuando el catálogo
     * viene de otro sistema.
     */
    public function quitarPlantillaSinUso(): int
    {
        $plantilla = array_column(self::plantillaDe($this->contribuyente->giro), 0);
        $quitadas = 0;
        DB::transaction(function () use ($plantilla, &$quitadas) {
            $cuentas = $this->contribuyente->cuentas()->withCount('movimientos')->orderByDesc('nivel')->get();
            $hijas = $cuentas->whereNotNull('padre_id')->countBy('padre_id')->all();
            foreach ($cuentas as $c) {
                $deLaPlantilla = in_array($c->codigo, $plantilla, true) || ($c->rfc_tercero && in_array($c->padre?->codigo, $plantilla, true));
                if (! $deLaPlantilla || $c->movimientos_count || ($hijas[$c->id] ?? 0)) {
                    continue;
                }
                if ($c->padre_id) {
                    $hijas[$c->padre_id]--;
                }
                $c->delete();
                $quitadas++;
            }
        });
        $this->porRol = [];

        return $quitadas;
    }

    /**
     * Roles sin cuenta: la del mismo código agrupador que en la plantilla. Para
     * clientes y proveedores la de nivel más alto (ahí cuelgan los terceros).
     */
    public function asignarRolesPorAgrupador(): int
    {
        $asignados = 0;
        foreach (self::PLANTILLA as [, , $agrupador, $rol]) {
            if (! $rol || $this->contribuyente->cuentas()->where('rol', $rol)->exists()) {
                continue;
            }
            $q = $this->contribuyente->cuentas()->where('codigo_agrupador', $agrupador)->whereNull('rfc_tercero')->whereNull('rol');
            $cuenta = in_array($rol, self::ROLES_CON_SUBCUENTAS, true)
                ? $q->orderBy('nivel')->orderBy('codigo')->first()
                : $q->where('afectable', true)->orderBy('codigo')->first();
            if ($cuenta) {
                $cuenta->update(['rol' => $rol]);
                $asignados++;
            }
        }
        $this->porRol = [];

        return $asignados;
    }
}
