# Pendientes

Lista viva: lo que falta para cobrar, facturar y vender. **Quién** dice si lo
tiene que hacer Fernando (cuentas, llaves, decisiones) o Claude (código y
servidor). Al terminar algo se borra de aquí.

Actualizada el 2 de diciembre de 2026.

## 1. Urgente (riesgo o dinero detenido)

| # | Pendiente | Quién | Notas |
|---|---|---|---|
| 1 | Integrar el PR #1 (`plan-facturacion`) a `main` en GitHub | Fernando | Ya está desplegado desde esa rama; si no se integra, el siguiente despliegue desde `main` revertiría los cambios. |
| 2 | Respaldo fuera del servidor | Fernando + Claude | El respaldo diario (`scripts/respaldo-diario.sh`, 3:30 am, 14 días) vive en el mismo disco. Activar las instantáneas automáticas de Lightsail en la consola de AWS, o dar un bucket de S3 para copiar ahí. |
| 3 | Error recurrente del buzón (IMAP) | Fernando + Claude | `crm:leer-respuestas` no conecta al buzón varias veces al día (3 hoy). Si falla, no se detectan las respuestas de prospectos. Revisar contraseña o límites del proveedor de correo. |
| 4 | Llave de Anthropic | Fernando | Sin ella no funcionan el WhatsApp con IA ni los correos con IA del CRM, y los planes y la portada los anuncian. Ponerla con tope mensual en console.anthropic.com, o quitar esas funciones de lo que se anuncia. |

## 2. Cobro con Stripe

| # | Pendiente | Quién | Notas |
|---|---|---|---|
| 5 | Primer cobro real de prueba | Fernando | Pedir a Claude un cupón nuevo de 100% (el anterior venció el 28/11) y contratar con una tarjeta con saldo. |
| 6 | Facturar los cobros de Juancker | Fernando + contador | Stripe no timbra CFDI. Definir factura por cliente o global a público en general; se puede hacer con el propio ERP. |
| 7 | Revisar textos legales | Fernando + contador/abogado | Reembolso de 7 días del primer pago, factura global, domicilio público en el aviso de privacidad (¿oficina virtual?). |
| 8 | Stripe en SmileIntelli | Claude | Probar un cambio de plan real; el commit `913fa5e` (dashboard del superadmin) sigue sin desplegar. |

## 3. Facturación CFDI (Dinvbox)

| # | Pendiente | Quién | Notas |
|---|---|---|---|
| 9 | Primer timbrado real en producción | Fernando + Claude | El demo de Dinvbox está descompuesto de su lado. Dar de alta un RFC en Dinvbox, capturarlo en superadmin, timbrar una factura de $1 y cancelarla. |
| 10 | Complemento de pago (REP) | Claude | Las facturas PPD necesitan su complemento cuando se cobran; hoy no se genera. |
| 11 | Factura global a público en general | Claude | Falta la sección InformacionGlobal del CFDI 4.0. |
| 12 | Facturas emitidas en contabilidad | Fernando decide | Hoy aparecen en la contabilidad personal del usuario que timbró. |
| 13 | Modo XML (sellar con el CSD propio) | Claude | No implementado; sólo modo TXT. Hace falta sólo si algún cliente no quiere dejar su CSD con Dinvbox. |

## 4. IA y producto

| # | Pendiente | Quién | Notas |
|---|---|---|---|
| 14 | Créditos de IA por paquete | Claude | Paso 2 del plan: servicio central de IA con paquetes mensuales, recargas y comisión. |
| 15 | WhatsApp con IA conectado a Meta | Fernando + Claude | Número de prueba de Meta para tener un demo real. |
| 16 | Sucursales | Fernando decide | Los planes tienen límite de sucursales, pero no existe el módulo. Construirlo o quitar el límite. |
| 17 | Carta Porte en CargoSuite | Claude | Obligatoria para transportistas; no está. Hasta entonces no se anuncia. |

## 5. Ventas

| # | Pendiente | Quién | Notas |
|---|---|---|---|
| 18 | Línea de prueba gratis en los correos de software | Fernando aprueba | Texto propuesto: "Si prefieren conocerlo por su cuenta, pueden probar ERP Juancker gratis durante 30 días en erp.juancker.com, sin tarjeta." |
| 19 | Tarjeta de servicios en los correos | Fernando aprueba | Apagada (`CRM_TARJETA`); menciona ciberseguridad, encender cuando esté la alianza con trueciso. |
| 20 | Campaña a consultorios dentales | Fernando decide | WhatsApp con IA sobre SmileIntelli como producto masivo; depende de los puntos 4 y 15. |
| 21 | Demo de CargoSuite para reuniones | Claude | Las cuentas demo están cerradas; reactivar una con contraseña que capture Fernando cuando haya reunión. |
