<?php

use App\Http\Controllers\AuthController;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

use App\Http\Controllers\BetaRequestController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CrmActivityController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\CrmCorreoController;
use App\Http\Controllers\CrmRespuestaController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\ProductAttributeController;
use App\Http\Controllers\ProductAttributeValueController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\SuperadminController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamInvitationController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');
Route::get('/sitemap.xml', App\Http\Controllers\SitemapController::class)->name('sitemap');
// Arranque de la app instalada: cada quien a su inicio; sin sesión, a entrar
Route::get('/app', fn () => auth()->check() ? redirect(auth()->user()->inicio()) : redirect()->route('login'))->name('app.inicio');

// Tema e idioma: abiertos también a visitantes, que los guardan en cookie.
Route::put('/preferencias/tema', [PreferenceController::class, 'theme'])->name('preferences.theme');
Route::put('/preferencias/idioma', [PreferenceController::class, 'locale'])->name('preferences.locale');

// Página pública de planes y solicitud de beta.
Route::get('/precios', [PricingController::class, 'index'])->name('pricing');
Route::post('/beta', [BetaRequestController::class, 'store'])->name('beta.store');

// Herramientas fiscales gratuitas y directorio de contadores (públicas, para atraer visitas).
Route::controller(App\Http\Controllers\HerramientasController::class)->prefix('herramientas')->name('herramientas.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::match(['get', 'post'], 'lista-69b', 'lista69b')->middleware('throttle:30,1')->name('lista69b');
    Route::get('tipo-de-cambio', 'tipoCambio')->name('tipo-cambio');
    Route::get('inpc', 'inpc')->name('inpc');
    Route::get('calendario-fiscal', 'calendario')->name('calendario');
    Route::match(['get', 'post'], 'calculadora-aguinaldo', 'aguinaldo')->middleware('throttle:30,1')->name('aguinaldo');
    Route::match(['get', 'post'], 'declaracion-anual', 'anual')->middleware('throttle:30,1')->name('anual');
});
Route::controller(App\Http\Controllers\RecordatorioFiscalController::class)->prefix('herramientas/calendario-fiscal')->name('herramientas.recordatorio.')->group(function () {
    Route::post('recordatorio', 'suscribir')->middleware('throttle:5,60')->name('suscribir');
    Route::get('confirmar/{token}', 'confirmar')->middleware('throttle:20,15')->name('confirmar');
    Route::get('baja/{token}', 'baja')->middleware('throttle:20,15')->name('baja');
});
// Cotizar desarrollo a la medida o servidor dedicado (con captcha)
Route::get('cotizar', [App\Http\Controllers\CotizacionController::class, 'create'])->name('cotizar');
Route::post('cotizar', [App\Http\Controllers\CotizacionController::class, 'store'])->middleware('throttle:5,60')->name('cotizar.store');

// Baja del directorio (ARCO): antes de {estado}/{municipio}, que la confundiría con un municipio
Route::get('directorio/contadores/baja/{despacho}', [App\Http\Controllers\DirectorioBajaController::class, 'create'])->whereNumber('despacho')->name('directorio.baja');
Route::post('directorio/contadores/baja/{despacho}', [App\Http\Controllers\DirectorioBajaController::class, 'store'])->whereNumber('despacho')
    ->middleware('throttle:5,60')->name('directorio.baja.store');
Route::controller(App\Http\Controllers\DirectorioController::class)->prefix('directorio/contadores')->name('directorio.')->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{estado}', 'estado')->where('estado', '[a-z0-9-]+')->name('estado');
    Route::get('{estado}/{municipio}', 'municipio')->where(['estado' => '[a-z0-9-]+', 'municipio' => '[a-z0-9-]+'])->name('municipio');
});

// Páginas legales (Stripe las pide para activar los cobros; la LFPDPPP, el aviso).
Route::view('/terminos', 'legal.terminos')->name('legal.terminos');
Route::view('/privacidad', 'legal.privacidad')->name('legal.privacidad');
Route::view('/cancelaciones', 'legal.cancelaciones')->name('legal.cancelaciones');

