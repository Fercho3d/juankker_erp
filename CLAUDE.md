# Antigravity & Opus Optimization Rules

## Reasoning Controls (Token Saving)
- **Adaptive Thinking:** Use `effort: low` for routine tasks (refactoring, documentation, CSS, standard Laravel controllers/migrations).
- **Thinking Budget:** Do not exceed 500 words of reasoning for tasks involving < 3 files.
- **Direct Action:** If the solution is obvious, skip the "Implementation Plan" artifact and go straight to the code diff.

## Context Management (PHP/Laravel Specifics)
- **Focused Scoping:** Only analyze files explicitly requested or directly related to the current bug/feature. 
- **Migration Policy:** Do not read the entire `database/migrations` folder unless database schema changes are required. Use `php artisan model:show [Model]` if you need table structure.
- **Vendor Exclusion:** Never index or read the `vendor/` or `node_modules/` directories.
- **Route Pruning:** Use `php artisan route:list` sparingly; only look at relevant route files.

## Antigravity Agent Rules
- **Lazy Loading:** Do not use `grep` or `find` on the whole project. Target specific directories (`app/`, `resources/`, `routes/`).
- **One-Shot Execution:** Try to batch terminal commands. Instead of 3 separate commands, run `composer install && php artisan migrate && npm run dev`.
- **Artifact Control:** Only generate a `Task List` for features that require more than 5 distinct steps.

## Coding Style & Standards
- Follow PSR-12 and Laravel's latest conventions.
- Keep methods lean. If a method exceeds 20 lines, suggest a refactor instead of just adding more code.
## Arquitectura del proyecto

ERP SaaS multi-tenant en Laravel 10. Todo dato de negocio cuelga de
`organization_id`; el scope de tenant se aplica en cada consulta, no por
middleware global.

**Aislamiento entre empresas:** como el filtro es manual, cada consulta tiene
que acordarse sola. Reglas: todo `find`/listado filtra por `organization_id`
(las variantes también la tienen, se llena sola desde su producto); toda regla
`exists`/`unique` va con `->where('organization_id', …)`; nunca se consultan
modelos desde una vista; y el error crudo de una excepción va al log, no a la
pantalla. `tests/Feature/AislamientoEntreEmpresasTest.php` ataca desde otra
empresa cada ruta con parámetro, los listados y los IDs de los formularios. Si
agregas una ruta con un parámetro nuevo, la prueba falla hasta que le des un
blanco en `prepararBlancos()`: es a propósito. Los planes (`plans.modules`) definen qué módulos ve cada
organización, y las rutas se protegen con `premium:<modulo>`.

### Módulo CRM

- **Modelos:** `CrmStage` (etapas del embudo, se siembran solas por organización),
  `Lead` (prospecto y oportunidad en una sola entidad), `CrmActivity` (bitácora
  y agenda a la vez).
- **Pantallas:** `/crm` pendientes del día, `/crm/tablero` Kanban,
  `/crm/leads/{id}` ficha con bitácora, `/crm/importar` alta masiva.
- **API:** `/api/crm/*` con tokens de Sanctum. Genera uno con
  `php artisan crm:token <correo>`; con `--solo-lectura` el token consulta pero
  las rutas de cambios (middleware `crm.escritura`) lo rechazan.
- **MCP del ERP:** `POST /api/mcp` (JSON-RPC, HTTP sin SSE ni sesión, mismo token).
  `App\Mcp\HerramientasCrm` sirve las del CRM (cada una llama al método de la
  API que ya existe, así que hereda el alcance por organización y `visiblesPara`)
  y las del resto del ERP de `App\Mcp\HerramientasNegocio` (tablero con
  `DashboardController::datos`, ventas, productos, existencias, clientes —alta con
  `ClientController::store`—, proveedores y facturas emitidas, nunca timbra ni
  cancela). **Cada herramienta lleva su `modulo`** y sólo aparece y corre si
  `HerramientasCrm::disponible()`: el plan lo trae, el perfil lo tiene y la cuenta
  está al corriente (por eso la ruta ya no pide `acceso:crm`). Un módulo nuevo del
  ERP debe sumar aquí sus herramientas. Sólo `enviar_borrador` manda un correo.
  `/claude` (menú Cuenta, `ClaudeConectorController`) muestra la dirección de cada
  conector que su plan permite, lo que hará y "Desconectar Claude". Pruebas en
  `CrmMcpTest.php` y `McpErpTest.php`.
- **OAuth del MCP** (para Claude web/escritorio/celular como conector
  personalizado): `App\Support\OAuth\ServidorOAuth` con registro dinámico
  (`/api/oauth/register`, sólo redirecciones a claude.ai/claude.com o localhost),
  pantalla de permiso en `/oauth/authorize` (sesión del ERP), PKCE S256 y
  `/api/oauth/token`. El token de acceso es uno de Sanctum que caduca
  (`crm.mcp.oauth`), nombrado `oauth:<cliente>`; el refresco rota y borra el
  anterior. El 401 de `/api/mcp` lleva `WWW-Authenticate` con los metadatos
  (`/.well-known/oauth-protected-resource`). `crm:oauth-revocar <correo>`
  desconecta a Claude de una cuenta.
- **Prospección:** `denue:prospectar` (API del INEGI, requiere `DENUE_TOKEN`) y
  `denue:csv` (archivos descargados, sin token). `denue:municipio <estado> <municipio>`
  trae un municipio entero por la API (por área y estrato) y lo pasa por `denue:csv`.
  Fuera de Aguascalientes (`Lead::MUNICIPIOS_LOCALES`) los correos no prometen
  atención "aquí mismo" (`:cerca`, `:atencion`), y la campaña de software escribe
  primero a los locales.
- **Volumen:** el tablero y `CrmController::resumen` no cargan todos los leads:
  totales por SQL y sólo `TOPE_POR_LISTA` tarjetas por columna.
- `Lead.client_id` enlaza al `Client` del ERP cuando el prospecto se gana.
- **Campañas:** `config/crm.php` → `campanas`. Cada una tiene público (`con_web`
  o `sin_web`, ver `Lead::conPresenciaWeb`/`sinPresenciaWeb`), cupo diario, textos
  por sector y su propio seguimiento. `crm_borradores.campana` guarda con cuál salió
  el primer correo (vacío = `software`, la original) y `App\Support\Campanas` arma
  los textos. Una campaña con `por_dia` en 0 ya no escribe a nadie nuevo, pero su
  seguimiento sigue saliendo. Público `todos` no filtra por web; `giros` /
  `excluir_giros` segmentan por el giro del DENUE: `transporte_carga` y
  `agentes_carga` (ofertas de CargoSuite) se llevan esos giros y las genéricas
  ya no les escriben. `despachos` (giro `contabilidad`, 10 al día desde
  9/12/2026, `CRM_DESPACHOS_POR_DIA`) vende los planes del despacho: en el DENUE
  no traen sector, así que su lista es `'*'` (cualquier sector) y `:precio`
  sale del plan de `plan` (precio de hoy y fecha de la oferta sólo si sigue).
- **Lectura del buzón** (`crm:leer-respuestas`, cada 10 min): conexión con
  límite de 20 s y 3 intentos; si el buzón no contesta sólo avisa, y lo reporta
  como error si lleva más de 2 horas sin leer (cada vuelta revisa los últimos
  días, así que no se pierden respuestas).
