#!/bin/sh
# Cadangan database MyAbsen (VPS + Docker Compose).
# Pemakaian:  sh docker/backup-db.sh   (dari folder aplikasi, mis. /opt/myabsen)
# Cron harian 01.00:  0 1 * * * cd /opt/myabsen && sh docker/backup-db.sh >> /var/log/myabsen-backup.log 2>&1
set -e

BACKUP_DIR="${BACKUP_DIR:-/opt/myabsen-backup}"
KEEP_DAYS="${KEEP_DAYS:-14}"
mkdir -p "$BACKUP_DIR"

FILE="$BACKUP_DIR/myabsen-$(date +%F-%H%M).sql.gz"
docker compose exec -T db sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "$FILE"

# Hapus cadangan yang lebih lama dari KEEP_DAYS hari
find "$BACKUP_DIR" -name 'myabsen-*.sql.gz' -mtime +"$KEEP_DAYS" -delete

echo "Cadangan tersimpan: $FILE"
