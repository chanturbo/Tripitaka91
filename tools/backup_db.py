"""
Read-only logical backup of the production MariaDB databases to .sql.gz files.

Why not mysqldump: the only local mysqldump (AppServ 5.0.51) predates utf8mb4
and mangles Thai text from MariaDB 10.6. This streams each table over pymysql
inside one consistent-snapshot transaction and writes restorable SQL:

    gunzip -c tripitaka91_dbnew.sql.gz | mysql -u root -p

Usage:
    python tools/backup_db.py OUTPUT_DIR [db_name ...]
    (default databases: tripitaka91_dbnew test_log)
Writes OUTPUT_DIR/<db>.sql.gz plus OUTPUT_DIR/<db>.manifest.txt (row counts).
"""

import datetime
import decimal
import gzip
import os
import sys
import time

import pymysql
import pymysql.cursors
from pymysql.converters import escape_string

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from tri91_secrets import production_db_config  # noqa: E402

BATCH_ROWS = 500          # rows per INSERT statement
MAX_STMT_BYTES = 1 << 20  # also cut an INSERT at ~1 MiB


def q(name):
    return "`" + name.replace("`", "``") + "`"


def lit(conn, v):
    if v is None:
        return "NULL"
    if isinstance(v, bool):
        return "1" if v else "0"
    if isinstance(v, (int, float, decimal.Decimal)):
        return str(v)
    if isinstance(v, (bytes, bytearray)):
        return "0x" + v.hex() if v else "''"
    if isinstance(v, (datetime.datetime, datetime.date, datetime.time)):
        return "'" + str(v) + "'"
    if isinstance(v, datetime.timedelta):
        total = int(v.total_seconds())
        sign = "-" if total < 0 else ""
        total = abs(total)
        return "'%s%02d:%02d:%02d'" % (sign, total // 3600, total // 60 % 60, total % 60)
    if isinstance(v, set):
        v = ",".join(sorted(v))
    return "'" + escape_string(str(v)) + "'"


def dump_db(cfg, db, out_dir):
    conn = pymysql.connect(**dict(cfg, database=db), charset="utf8mb4",
                           cursorclass=pymysql.cursors.SSCursor, read_timeout=3600)
    meta = conn.cursor(pymysql.cursors.Cursor)
    meta.execute("SET SESSION net_write_timeout=3600, net_read_timeout=3600")
    meta.execute("SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ")
    meta.execute("START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY")

    meta.execute("SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES "
                 "WHERE TABLE_SCHEMA=%s ORDER BY TABLE_NAME", (db,))
    objs = meta.fetchall()
    tables = [t for t, typ in objs if typ != "VIEW"]
    views = [t for t, typ in objs if typ == "VIEW"]

    path = os.path.join(out_dir, db + ".sql.gz")
    tmp = path + ".part"
    manifest = []
    with gzip.open(tmp, "wt", encoding="utf-8", compresslevel=6) as out:
        out.write("-- Backup of `%s` taken %s (consistent snapshot)\n" % (db, datetime.datetime.now().isoformat(timespec="seconds")))
        out.write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n"
                  "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\nSET time_zone='+00:00';\n")
        out.write("CREATE DATABASE IF NOT EXISTS %s /*!40100 DEFAULT CHARACTER SET utf8mb4 */;\nUSE %s;\n\n" % (q(db), q(db)))
        meta.execute("SET SESSION time_zone='+00:00'")

        for t in tables:
            t0 = time.time()
            meta.execute("SHOW CREATE TABLE " + q(t))
            ddl = meta.fetchone()[1]
            meta.execute("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=%s "
                         "AND TABLE_NAME=%s AND EXTRA NOT LIKE '%%GENERATED%%' ORDER BY ORDINAL_POSITION", (db, t))
            cols = [r[0] for r in meta.fetchall()]
            meta.execute("SELECT COUNT(*) FROM " + q(t))
            expected = meta.fetchone()[0]

            out.write("--\n-- Table %s\n--\nDROP TABLE IF EXISTS %s;\n%s;\n\n" % (q(t), q(t), ddl))
            head = "INSERT INTO %s (%s) VALUES\n" % (q(t), ",".join(q(c) for c in cols))
            cur = conn.cursor()
            cur.execute("SELECT %s FROM %s" % (",".join(q(c) for c in cols), q(t)))
            n, buf, size = 0, [], 0
            for row in cur:
                s = "(" + ",".join(lit(conn, v) for v in row) + ")"
                buf.append(s)
                size += len(s)
                n += 1
                if len(buf) >= BATCH_ROWS or size >= MAX_STMT_BYTES:
                    out.write(head + ",\n".join(buf) + ";\n")
                    buf, size = [], 0
            if buf:
                out.write(head + ",\n".join(buf) + ";\n")
            cur.close()
            out.write("\n")
            status = "OK" if n == expected else "MISMATCH (expected %d)" % expected
            manifest.append("%-40s %12d  %s" % (t, n, status))
            print("  %s.%s: %d rows %s [%.0fs]" % (db, t, n, status, time.time() - t0), flush=True)

        for v in views:
            meta.execute("SHOW CREATE VIEW " + q(v))
            out.write("DROP VIEW IF EXISTS %s;\n%s;\n\n" % (q(v), meta.fetchone()[1]))
            manifest.append("%-40s %12s  VIEW" % (v, "-"))

        out.write("SET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n-- end of backup\n")

    meta.execute("COMMIT")
    conn.close()
    os.replace(tmp, path)
    with open(os.path.join(out_dir, db + ".manifest.txt"), "w", encoding="utf-8") as fh:
        fh.write("\n".join(manifest) + "\n")
    return path, manifest


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    out_dir = sys.argv[1]
    dbs = sys.argv[2:] or ["tripitaka91_dbnew", "test_log"]
    os.makedirs(out_dir, exist_ok=True)
    cfg = production_db_config()
    cfg.pop("database", None)
    bad = False
    for db in dbs:
        print("Dumping %s ..." % db, flush=True)
        path, manifest = dump_db(cfg, db, out_dir)
        bad |= any("MISMATCH" in m for m in manifest)
        print("  -> %s (%.1f MB)" % (path, os.path.getsize(path) / 1048576), flush=True)
    sys.exit(1 if bad else 0)


if __name__ == "__main__":
    main()
