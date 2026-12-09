<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/* ==================== CRM ====================
 | Token: php artisan crm:token tu@correo.com
 | Uso:   curl -H "Authorization: Bearer <token>" -H "Accept: application/json" \
 |             https://tu-erp.test/api/crm/resumen
 | Mejores prospectos para escribirles:
 |        /api/crm/leads?orden=mejores&sin_seguimiento=1&con_email=1&per_page=20
 */
Route::middleware(['auth:sanctum', 'sin.token.despacho', 'acceso:crm'])->prefix('crm')->name('api.crm.')->group(function () {
    $crm = \App\Http\Controllers\Api\CrmApiController::class;

    Route::get('resumen', [$crm, 'resumen'])->name('resumen');
    Route::get('etapas', [$crm, 'etapas'])->name('etapas');
    Route::get('pendientes', [$crm, 'pendientes'])->name('pendientes');

    Route::get('leads', [$crm, 'index'])->name('leads.index');
    Route::get('leads/{lead}', [$crm, 'show'])->whereNumber('lead')->name('leads.show');

    $prospeccion = \App\Http\Controllers\Api\CrmProspeccionApiController::class;
    Route::get('respuestas', [$prospeccion, 'respuestas'])->name('respuestas');
    Route::get('estadisticas', [$prospeccion, 'estadisticas'])->name('estadisticas');

    // Un token de solo lectura (crm:token --solo-lectura) no pasa de aquí.
    Route::middleware('crm.escritura')->group(function () use ($crm, $prospeccion) {
        Route::post('leads', [$crm, 'store'])->name('leads.store');
        Route::post('leads/importar', [$crm, 'importar'])->name('leads.importar');
        Route::put('leads/{lead}', [$crm, 'update'])->whereNumber('lead')->name('leads.update');
        Route::post('leads/{lead}/mover', [$crm, 'mover'])->whereNumber('lead')->name('leads.mover');
        Route::put('borradores/{borrador}', [$crm, 'actualizarBorrador'])->whereNumber('borrador')->name('borradores.update');
        Route::post('leads/{lead}/borradores', [$crm, 'borrador'])->whereNumber('lead')->name('leads.borrador');
        Route::post('borradores/{borrador}/enviar', [$crm, 'enviarBorrador'])->whereNumber('borrador')->name('borradores.enviar');
        Route::post('leads/{lead}/actividades', [$crm, 'actividad'])->whereNumber('lead')->name('leads.actividad');
        Route::post('leads/{lead}/muestra-web', [$prospeccion, 'muestraWeb'])->whereNumber('lead')->name('leads.muestra-web');
    });
});

/* ==================== MCP del ERP y el CRM ====================
 | Herramientas para Claude; cada una sólo si el plan y el perfil traen su
 | módulo (HerramientasCrm::disponible), así que aquí no se pide `acceso:crm`:
 |   claude mcp add --transport http juancker https://erp.juancker.com/api/mcp \
 |     --header "Authorization: Bearer <token de crm:token>"
 */
Route::middleware(['auth:sanctum', 'sin.token.despacho'])->group(function () {
    Route::post('mcp', \App\Http\Controllers\Api\McpController::class)->name('api.mcp');
    Route::get('mcp', [\App\Http\Controllers\Api\McpController::class, 'sinFlujo']);
});

/* ==================== Despacho contable ====================
 | Tokens en Despacho → API (/despacho/api), con habilidades propias
 | (despacho:leer, despacho:escribir); los del CRM no sirven aquí.
 | Documentación: docs/api-despacho.md
 */
Route::middleware(['auth:sanctum', 'despacho.token:leer', 'premium:despacho', 'acceso:contabilidad'])
    ->prefix('despacho')->name('api.despacho.')->group(function () {
        $api = \App\Http\Controllers\Api\DespachoApiController::class;
        Route::get('contribuyentes', [$api, 'index'])->name('index');
        Route::get('contribuyentes/{contribuyente}', [$api, 'show'])->whereNumber('contribuyente')->name('show');
        Route::get('contribuyentes/{contribuyente}/cfdi', [$api, 'cfdi'])->whereNumber('contribuyente')->name('cfdi');
        Route::get('contribuyentes/{contribuyente}/polizas', [$api, 'polizas'])->whereNumber('contribuyente')->name('polizas');
        Route::get('contribuyentes/{contribuyente}/catalogo', [$api, 'catalogo'])->whereNumber('contribuyente')->name('catalogo');
        Route::get('contribuyentes/{contribuyente}/balanza', [$api, 'balanza'])->whereNumber('contribuyente')->name('balanza');
        Route::get('contribuyentes/{contribuyente}/impuestos', [$api, 'impuestos'])->whereNumber('contribuyente')->name('impuestos');
        Route::get('contribuyentes/{contribuyente}/reportes/{reporte}', [$api, 'reporte'])->whereNumber('contribuyente')
            ->whereIn('reporte', \App\Http\Controllers\Api\DespachoApiController::REPORTES)->name('reporte');

        Route::post('contribuyentes/{contribuyente}/cfdi', [$api, 'subirCfdi'])->whereNumber('contribuyente')
            ->middleware(['despacho.token:escribir', 'throttle:30,1'])->name('cfdi.store');
        Route::get('pendientes', [$api, 'pendientes'])->name('pendientes');
        Route::post('contribuyentes/{contribuyente}/cfdi/{cfdi}/cuenta', [$api, 'asignarCuenta'])->whereNumber(['contribuyente', 'cfdi'])
            ->middleware(['despacho.token:escribir', 'throttle:120,1'])->name('cfdi.cuenta');
        Route::post('contribuyentes/{contribuyente}/contabilizar', [$api, 'contabilizar'])->whereNumber('contribuyente')
            ->middleware(['despacho.token:escribir', 'throttle:30,1'])->name('contabilizar');

        // MCP del despacho (Claude): mismas herramientas que esta API, con el mismo token o por OAuth
        Route::post('mcp', \App\Http\Controllers\Api\McpController::class)->defaults('herramientas', \App\Mcp\HerramientasDespacho::class)
            ->middleware('throttle:240,1')->name('mcp');
        Route::get('mcp', [\App\Http\Controllers\Api\McpController::class, 'sinFlujo']);
    });

Route::middleware('throttle:20,1')->prefix('oauth')->name('oauth.')->group(function () {
    Route::post('register', [\App\Http\Controllers\OAuthController::class, 'registrar'])->name('registrar');
    Route::post('token', [\App\Http\Controllers\OAuthController::class, 'token'])->name('token');
});

// Webhook de WhatsApp (API Cloud de Meta). Sin sesión: lo autentica la firma
// de cada mensaje con el secreto de la app de la cuenta.
Route::middleware('throttle:240,1')->prefix('whatsapp')->group(function () {
    Route::get('webhook', [\App\Http\Controllers\WhatsAppWebhookController::class, 'verificar']);
    Route::post('webhook', [\App\Http\Controllers\WhatsAppWebhookController::class, 'recibir'])->name('api.whatsapp.webhook');
});

// Webhook de Stripe (suscripciones del ERP). Sin sesión: lo autentica la firma.
Route::post('stripe/webhook', \App\Http\Controllers\StripeWebhookController::class)->middleware('throttle:120,1')->name('api.stripe.webhook');
