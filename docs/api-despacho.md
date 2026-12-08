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
| GET | `/contribuyentes/{id}/reportes/{reporte}` | `resultados`, `balance`, `flujo` o `margenes` | `mes`, `acumulado` (resultados; 1 por omisión) |
| POST | `/contribuyentes/{id}/cfdi` | Sube XML o ZIP y contabiliza lo que se pueda: `nuevos`, `repetidos`, `ajenos`, `contabilizados`, `errores`. 201 si entró algo nuevo | `archivos[]` (multipart, hasta 200, 50 MB c/u). Requiere `despacho:escribir` |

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

## Para quien mantiene el código

- `App\Support\TokenDespacho` (habilidades y prefijo `despacho:` del nombre),
  middleware `despacho.token:leer|escribir` (`TokenDelDespacho`) y
  `sin.token.despacho` en el CRM y el MCP.
- `App\Http\Controllers\Api\DespachoApiController`: todo pasa por
  `DespachoController::contribuyente()` y reutiliza `Balanza`, `Estados`,
  `FlujoEfectivo`, `PapelTrabajo` (vía `DespachoImpuestosController::datos`),
  `Pendientes`, `ImportadorCfdi` y `Contabilizador`.
- Pantalla de tokens: `DespachoApiTokensController`, vista `despacho/api`.
- Pruebas: `tests/Feature/DespachoApiTest.php` y las rutas en
  `AislamientoEntreEmpresasTest`.
