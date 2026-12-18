#!/bin/sh
# Disposable isolated server only. Run from the directory containing migration.sql.
set -eu
test -f /.dockerenv
test "$(ls /sys/class/net)" = lo
case "${1:-}" in trial[0-9]) db=$1;; *) exit 2;; esac
mariadb -e "CREATE DATABASE $db CHARACTER SET utf8mb4; CREATE DATABASE ${db}_fixture CHARACTER SET utf8mb4"
gzip -dc "$2/snapshot.sql.gz" > "/tmp/$db.sql"
mariadb "$db" < "/tmp/$db.sql"
mariadb --default-character-set=utf8mb4 "${db}_fixture" < fixture.sql
for name in "$db" "${db}_fixture"; do
    mariadb "$name" < migration.sql
    mariadb "$name" < migration.sql
    mariadb "$name" < verify.sql
    test "$(mariadb -BN "$name" -e 'SELECT ready FROM review_settings WHERE enabled=0')" = 1
    before=$(mariadb -BN "$name" -e 'CHECKSUM TABLE log_edit,log_edit_confirm,log_edit_dispute,log_edit_history,review_event')
    mariadb "$name" < rollback.sql
    mariadb "$name" < rollback.sql
    test "$(mariadb -BN "$name" -e 'SELECT ready FROM review_settings WHERE enabled=0')" = 0
    test -z "$(mariadb -BN "$name" -e "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME LIKE 'tri91_review_%'")"
    if [ "$name" != "$db" ]; then
        test "$(mariadb -BN "$name" -e 'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')" = log_edit_history_queue_audio
    fi
    test "$before" = "$(mariadb -BN "$name" -e 'CHECKSUM TABLE log_edit,log_edit_confirm,log_edit_dispute,log_edit_history,review_event')"
    mariadb "$name" < migration.sql
    echo "Rollback preserved checksums and existing triggers on $name"
done