- **Secuencia de correo:** `crm:enviar-diario` manda el primer correo (09:30
  `software`/`whatsapp`; 10:15 `pagina_web`, con `--campana=`);
  `crm:seguimiento` (09:45) el segundo a los 3 días y el tercero a los 7, en el
  mismo hilo (`crm_borradores.toque`, `message_id`, `responde_a`). Se detiene si
  el prospecto contesta, cambia de etapa o alguien registra una actividad.
  Ambos comparten el tope `CRM_ENVIOS_POR_DIA` y mandan un resumen al buzón
  de la empresa; no se manda copia de cada correo (gasta cupo), el texto
  completo queda en la bitácora del prospecto. `--simular` no manda nada.
  Antes del primer correo, `CorreoEntregable::motivo` descarta errores de dedo de
  los proveedores comunes (hptmail.com) y dominios sin MX: deja una nota en la
  bitácora (y con ella ya no vuelve a salir). En pruebas, `CorreoEntregable::$dns`.
- **WhatsApp con IA** (`/crm/whatsapp`), **apagado** con `WHATSAPP_IA_ACTIVO` hasta
  tener la llave de Anthropic (sin él no hay menú ni pantalla y no se anuncia): asistente que contesta el WhatsApp de
  cada empresa con Claude (`App\Support\WhatsApp\Asistente`, modelo en
  `services.whatsapp.modelo`). Sabe lo que la empresa escribió de su negocio y,
  si tiene productos, busca precios y existencias; `pasar_a_persona` lo pausa,
  deja al cliente como lead (origen WhatsApp) y avisa por correo. Webhook
  `/api/whatsapp/webhook` (API Cloud de Meta): cada mensaje se enruta por
  `phone_number_id` y se acepta sólo con la firma del secreto de esa cuenta;
  token y secreto van cifrados en `whatsapp_cuentas`. La pantalla trae un
  simulador (conversación `prueba:<usuario>`) que no manda nada a Meta. Topes
  diarios por cliente y por empresa en `services.whatsapp`.
- **Llamadas:** apagadas por decisión comercial (`crm.llamadas.activas`, env
  `CRM_LLAMADAS`): todo va por correo y sólo se llama a quien ya confirmó una
  reunión, agendado a mano. Encendidas, al primer correo sólo se agenda "Llamar si no contestó el
  correo" a quien cumple `crm.llamadas` (`Lead::paraLlamar`: local, con
  teléfono, giro y tamaño), 10 días hábiles después, en los huecos de
  `AgendaDeLlamadas` (mar/mié/vie desde las 11, 10 por semana).
  `crm:depurar-llamadas` reparte las vencidas que valen la pena y quita las
  demás; `crm:reclasificar-respuestas` corrige respuestas viejas mal marcadas.

### Suscripciones con Stripe

- **Precios con IVA incluido** (desde 8/12/2026; en México el precio al público es
  el total): `plans.price`/`precio_*` y `services.pac.paquete.precio` ya traen el
  IVA, se publican así ("IVA incluido", nunca "+ IVA") y Stripe cobra ese número;
  `CobroStripe::desglose()` saca el subtotal. Precios de la competencia en la
  portada, también con IVA.
- `App\Support\Cobro\CobroStripe`: Checkout (modo suscripción) con `price_data`
  sacado de `plans` (ya con IVA, `services.stripe.iva`), así que no hay precios dados
  de alta en Stripe; cambio de plan sobre la misma suscripción (sube con
  prorrateo inmediato, baja sin prorrateo) y portal de Stripe para tarjeta,
  facturas y cancelación. `sincronizar()` es lo único que escribe el estado
  (`stripe_subscription_id`, `subscription_status` active/past_due/free,
  `subscription_ends_at` del periodo del *item*, `cancel_at_period_end`) y es
  idempotente.
- Webhook `POST /api/stripe/webhook` (firma con `STRIPE_WEBHOOK_SECRET`):
  `customer.subscription.*`, `checkout.session.completed`, `invoice.paid` y
  `invoice.payment_failed`. `past_due` conserva el acceso `gracia_dias`.
- Sin Stripe configurado, en producción no se activa ningún plan de pago; fuera
  de producción se activa sin cobro para desarrollo y pruebas.
- `php artisan stripe:configurar` pide las llaves ocultas, crea el webhook y la
  configuración del portal en la cuenta y escribe el `.env`. Pruebas en
  `tests/Feature/StripeSuscripcionTest.php`.
- `scripts/desplegar.sh` corre `composer install --no-dev` cuando cambia
  `composer.lock`.

- **Prueba sólo del Básico** (`Organization::PLAN_PRUEBA`): el registro normal
  da 14 días del Básico; Profesional, Enterprise y Facturación se pagan desde el
  inicio: sus botones llevan a `/register?plan=<clave>` y, al verificar el
  correo, `AuthController` manda directo a `subscription.upgrade` de ese plan.
- **Sin plan gratis** (desde 2/12/2026; el plan `gratis` está inactivo): al vencer
  la prueba, al cancelar o si Stripe termina la suscripción, la cuenta queda
  `cancelled` (en pausa, con su información) y `TenantMiddleware` la manda a
  `/precios`. `Organization::terminarSuscripcion()` decide; si se reactiva el
  plan gratis en `/superadmin/planes`, vuelve a pasar al gratuito.
- **Anual = 11 mensualidades** (`Plan::MESES_ANUAL`, un mes gratis, desde 9/12/2026):
  `precio_anual` = `price` × 11 y `precio_anual_regular` = `precio_regular` × 11, o
  sea, el mes gratis va además del descuento de lanzamiento. Se anuncia en cada
  plan ("o $… al año · 1 mes gratis") de la portada y `/precios`. Si cambias un
  precio en `/superadmin/planes`, cambia también su anual (`PlanesCrecientesTest`
  lo revisa).
- **Cotizaciones** (`/cotizar?tipo=desarrollo|servidor`, `CotizacionController`):
  desarrollo a la medida y servidor dedicado se piden con formulario y Turnstile,
  nunca con mailto. Quedan en `solicitudes_cotizacion`, llegan a `legal.correo`
  (responder le llega al solicitante) y se ven en `/superadmin/cotizaciones`. No se
  le manda nada al correo que escriben (un formulario abierto no debe mandar
  correos a terceros) ni se crean como prospectos (las campañas les escribirían).
  Prueba en `CotizacionTest.php`.
- **Oferta de lanzamiento** (`config/planes.php`, env `OFERTA_LANZAMIENTO_HASTA`,
  hoy 31/12/2026): hasta ese día, y a las empresas registradas a más tardar ese día aunque contraten después (`Plan::precioDeLanzamientoPara($org)`), se cobra `price`/`precio_anual`; desde el
  siguiente, `precio_regular`/`precio_anual_regular` (lo decide
  `Plan::precioMensual()`/`precioAnual()`, que usa `CobroStripe::montos`). La
  portada, `/precios` y `/suscripcion` muestran el regular tachado sólo mientras
  la oferta es real. Quien contrató en la oferta conserva el precio (Stripe
  renueva con el precio de su suscripción); los términos lo dicen. Pruebas en
  `tests/Feature/OfertaLanzamientoTest.php`.

### Bóveda de secretos (e.firma, CSD, PAC)

- `App\Support\Boveda` cifra con XChaCha20-Poly1305 (libsodium) y una llave
  **propia, fuera del proyecto**: `/etc/erp-boveda/llave` (`config/boveda.php`,
  env `BOVEDA_LLAVE`), root:www-data 0440, 32 bytes en base64. No está en `.env`,
  ni en git, ni en los respaldos del despliegue: un volcado de la base o una
  copia del código no abren nada. En producción, sin ese archivo no se guarda
  ni se lee ningún secreto; fuera de producción se deriva de APP_KEY.
- Cada valor va atado a su campo (`tabla.campo` como dato asociado): copiado a
  otro campo o alterado, no abre. Formato `bv1.<id de llave>.<base64>`.
