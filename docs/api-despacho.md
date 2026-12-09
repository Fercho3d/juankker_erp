# API del despacho contable

Para consultar la contabilidad de los clientes del despacho desde otro sistema,
una hoja de cálculo o un script. Base: `https://<tu-erp>/api/despacho`.

## Tokens

Se crean en **Despacho → API** (`/despacho/api`), uno por integración:

- **Sólo consulta** (`despacho:leer`) o **puede subir XML** (`despacho:leer` +
  `despacho:escribir`).
- Vencen a los 30, 90 o 365 días, o nunca. Se pueden revocar en cualquier momento.
- El token se muestra **una sola vez**. Cada alta y baja se avisa por correo al
  usuario y queda en el registro de la empresa (`audit_logs`).
- Actúa como su usuario: ve los clientes de su organización, y deja de servir si
  el usuario se desactiva, pierde el módulo de contabilidad en su perfil o el
  plan deja de traer el despacho.
- Son distintos de los del CRM: un token del CRM o de Claude (`*`) no lee la
  contabilidad, y uno del despacho no entra al CRM ni al MCP.

```bash
curl -H "Authorization: Bearer TU_TOKEN" -H "Accept: application/json" \
     https://<tu-erp>/api/despacho/contribuyentes
```

## Rutas

Los meses van como `AAAA-MM` (`mes=2026-11`); el periodo 13 es el del cierre.
Sin `mes` se usa el del último CFDI del cliente, igual que en las pantallas.

| Método | Ruta | Regresa | Parámetros |
|---|---|---|---|
| GET | `/contribuyentes` | Clientes: `id`, `rfc`, `razon_social`, `regimen_fiscal`, `persona`, `activo` | |
| GET | `/contribuyentes/{id}` | El cliente + `mes_por_declarar`, `vence`, `declaracion` (presentada) y `alertas` del tablero | |
| GET | `/contribuyentes/{id}/cfdi` | CFDI del mes con importes, estado, estatus en el SAT y su póliza | `mes`, `estado` (pendiente, contabilizado, ignorado), `direccion` (emitida, recibida), `tipo` (I, E, P, N, T), `per_page` ≤ 200, `page` |
| GET | `/contribuyentes/{id}/polizas` | Pólizas del periodo con sus movimientos (cuenta, cargo, abono, UUID, RFC) | `mes`, `per_page` ≤ 100, `page` |
| GET | `/contribuyentes/{id}/catalogo` | Cuentas: código, nombre, agrupador, padre, nivel, naturaleza, afectable, rol | |
| GET | `/contribuyentes/{id}/balanza` | Balanza: inicial, cargos, abonos y final por cuenta (las de mayor suman a sus subcuentas) | `mes` |
| GET | `/contribuyentes/{id}/impuestos` | Papel de trabajo del mes (`hoja`: ISR, IVA, retenciones), `avisos` y `declaracion` | `mes` |
| GET | `/contribuyentes/{id}/reportes/{reporte}` | `resultados`, `balance`, `flujo`, `margenes`, `centros` (resultados por centro de costo), `cartera_clientes`, `cartera_proveedores` (facturas PPD con saldo, por antigüedad), `diot` (papel de trabajo por proveedor) o `activos` (depreciación fiscal) | `mes`, `acumulado` (resultados y centros; 1 por omisión) |
| POST | `/contribuyentes/{id}/cfdi` | Sube XML o ZIP y contabiliza lo que se pueda: `nuevos`, `repetidos`, `ajenos`, `contabilizados`, `errores`. 201 si entró algo nuevo | `archivos[]` (multipart, hasta 200, 50 MB c/u). Requiere `despacho:escribir` |
| GET | `/pendientes` | Tablero del despacho: por cliente, `declaracion_presentada` y `alertas` del mes a declarar, más `vence` | `mes` (por omisión el anterior) |
| POST | `/contribuyentes/{id}/cfdi/{cfdi}/cuenta` | Contabiliza un CFDI **pendiente** con esa cuenta: `contabilizado`, `poliza`, `motivo` si sigue pendiente, `contabilizados_con_la_regla` | `cuenta` (código de una cuenta afectable), `recordar` (`tercero` o `uso`: deja la regla y reintenta los demás), `centro_costo` (código). Requiere `despacho:escribir` |
| POST | `/contribuyentes/{id}/contabilizar` | Reintenta los pendientes: `contabilizados`, `pendientes` | Requiere `despacho:escribir` |

