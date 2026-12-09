# Análisis de precios (diciembre de 2026)

Precios mensuales en pesos, antes de IVA. Las licencias anuales se dividen entre 12
para compararlas. Datos de las páginas de cada marca y de listas de distribuidores,
consultados el 8/12/2026; varias fuentes no coinciden y conviene confirmarlos antes
de usarlos en publicidad.

## Nuestros planes hoy

| Plan | Lanzamiento | Regular | Usuarios | Qué trae |
|---|---|---|---|---|
| Básico | $499 | $899 | 5 | Punto de venta, inventario, ventas, clientes |
| Profesional | $1,299 | $1,999 | 15 | + CRM, facturas del SAT, declaraciones |
| Enterprise | $3,499 | $4,999 | 100 | + API, más usuarios y productos |
| Despacho | $1,499 | $1,999 | 10 | Contabilidad de varios RFC, CRM |

## Competencia

### Contabilidad para despachos

| Sistema | Precio | Usuarios | Modalidad |
|---|---|---|---|
| CONTPAQi Contabilidad multi-RFC | $6,190/año (≈ $516/mes) | 1; +$1,690/año c/u | Windows; nube con Escritorio Virtual aparte |
| CONTPAQi Contabilidad mono-RFC | $4,590/año (≈ $383/mes) | 1 | Windows |
| Aspel COI | $5,830/año (≈ $486/mes), 99 empresas | 1; +$1,482/año c/u | Windows |
| Contalink Start / Pro / Flex | $590 / $790 / $990 al mes (5 / 10 / 100 RFC) | 1 contador; +$290/mes c/u | Nube |
| Alegra Contabilidad Inicial / Despacho / Firma | $490 / $990 / $1,990 al mes (−10% anual) | según plan | Nube |

### ERP y punto de venta para negocios

| Sistema | Precio | Notas |
|---|---|---|
| CONTPAQi Comercial Pro | desde $10,090/año (≈ $841/mes) | 1 usuario, Windows; Start (facturación) $2,690–$3,990/año |
| Aspel SAE | $11,560/año (≈ $963/mes) | 1 usuario, Windows |
| Bind ERP Esencial / Profesional / Total / Platino | $949 / $1,499 / $1,999 / $3,799 al mes | Nube, pago anual |
| Alegra POS Lite / Pro | $199 / $399 al mes | Sólo punto de venta |
| Alegra ERP | desde ≈ $974–$1,299 al mes | Nube |
| Odoo Estándar | ≈ US$31 por usuario al mes | 15 usuarios ≈ US$466 (≈ $8,000+) |

### ERP + contabilidad armado con programas de escritorio

| Combinación | Al año | Al mes |
|---|---|---|
| CONTPAQi Comercial Pro + Contabilidad mono-RFC | $14,680 | ≈ $1,223 (1 usuario cada uno) |
| CONTPAQi Comercial Pro + Contabilidad multi-RFC | $16,280 | ≈ $1,357 |
| Aspel SAE + COI | $17,390 | ≈ $1,449 (1 usuario cada uno) |

## Despacho: cuánto paga un despacho según su tamaño

| Personas | CONTPAQi multi-RFC | Aspel COI | Contalink Flex | Juancker Despacho |
|---|---|---|---|---|
| 1 | $516 | $486 | $990 | **$1,499** |
| 3 | $797 | $733 | $1,570 | **$1,499** |
| 10 | $1,783 | $1,597 | $3,600 | **$1,499** |

Con 3 personas o más somos más baratos que Contalink (la alternativa en la nube),
y con 10 más baratos que todos. Pero el **contador independiente** (1 o 2 personas,
el grupo más grande) paga con nosotros el triple que con CONTPAQi o Aspel y 50% más
que Contalink o Alegra. A $1,999 regular la diferencia crece.

## Lo que no cuadra hoy

1. **El "todo en uno" no está en un solo plan.** Profesional trae ERP y CRM, pero
   la contabilidad completa (pólizas, balanza, contabilidad electrónica) sólo
   viene en el plan Despacho. Un negocio que quiere las tres cosas tiene que pagar
   dos planes ($2,798/mes), más caro que CONTPAQi o Aspel de escritorio.
2. **Enterprise vale poco más que Profesional.** Sus diferencias reales son la API,
   más usuarios y más productos. Nómina y producción no tienen pantallas, así que no
   se pueden vender.
3. **No hay plan para el contador independiente.**
4. Los descuentos de lanzamiento (hasta 44%) hacen ver inflados los precios
   regulares, sobre todo Básico ($899 tachado).

## Precios con IVA incluido (8/12/2026)

En México el precio al público se publica con IVA (LFPC, art. 7 Bis). Los planes se redondearon con IVA incluido, casi iguales a lo que se cobraba (±2%):

