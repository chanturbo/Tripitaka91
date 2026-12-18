#!/bin/sh
# Run on the DB host with a local socket, private defaults file and write freeze.
set -eu
umask 077
: "${WRITE_FREEZE_CONFIRMED:?Pause all writers including cron and clients first}"
[ "$WRITE_FREEZE_CONFIRMED" = yes ] || exit 2
db=${1:?database}
dir=${2:?new private directory outside web root}
case "$db" in *[!a-zA-Z0-9_]*|'') exit 2;; esac
mkdir -m 700 "$dir"
cd "$dir"
query() { mariadb --protocol=socket -BN "$db" -e "$1"; }
query "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME" > tables.tsv
query "SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME" > triggers.tsv
query "SELECT VERSION(), NOW()" > version.tsv
query "SELECT COUNT(*) FROM log_edit UNION ALL SELECT COUNT(*) FROM log_edit_history UNION ALL SELECT COUNT(*) FROM log_edit_confirm UNION ALL SELECT COUNT(*) FROM log_edit_dispute" > counts.tsv
# --lock-tables is deliberately omitted. Operations must keep nontransactional writers stopped.
mariadb-dump --protocol=socket --default-character-set=utf8mb4 --quick --single-transaction --skip-lock-tables --hex-blob --triggers --routines --events --no-create-db "$db" > snapshot.sql.part
test -s snapshot.sql.part
mv snapshot.sql.part snapshot.sql
gzip snapshot.sql
gzip -t snapshot.sql.gz
sha256sum snapshot.sql.gz tables.tsv triggers.tsv version.tsv counts.tsv > SHA256SUMS
echo 'Backup made. Restore and verify before releasing the write freeze.'