Route::middleware('guest')->group(function () {
    Route::get('/unirse/{token}', [TeamInvitationController::class, 'show'])->name('team.join');
    Route::post('/unirse/{token}', [TeamInvitationController::class, 'accept'])->name('team.join.accept');
    Route::get('/register', [AuthController::class, 'showRegisterForm'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/register/verify', [AuthController::class, 'showVerifyForm'])->name('register.verify');
    Route::post('/register/verify', [AuthController::class, 'verifyOtp']);
    Route::post('/register/resend', [AuthController::class, 'resendOtp'])->name('register.resend');
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/login/dos-pasos', [App\Http\Controllers\DosPasosController::class, 'formLogin'])->name('login.dos-pasos');
    Route::post('/login/dos-pasos', [App\Http\Controllers\DosPasosController::class, 'verificarLogin']);
    // Entrar sin contraseña, con un código al correo
    Route::get('/login/codigo', [App\Http\Controllers\LoginCodigoController::class, 'form'])->name('login.codigo');
    Route::post('/login/codigo', [App\Http\Controllers\LoginCodigoController::class, 'enviar']);
    Route::get('/login/codigo/verificar', [App\Http\Controllers\LoginCodigoController::class, 'formVerificar'])->name('login.codigo.verificar');
    Route::post('/login/codigo/verificar', [App\Http\Controllers\LoginCodigoController::class, 'verificar']);

    // Recuperación de contraseña.
    Route::get('/forgot-password', [PasswordResetController::class, 'showLinkRequest'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');

    // Invitaciones beta.
    Route::get('/invitacion/{token}', [AuthController::class, 'showInvitation'])->name('invitation.show');
    Route::post('/invitacion/{token}', [AuthController::class, 'acceptInvitation'])->name('invitation.accept');
});

// Portal del cliente del despacho (sólo lectura): entra con un enlace de un solo uso a su correo.
Route::prefix('portal')->name('portal.')->controller(App\Http\Controllers\PortalController::class)->group(function () {
    Route::get('/', 'login')->name('login');
    Route::post('/', 'pedir')->middleware('throttle:5,15')->name('pedir');
    Route::get('entrar/{token}', 'entrar')->middleware('throttle:20,15')->name('entrar');
    Route::middleware('portal')->group(function () {
        Route::get('inicio', 'inicio')->name('inicio');
        Route::post('salir', 'salir')->name('salir');
        Route::get('{contribuyente}', 'show')->whereNumber('contribuyente')->name('show');
    });
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::get('/seguridad/dos-pasos', [App\Http\Controllers\DosPasosController::class, 'mostrar'])->name('dos-pasos.mostrar');
    Route::post('/seguridad/dos-pasos', [App\Http\Controllers\DosPasosController::class, 'activar'])->name('dos-pasos.activar');
    Route::delete('/seguridad/dos-pasos', [App\Http\Controllers\DosPasosController::class, 'desactivar'])->name('dos-pasos.desactivar');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/inicio', [App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');
    Route::get('/claude', [App\Http\Controllers\ClaudeConectorController::class, 'show'])->name('claude.conectar');
    Route::post('/claude/desconectar', [App\Http\Controllers\ClaudeConectorController::class, 'desconectar'])->middleware('throttle:10,1')->name('claude.desconectar');

    // Asistente de IA (Claude en Bedrock) con saldo por empresa, y tareas programadas.
    Route::controller(App\Http\Controllers\AsistenteController::class)->name('asistente.')->group(function () {
        Route::get('/ia/saldo', 'saldo')->name('saldo');
        Route::post('/ia/saldo/recargar', 'recargar')->middleware('throttle:10,1')->name('saldo.recargar');
        Route::get('/ia/saldo/pagado', 'pagado')->name('saldo.pagado');
        Route::post('/asistente/mensaje', 'mensaje')->middleware('throttle:20,1')->name('mensaje');
        Route::delete('/asistente/{conversacion}', 'borrar')->name('borrar');
        Route::get('/asistente/{conversacion?}', 'index')->name('index');
    });
    Route::controller(App\Http\Controllers\TareaProgramadaController::class)->prefix('tareas')->name('tareas.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::post('/{tarea}/alternar', 'alternar')->name('alternar');
        Route::post('/{tarea}/ejecutar', 'ejecutar')->middleware('throttle:10,1')->name('ejecutar');
        Route::delete('/{tarea}', 'destroy')->name('destroy');
    });

    // El despacho de un cliente recibe las facturas y ventas de su ERP sólo si el cliente lo acepta aquí.
    Route::middleware('acceso:plan')->prefix('mi-contador')->name('mi-contador.')->controller(App\Http\Controllers\MiContadorController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('conectar/{token}', 'ver')->middleware('throttle:30,15')->name('ver');
        Route::post('conectar/{token}', 'decidir')->middleware('throttle:10,15')->name('decidir');
        Route::delete('{vinculo}', 'desconectar')->whereNumber('vinculo')->name('desconectar');
    });

    // Suscripción del tenant.
    Route::middleware('acceso:plan')->group(function () {
        Route::get('/suscripcion', [SubscriptionController::class, 'index'])->name('subscription.index');
        Route::get('/suscripcion/upgrade/{plan}', [SubscriptionController::class, 'upgrade'])->name('subscription.upgrade');
        Route::post('/suscripcion/confirmar/{plan}', [SubscriptionController::class, 'confirm'])->name('subscription.confirm');
        Route::post('/suscripcion/cancelar', [SubscriptionController::class, 'cancel'])->name('subscription.cancel');
        Route::post('/suscripcion/reanudar', [SubscriptionController::class, 'resume'])->name('subscription.resume');
        Route::post('/suscripcion/mantener', [SubscriptionController::class, 'mantener'])->name('subscription.mantener');
        Route::get('/suscripcion/pagado', [SubscriptionController::class, 'exito'])->name('subscription.exito');
        Route::post('/suscripcion/pagos', [SubscriptionController::class, 'portal'])->name('subscription.portal');
    });

    // Equipo: miembros, invitaciones y perfiles de acceso.
    Route::middleware('acceso:equipo')->prefix('equipo')->name('team.')->group(function () {
        Route::get('/', [TeamController::class, 'index'])->name('index');
        Route::post('invitaciones', [TeamController::class, 'invite'])->name('invite');
        Route::post('invitaciones/{invitacion}/reenviar', [TeamController::class, 'resend'])->name('resend');
        Route::delete('invitaciones/{invitacion}', [TeamController::class, 'cancelInvitation'])->name('invitation.cancel');
        Route::put('miembros/{miembro}', [TeamController::class, 'updateMember'])->name('member.update');
        Route::post('miembros/{miembro}/desactivar', [TeamController::class, 'deactivate'])->name('member.deactivate');
        Route::post('miembros/{miembro}/activar', [TeamController::class, 'activate'])->name('member.activate');

        Route::get('perfiles/nuevo', [TeamController::class, 'createRole'])->name('role.create');
        Route::post('perfiles', [TeamController::class, 'storeRole'])->name('role.store');
        Route::get('perfiles/{perfil}/editar', [TeamController::class, 'editRole'])->name('role.edit');
        Route::put('perfiles/{perfil}', [TeamController::class, 'updateRole'])->name('role.update');
        Route::delete('perfiles/{perfil}', [TeamController::class, 'destroyRole'])->name('role.destroy');
    });

    // CRM (Premium)
    Route::middleware(['premium:crm', 'acceso:crm'])->prefix('crm')->name('crm.')->group(function () {
        Route::get('/', [CrmController::class, 'pendientes'])->name('pendientes');
        Route::get('tablero', [CrmController::class, 'tablero'])->name('tablero');
        Route::post('leads/{lead}/mover', [CrmController::class, 'mover'])->name('leads.mover');

        Route::get('importar', [LeadController::class, 'importarForm'])->name('leads.importar.form');
        Route::post('importar', [LeadController::class, 'importar'])->name('leads.importar');

        Route::get('leads/nuevo', [LeadController::class, 'create'])->name('leads.create');
        Route::post('leads', [LeadController::class, 'store'])->name('leads.store');
        Route::get('leads/{lead}', [LeadController::class, 'show'])->whereNumber('lead')->name('leads.show');
        Route::get('leads/{lead}/editar', [LeadController::class, 'edit'])->whereNumber('lead')->name('leads.edit');
        Route::put('leads/{lead}', [LeadController::class, 'update'])->whereNumber('lead')->name('leads.update');
        Route::delete('leads/{lead}', [LeadController::class, 'destroy'])->whereNumber('lead')->name('leads.destroy');
        Route::post('leads/{lead}/convertir', [LeadController::class, 'convertir'])->whereNumber('lead')->name('leads.convertir');
        Route::post('leads/{lead}/descartar', [LeadController::class, 'descartar'])->whereNumber('lead')->name('leads.descartar');
        Route::get('correos', [CrmCorreoController::class, 'index'])->name('correos');
        // WhatsApp con IA: apagado (`services.whatsapp.activo`) hasta tener la llave de Anthropic.
        Route::middleware('whatsapp.activo')->group(function () {
            Route::get('whatsapp', [\App\Http\Controllers\WhatsAppController::class, 'edit'])->name('whatsapp');
            Route::put('whatsapp', [\App\Http\Controllers\WhatsAppController::class, 'update'])->name('whatsapp.update');
            Route::post('whatsapp/probar', [\App\Http\Controllers\WhatsAppController::class, 'probar'])->name('whatsapp.probar');
            Route::delete('whatsapp/probar', [\App\Http\Controllers\WhatsAppController::class, 'reiniciar'])->name('whatsapp.reiniciar');
        });
        Route::get('respuestas', [CrmRespuestaController::class, 'index'])->name('respuestas');
        Route::get('respuestas/nuevas', [CrmRespuestaController::class, 'nuevas'])->name('respuestas.nuevas');
        Route::post('correos/{borrador}/prueba', [CrmCorreoController::class, 'prueba'])->whereNumber('borrador')->name('correos.prueba');
        Route::post('correos/{borrador}/enviar', [CrmCorreoController::class, 'enviar'])->whereNumber('borrador')->name('correos.enviar');
        Route::post('correos/{borrador}/enviado', [CrmCorreoController::class, 'enviado'])->whereNumber('borrador')->name('correos.enviado');
        Route::delete('correos/{borrador}', [CrmCorreoController::class, 'destroy'])->whereNumber('borrador')->name('correos.destroy');
        Route::post('leads/{lead}/correo-ia', [LeadController::class, 'borradorCorreo'])->whereNumber('lead')->name('leads.correo-ia');
        Route::post('leads/{lead}/asignar', [LeadController::class, 'asignar'])->whereNumber('lead')->name('leads.asignar');
        Route::post('asignar', [CrmController::class, 'asignarEnBloque'])->name('leads.asignar-bloque');
        Route::get('papelera', [LeadController::class, 'papelera'])->name('papelera');
        Route::post('papelera/{id}/restaurar', [LeadController::class, 'restaurar'])->whereNumber('id')->name('leads.restaurar');

        Route::post('leads/{lead}/actividades', [CrmActivityController::class, 'store'])->whereNumber('lead')->name('actividades.store');
        Route::post('actividades/{actividad}/completar', [CrmActivityController::class, 'completar'])->name('actividades.completar');
    });

    // Clients & Suppliers
    Route::resource('clientes', ClientController::class)->except(['show'])->parameters(['clientes' => 'cliente'])->middleware('acceso:clientes');
    Route::resource('proveedores', SupplierController::class)->except(['show'])->parameters(['proveedores' => 'proveedore'])->middleware('acceso:proveedores');

    // Catálogo: productos, categorías, marcas y atributos
    Route::middleware('acceso:productos')->group(function () {
        Route::resource('categorias', CategoryController::class)->except(['show'])->parameters(['categorias' => 'categoria']);
        Route::resource('marcas', BrandController::class)->except(['show'])->parameters(['marcas' => 'marca']);

        // Products
        Route::resource('productos', ProductController::class)->except(['show'])->parameters(['productos' => 'producto']);

        // Product Attributes
        Route::resource('atributos-producto', ProductAttributeController::class)->except(['show'])->parameters(['atributos-producto' => 'atributo']);

        // Attribute Values (nested under attributes)
        Route::prefix('atributos-producto/{atributo}')->name('atributos-producto.')->group(function () {
            Route::get('valores', [ProductAttributeValueController::class, 'index'])->name('valores.index');
            Route::post('valores', [ProductAttributeValueController::class, 'store'])->name('valores.store');
            Route::put('valores/{valor}', [ProductAttributeValueController::class, 'update'])->name('valores.update');
            Route::delete('valores/{valor}', [ProductAttributeValueController::class, 'destroy'])->name('valores.destroy');
        });
    }); // fin catálogo

    // POS Routes (Premium)
    Route::middleware('premium')->group(function () {
        Route::middleware('acceso:pos')->group(function () {
            Route::get('/pos', [App\Http\Controllers\POSController::class, 'index'])->name('pos.index');
            Route::prefix('pos')->name('pos.')->group(function () {
                Route::get('search', [App\Http\Controllers\POSController::class, 'search'])->name('search');
                Route::get('cart', [App\Http\Controllers\POSController::class, 'getCart'])->name('cart');
                Route::post('cart/add', [App\Http\Controllers\POSController::class, 'addToCart'])->name('add');
                Route::put('cart/update/{item}', [App\Http\Controllers\POSController::class, 'updateItem'])->name('update');
                Route::delete('cart/remove/{item}', [App\Http\Controllers\POSController::class, 'removeItem'])->name('remove');
                Route::post('cart/client', [App\Http\Controllers\POSController::class, 'assignClient'])->name('client');
                Route::post('cart/cancel', [App\Http\Controllers\POSController::class, 'cancelSale'])->name('cancel');
                Route::post('checkout', [App\Http\Controllers\POSController::class, 'checkout'])->name('checkout');
            });
        }); // fin punto de venta

        // Sales History
        Route::middleware('acceso:ventas')->group(function () {
            Route::get('/ventas', [App\Http\Controllers\SaleController::class, 'index'])->name('sales.index');
            Route::get('/ventas/{sale}', [App\Http\Controllers\SaleController::class, 'show'])->name('sales.show');
            Route::get('/ventas/{sale}/pdf', [App\Http\Controllers\SaleController::class, 'downloadPdf'])->name('sales.pdf');
        }); // fin ventas

        // Inventory
        Route::resource('inventario', App\Http\Controllers\InventoryController::class)->only(['index', 'update'])->middleware('acceso:inventario');
    }); // fin grupo premium (POS, ventas, inventario)

    // Facturación CFDI 4.0 emitida desde el ERP. El plan da el módulo; timbrar y
    // cancelar exigen además la cuenta con el PAC habilitada (middleware `pac`).
    Route::middleware(['premium:cfdi', 'acceso:cfdi'])->prefix('cfdi')->name('cfdi.')->group(function () {
        Route::get('/', [App\Http\Controllers\CfdiController::class, 'index'])->name('index');
        Route::get('nueva', [App\Http\Controllers\CfdiController::class, 'create'])->name('create');
        Route::get('activar', [App\Http\Controllers\CfdiActivacionController::class, 'create'])->name('activar');
        Route::post('activar', [App\Http\Controllers\CfdiActivacionController::class, 'store'])->middleware('throttle:5,60')->name('activar.store');
        Route::get('activar/pagado', [App\Http\Controllers\CfdiActivacionController::class, 'pagado'])->name('activar.pagado');
        Route::post('/', [App\Http\Controllers\CfdiController::class, 'store'])->middleware('pac:timbrar')->name('store');
        Route::get('{factura}', [App\Http\Controllers\CfdiController::class, 'show'])->whereNumber('factura')->name('show');
        Route::get('{factura}/descargar/{tipo}', [App\Http\Controllers\CfdiController::class, 'descargar'])->whereNumber('factura')->where('tipo', 'xml|pdf')->name('descargar');
        Route::post('{factura}/cancelar', [App\Http\Controllers\CfdiController::class, 'cancelar'])->whereNumber('factura')->middleware('pac:cancelar')->name('cancelar');
        Route::post('{factura}/estatus', [App\Http\Controllers\CfdiController::class, 'estatus'])->whereNumber('factura')->name('estatus');
    });

    // Contabilidad: facturas del SAT, descarga masiva y declaraciones
    Route::middleware('acceso:contabilidad')->group(function () {
        Route::resource('facturas', App\Http\Controllers\FacturaController::class);
        Route::get('facturas/{factura}/descargar/{tipo}', [App\Http\Controllers\FacturaController::class, 'descargar'])
            ->name('facturas.descargar')->where('tipo', 'xml|pdf');
        Route::get('facturas/{factura}/ver/{tipo}', [App\Http\Controllers\FacturaController::class, 'visualizar'])
            ->name('facturas.visualizar')->where('tipo', 'xml|pdf');
        Route::get('reportes/mensual', [App\Http\Controllers\FacturaController::class, 'reporteMensual'])->name('facturas.reporte-mensual');
        Route::get('reportes/anual', [App\Http\Controllers\FacturaController::class, 'reporteAnual'])->name('facturas.reporte-anual');
        Route::post('reportes/declaracion', [App\Http\Controllers\FacturaController::class, 'guardarDeclaracion'])->name('facturas.declaracion.guardar');

        Route::get('finanzas', [App\Http\Controllers\FinanzasController::class, 'index'])->name('finanzas.index');
        Route::get('declaraciones', [App\Http\Controllers\DeclaracionController::class, 'index'])->name('declaraciones.index');
        Route::get('declaraciones/hoja', [App\Http\Controllers\DeclaracionController::class, 'hoja'])->name('declaraciones.hoja');
        Route::post('declaraciones', [App\Http\Controllers\DeclaracionController::class, 'guardar'])->name('declaraciones.guardar');
        Route::get('declaraciones/{declaracion}/{archivo}', [App\Http\Controllers\DeclaracionController::class, 'archivo'])
            ->name('declaraciones.archivo')->where('archivo', 'acuse|pago');

        // Contabilidad para despachos (módulo de plan `despacho`): varios RFC, catálogo, pólizas.
        Route::middleware(['premium:despacho', 'bitacora'])->prefix('despacho')->name('despacho.')->group(function () {
            $d = App\Http\Controllers\DespachoController::class;
            $r = App\Http\Controllers\DespachoReportesController::class;
            Route::get('/', [$d, 'index'])->name('index');
            Route::post('/', [$d, 'store'])->name('store');
            Route::post('resumen-correo', [$d, 'resumenCorreo'])->name('resumen-correo');
            $t = App\Http\Controllers\DespachoApiTokensController::class;
            Route::get('api', [$t, 'index'])->name('api');
            Route::post('api/tokens', [$t, 'store'])->name('api.tokens.store');
            Route::delete('api/tokens/{tokenApi}', [$t, 'destroy'])->whereNumber('tokenApi')->name('api.tokens.destroy');
            Route::get('{contribuyente}', [$d, 'show'])->whereNumber('contribuyente')->name('show');
            Route::post('{contribuyente}/importar', [$d, 'importar'])->whereNumber('contribuyente')->name('importar');
            Route::post('{contribuyente}/traer-sat', [$d, 'traerSat'])->whereNumber('contribuyente')->name('traer-sat');
            Route::post('{contribuyente}/contabilizar', [$d, 'contabilizar'])->whereNumber('contribuyente')->name('contabilizar');
            Route::post('{contribuyente}/nomina', [$d, 'contabilizarNomina'])->whereNumber('contribuyente')->name('nomina');
            Route::post('{contribuyente}/cfdi/{cfdi}/cuenta', [$d, 'asignar'])->whereNumber(['contribuyente', 'cfdi'])->name('cfdi.cuenta');
            Route::post('{contribuyente}/cfdi/{cfdi}/ignorar', [$d, 'ignorar'])->whereNumber(['contribuyente', 'cfdi'])->name('cfdi.ignorar');
            Route::post('{contribuyente}/cfdi/estatus', [$d, 'estatusSat'])->whereNumber('contribuyente')->name('cfdi.estatus');
            Route::post('{contribuyente}/cfdi/{cfdi}/quitar', [$d, 'quitarCancelado'])->whereNumber(['contribuyente', 'cfdi'])->name('cfdi.quitar');
            Route::post('{contribuyente}/cfdi/{cfdi}/destino-iva', [$d, 'destinoIva'])->whereNumber(['contribuyente', 'cfdi'])->name('cfdi.destino-iva');
            Route::post('{contribuyente}/cfdi/{cfdi}/reactivar', [$d, 'reactivar'])->whereNumber(['contribuyente', 'cfdi'])->name('cfdi.reactivar');
            $cc = App\Http\Controllers\DespachoCentrosController::class;
            Route::post('{contribuyente}/centros', [$cc, 'store'])->whereNumber('contribuyente')->name('centros.store');
            Route::delete('{contribuyente}/centros/{centro}', [$cc, 'destroy'])->whereNumber(['contribuyente', 'centro'])->name('centros.destroy');
            Route::post('{contribuyente}/movimientos/{movimiento}/centro', [$cc, 'movimiento'])->whereNumber(['contribuyente', 'movimiento'])->name('movimientos.centro');
            Route::post('{contribuyente}/cuentas', [$r, 'agregarCuenta'])->whereNumber('contribuyente')->name('cuentas.store');
            Route::post('{contribuyente}/catalogo', [$r, 'importarCatalogo'])->whereNumber('contribuyente')->name('catalogo.importar');
            Route::post('{contribuyente}/catalogo/giro', [$r, 'agregarGiro'])->whereNumber('contribuyente')->name('catalogo.giro');
            Route::post('{contribuyente}/contpaqi', [$r, 'importarContpaqi'])->whereNumber('contribuyente')->name('contpaqi.importar');
            $bak = App\Http\Controllers\DespachoContpaqiBakController::class;
            Route::post('{contribuyente}/contpaqi/bak', [$bak, 'iniciar'])->whereNumber('contribuyente')->name('contpaqi.bak.iniciar');
            Route::post('{contribuyente}/contpaqi/bak/{migracion}/parte', [$bak, 'parte'])->whereNumber(['contribuyente', 'migracion'])->name('contpaqi.bak.parte');
            Route::post('{contribuyente}/contpaqi/bak/{migracion}/listo', [$bak, 'listo'])->whereNumber(['contribuyente', 'migracion'])->name('contpaqi.bak.listo');
            Route::delete('{contribuyente}/contpaqi/bak/{migracion}', [$bak, 'cancelar'])->whereNumber(['contribuyente', 'migracion'])->name('contpaqi.bak.cancelar');
            Route::delete('{contribuyente}/polizas/{poliza}', [$r, 'borrarPoliza'])->whereNumber(['contribuyente', 'poliza'])->name('polizas.destroy');
            Route::get('{contribuyente}/exportar/contpaqi', [$r, 'contpaqi'])->whereNumber('contribuyente')->name('exportar.contpaqi');
            Route::get('{contribuyente}/exportar/polizas', [$r, 'polizasCsv'])->whereNumber('contribuyente')->name('exportar.polizas');
            Route::get('{contribuyente}/exportar/balanza', [$r, 'balanzaCsv'])->whereNumber('contribuyente')->name('exportar.balanza');
            $pc = App\Http\Controllers\DespachoPortalController::class;
            Route::post('{contribuyente}/portal', [$pc, 'store'])->whereNumber('contribuyente')->name('portal.store');
            Route::delete('{contribuyente}/portal', [$pc, 'destroy'])->whereNumber('contribuyente')->name('portal.destroy');
            Route::get('{contribuyente}/respaldo', [$r, 'respaldo'])->whereNumber('contribuyente')->name('respaldo');
            Route::get('{contribuyente}/exportar/reporte', [$r, 'reporteCsv'])->whereNumber('contribuyente')->name('exportar.reporte');
            $k = App\Http\Controllers\DespachoCierreController::class;
            Route::post('{contribuyente}/saldos-iniciales', [$k, 'guardarSaldos'])->whereNumber('contribuyente')->name('saldos.store');
            Route::delete('{contribuyente}/saldos-iniciales', [$k, 'borrarSaldos'])->whereNumber('contribuyente')->name('saldos.destroy');
            Route::post('{contribuyente}/cierre', [$k, 'cierre'])->whereNumber('contribuyente')->name('cierre');
            Route::post('{contribuyente}/revaluacion', [$k, 'revaluar'])->whereNumber('contribuyente')->name('revaluacion.store');
            Route::delete('{contribuyente}/revaluacion', [$k, 'borrarRevaluacion'])->whereNumber('contribuyente')->name('revaluacion.destroy');
            Route::post('{contribuyente}/roles', [$k, 'roles'])->whereNumber('contribuyente')->name('roles');
            $b = App\Http\Controllers\DespachoBancosController::class;
            Route::post('{contribuyente}/bancos', [$b, 'importar'])->whereNumber('contribuyente')->name('bancos.importar');
            Route::post('{contribuyente}/bancos/emparejar', [$b, 'emparejar'])->whereNumber('contribuyente')->name('bancos.emparejar');
            Route::post('{contribuyente}/bancos/saldo', [$b, 'saldo'])->whereNumber('contribuyente')->name('bancos.saldo');
            Route::post('{contribuyente}/bancos/moneda', [$b, 'moneda'])->whereNumber('contribuyente')->name('bancos.moneda');
            Route::post('{contribuyente}/bancos/divisas/{movimiento}', [$b, 'divisas'])->whereNumber(['contribuyente', 'movimiento'])->name('bancos.divisas');
            Route::post('{contribuyente}/bancos/{bancario}/vincular', [$b, 'vincular'])->whereNumber(['contribuyente', 'bancario'])->name('bancos.vincular');
            Route::post('{contribuyente}/bancos/{bancario}/registrar', [$b, 'registrar'])->whereNumber(['contribuyente', 'bancario'])->name('bancos.registrar');
            Route::delete('{contribuyente}/bancos/{bancario}/liga', [$b, 'desvincular'])->whereNumber(['contribuyente', 'bancario'])->name('bancos.desvincular');
            Route::delete('{contribuyente}/bancos/{bancario}', [$b, 'borrar'])->whereNumber(['contribuyente', 'bancario'])->name('bancos.destroy');
            $e = App\Http\Controllers\DespachoErpController::class;
            Route::post('{contribuyente}/erp', [$e, 'marcar'])->whereNumber('contribuyente')->name('erp.marcar');
            Route::post('{contribuyente}/erp/sincronizar', [$e, 'sincronizar'])->whereNumber('contribuyente')->name('erp.sincronizar');
            Route::post('{contribuyente}/erp/invitar', [$e, 'invitar'])->whereNumber('contribuyente')->name('erp.invitar');
            Route::delete('{contribuyente}/erp/invitar', [$e, 'desligar'])->whereNumber('contribuyente')->name('erp.desligar');
            $i = App\Http\Controllers\DespachoImpuestosController::class;
            Route::post('{contribuyente}/impuestos', [$i, 'parametros'])->whereNumber('contribuyente')->name('impuestos.parametros');
            Route::post('{contribuyente}/cuotas', [$i, 'cuotas'])->whereNumber('contribuyente')->name('cuotas.store');
            Route::delete('{contribuyente}/cuotas', [$i, 'borrarCuotas'])->whereNumber('contribuyente')->name('cuotas.destroy');
            Route::post('{contribuyente}/activos', [App\Http\Controllers\DespachoActivosController::class, 'store'])->whereNumber('contribuyente')->name('activos.store');
            Route::post('{contribuyente}/activos/baja', [App\Http\Controllers\DespachoActivosController::class, 'baja'])->whereNumber('contribuyente')->name('activos.baja');
            Route::delete('{contribuyente}/activos', [App\Http\Controllers\DespachoActivosController::class, 'destroy'])->whereNumber('contribuyente')->name('activos.destroy');
            Route::post('{contribuyente}/activos/polizas', [App\Http\Controllers\DespachoActivosController::class, 'polizas'])->whereNumber('contribuyente')->name('activos.polizas');
            Route::post('{contribuyente}/declaracion', [$i, 'declarar'])->whereNumber('contribuyente')->name('declaracion.store');
            Route::delete('{contribuyente}/declaracion', [$i, 'quitarDeclaracion'])->whereNumber('contribuyente')->name('declaracion.destroy');
            Route::post('{contribuyente}/ptu', [$i, 'ptu'])->whereNumber('contribuyente')->name('ptu');
            Route::get('{contribuyente}/impuestos/exportar', [$i, 'csv'])->whereNumber('contribuyente')->name('impuestos.exportar');
            $s = App\Http\Controllers\DespachoSatController::class;
            Route::get('{contribuyente}/sat/catalogo', [$s, 'catalogo'])->whereNumber('contribuyente')->name('sat.catalogo');
            Route::get('{contribuyente}/sat/balanza', [$s, 'balanza'])->whereNumber('contribuyente')->name('sat.balanza');
            Route::get('{contribuyente}/sat/polizas', [$s, 'polizas'])->whereNumber('contribuyente')->name('sat.polizas');
            Route::get('{contribuyente}/sat/diot', [$s, 'diot'])->whereNumber('contribuyente')->name('sat.diot');
            // Descarga masiva con la e.firma del contribuyente: dos pasos y confirmación reciente
            Route::middleware('efirma')->controller(App\Http\Controllers\DespachoDescargaController::class)->group(function () {
                Route::get('{contribuyente}/descarga-sat', 'index')->whereNumber('contribuyente')->name('descarga.index');
                Route::post('{contribuyente}/efirma', 'guardarEfirma')->whereNumber('contribuyente')->name('efirma.store');
                Route::delete('{contribuyente}/efirma', 'borrarEfirma')->whereNumber('contribuyente')->name('efirma.destroy');
                Route::post('{contribuyente}/descarga-sat', 'solicitar')->whereNumber('contribuyente')->name('descarga.store');
                Route::post('{contribuyente}/descarga-sat/{descarga}/verificar', 'verificar')->whereNumber(['contribuyente', 'descarga'])->name('descarga.verificar');
                Route::delete('{contribuyente}/descarga-sat/{descarga}', 'borrar')->whereNumber(['contribuyente', 'descarga'])->name('descarga.destroy');
            });
        });

        // Descarga masiva y e.firma guardada: desde el plan Profesional (módulo `finanzas`),
        // con verificación en dos pasos y confirmación reciente (EfirmaProtegida).
        // Confirmar la identidad sirve a la e.firma propia y a las del despacho: no depende del plan.
        Route::post('sat/confirmar', [App\Http\Controllers\SatDescargaController::class, 'confirmar'])->middleware('efirma')->name('sat.confirmar');
        Route::middleware(['premium:finanzas', 'efirma'])->group(function () {
            Route::get('sat/descarga', [App\Http\Controllers\SatDescargaController::class, 'index'])->name('sat.index');
            Route::post('sat/solicitar', [App\Http\Controllers\SatDescargaController::class, 'solicitar'])->name('sat.solicitar');
            Route::post('sat/verificar/{solicitud}', [App\Http\Controllers\SatDescargaController::class, 'verificar'])->name('sat.verificar');
            Route::post('sat/descargar/{solicitud}', [App\Http\Controllers\SatDescargaController::class, 'descargar'])->name('sat.descargar');
            Route::post('sat/reimportar/{solicitud}', [App\Http\Controllers\SatDescargaController::class, 'reimportar'])->name('sat.reimportar');
            Route::delete('sat/solicitud/{solicitud}', [App\Http\Controllers\SatDescargaController::class, 'eliminarSolicitud'])->name('sat.solicitud.eliminar');
            Route::post('sat/credencial', [App\Http\Controllers\SatDescargaController::class, 'guardarCredencial'])->name('sat.credencial.guardar');
            Route::delete('sat/credencial', [App\Http\Controllers\SatDescargaController::class, 'eliminarCredencial'])->name('sat.credencial.eliminar');
        });
    });
});

/* ==================== SUPERADMIN ==================== */
// Fuera del grupo: la usa el usuario que el superadmin está viendo para volver al panel
Route::post('/superadmin/stop-impersonating', [SuperadminController::class, 'stopImpersonating'])->middleware('auth')->name('superadmin.stop-impersonating');
Route::middleware(['auth', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/', [SuperadminController::class, 'dashboard'])->name('dashboard');
    Route::get('/organizaciones', [SuperadminController::class, 'index'])->name('index');
    Route::get('/uso', [SuperadminController::class, 'uso'])->name('uso');
    Route::get('/ia', [App\Http\Controllers\SuperadminIaController::class, 'index'])->name('ia');
    Route::post('/ia/ajuste', [App\Http\Controllers\SuperadminIaController::class, 'ajuste'])->name('ia.ajuste');
    Route::get('/org/{organization}', [SuperadminController::class, 'show'])->name('show');
    Route::put('/org/{organization}/suscripcion', [SuperadminController::class, 'updateSubscription'])->name('subscription.update');
    Route::post('/org/{organization}/trial', [SuperadminController::class, 'activateTrial'])->name('subscription.trial');
    Route::get('/timbrado/solicitudes', [App\Http\Controllers\SuperadminPacController::class, 'solicitudes'])->name('timbrado.solicitudes');
    Route::get('/contpaqi', [App\Http\Controllers\SuperadminContpaqiController::class, 'index'])->name('contpaqi');
    Route::get('/directorio', [App\Http\Controllers\SuperadminDirectorioController::class, 'index'])->name('directorio');
    Route::get('/cotizaciones', [App\Http\Controllers\CotizacionController::class, 'index'])->name('cotizaciones');
    Route::post('/cotizaciones/{solicitud}/atendida', [App\Http\Controllers\CotizacionController::class, 'atender'])->whereNumber('solicitud')->name('cotizaciones.atender');
    Route::post('/directorio/{solicitud}', [App\Http\Controllers\SuperadminDirectorioController::class, 'resolver'])->whereNumber('solicitud')->name('directorio.resolver');
    Route::get('/contpaqi/{migracion}/descargar', [App\Http\Controllers\SuperadminContpaqiController::class, 'descargar'])->name('contpaqi.descargar');
    Route::put('/contpaqi/{migracion}', [App\Http\Controllers\SuperadminContpaqiController::class, 'update'])->name('contpaqi.update');
    Route::delete('/contpaqi/{migracion}/archivo', [App\Http\Controllers\SuperadminContpaqiController::class, 'borrarArchivo'])->name('contpaqi.archivo');
    Route::get('/organizaciones/{organization}/timbrado', [App\Http\Controllers\SuperadminPacController::class, 'edit'])->name('timbrado');
    Route::put('/organizaciones/{organization}/timbrado', [App\Http\Controllers\SuperadminPacController::class, 'update'])->name('timbrado.update');
    Route::post('/organizaciones/{organization}/timbrado/probar', [App\Http\Controllers\SuperadminPacController::class, 'probar'])->name('timbrado.probar');
    Route::post('/impersonate/{user}', [SuperadminController::class, 'impersonate'])->name('impersonate');
    Route::put('/org/{organization}', [App\Http\Controllers\SuperadminCuentasController::class, 'actualizarEmpresa'])->name('org.update');
    Route::patch('/org/{organization}/titular', [App\Http\Controllers\SuperadminCuentasController::class, 'transferirTitular'])->name('org.titular');

    // Usuarios de todas las empresas
    Route::get('/usuarios', [App\Http\Controllers\SuperadminCuentasController::class, 'usuarios'])->name('usuarios');
    Route::put('/usuarios/{user}', [App\Http\Controllers\SuperadminCuentasController::class, 'actualizarUsuario'])->name('usuarios.update');
    Route::post('/usuarios/{user}/activo', [App\Http\Controllers\SuperadminCuentasController::class, 'alternarUsuario'])->name('usuarios.activo');
    Route::post('/usuarios/{user}/contrasena', [App\Http\Controllers\SuperadminCuentasController::class, 'enviarContrasena'])->name('usuarios.contrasena');
    Route::delete('/usuarios/{user}/dos-pasos', [App\Http\Controllers\SuperadminCuentasController::class, 'quitarDosPasos'])->name('usuarios.dos-pasos');

    // Planes
    Route::get('/planes', [SuperadminController::class, 'planes'])->name('planes');
    Route::post('/planes', [SuperadminController::class, 'storePlan'])->name('planes.store');
    Route::put('/planes/{plan}', [SuperadminController::class, 'updatePlan'])->name('planes.update');
    Route::delete('/planes/{plan}', [SuperadminController::class, 'destroyPlan'])->name('planes.destroy');
    Route::put('/settings', [SuperadminController::class, 'updateSettings'])->name('settings.update');

    // Invitaciones
    Route::get('/invitaciones', [SuperadminController::class, 'invitations'])->name('invitations');
    Route::post('/invitaciones', [SuperadminController::class, 'storeInvitation'])->name('invitations.store');
    Route::post('/invitaciones/{invitation}/reenviar', [SuperadminController::class, 'resendInvitation'])->name('invitations.resend');
    Route::delete('/invitaciones/{invitation}', [SuperadminController::class, 'destroyInvitation'])->name('invitations.destroy');

    // Solicitudes beta
    Route::get('/beta', [SuperadminController::class, 'betaRequests'])->name('beta');
    Route::post('/beta/{betaRequest}/invitar', [SuperadminController::class, 'inviteBeta'])->name('beta.invite');
    Route::post('/beta/{betaRequest}/descartar', [SuperadminController::class, 'dismissBeta'])->name('beta.dismiss');
});

/* ==================== OAuth del MCP del CRM ====================
 | Para conectar el CRM desde Claude (web, escritorio, celular) como conector
 | personalizado con sólo la dirección https://erp.juancker.com/api/mcp.
 | Metadatos aquí; registro y tokens en routes/api.php.
 */
Route::get('/.well-known/oauth-protected-resource', [\App\Http\Controllers\OAuthController::class, 'recursoProtegido']);
Route::get('/.well-known/oauth-protected-resource/api/mcp', [\App\Http\Controllers\OAuthController::class, 'recursoProtegido']);
Route::get('/.well-known/oauth-protected-resource/api/despacho/mcp', [\App\Http\Controllers\OAuthController::class, 'recursoProtegido']);
Route::get('/.well-known/oauth-authorization-server', [\App\Http\Controllers\OAuthController::class, 'servidorAutorizacion']);
Route::middleware('auth')->group(function () {
    Route::get('/oauth/authorize', [\App\Http\Controllers\OAuthAutorizacionController::class, 'mostrar'])->name('oauth.autorizar');
    Route::post('/oauth/authorize', [\App\Http\Controllers\OAuthAutorizacionController::class, 'decidir'])->name('oauth.decidir');
});