| Plan | Lanzamiento | Regular |
|---|---|---|
| Básico | $579 | $929 |
| Emprendedor | $799 | $1,149 |
| Profesional | $1,499 | $2,299 |
| Enterprise | $3,499 | $4,599 |
| Despacho Inicial | $899 | $1,149 |
| Despacho | $1,699 | $2,299 |

Anuales: 11 meses (un mes gratis sobre el precio con el descuento de lanzamiento; desde 9/12/2026, antes 10). Paquete de timbres: $5,899 con IVA. Los precios de abajo son los de la propuesta original, antes de IVA.

## Propuesta

**Aplicada el 8/12/2026** (tope de RFC en `plans.max_rfc`). El mismo día se agregó **Emprendedor** ($699 de lanzamiento / $999 regular; hoy $799/$1,149 con IVA. Límites corregidos el mismo día para que crezcan de plan a plan: 8 usuarios, 2 sucursales, 2,500 productos, 10 GB, 1 RFC, mismos módulos que Profesional): ERP + CRM + contabilidad por menos de $1,000 al mes, entre Básico y Profesional.

| Plan | Para | Lanzamiento | Regular | Incluye |
|---|---|---|---|---|
| Básico | Negocio pequeño | $499 | $799 | POS, inventario, ventas, 5 usuarios |
| **Profesional** | **Todo en uno** | $1,299 | $1,999 | + CRM, SAT y **contabilidad completa de tu empresa (1 RFC)**, 15 usuarios |
| Enterprise | Grupos con varias razones sociales | $2,999 | $3,999 | + contabilidad de hasta 10 RFC, API, 100 usuarios |
| Despacho Inicial | Contador independiente | $799 | $999 | Despacho hasta 15 RFC, 2 usuarios, CRM |
| Despacho | Despachos | $1,499 | $1,999 | RFC ilimitados, 10 usuarios, CRM, portal del cliente |

Por qué:

- **Profesional con contabilidad de 1 RFC** convierte el "todo en uno" en algo que se
  vende en un solo plan. A $1,299 con 15 usuarios, nube y CRM queda abajo de
  CONTPAQi Comercial + Contabilidad ($1,223–$1,357 con un usuario cada uno, de
  escritorio) y de Aspel SAE + COI ($1,449).
- **Despacho Inicial a $799** compite con Contalink Pro ($790, 10 RFC) y Alegra
  Despacho ($990), con descarga del SAT, CRM y portal del cliente incluidos.
- **Enterprise baja a $2,999** y gana algo concreto (varios RFC) frente a Bind
  Platino ($3,799).
- Regular de Básico a $799 para que el descuento no se vea exagerado.

Para hacerlo falta programar un **tope de RFC por plan** (hoy el despacho no limita
cuántos contribuyentes se dan de alta) y dar el módulo `despacho` a Profesional y
Enterprise con ese tope. Cambiar los planes en producción requiere tu confirmación;
quien ya contrató conserva su precio.

## Fuentes

- CONTPAQi: [lista de precios 2026](https://www.contpaqi.com/hubfs/Listas%20de%20precios/Lista_de_Precios_Sistemas_CONTPAQi_2026.pdf), [comparativa 2025–2026](https://www.contpaqi.com/hubfs/Listas%20de%20precios/Lista_de_Precios-Comparativa_CONTPAQi_2026%20_%20INTERNA.pdf), [idnube](https://idnube.com/blog/precios-contpaqi-2026), [DS Redes](https://dsredes.com/wp-content/uploads/2026/02/precios_contpaqi_26-1.pdf), [Tecnología Empresarial](https://tecnologiaempresarial.mx/precios/)
- Aspel: [AspelSoluciones COI](https://www.aspelsoluciones.com/actualizacion-coi), [lista 2026](https://manuals.plus/m/d2956121eddfa23061a271400ee2faf846290e0de37c0475513094db69544700), [Iconet](https://iconet.com.mx/precios-software-aspel/), [folleto SAE](https://www.aspel.com.mx/assets/aspelcom/images/productos/sae/folleto-sae-8.pdf)
- Contalink: [precios](https://www.contalink.com/precios), [preguntas](https://www.contalink.com/preguntas)
- Alegra: [precios](https://www.alegra.com/mexico/precios/), [POS](https://www.alegra.com/mexico/pos/precios/)
- Bind ERP: [Bind vs Siigo](https://bind.com.mx/blog/tecnologia-en-la-nube/siigo-nube-bind), [programascontabilidad.com](https://programascontabilidad.com/comparativas-de-software/bind-erp-alegra/)
- Odoo: [precios](https://odoo.com/es_MX/pricing)