- Cast `App\Casts\EnBoveda`: lo usan `SatCredencial` (`cer`, `llave`,
  `key_password_encrypted`) y `PacCuenta` (usuario, secreto y CSD). Lee todavía
  lo viejo cifrado con APP_KEY. La e.firma ya **no** se guarda en disco.
- Si la llave se pierde, las empresas vuelven a subir su e.firma/CSD; nada más.
- La descarga masiva del SAT (`sat.*`) es desde Profesional: `premium:finanzas`.
- Contraseñas de e.firma/CSD nunca a la sesión (`Handler::$dontFlash`) ni el
  error crudo a la pantalla (`AvisoSat` para lo que sí se puede mostrar).
  Pruebas en `tests/Feature/EfirmaSeguraTest.php`.
- **Verificación en dos pasos** (TOTP, `App\Support\Totp`, `/seguridad/dos-pasos`):
  secreto en `users.dos_pasos_secreto` (bóveda); un código usado no se repite
  (`dos_pasos_paso`); 5 intentos cada 5 min. Activa, el login pide el código
  (`InicioDeSesion::pedirCodigo` → `/login/dos-pasos`). Perdió el celular:
  `php artisan dos-pasos:quitar <correo>` (borra también su e.firma).
- **Entrar con un código al correo** (`LoginCodigoController`, `/login/codigo`):
  6 dígitos (`CodigoAccesoMail`), 10 min, sólo en la sesión que lo pidió (hash
  HMAC con APP_KEY), 5 intentos por código; 3 códigos por correo cada 15 min y
  10 por IP cada hora, con Turnstile. Los fallos cuentan en `LoginThrottle`.
  Pedirlo no revela si el correo existe. Con dos pasos activos pide también el
  de la app (`InicioDeSesion`). Entrar así marca el correo como verificado.
  Pruebas en `tests/Feature/LoginCodigoTest.php`.
- **Panel de superadmin** (`layouts.superadmin`, `/superadmin`): el superadmin
  entra directo a su panel (`User::inicio()`); fuera de él sólo usa su cuenta
  (`TenantMiddleware::SUPERADMIN`: perfil, dos pasos, preferencias), lo demás
  lo manda al panel. Para ver el ERP de una empresa usa "Entrar como" (no a
  superadmins ni a inactivos); una franja (`partials.viendo-como`) lleva de
  vuelta por `superadmin.stop-impersonating`, que está fuera del grupo
  `superadmin` porque la llama el usuario que se está viendo.
  `SuperadminCuentasController`: usuarios de todas las empresas (buscar,
  editar nombre/correo —avisa al correo anterior—, activar/desactivar, enlace
  de contraseña, quitar dos pasos —como `dos-pasos:quitar`, borra la e.firma y
  avisa—), datos y acceso de la empresa (`is_active`) y titular. Nunca actúa
  sobre otro superadmin; cada acción queda en el `AuditLog` de la empresa
  afectada. Pruebas en `tests/Feature/SuperadminCuentasTest.php`.
  Su inicio (`SuperadminController::dashboard`) trae ingreso mensual
  estimado, altas por mes, uso diario (logins del `AuditLog`), por plan y
  estado, pruebas por vencer y empresas más activas (Chart.js por CDN).
- **Tablero de inicio del ERP** (`DashboardController`, `/inicio`, "Inicio" en
  el menú): ventas (hoy, mes vs. el mismo tramo del mes pasado, ticket, 30
  días, lo más vendido), existencias bajas, CRM (pendientes, embudo por
  etapa), facturado del mes, clientes y despacho. Cada sección sólo se
  calcula si el perfil tiene el módulo y el plan lo incluye. Es la pantalla
  de entrada de quien tiene algún módulo de `User::EN_EL_TABLERO`. Los cortes
  de "hoy"/"mes" van en hora de México (`DashboardController::ZONA`; la app
  guarda en UTC). Pruebas en `tests/Feature/DashboardTest.php`.
- **INPC automático** (`App\Support\Contable\Inpc`, `inpc:traer`, diario
  11:00): los históricos siguen en `config/inpc.php`; los nuevos se bajan del
  DOF (notas del día en `sidof…/dof/sidof/notas/{dd-mm-aaaa}`, la de título
  exacto "Índice nacional de precios al consumidor.", texto en
  `…/notas/nota/{id}`) a la tabla `inpc`. Se revisa que el índice del mes
  anterior que trae la nota coincida con el nuestro. Usa siempre
  `Inpc::todos()`/`Inpc::ultimo()`, nunca `config('inpc')`. Si al día 20 no
  apareció, deja aviso en el log. Pruebas en `tests/Feature/InpcTraerTest.php`.
- **App instalable (PWA)**: `public/manifest.json`, íconos en `public/pwa/`
  (no `public/app/`: chocaría con la ruta `/app`), `public/sw.js` y
  `public/offline.html`; `partials.pwa` en el `<head>` de `layouts.app` y
  `layouts.superadmin`. Arranca en `/app` (cada quien a su `inicio()`, sin
  sesión al login). El service worker sólo guarda estáticos (`/css`, `/js`,
  `/pwa`) y el aviso sin conexión; las pantallas nunca. Si cambias estáticos
  de forma que deba invalidarse lo guardado, sube `VERSION` en `sw.js`.
  Botones `[data-instalar]` (menú del usuario, barra de visitantes, panel de
  superadmin). Pruebas en `tests/Feature/AppInstalableTest.php`.
- **La e.firma** (`EfirmaProtegida`, alias `efirma`, en todas las rutas `sat.*`):
  exige dos pasos activos y confirmación (código + Turnstile estricto) de hace
  menos de 15 min; nunca "entrando como" el cliente. Guardarla exige el permiso
  expreso (`acepto_resguardo`, con fecha e IP) y cada alta o baja se avisa por
  correo (`AvisoSeguridad`). Pruebas en `tests/Feature/DosPasosTest.php`.
- Captcha: `php artisan captcha:configurar` pide las llaves de Turnstile. Sin
  ellas el captcha no corre (ni en el login).

### Facturación CFDI 4.0 (módulo `cfdi`)

- **Es un adicional, no un plan** (desde 2/12/2026; el plan `facturacion` está
  inactivo): todos los planes traen el módulo para pedirla, y la activación
  (`CfdiActivacionController`) muestra el paquete (`services.pac.paquete`: 3,001
  timbres, $5,899 al año con IVA) y lo cobra con un Checkout de pago único
  (`CobroStripe::checkoutPaquete`). El pago lo registra
  `registrarPagoPaquete()` (webhook `checkout.session.completed` en modo
  `payment` o el regreso a `/cfdi/activar/pagado`), que marca `pagada_at` y
  avisa a soporte una sola vez. Fuera de producción sin Stripe se da por pagada.

- El plan da el módulo (`premium:cfdi`, `acceso:cfdi`, rutas `/cfdi`); **timbrar y
  cancelar** exigen además la cuenta con el PAC (`pac_cuentas`, una por
  empresa) que habilita el superadmin en `/superadmin/organizaciones/{org}/timbrado`,
  porque cada RFC se contrata aparte con el PAC. Middleware `pac:timbrar`
  (activa, vigente y con saldo) y `pac:cancelar` (sólo activa).
