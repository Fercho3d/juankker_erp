# Módulo contable para despachos (vs CONTPAQi)

Diagnóstico (fase 0) del plan "módulo contable vs CONTPAQi" del 3/12/2026 y lo
que quedó hecho en la fase 1. ✅ hecho · 🟡 parcial · ❌ falta.

## Modelo de datos

Un **despacho es una organización** con el módulo de plan `despacho`. Cada RFC
que lleva es un **contribuyente** (`contribuyentes`), y todo lo contable cuelga de
él: `cuentas_contables` (catálogo con código agrupador, subcuentas por cliente y
proveedor), `cfdis_contables` (sus XML), `polizas` + `poliza_movimientos` y
`reglas_contables` (cuenta por RFC y/o uso del CFDI). Es independiente de
`facturas`, que sigue siendo la contabilidad personal por usuario (Descarga SAT,
Resumen, Declaraciones) y los CFDI que emite el ERP.

## Estado por función

| # | Función | Estado | Dónde / qué falta |
|---|---|---|---|
| 1 | Catálogo con código agrupador, plantilla | ✅ | Plantilla de ~80 cuentas; agrupador oficial del Anexo 24 (DOF 22/01/2024) en `resources/data/codigo_agrupador_sat.json`. Plantillas por giro: ❌ |
| 2 | Pólizas I/E/D con UUID por movimiento | ✅ | `polizas`, `poliza_movimientos.uuid` |
| 3 | Balanza, auxiliares, diario y mayor | ✅ | Balanza mensual; auxiliar con saldo corrido; libro diario (pólizas del rango) y mayor (cuentas de mayor mes por mes); todos con Excel e impresión |
| 4 | Balance general y estado de resultados | ✅ | Pestaña Reportes (`Estados`): resultados acumulado o del mes, balance con resultado sin cerrar y aviso si no cuadra; Excel |
| 5 | Cierre de periodo y ejercicio | ✅ | `Cierre`: póliza de diario en el periodo 13 (resultados, grupos 4–7, contra 305) y traspaso al 1 de enero (305 → 304). Se regenera y avisa si el año cambió después. Balanza del periodo 13 con `mes=AAAA-13` |
| 6 | Multimoneda y revaluación | ✅ | Convierte a MXN con el tipo de cambio del CFDI. Al cobrar o pagar una factura en otra moneda (complemento 2.0: `EquivalenciaDR` y `TipoCambioP` en `cfdi_documentos_relacionados`) el cliente o proveedor se salda al tipo de cambio de la factura, el IVA cobrado o pagado queda al del pago y la diferencia de la base va a 701.01/702.01 (roles `perdida_cambiaria`/`utilidad_cambiaria`). Revaluación al cierre del mes (`RevaluacionCambiaria`, Saldos y cierre): saldo de cada factura PPD de la cartera al tipo de cambio de cierre contra el de la factura, póliza D del último día (origen `revaluar`) y su reversa el día 1 siguiente (`revaluaciones`). El dólar se sugiere del DOF (`TipoCambio`, servicio de indicadores del SIDOF, guardado en `tipos_cambio`); otras monedas a mano. La utilidad cambiaria (702.01) entra a los ingresos de PM en el papel de trabajo (#10; la pérdida no se resta en los pagos provisionales). Falta: bancos en moneda extranjera (no hay saldo en divisas) |
| 7 | Centros de costo | ✅ | `centros_costo` por contribuyente (catálogo → Centros de costo; con movimientos se desactiva en vez de borrarse). `poliza_movimientos.centro_costo_id` sólo en cuentas de resultados (grupos 4–7): se elige al contabilizar un CFDI pendiente y la regla "recordar" lo guarda (`reglas_contables.centro_costo_id`), o se cambia por movimiento en la pestaña Pólizas. Reportes → Por centro de costo (`Estados::resultadosPorCentro`): estado de resultados con una columna por centro, "sin centro" y total; Excel. Va en el Excel de pólizas y en el respaldo. No va al TXT de CONTPAQi (su campo de segmento no está medido) ni a la contabilidad electrónica (el SAT no lo pide). Sin prorrateo de gastos generales |
| 8 | Contabilidad electrónica XML (catálogo, balanza, pólizas) | ✅ | `ContabilidadElectronica`: catálogo (CT), balanza normal/complementaria y de cierre mes 13 (BN/BC) y pólizas con `CompNal` (PL, AF/FC/DE/CO) y auxiliares de folios (XF) y de cuentas (XC), versión 1.3, en ZIP con el nombre del SAT y sin sello. Cada XML se valida contra el XSD oficial (`resources/data/xsd/ContabilidadE_1_3`, bajado de sat.gob.mx el 04/12/2026) antes de entregarse |
| 9 | DIOT | ✅ | `Diot`: papel de trabajo por proveedor (IVA 16/8/0, exento, no objeto, devoluciones, IVA retenido, en pesos) con lo pagado en el mes: PUE, notas de crédito PUE y complementos de pago. Desglose por tasa en `cfdis_contables.impuestos`. TXT de carga batch (`Diot::txt`, 54 campos) según el instructivo oficial del SAT de enero 2025 (`docs/sat/DIOT_instructivo_carga_masiva_2025.pdf`, ejercicios 2025 en adelante). Supuestos: IVA acreditable exclusivo de actividades gravadas y neto de devoluciones; 8% = frontera norte; extranjeros (05) a mano. **Probar la carga en la DIOT con un despacho real** |
| 10 | Papel de trabajo ISR/IVA | ✅ | Pestaña Impuestos (`PapelTrabajo`), con los CFDI contabilizados: ISR para 601 (coeficiente de utilidad × ingresos nominales, 30%), 612 (tarifa acumulada art. 106), 626 RESICO PF (art. 113-E) y 606 (deducción ciega o gastos, tarifa mensual); IVA con saldo a favor arrastrado y retenciones a enterar; resumen del año y Excel. Tarifa 2026 del Anexo 8 (`docs/sat/Anexo-8-RMF-2026.pdf`). Con actos exentos acredita el IVA en la proporción de actos gravados del mes (art. 5 fr. V LIVA) o con la fija del art. 5-B, y lo no acreditable de los gastos se deduce; 612 y 606 restan la depreciación de los activos fijos (#35). RESICO de personas morales (art. 211: flujo acumulado × 30%) y PTU pagada restada de la base (612 y RESICO PM desde que se paga; 601 por octavos de mayo a diciembre, art. 14). Ajuste del art. 5-A (`AjusteIva5A`): el IVA de los activos fijos ligados a su factura, acreditado en la proporción del mes de pago, se ajusta en cada mes de su periodo de deducción (tasa máxima del Título II LISR) en que la proporción cambie más de 3 puntos: IVA × tasa ÷ 12 × diferencia de proporciones × INPC (`config/inpc.php`); reintegro o acreditamiento adicional en el IVA del mes, con detalle. No aplica con la proporción fija del 5-B ni en meses sin actos. INPC del DOF automático (`Inpc`, `inpc:traer`). IVA de gastos sólo para gravados o sólo para exentos (`DestinoIva`, `cfdis_contables.destino_iva` y de base por proveedor en `contribuyentes.destinos_iva`; se marca en la pestaña CFDI cuando hay actos exentos en el año): el de gravados se acredita completo, el de exentos no (y se deduce si es gasto), la proporción sólo a lo indistinto; un complemento de pago toma el de sus facturas; esas inversiones no entran al 5-A. Otros ingresos de PM: abonos − cargos a 702 (productos financieros) y 704 (otros productos) de las pólizas, sin las de una factura emitida ni apertura/cierre/traspaso; 601 los acumula con la revaluación cambiaria (devengada) y 626 PM sin ella. No cuentan para la proporción de IVA (art. 5 fr. VI) |
| 11 | Estatus de CFDI y 69-B | ✅ | 69-B ✅: `Lista69B` baja diario la lista completa de datos abiertos del SAT (`sat:lista-69b`, 05:30) a `sat_lista_69b`; la pestaña CFDI avisa de los proveedores presuntos o definitivos del año (y si el propio contribuyente está), cada CFDI lleva su marca, el listado de contribuyentes cuenta los proveedores en riesgo y el papel de trabajo avisa del gasto con definitivos. Estatus ✅: `EstatusCfdi` pregunta a `ConsultaSat` (servicio público del QR) por cada CFDI del despacho (`cfdi:estatus-despacho` diario a las 03:00, hasta 2,000 por noche: primero los nunca revisados, los no encontrados al día siguiente y los vigentes del año actual y el anterior cada semana; se detiene tras 5 fallas seguidas) y con el botón "Revisar estatus en el SAT" del mes. Cancelado y pendiente pasa a ignorado; cancelado y contabilizado se avisa, deja de contar en el papel de trabajo, la DIOT y la cartera (`sinCancelar`) y se quita con "Quitar de la contabilidad" (borra su póliza si es sólo suya; las compartidas se corrigen a mano) |
| 12 | Complementos de pago ligados a CxC/CxP | ✅ | Pago 2.0 contabiliza cobro/pago y pasa el IVA a cobrado/pagado; cada DoctoRelacionado (y cada nota de crédito con relación 01) queda en `cfdi_documentos_relacionados` y da el saldo por factura (`Cartera`) |
| 13 | Descarga masiva del SAT por RFC | ✅ | `DescargaSat`: e.firma de cada contribuyente en `contribuyente_efirmas` (bóveda, mismo RFC, consentimiento con fecha e IP, aviso por correo al que la sube y al dueño) y solicitudes en `contribuyente_descargas`; al terminar baja los paquetes, importa y contabiliza. Rutas con `efirma` (dos pasos + confirmación de 15 min). Se verifica a mano (botón), sin tarea programada |
| 14 | Contabilización automática con reglas | ✅ | `App\Support\Contable\Contabilizador`; reglas por RFC, uso o ambos; lo dudoso queda pendiente con motivo |
| 15 | Clasificación con IA | ❌ | Las reglas "recordar" ya son el aprendizaje manual |
| 16 | Conciliación bancaria | ✅ | Pestaña Bancos (`ConciliacionBancaria`): estado de cuenta en CSV/TSV/";"/XLSX (columnas por encabezado; no duplica al resubir), emparejado automático por importe exacto y fecha ±10 días, ligado a mano (varios movimientos de póliza contra un renglón), póliza nueva para comisiones o intereses (con IVA 16% opcional, origen `banco`) y conciliación al cierre del mes (libros ± partidas en tránsito = banco). **Probar con estados de cuenta reales de varios bancos** |
| 17 | Pólizas desde la operación del ERP | ✅ | `OperacionErp`: el contribuyente marcado como la empresa recibe las facturas timbradas en el ERP (como CFDI) y una póliza de ingresos por día con las ventas del punto de venta sin factura; costo de lo vendido con los roles `inventario`/`costo_ventas`. Sin compras: el ERP no tiene módulo de compras con documentos |
| 18 | Alertas | 🟡 | Contador de pendientes por cliente en el panel |
| 19 | Multi-RFC con cambio rápido | ✅ | `/despacho` |
| 20 | Tablero de pendientes por cliente | 🟡 | CFDI por revisar y pólizas del mes |
| 21 | Roles | ✅ | Perfiles del ERP (`acceso:contabilidad`) para el despacho; el cliente entra de sólo lectura por el portal (#22) |
| 22 | Portal del cliente | ✅ | `/portal`: el despacho da acceso por correo en la pestaña "Portal del cliente" (`PortalAcceso`); el cliente entra sin contraseña con un enlace de un solo uso (`PortalCliente`, 20 min; la invitación 72 h; sesión de 12 h) y ve, sólo lectura, estado de resultados, balance, impuestos del año y sus facturas del mes |
| 23 | Bitácora | ✅ | `BitacoraDespacho` (middleware del grupo `despacho`) anota cada POST/DELETE que sale bien por contribuyente: usuario, acción, IP y el mensaje que vio; pestaña Bitácora por mes |
| 24 | Importar catálogo | ✅ | CSV/TXT: código, nombre, agrupador, padre. Las cuentas de cada asiento automático (roles) se eligen en el catálogo |
| 25 | Saldos iniciales | ✅ | `SaldosIniciales`: póliza de apertura (origen `apertura`) que la balanza toma como saldo inicial. Se pega o sube la balanza anterior (1, 2, 4 o 6 cifras por renglón); tiene que cuadrar y ser el primer mes. Clientes y proveedores, por subcuenta |
| 26 | Pólizas históricas | ✅ | Desde el XML de pólizas de contabilidad electrónica (`ImportadorContpaqi`, origen `importada`); reimportar un mes lo reemplaza. Sus UUID ligan los CFDI para no contabilizarlos dos veces |
| 27 | Exportar pólizas a CONTPAQi | ✅ | TXT con layout P/M1/AD medido contra CONTPAQi 18.5. **Probar con un despacho real** antes de venderlo |
| 27a | Importador de CONTPAQi | ✅ | ZIP del ADD (importador de XML) y XML de contabilidad electrónica 1.1/1.3 (`ImportadorContpaqi`): catálogo con naturaleza, balanza del mes anterior como saldos iniciales y pólizas históricas; opcionalmente quita la plantilla sin uso y asigna roles por código agrupador. `.bak` ❌ |
| 28 | Flujo, cartera por antigüedad, márgenes | 🟡 | Cartera por cobrar y por pagar por contribuyente, por antigüedad y comparada con la contabilidad (Reportes → Cartera); flujo y márgenes siguen sólo por usuario (`FinanzasController`) |
| 29 | Exportar a Excel | ✅ | Pólizas, balanza, DIOT y todos los reportes en CSV (abre en Excel) |
| 30 | Vista móvil | 🟡 | Pantallas responsivas |
| 31 | API documentada | 🟡 | Sólo la del CRM |
| 32 | Respaldos descargables | ✅ | `Respaldo`: ZIP por contribuyente y ejercicio (Saldos y cierre → Descargar respaldo) con los XML por mes y CSV de catálogo, pólizas, CFDI, bancos, cuotas patronales y bitácora; la descarga queda en la bitácora |
| 33 | Timbrado Dinvbox | ✅ | Facturación CFDI 4.0 |
| 34 | Nómina | ✅ | `PolizaNomina`: los recibos que emitió el patrón (CFDI N, Nómina 1.2) van a una póliza de egresos por periodo de pago, con cuentas por código agrupador (percepciones 601.xx, ISR 216.01/216.02, IMSS 216.11, INFONAVIT 211.03, subsidio 113.06) y el neto a bancos; el papel de trabajo deduce lo gravado y el 47% de lo exento y suma el ISR retenido por sueldos. `PolizaCuotas`: las cuotas patronales (IMSS, retiro/cesantía, INFONAVIT) y el impuesto sobre nóminas se capturan por mes del resumen del SUA (base del ISN y retenciones sugeridas de los recibos); póliza D de provisión y E de pago contra bancos, deducibles en el mes del pago. Falta leer el archivo del SUA directo |
| 35 | Activos fijos y depreciación | ✅ | Pestaña Activos fijos (`Depreciacion`, `activos_fijos`): alta manual o desde las facturas de inversión (uso I01–I08), tasas máximas de los arts. 34–35 LISR, meses completos de uso, tope de automóviles (art. 36), baja con deducción de lo pendiente; póliza D mensual 613 contra 171 (origen `activos`). Sin actualización por INPC (va en la anual) |
| 36 | PTU | ✅ | Pestaña PTU (`Ptu`): 10% de la renta gravable (estimada en 612 y RESICO PM, capturada de la anual en 601), mitad por días y mitad por sueldos de los recibos de nómina (régimen 02), sin eventuales de menos de 60 días ni directores/gerentes marcados, tope de tres meses de salario (art. 127 LFT). La PTU de los recibos (percepción 003) ya no cuenta como gasto deducible |

## Asientos que genera

| CFDI | Póliza | Cargo | Abono |
|---|---|---|---|
| Emitida PUE | Ingresos | Bancos; ISR/IVA retenidos por clientes | Ingresos; IVA trasladado cobrado |
| Emitida PPD | Diario | Subcuenta del cliente; retenciones | Ingresos; IVA trasladado no cobrado |
| Recibida PUE | Egresos | Gasto (regla o uso); IVA acreditable pagado | ISR/IVA retenidos por pagar; Bancos |
| Recibida PPD | Diario | Gasto; IVA pendiente de pago | Retenciones; subcuenta del proveedor |
| Nota de crédito | La del tipo, al revés | | |
| Pago emitido (P) | Ingresos | Bancos; IVA no cobrado | Cliente; IVA cobrado |
| Pago recibido (P) | Egresos | Proveedor; IVA acreditable pagado | Bancos; IVA pendiente de pago |

Quedan pendientes: ingresos sin IVA (¿tasa 0 o exento?), gastos con uso D*/I*
distinto de I02/I04, emitidas con IEPS u otros impuestos, pagos 1.0 y monedas sin
tipo de cambio. Los traslados se marcan como no contabilizables; la nómina va por `PolizaNomina`.

## Siguiente (fase 2, en orden)

1. ~~Saldos iniciales (#25) y póliza de cierre (#5).~~ Hecho.
2. ~~Contabilidad electrónica XML (#8) y DIOT (#9).~~ Hecho, salvo la validación contra los XSD y el TXT de la DIOT.
3. ~~e.firma y descarga masiva por contribuyente (#13).~~ Hecho.
4. ~~Importador de XML de contabilidad electrónica de CONTPAQi (#27a).~~ Hecho.
5. Validar el TXT de CONTPAQi con un despacho piloto (#27).