```bash
curl -H "Authorization: Bearer TU_TOKEN" -H "Accept: application/json" \
     -F "archivos[]=@factura.xml" -F "archivos[]=@noviembre.zip" \
     https://<tu-erp>/api/despacho/contribuyentes/12/cfdi
```

## Respuestas y errores

- Los datos van en `data`. Las listas paginadas traen `meta` (`pagina`,
  `por_pagina`, `total`, `ultima_pagina`) y `links` (`siguiente`, `anterior`).
- En los reportes las cuentas salen como `{codigo, nombre, agrupador}` y los
  importes redondeados a centavos.
- `401` sin token o vencido; `403` sin permiso (token de sólo consulta en un
  POST, token que no es del despacho, perfil sin contabilidad, plan sin
  despacho, usuario o empresa desactivados); `404` si el cliente no es de tu
  organización; `422` parámetro inválido (`errors` dice cuál); `429` más de 60
  consultas por minuto (30 subidas por minuto).
- Lo que se sube por la API queda en la bitácora del cliente
  (`api.despacho.cfdi.store`).

## MCP (Claude)

`POST /api/despacho/mcp` es un servidor MCP (HTTP sin SSE ni sesión) con las
mismas consultas y acciones: `pendientes_del_despacho`, `listar_clientes`,
`ver_cliente`, `ver_cfdi`, `ver_polizas`, `ver_catalogo`, `ver_balanza`,
`ver_impuestos`, `ver_reporte` y, con escritura, `elegir_cuenta`,
`contabilizar_pendientes` y `subir_cfdi` (el texto del XML).

- **Claude web, escritorio o celular:** Conectores → Agregar conector
  personalizado → `https://<tu-erp>/api/despacho/mcp`. Claude pide permiso por
  OAuth (alcance `despacho` o `despacho:leer`); la conexión aparece en "Tus
  tokens" como `oauth:…` y al revocarla se desconecta.
- **Claude Code:** `claude mcp add --transport http juancker-despacho https://<tu-erp>/api/despacho/mcp --header "Authorization: Bearer TU_TOKEN"`.

## Para quien mantiene el código

- `App\Support\TokenDespacho` (habilidades y prefijo `despacho:` del nombre),
  middleware `despacho.token:leer|escribir` (`TokenDelDespacho`) y
  `sin.token.despacho` en el CRM y el MCP.
- `App\Http\Controllers\Api\DespachoApiController`: todo pasa por
  `DespachoController::contribuyente()` y reutiliza `Balanza`, `Estados`,
  `FlujoEfectivo`, `PapelTrabajo` (vía `DespachoImpuestosController::datos`),
  `Pendientes`, `ImportadorCfdi` y `Contabilizador`.
- Pantalla de tokens: `DespachoApiTokensController`, vista `despacho/api`.
- MCP: `App\Mcp\HerramientasDespacho` (cada herramienta llama a un método de
  `DespachoApiController` con la petición puesta en el contenedor, para que
  pagine bien) servido por `Api\McpController` con
  `->defaults('herramientas', …)`. OAuth: alcances `despacho`/`despacho:leer`
  en `ServidorOAuth` (el recurso `/api/despacho/mcp` o el scope decide qué se
  ofrece; el token se llama `despacho:oauth:<cliente>`), metadatos en
  `/.well-known/oauth-protected-resource/api/despacho/mcp`. Prueba en
  `DespachoMcpTest.php`.
- Pruebas: `tests/Feature/DespachoApiTest.php` y las rutas en
  `AislamientoEntreEmpresasTest`.