- `App\Support\Pac`: `ProveedorPac` (interfaz), `DinvboxPac` (Dinvbox =
  Facturación Moderna, SOAP `requestTimbrarCFDI`/`requestCancelarCFDI`, igual que
  FregoLaravel; modo TXT con `LayoutDinvbox`, el PAC sella con el CSD que tiene
  del RFC; en `pruebas` usa la cuenta demo pública, en `produccion` las
  credenciales de la empresa; la cancelación queda `cancelacion_pendiente` y la
  confirma `ConsultaSat` —consulta pública del SAT— con el botón "Consultar en
  el SAT" o `cfdi:revisar-cancelaciones` cada hora), `FakePac`
  (desarrollo y pruebas; `PAC_DRIVER=fake`), `Pac::para()` elige el driver,
  `ComprobanteCfdi` arma y valida el CFDI 4.0 sin sello, `Timbrado` bloquea la
  cuenta mientras timbra (folio y saldo sin carreras), guarda XML y PDF en
  `storage/app/cfdi/{org}/{uuid}.*`, descuenta el timbre y avisa por correo al
  80% y 95% (`services.pac.alertas`, una vez por paquete).
- Los CFDI emitidos reutilizan `Factura` con `origen = erp` y `organization_id`
  (`Factura::emitidasDe`); los de contabilidad son `origen = sat` y siguen por
  usuario. Credenciales y CSD van cifrados; el CSD se valida con
  `phpcfdi/credentials` (que sea de sello y del mismo RFC).
- **Solicitud de activación** (`/cfdi/activar`, `pac_solicitudes`): la empresa
  manda RFC, razón social, correo, teléfono y encargado (lo que pide Dinvbox para
  dar de alta al cliente); soporte (`legal.correo`) recibe el correo, la ve en
  `/superadmin/timbrado/solicitudes` y al guardar la cuenta con "Timbrado
  habilitado" se cierra y se le avisa al cliente (`FacturacionActivadaMail`).
- Dinvbox en `pruebas`: el demo tiene el certificado vencido y un cifrado viejo,
  así que ahí no se verifica TLS (autorizado por el dueño; producción siempre
  verifica). Su servidor de pruebas además responde un fault `WSDL` propio.
- Planes `solo_anual` (Facturación): sólo ciclo anual en la contratación y en
  `CobroStripe`; se edita en `/superadmin/planes`.
- Pruebas: `tests/Feature/CfdiTimbradoTest.php`. Las pruebas corren sobre la base
  de desarrollo: usa `DatabaseTransactions`, nunca `RefreshDatabase`.

Al agregar un módulo nuevo: dale su clave en `plans.modules` y en
`Role::MODULOS`, protege sus rutas con `premium:<clave>` **y** `acceso:<clave>`, y
agrega el enlace al arreglo `$nav` de `layouts/app.blade.php` con esa misma clave.

### Despacho contable (módulo de plan `despacho`)

- Para despachos que llevan la contabilidad de varios RFC. Rutas `/despacho`
  (`premium:despacho` + `acceso:contabilidad`). Planes (desde 8/12/2026, ver
  `docs/analisis-precios.md`): `despacho_inicial` ($899/$1,149, 2 usuarios, 15
  RFC) y `despacho` ($1,699/$2,299, 10 usuarios, RFC ilimitados), sin prueba,
  módulos `despacho`, `crm`, `clientes` y `cfdi`; Emprendedor ($799/$1,149, 8
  usuarios, 2,500 productos, 10 GB) y Profesional (1 RFC, su propia empresa) y Enterprise
  (10 RFC) también traen `despacho`. **Los límites crecen de plan a plan**
  (usuarios, sucursales, productos, GB): un plan más caro nunca trae menos que uno
  más barato. La portada dice "todo en uno desde el plan
  …" con el primer plan del negocio que trae `crm`, `despacho` y `finanzas`
  (`$planTodo`). El tope es
  `plans.max_rfc` (null = sin tope), se lee vivo del plan
  (`Organization::topeRfc()`) y lo revisa `DespachoController::store`; al
  llegar, el alta se cambia por la liga a cambiar de plan. La portada y
  `/precios` separan los planes cuya clave empieza con `despacho`
  (`#planes-despacho`). Se editan en `/superadmin/planes`. Prueba en
  `DespachoTopeRfcTest.php`.
- Cada RFC es un `Contribuyente` con su catálogo (`CuentaContable`, plantilla en
  `App\Support\Contable\Catalogo::PLANTILLA` con el código agrupador oficial de
  `resources/data/codigo_agrupador_sat.json`), sus `CfdiContable`, `Poliza` y
  `ReglaContable`. Todo se busca a través del contribuyente de la organización
  (`DespachoController::contribuyente()`); nada se consulta por ID suelto.
- `ImportadorCfdi` mete XML/ZIP o lo de la Descarga SAT del usuario;
  `Contabilizador` arma la póliza (asientos en `docs/modulo-contable.md`) o lo deja
  pendiente con motivo; el contador elige la cuenta y puede "recordar" una regla.
- `ExportadorContpaqi`: TXT de columnas fijas (P/M1/AD, Windows-1252, CRLF). El
  layout viene de un proyecto público probado con CONTPAQi 18.5; no lo cambies
  sin un archivo real de CONTPAQi que lo respalde.
- Saldos iniciales (`SaldosIniciales`, póliza origen `apertura`) y cierre
  (`Cierre`: periodo 13 contra 305, traspaso a 304 el 1 de enero). La balanza
  clasifica por ejercicio/periodo, no por fecha, y la apertura siempre es saldo
  inicial. Las cuentas del cierre y de cada asiento automático son roles del
  catálogo (`Catalogo::ROLES`, `asignarRoles`).
- Pestaña SAT: `ContabilidadElectronica` (XML 1.3 de catálogo, balanza y pólizas,
  ZIP con nombre del SAT, sin sello; cada XML pasa por `validar()` contra los XSD
  oficiales en `resources/data/xsd/ContabilidadE_1_3`, con `schemaLocation` local
  y `LIBXML_NONET`, y si no pasa no se entrega) y `Diot` (papel de trabajo por proveedor,
  flujo de efectivo, desglose de IVA por tasa en `cfdis_contables.impuestos`).
  TXT de la DIOT (`Diot::txt`, 54 campos, sólo ejercicios 2025+) hecho con el
  instructivo oficial en `docs/sat/DIOT_instructivo_carga_masiva_2025.pdf`: si
  cambias el orden de los campos, compáralo contra ese PDF (sección 3).
- Descarga masiva por contribuyente (`DescargaSat`, `/despacho/{c}/descarga-sat`):
  e.firma propia de cada RFC en `contribuyente_efirmas` (bóveda; tiene que ser
  del mismo RFC; consentimiento y aviso por correo). Todas sus rutas van con
  `efirma`; la confirmación (`sat.confirmar`, ya fuera de `premium:finanzas`)
  regresa a la página que la pidió. En pruebas el SAT se simula con
  `DescargaSat::$fabrica`.
- Migración desde CONTPAQi (`ImportadorContpaqi`, tarjeta en el catálogo): XML de
  contabilidad electrónica 1.1/1.3. Catálogo → cuentas; una sola balanza (la del
  mes anterior a las primeras pólizas, o la última) → saldos iniciales; pólizas →
  origen `importada`. Un CFDI cuyo UUID ya está en una póliza entra contabilizado
  y ligado a ella (`ImportadorCfdi::xml`), para no duplicar asientos.
- Respaldo .bak de CONTPAQi (`MigracionContpaqi`, `DespachoContpaqiBakController`,
  tarjeta en el catálogo): el despacho lo sube en partes de 5 MB (el servidor
  acepta poco por petición; tope 2 GB) a `storage/app/contpaqi/{org}/{id}.respaldo`
  con su autorización; llega un correo a `legal.correo` y soporte lo lleva en
  `/superadmin/contpaqi` (descarga y cambios van al `AuditLog` de la empresa;
  terminada o rechazada avisa al despacho). La migración la hace soporte a
  mano: `contpaqi:respaldo <id>` y `docs/contpaqi-bak.md` (aún sin un archivo
  real). `contpaqi:limpiar` (04:30) borra el archivo a los 30 días de cerrar.
  Prueba en `DespachoContpaqiBakTest.php`.
- Reportes (pestaña `reportes`, `App\Support\Contable\Estados`): estado de
  resultados (acumulado o del mes; sin la póliza de cierre), balance general
  (mayores de la `Balanza`; lo que quede en cuentas 4–7 entra como resultado del
  ejercicio dentro del capital), auxiliar de una cuenta con sus subcuentas y
  saldo corrido, libro diario y libro mayor (mes por mes, de la `Balanza`). Se
  imprimen con `window.print()`: lo que no va en papel lleva `print:hidden` y
  `dark.css` es `media="screen"` para que el papel salga en claro. Agrupa por el primer dígito del código agrupador; las llaves
  `'4'`, `'5'`… se vuelven enteras en PHP, compáralas con `(string)`. Excel en
  `despacho.exportar.reporte` (CSV, sin el tope de 3,000 de la pantalla).
- Conciliación bancaria (pestaña `bancos`, `ConciliacionBancaria`,
  `DespachoBancosController`): renglones en `movimientos_bancarios` (huella para
  no duplicar), saldo del estado de cuenta por mes en `saldos_bancarios`, y la
  liga del lado contable en `poliza_movimientos.movimiento_bancario_id` (varios
  movimientos pueden explicar un renglón). Apertura, cierre y traspaso no cuentan
  como dinero del banco. Se concilia desde el mes del primer estado de cuenta.
- Papel de trabajo de ISR e IVA (pestaña `impuestos`, `PapelTrabajo`): sale de los
  CFDI contabilizados (mes = periodo de su póliza), no de las pólizas manuales.
  Flujo para IVA y personas físicas; devengado para PM 601. Datos que no vienen
  en los CFDI (coeficiente, pérdidas, saldo a favor de IVA inicial, deducción
  ciega) en `contribuyentes.parametros_fiscales` por ejercicio. Tarifas del art.
  96 en `App\Services\DeclaracionSat::TARIFAS`: agrega la de cada año que el SAT
  la actualice (Anexo 8 de la RMF).
- Cartera (Reportes → Cartera, `Cartera`): saldo de cada factura PPD menos lo que
  le aplican los complementos de pago (cada `DoctoRelacionado`) y las notas de
  crédito con relación 01, guardado en `cfdi_documentos_relacionados` al importar
  (`Cartera::leer`); lo subido antes se lee una vez (`relacionados_leidos`). Una
  nota con varias facturas se reparte de la más antigua a la más nueva. Las PUE
  se dan por pagadas; antigüedad por días desde la factura (el CFDI no trae
  vencimiento) y comparación con el saldo del rol `clientes`/`proveedores`.
- Nómina (`PolizaNomina`, desde `Contabilizador`): cada recibo N que emitió el
  contribuyente se suma a la póliza E de su periodo (origen `nomina`; misma
  fecha de pago y concepto "Nómina del … al …"), con UUID y RFC del trabajador
  en cada movimiento. Cuentas por código agrupador (`Catalogo::porAgrupador`
  abre la subcuenta oficial si falta). Los recibos N recibidos (el
  contribuyente es el trabajador) se ignoran. Los que entraron antes de esto
  quedaron ignorados: el botón "Contabilizar n recibos de nómina"
  (`despacho.nomina`) los pasa, con confirmación porque podría duplicar una
  nómina registrada a mano. El resumen (gravado, exento, ISR) queda en
  `impuestos.nomina` para el `PapelTrabajo`.
- Bitácora (`BitacoraDespacho`, alias `bitacora` en el grupo `despacho`; tabla
  `bitacora_contable`): todo POST/DELETE con `{contribuyente}` que regresa con
  `status` y sin `errors` se anota con el usuario, la ruta y el mensaje. Las
  rutas nuevas necesitan su nombre en `BitacoraContable::ACCIONES` (y en
  lang/en.json); el mensaje de `status` es el detalle, así que debe decir qué
  pasó. Pestaña `bitacora`, por mes.
- Lista 69-B (`Lista69B`, comando `sat:lista-69b` diario a las 05:30 MX): baja
  `Listado_completo_69-B.csv` de datos abiertos del SAT (blob de Azure, HTTPS;
  la liga vieja de omawww dejó de actualizarse en enero de 2026) y reemplaza
  `sat_lista_69b` en una transacción; si trae menos de 1,000 RFC o no tiene el
  encabezado, falla sin tocar la lista. `sat_listas` guarda "actualizada al".
  Riesgo = Presunto o Definitivo. Si el SAT cambia la liga, está en
  sat.gob.mx/minisitio/DatosAbiertos/contribuyentes_publicados.html.
- Respaldo (`Respaldo`, GET `despacho.respaldo?ejercicio=`): ZIP temporal
  (`deleteFileAfterSend`) con `xml/AAAA-MM/{emitidos,recibidos}/UUID.xml` y CSV
  de catálogo, pólizas, CFDI, bancos, cuotas y bitácora. Es GET, así que lo
  anota a mano en la bitácora (`despacho.respaldo`).
- Cuotas patronales e ISN (`PolizaCuotas`, `CuotaPatronal`, tabla
  `cuotas_patronales`, una por contribuyente y mes): se capturan en la pestaña
  Impuestos (`despacho.cuotas.store`/`.destroy`, `mes` Y-m) del resumen del SUA;
  la base del ISN y lo retenido (216.11, 211.03) se sugieren de los recibos del
  mes. Guardar rehace sus pólizas (origen `cuotas`): D al último día del mes
  (601.26/.28/.27/.29 contra 211.01/.02/.03 y 213.04) y, con fecha de pago, E
  contra bancos. El `PapelTrabajo` las deduce en el mes del pago y avisa si hay
  nómina sin cuotas o cuotas sin pago (612/606). Borrar la póliza deja la
  captura (FK nullOnDelete) para rehacerla.
- Activos fijos (pestaña `activos`, `Depreciacion`, `DespachoActivosController`,
  tabla `activos_fijos`): línea recta con las tasas máximas (`Depreciacion::TIPOS`:
  tasa, cuentas 15x/171.xx/613.xx y tope del art. 36 para automóviles), por meses
  completos de uso; en el mes de la baja se deduce lo pendiente. Fiscal sin INPC
  (el `PapelTrabajo` la resta en 612 y 606 sin deducción ciega); contable con el
  monto completo: "Registrar depreciación" rehace las pólizas D (origen
  `activos`) de enero al mes. `ArmaPolizas` (trait) arma pólizas por código
  agrupador para esto y para `PolizaCuotas`.
- Proporción de IVA (`PapelTrabajo::proporcionIva`): con actos exentos en el mes
  el IVA pagado se acredita en la proporción de actos gravados (16, 8 y 0%) entre
  el total, o con `factor_iva` (art. 5-B) de los datos fiscales del ejercicio; lo
  no acreditable de gastos (no de inversiones) se suma a las deducciones.
  `AjusteIva5A` (art. 5-A LIVA): activos fijos con factura; si la proporción del
  mes difiere más de 0.03 de la del mes en que se acreditó, reintegro o
  acreditamiento adicional (IVA × tasa máxima ÷ 12 × diferencia × INPC de
  `config/inpc.php` + la tabla `inpc`: usa `Inpc::todos()`). Prueba en
  `DespachoAjusteIva5ATest.php`.
- Destino del IVA (`DestinoIva`, art. 5 fr. V): `cfdis_contables.destino_iva`
  (gravados/exentos/indistinto) o, de base, `contribuyentes.destinos_iva`
  (RFC → destino); un complemento de pago toma el de sus facturas si todas
  coinciden. Sólo gravados → completo; sólo exentos → nada (y se deduce si es
  gasto); la proporción sólo a lo indistinto. Con la fija del 5-B no se usa.
  Se marca en la pestaña CFDI (`despacho.cfdi.destino-iva`) si hubo actos
  exentos en el año. Otros ingresos de PM (`PapelTrabajo::otrosIngresos`):
  702/704 de las pólizas, sin las de factura emitida, apertura, cierre ni
  traspaso; 601 suma también la revaluación, 626 PM no. Prueba en
  `DespachoDestinoIvaTest.php`.
- Tablero de pendientes (`/despacho`, `Pendientes`, `DeclaracionDespacho`): por
  cliente, si la declaración del mes a declarar (el anterior; vence el 17 o el
  lunes siguiente, `DeclaracionDespacho::vence`) ya se marcó presentada en la
  pestaña Impuestos (`despacho.declaracion.store`/`.destroy`, guarda el ISR e IVA
  del papel de trabajo) y sus alertas por nivel (alta, media, baja) con liga a la
  pestaña. Una alerta nueva va en `Pendientes`. Resumen por correo los días 10 y
  15 (`despacho:resumen-pendientes`) sólo a quien lo activó
  (`users.resumen_despacho`). Prueba en `DespachoPendientesTest.php`.
- RESICO de personas morales (626 con RFC de 12): `PapelTrabajo` tipo `626M`,
  art. 211 (ingresos cobrados − deducciones pagadas − inversiones − PTU pagada −
  pérdidas, acumulado, × 30%); depreciación con las tasas del art. 209
  (`Depreciacion::TIPOS[..][7]`, `tasaMaxima`) si las inversiones del año no
  pasan de 3 millones. **Reforma DOF 13/11/2026, vigente desde 2027**
  (`docs/sat/LISR-reforma-DOF-13-11-2026.pdf`): duplica las tasas del 209, sube
  el tope de RESICO PM a 50 millones y el de RESICO PF a 5 millones
  (`topesResico`, `tasasResico`). Cambios de tasas o topes van por ejercicio.
- PTU (pestaña `ptu`, `Ptu`): la pagada sale de los recibos (percepción 003,
  `PolizaNomina::resumen` relee el XML de los recibos viejos) más `ptu_otra` de
  los datos fiscales; no es deducción: 612 y 626 PM la restan desde que se paga
  y 601 por octavos de mayo a diciembre (art. 14 fr. II). El reparto usa días y
  sueldo (001) de los recibos régimen 02; `parametros_fiscales` guarda
  `renta_gravable` y `ptu_excluidos`. `PapelTrabajo::guardar()` mezcla, así que
  un formulario no borra los datos de otro.
- Estatus en el SAT (`EstatusCfdi`, `cfdis_contables.estatus_sat`/`estatus_sat_at`):
  `cfdi:estatus-despacho` (03:00 MX, `--limite=2000`) y el botón del mes
  (`despacho.cfdi.estatus`) consultan `ConsultaSat` (en pruebas se reemplaza en
  el contenedor). Pendiente cancelado → ignorado; contabilizado cancelado → aviso,
  fuera del `PapelTrabajo`, `Diot` y `Cartera` (scope `sinCancelar`, úsalo en
  toda suma nueva) y `despacho.cfdi.quitar` borra su póliza si sólo es suya
  (origen `cfdi`).
- Moneda extranjera: el pago (`Contabilizador::pago`) salda al cliente o
  proveedor al tipo de cambio de la factura (`diferenciaCambiaria`, con
  `equivalencia`/`tipo_cambio_pago` del DoctoRelacionado) y manda la diferencia
  de la base a `Catalogo::cambiaria()` (701.01/702.01). `RevaluacionCambiaria`
  revalúa la cartera PPD al cierre del mes con reversa el día 1 (origen
  `revaluar`, tabla `revaluaciones`); `TipoCambio::dof()` trae el dólar del SIDOF
  (`sidof.segob.gob.mx`, sin llave) a `tipos_cambio`. En pruebas, `Http::fake`.
  Bancos en divisas (`BancosDivisas`): `cuentas_contables.moneda` y, en cada
  movimiento de esa cuenta, `importe_me` (positivo, del lado del cargo o abono),
  `moneda` y `tipo_cambio`; la contabilidad sigue en pesos. El `Contabilizador`
  manda el cobro/pago (`MonedaP`) o la PUE en esa moneda a la cuenta de esa
  moneda si hay una sola. Conciliación y saldo del estado de cuenta en divisas
  (`BancosDivisas::importe`); la revaluación incluye esas cuentas (sólo pesos,
  sin `importe_me`; la conciliación ignora el origen `revaluar`) y el flujo la
  pone en el rubro `cambiario`. Prueba en `DespachoBancosDivisasTest.php`.
- Flujo de efectivo y márgenes (Reportes): `FlujoEfectivo` reparte el dinero de
  cada póliza con caja/bancos (agrupador 101/102; apertura, cierre y traspaso no
  cuentan) entre sus contrapartidas por agrupador (`POR_AGRUPADOR`, gana el
  prefijo más largo); IVA y retenciones (`ACOMPANAN`) van con la principal, y el
  total siempre es el dinero real. `Estados::margenes` arma el estado de
  resultados de cada mes. Prueba en `DespachoFlujoMargenesTest.php`. En
  `_reportes` no uses `@php(...)` en línea (rompe los bloques `@php`) ni
  `@json` con expresiones (usa `Js::from`).
- API del despacho (`/api/despacho/*`, `docs/api-despacho.md`): tokens de
  Sanctum creados en Despacho → API (`DespachoApiTokensController`, nombre con
  prefijo `despacho:`) con habilidades **explícitas** `despacho:leer` /
  `despacho:escribir` (`TokenDespacho::puede` no acepta `*`); el CRM y el MCP
  rechazan esos tokens (`sin.token.despacho`). `premium` responde 403 en JSON a
  la API. Alta y baja de tokens avisan por correo y van al `AuditLog`; subir XML
  por la API va a la bitácora. Prueba en `DespachoApiTest.php`. También
  `pendientes`, elegir la cuenta de un CFDI pendiente (por código, con regla)
  y reintentar pendientes. **MCP del despacho** (`/api/despacho/mcp`,
  `App\Mcp\HerramientasDespacho` sobre esos métodos, mismo `McpController`
  que el CRM con `->defaults('herramientas', …)`): con token del despacho o por
  OAuth (alcances `despacho`/`despacho:leer`; `ServidorOAuth::alcancePedido`
  decide por el `resource`; token `despacho:oauth:…`, revocable en Despacho →
  API). Prueba en `DespachoMcpTest.php`.
- Catálogo por giro (`Catalogo::GIROS`, `contribuyentes.giro`): cuentas extra
  del giro sobre la plantilla base (`plantillaDe`); un giro puede mover un rol
  (servicios → 401.19, arrendamiento → 401.22). Se elige al dar de alta el RFC
  o se agrega después (`Catalogo::agregarGiro`, `despacho.catalogo.giro`): sólo
  agrega las que faltan y no toca las que tienen movimientos. Prueba en
  `DespachoGirosTest.php`.
- Centros de costo (`CentroCosto`, `DespachoCentrosController`): uno por código
  y contribuyente; sólo en movimientos de cuentas de resultados
  (`deResultados`). El `Contabilizador` lo pone en el renglón del ingreso o
  gasto (elegido o de la regla). Reporte `centros` en Reportes
  (`Estados::resultadosPorCentro`, columnas `c<id>`, `sin`, `total`).
- Portal del cliente (`/portal`, fuera del grupo `auth`; `PortalController`,
  middleware `portal`): sólo lectura, sin cuenta del ERP. El despacho da acceso
  por correo en la pestaña `portal` (`portal_accesos`, uno por contribuyente y
  correo; `DespachoPortalController`). Se entra con enlace mágico
  (`PortalCliente`: token de 64 caracteres guardado como sha256 en
  `portal_enlaces`, un solo uso, 20 min o 72 h si es invitación; la sesión dura
  12 h y se corta al quitar el acceso). Pedir enlace no revela si el correo
  existe. Ve resultados, balance, impuestos y facturas con los mismos
  `Estados`/`PapelTrabajo` y los parciales `_tabla_resultados`/`_tabla_balance`.
  Pruebas en `tests/Feature/DespachoPortalTest.php`.
- Operación del ERP (`OperacionErp`, `DespachoErpController`): un solo
  contribuyente por organización con `operacion_erp` (si tiene cuenta con el PAC,
  el de ese RFC). "Traer facturas y ventas del ERP" mete las facturas timbradas
  del mes (`Factura` origen `erp`) por `ImportadorCfdi` y hace una póliza I por
  día (origen `erp`) con las ventas cobradas (`sales.completada_at`) que no
  tienen factura; `sales.poliza_id` evita repetirlas y se libera al borrar la
  póliza. Si una venta ya en la póliza del día se factura después, el
  `Contabilizador` liga el CFDI a esa póliza en vez de registrarlo otra vez, y
  el `PapelTrabajo` lo salta (la venta ya cuenta como ingreso de mostrador).
  Costo de lo vendido sólo con los roles `inventario` y `costo_ventas` (la
  plantilla deduce compras en 502, así que por omisión no se asigna). En
  `/despacho`, si ningún RFC está ligado, el alta ofrece "Es mi negocio del
  ERP" (llena RFC y razón social de `pac_cuentas` o el nombre de la empresa y
  lo liga al crearlo, `operacion_erp`) o, si ese RFC ya está, "Ligar con mi
  ERP" (`DespachoController::negocioDelErp`).
