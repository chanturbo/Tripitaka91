#!/bin/sh
# Only run inside a fresh network-disabled laboratory container. Never accept a target database.
set -eu
umask 077
test -f /.dockerenv
test "$(ls /sys/class/net)" = lo
cd "${1:?backup directory}"
sha256sum -c SHA256SUMS
test "$(mariadb --protocol=socket -BN -e 'SELECT @@event_scheduler')" != ON
mariadb --protocol=socket -e 'CREATE DATABASE review_restore_lab CHARACTER SET utf8mb4'
tmp=$(mktemp)
trap 'rm -f "$tmp"' EXIT
gzip -dc snapshot.sql.gz > "$tmp"
mariadb --protocol=socket --default-character-set=utf8mb4 review_restore_lab < "$tmp"
mariadb --protocol=socket -BN review_restore_lab -e "SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME" > "$tmp"
diff tables.tsv "$tmp"
mariadb --protocol=socket -BN review_restore_lab -e "SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME" > "$tmp"
diff triggers.tsv "$tmp"
mariadb --protocol=socket -BN review_restore_lab -e "SELECT COUNT(*) FROM log_edit UNION ALL SELECT COUNT(*) FROM log_edit_history UNION ALL SELECT COUNT(*) FROM log_edit_confirm UNION ALL SELECT COUNT(*) FROM log_edit_dispute" > "$tmp"
diff counts.tsv "$tmp"
mariadb-check --protocol=socket review_restore_lab
