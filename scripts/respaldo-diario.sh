#!/usr/bin/env bash
# Respaldo diario del servidor smileintelli: las bases de datos de todas las
# apps y sus archivos subidos (storage/app y .env), con 14 días de historia.
# Lo corre root desde cron (/etc/cron.d/respaldo-diario). Se instala con:
#   scp scripts/respaldo-diario.sh smileintelli:/tmp/ && ssh smileintelli \
#     'sudo install -m 750 /tmp/respaldo-diario.sh /usr/local/sbin/respaldo-diario'
set -euo pipefail

DESTINO=/var/backups/diario
DIAS=14
BASES=(erp_juancker clinica_dental cargosuite dancerticket eshop)
APPS=(erp clinica cargosuite dancerticket eshop)
HOY=$(date -u +%F)
DIR="$DESTINO/$HOY"

umask 077
mkdir -p "$DIR"
chmod 700 "$DESTINO"

for base in "${BASES[@]}"; do
  mysqldump --single-transaction --routines --triggers "$base" | gzip > "$DIR/$base.sql.gz"
  # Un volcado sin tablas o truncado es un respaldo inservible: mejor fallar aquí.
  gzip -t "$DIR/$base.sql.gz"
  [ "$(zcat "$DIR/$base.sql.gz" | grep -c '^CREATE TABLE')" -gt 0 ] || { echo "Respaldo vacío: $base" >&2; exit 1; }
  zcat "$DIR/$base.sql.gz" | tail -1 | grep -q 'Dump completed' || { echo "Respaldo incompleto: $base" >&2; exit 1; }
done

for app in "${APPS[@]}"; do
  [ -d "/var/www/$app" ] || continue
  tar -czf "$DIR/$app-archivos.tar.gz" -C /var/www "$app/storage/app" "$app/.env" 2>/dev/null || true
done

# Se borran los días que ya pasaron de la historia.
find "$DESTINO" -mindepth 1 -maxdepth 1 -type d -name '20*' -mtime +"$DIAS" -exec rm -rf {} +

echo "$(date -u '+%F %T') respaldo listo en $DIR ($(du -sh "$DIR" | cut -f1))"