- ERP de un cliente (`VinculoErp`, tabla `vinculos_erp`): el despacho invita
  desde la pestaña CFDI (`despacho.erp.invitar`; correo con enlace de 64
  caracteres guardado como sha256, 7 días, 20 invitaciones al día) y el cliente
  acepta en `/mi-contador/conectar/{token}` (`MiContadorController`: sólo con el
  correo invitado, administrador, RFC de su `pac_cuentas` igual al del
  contribuyente si lo tiene, y que su ERP no esté ya conectado). Activo,
  `OperacionErp::origenDe()` trae facturas y ventas de la organización del
  cliente; las pólizas son del despacho. Una organización alimenta a un solo
  contribuyente (`yaConectada`: `sales.poliza_id` es uno). Cualquiera de los
  dos lo termina (`despacho.erp.desligar`, "Mi contador" en el menú del
  cliente) y se avisa por correo; aceptar y terminar van al `AuditLog` del
  cliente. Prueba en `DespachoVinculoErpTest.php`.
- IEPS e impuestos locales (`ImportadorCfdi::desglose`: `ieps`,
  `locales_trasladados`, `locales_retenidos` del complemento implocal; en
  pagos, el IEPS de cada `TrasladoP`). Emitidas: IEPS a 208.02 (PUE) o 209.02
  (PPD; el cobro lo pasa a 208.02), locales trasladados a 213.05 y retenidos al
  contribuyente a gasto 601.58. Recibidas: IEPS y locales trasladados al costo,
  los que retuvo él a 213.05. El IEPS no es ingreso en el `PapelTrabajo`. Los
  CFDI viejos sin esas llaves se releen del XML al contabilizar. Prueba en
  `DespachoOtrosImpuestosTest.php`.
