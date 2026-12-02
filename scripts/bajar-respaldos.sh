#!/usr/bin/env bash
# Baja a esta Mac los respaldos diarios del servidor (scripts/respaldo-diario.sh
# los deja en /var/backups/diario). Lo corre launchd todos los días
# (~/Library/LaunchAgents/com.juancker.bajar-respaldos.plist) y, si la Mac
# estaba apagada o dormida, en cuanto despierta. Guarda 30 días.
set -uo pipefail

DESTINO="$HOME/Respaldos/servidor"
DIAS=30
LOG="$DESTINO/bajar-respaldos.log"

mkdir -p "$DESTINO" && chmod 700 "$HOME/Respaldos" "$DESTINO"
exec >>"$LOG" 2>&1
echo "== $(date '+%F %T') inicio"

avisar() {
  osascript -e "display notification \"$1\" with title \"Respaldo del servidor\" sound name \"Basso\"" >/dev/null 2>&1 || true
}

# Los respaldos son de root en el servidor: rsync corre con sudo allá.
if ! rsync -a --partial --timeout=120 -e "ssh -o BatchMode=yes -o ConnectTimeout=20" \
     --rsync-path="sudo rsync" smileintelli:/var/backups/diario/ "$DESTINO/"; then
  echo "ERROR: no se pudo bajar el respaldo"
  avisar "No se pudo bajar el respaldo de hoy. Revisa $LOG"
  exit 1
fi

# Que el respaldo más reciente traiga las cinco bases y se puedan leer.
ULTIMO=$(ls -1d "$DESTINO"/20*/ 2>/dev/null | tail -1)
if [ -z "$ULTIMO" ] || [ "$(ls "$ULTIMO"*.sql.gz 2>/dev/null | wc -l | tr -d ' ')" -lt 5 ] || ! gzip -t "$ULTIMO"*.sql.gz; then
  echo "ERROR: el respaldo más reciente está incompleto ($ULTIMO)"
  avisar "El respaldo más reciente llegó incompleto. Revisa $LOG"
  exit 1
fi

find "$DESTINO" -mindepth 1 -maxdepth 1 -type d -name '20*' -mtime +"$DIAS" -exec rm -rf {} +
chmod -R go-rwx "$DESTINO"
echo "OK: $(basename "$ULTIMO") ($(du -sh "$ULTIMO" | cut -f1)); en disco $(du -sh "$DESTINO" | cut -f1)"
