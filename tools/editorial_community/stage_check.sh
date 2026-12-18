#!/bin/sh
# Run only after preflight.py --full-schema in a fresh isolated lab.
set -eu
test -f /.dockerenv
test "$(ls /sys/class/net)" = lo
cd "$(dirname "$0")"
query() { mariadb -BN "$1" -e "$2"; }
test "$(query rehearsal 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')" = 29
test "$(query rehearsal 'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()')" = 2
test "$(query rehearsal 'SELECT COUNT(*) FROM users')" = 0
WRITE_FREEZE_CONFIRMED=yes sh backup.sh rehearsal /tmp/stage-original
sh restore_lab.sh /tmp/stage-original
db=review_restore_lab
checksums() {
    while read -r table engine; do
        query "$1" "CHECKSUM TABLE \`$table\` EXTENDED" | cut -f2
    done < /tmp/stage-original/tables.tsv
}
checksums rehearsal > /tmp/original.sum
test "$(wc -l < /tmp/original.sum)" = 29
if grep -q NULL /tmp/original.sum; then exit 2; fi
check_original() {
    checksums "$db" > /tmp/restored.sum
    diff /tmp/original.sum /tmp/restored.sum
    echo '29 table checksums match'
}
check_original
expected=$(query "$db" "SELECT (SELECT COUNT(*) FROM log_edit)+(SELECT COUNT(*) FROM log_edit_confirm)+(SELECT COUNT(*) FROM log_edit_history)+(SELECT COUNT(*) FROM log_edit_history WHERE reverted_at IS NOT NULL)+(SELECT COUNT(*) FROM log_edit_dispute)+(SELECT COUNT(*) FROM log_edit_dispute WHERE resolved_at IS NOT NULL)")
for cycle in 1 2; do
    mariadb "$db" < migration.sql
    test "$(query "$db" "SELECT COUNT(*) FROM review_event")" = "$expected"
    test "$(query "$db" "SELECT ready FROM review_settings WHERE enabled=0")" = 1
    check_original
done
mariadb "$db" < verify.sql
events=$(query "$db" "CHECKSUM TABLE review_event EXTENDED")
{ echo 'SET @enable_review=1;'; cat feature.sql; } | mariadb "$db"
test "$(query "$db" 'SELECT enabled FROM review_settings')" = 1
mariadb "$db" < feature.sql
test "$(query "$db" 'SELECT enabled FROM review_settings')" = 0
mariadb "$db" < rollback.sql
check_original
test "$events" = "$(query "$db" "CHECKSUM TABLE review_event EXTENDED")"
query "$db" 'SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME' > /tmp/left.tsv
diff /tmp/stage-original/triggers.tsv /tmp/left.tsv
mariadb "$db" < migration.sql
check_original
test "$events" = "$(query "$db" "CHECKSUM TABLE review_event EXTENDED")"
echo "Stage verified with $expected events"