- Cuenta por uso del CFDI (`Contabilizador::cuentaPorOmision`): inversiones
  I01–I08 a la cuenta oficial del activo (`agrupadorDeInversion`, de
  `Depreciacion::TIPOS`); D01–D10 recibidas se apartan (ignorado) sólo si
  `motivo` es null —"Reactivar" deja un motivo para que no se vuelvan a
  apartar—; venta sin IVA con tasa 0 y exento se reparte (`repartir`) entre
  401.04 y 401.07. Prueba en `DespachoUsosCfdiTest.php`.
- Pruebas: `tests/Feature/DespachoContableTest.php` (arma CFDI 4.0 con `cfdi()`),
  `DespachoSaldosCierreTest.php`, `DespachoSatTest.php`, `DespachoDescargaSatTest.php`
  (genera una e.firma autofirmada con `efirma()`) `DespachoContpaqiTest.php`, `DespachoReportesTest.php`, `DespachoConciliacionTest.php`, `DespachoImpuestosTest.php`, `DespachoOperacionErpTest.php`, `DespachoCarteraTest.php`, `DespachoNominaTest.php`, `DespachoPortalTest.php`, `DespachoActivosTest.php`, `DespachoPtuTest.php`, `DespachoEstatusSatTest.php`, `DespachoCentrosCostoTest.php` y `DespachoRevaluacionTest.php`.

