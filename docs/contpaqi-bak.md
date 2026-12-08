# Migrar un respaldo (.bak) de CONTPAQi

El despacho lo manda desde Catálogo → "¿Sólo tienes el respaldo de CONTPAQi
(.bak)?". Se sube en partes de 5 MB (tope 2 GB) a
`storage/app/contpaqi/{organización}/{id}.respaldo`, llega un correo a soporte
y queda en `/superadmin/contpaqi`. **Todavía no se ha probado con un respaldo
real**: lo de abajo es el camino previsto. Con el primer archivo se confirman
los nombres de tablas y se escribe la conversión automática.

## 1. Revisar qué llegó

```bash
php artisan contpaqi:respaldo <id>
```

Dice el tipo por los primeros bytes: `sqlserver` (un .bak de SQL Server:
empieza con `TAPE`, formato MTF) y, de ahí, los nombres que trae el encabezado
(base y servidor). También detecta `zip` (lista lo que trae), `7z` y `rar`.
CONTPAQi Contabilidad guarda sus empresas en SQL Server; el respaldo suele
ser un .bak de la base `ct<EMPRESA>`, a veces comprimido.

Descárgalo desde el panel (queda en la actividad de la empresa) y trabájalo
**en la Mac, no en el servidor**: son datos de un cliente y SQL Server pide
memoria.

## 2. Restaurarlo en SQL Server (Docker)

```bash
mkdir -p ~/contpaqi && mv respaldo.bak ~/contpaqi/
docker run --platform linux/amd64 -e ACCEPT_EULA=Y -e MSSQL_SA_PASSWORD='<una contraseña local>' \
  -p 1433:1433 -v ~/contpaqi:/respaldos --name contpaqi -d mcr.microsoft.com/mssql/server:2022-latest
docker exec -it contpaqi /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -C \
  -Q "RESTORE FILELISTONLY FROM DISK='/respaldos/respaldo.bak'"
docker exec -it contpaqi /opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -C \
  -Q "RESTORE DATABASE ct FROM DISK='/respaldos/respaldo.bak' WITH MOVE '<LogicalName datos>' TO '/var/opt/mssql/data/ct.mdf', MOVE '<LogicalName log>' TO '/var/opt/mssql/data/ct.ldf'"
```

Si el .bak viene de una versión de SQL Server más nueva que la imagen, usa la
imagen de esa versión. En Apple Silicon la imagen corre emulada (lenta pero
sirve).

## 3. Ver el esquema

```sql
SELECT name FROM ct.sys.tables ORDER BY name;
SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM ct.INFORMATION_SCHEMA.COLUMNS
 WHERE TABLE_NAME IN ('Cuentas', 'Polizas', 'MovimientosPoliza', 'SaldosCuentas', 'AsocCFDIs') ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

Los nombres de arriba son los esperados en CONTPAQi Contabilidad; **confírmalos**
con el archivo real antes de escribir consultas.

## 4. Pasarlo al despacho

Con lo que ya existe y está probado, en este orden:

1. **Catálogo:** CSV `código,nombre,agrupador,padre` → Catálogo → Importar
   catálogo (o, si se arma el XML de catálogo 1.3, el importador de CONTPAQi).
2. **Saldos iniciales:** la balanza del mes anterior al primero que se va a
   llevar aquí → Saldos y cierre → Saldos iniciales (pegar).
3. **Pólizas históricas:** `ImportadorContpaqi` lee el XML de pólizas de
   contabilidad electrónica 1.3 (con UUID por movimiento, así los CFDI no se
   duplican). Arma ese XML por mes desde `Polizas` + `MovimientosPoliza`.

Alternativa sin escribir consultas: restaurar el respaldo en una instalación de
CONTPAQi (Windows) y exportar desde ahí los XML de contabilidad electrónica
(catálogo, balanza y pólizas), que el despacho sube en "Migrar desde CONTPAQi".

Cuando haya un respaldo real, convierte el paso 4 en un comando
(`contpaqi:desde-sql`) con pruebas sobre ese esquema.

## 5. Cerrar

En `/superadmin/contpaqi` marca **Terminada** (o **No se pudo migrar**) con
una nota: se avisa por correo a quien lo mandó y la nota sale en su catálogo.
`contpaqi:limpiar` (diario 04:30) borra el archivo a los 30 días de cerrar y
las subidas abandonadas a los 2 días. Borra también tu copia local y el
contenedor: `docker rm -f contpaqi && rm -rf ~/contpaqi`.