### Equipo y perfiles

- **Dispositivos:** cada usuario puede tener la sesión abierta en
  `auth.max_dispositivos` (2, env `AUTH_MAX_DISPOSITIVOS`) navegadores a la vez,
  para que no se comparta la contraseña. `LimitarDispositivos` (grupo `web`)
  registra cada navegador en `sesiones_activas` y, al pasar el tope, borra el que
  lleva más tiempo sin usarse; ese navegador sale al login con aviso y pierde el
  "recordarme". No cuentan el superadmin ni el superadmin "entrando como" alguien.
  Pruebas en `tests/Feature/LimiteDispositivosTest.php`.

- `/equipo`: miembros, invitaciones por correo (`TeamInvitation`, 7 días) y
  perfiles (`Role`) con los módulos marcados. El dueño, el perfil Administrador y
  quien no tiene perfil (usuarios de antes) tienen acceso completo.
- `acceso:<modulo>` manda a su inicio a quien no tenga el módulo (403 en JSON).
  El plan (`premium`) se sigue revisando aparte.
- **CRM:** un perfil ve "todo el embudo" o "sólo sus prospectos". Toda consulta de
  leads que se muestre pasa por `Lead::visiblesPara($user)` y todo acceso a uno
  por `$lead->visiblePara($user)`, **también en la API**. La deduplicación de las
  importaciones sí mira toda la organización, a propósito.
- Las pruebas de `tests/Feature/EquipoTest.php` cuidan todo lo anterior.

### Menú, tema e idiomas

- **Cascarón:** `layouts/app.blade.php` (menú lateral por secciones, barra superior
  y menú de usuario) con estilos propios en `public/css/shell.css` y
  `public/js/shell.js`, sin Tailwind ni compilación. Un módulo nuevo se agrega
  al arreglo `$nav` del layout, con su ícono en `partials/nav-icon`.
- **Facturación y contabilidad** es una sola sección del menú (Resumen,
  Emitir facturas `/cfdi`, Facturas `/facturas`, Descarga SAT, Declaraciones y
  Despacho) y esas pantallas, salvo el despacho, comparten pestañas
  (`partials.tabs-facturacion`, estilos `.subnav` en `shell.css`; en el celular
  `shell.js` deja la activa a la vista). Las facturas timbradas en el ERP salen
  en `/facturas` como "Emitida aquí" y cuentan en el resumen y las
  declaraciones. Una pantalla nueva de esta área va en las dos listas.
- **Tema** claro/oscuro/sistema (`App\Support\Theme`) e **idioma** es/en
  (`App\Support\Locale`), mismo esquema que CargoSuite: se guardan en
  `users.theme`/`users.locale` y en cookie, y los aplica `SetLocale` y
  `partials/theme-script`.
- **Celular:** una tabla que en el celular deba verse como tarjetas lleva
  `tabla-tarjetas` y `data-etiqueta` en sus celdas (`shell.css`). En el despacho
  (`.despacho`), las tablas dentro de `overflow-x-auto` fijan su primera columna
  en el celular. Revisa a 375 px que nada se salga de la pantalla.
- **Modo oscuro:** las vistas usan colores de Tailwind escritos a mano y
  `public/css/dark.css` los reasigna bajo `html.dark`. Si una vista nueva usa un
  tono que no está ahí y se ve mal en oscuro, se agrega a esa hoja.
- **Idiomas:** el español es la lengua base. Todo texto visible va en
  `__('Texto en español')` y su traducción en `lang/en.json`; lo que falte sale
  en español. Frases con datos van con marcadores (`__('Van :n', ['n' => $n])`)
  y plurales con `trans_choice`. En JavaScript, `{{ Js::from(__('...')) }}`:
  **no** `@json()`, que parte el argumento por las comas. Revisa lo pendiente con
  `php artisan idiomas:revisar`.

### Portada pública

`welcome.blade.php` (estilos en `public/css/landing.css`, con las variables de
`app.css` para el modo oscuro; la franja del despacho es oscura en los dos
temas): portada, sellos, los dos públicos (negocio y despacho), módulos del
negocio, del ticket a la declaración, todo en uno (ERP + CRM +
contabilidad), despacho contable (con migración desde CONTPAQi; "Contratar el
despacho" lleva al plan `despacho` y, si no existe, a pedirlo por correo),
comparativa con CONTPAQi y Aspel, Claude/MCP, seguridad, pasos, planes con precio desde `plans`
(respeta `show_plans`/`show_prices` de superadmin), servidor dedicado (`#servidor-dedicado`,
también en `/precios`: se cotiza por correo, no es un registro de `plans`) y preguntas.
**Seguridad en los términos** (secciones 9 y 10 de `legal/terminos`, y la 7 del aviso de
privacidad): enumera las medidas que existen (respaldo diario de 14 días, bóveda, dos
pasos…) y el procedimiento ante un incidente, con aviso al cliente en 72 horas. Si cambia
una medida o el procedimiento, cámbialo ahí y la fecha de `config/legal.php`. No se anuncian
el WhatsApp con IA (apagado), la exportación TXT a CONTPAQi (sin probar con un
despacho real) ni compras, nómina o producción del ERP (no tienen pantallas).
**Comparativa:** sólo datos verificables (licencias separadas, usuarios
incluidos, Windows, precios de lista con la fecha en que se consultaron); no
afirmes que la competencia no tiene algo (Aspel SAE y CONTPAQi Comercial traen
funciones de CRM). Revisa los precios al cambiar el año.
**SEO:** `layouts.app` acepta `@section('seo_titulo')`, `@section('seo_descripcion')`
y `@push('seo')` (canonical, Open Graph, JSON-LD), y pone `noindex` a todo lo
que se ve con sesión. La portada trae Organization, WebSite, SoftwareApplication
(precios de `plans` si se muestran) y FAQPage de sus mismas preguntas; la imagen
para redes es `public/og-portada.png` (1200×630). `/sitemap.xml`
(`SitemapController::PAGINAS`) y `public/robots.txt`. **Google Analytics 4**: `partials.analytics` con `GOOGLE_ANALYTICS_ID`
(`services.google.analytics`, sólo formato `G-…`), únicamente para visitantes (`@guest` en
`layouts.app`; dentro del ERP no se mide), sin señales de publicidad, y los clics a
`/register` mandan `begin_sign_up` con el plan; el aviso de privacidad (sección 6) lo
menciona. Prueba en `PortadaSeoTest.php`. **Sólo se anuncia
lo que el sistema hace**: la lista vieja (`config/erp_features.php`) prometía
tienda en línea, monedero, autofactura y cotizaciones que no existen.

### Herramientas públicas y directorio (para atraer visitas)

- `/herramientas` (`HerramientasController`, sin cuenta, en el sitemap y en la barra
  de visitantes): lista 69-B (busca por RFC o nombre en `sat_lista_69b`), calculadora
  de aguinaldo y de declaración anual (`App\Support\Herramientas\CalculosFiscales`:
  tarifas de `DeclaracionSat`, UMA en `config/fiscal.php` —**agrega la de cada año**,
  INEGI la publica en enero—), calendario fiscal (`CalendarioFiscal::delMes`, días
  inhábiles del art. 12 CFF), tipo de cambio del DOF (`tipo-cambio:traer`, 9:15 y
  13:15) e INPC con factor de actualización. Los cálculos van por POST para que los
  montos no queden en la URL ni en Analytics. Cada página cierra con
  `herramientas._pie` (invitación a Juancker): lo que diga ahí también debe existir.
- Recordatorio del calendario (`RecordatorioFiscal`, `recordatorios_fiscales`): doble
  confirmación, `recordatorios:fiscales` el día 1 a las 8:00 (una vez por mes,
  `ultimo_envio`) y baja con un clic (`List-Unsubscribe`). No crea prospectos.
- Directorio de contadores, **nacional** (`/directorio/contadores/{estado}/{municipio}`,
  `App\Support\Herramientas\Directorio`): tabla `directorio_despachos`, que llena
  `directorio:traer` (día 5, 03:30) con todos los despachos del DENUE (clases 541211
  y 541219, todos los tamaños, estado por estado por la API; borra los que ya no
  aparecen en un estado leído completo). Sólo nombre y domicilio: **nunca correo,
  teléfono ni tamaño** (no se guardan). Fuera los `oculto_at` y los que en el CRM
  de Juancker son `no_contactar`, `datos_malos` o `fuera_del_directorio_at` (por
  nombre + CP). **Bajas (ARCO)**: cada ficha enlaza a `/directorio/contadores/baja/{id}`
  (`DirectorioBajaController`, Turnstile): ocultar o eliminar, motivo, detalle,
  nombre y correo; queda en `directorio_solicitudes` (acuse con IP), avisa a
  `legal.correo` y se resuelve en `/superadmin/directorio` (ocultar, eliminar o
  rechazar con nota; el solicitante recibe correo). Si nadie la atiende en
  `DirectorioSolicitud::DIAS_HABILES` (2, lo que promete el aviso de privacidad),
  `directorio:solicitudes` (cada hora) la aplica sola. Eliminar deja sólo la clave
  del DENUE (`eliminado_at`) para que `directorio:traer` no lo vuelva a publicar.
  A mano: `php artisan directorio:quitar "<nombre>"` para ver el número y luego
  `directorio:quitar <número>` (`--regresar` lo vuelve a mostrar). Caché: el índice y cada municipio en su llave; municipios de 100 en 100
  (`?pagina=`). Pruebas en `HerramientasTest.php`.

## Despliegue

Ver `DESPLIEGUE.md`. En resumen: producción es manual por SSH/scp contra el
host `smileintelli`, **no** por `git pull` — `origin/main` está atrás de lo que
corre en línea. Después de subir archivos hay que correr `migrate --force` y
limpiar las cachés de rutas, configuración y vistas.
