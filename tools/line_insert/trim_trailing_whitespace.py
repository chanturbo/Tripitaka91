"""Strip trailing spaces/tabs from long book lines (book_detail >= MIN_LEN chars).

Only TRAILING whitespace is removed: leading indentation and interior spacing
are layout (centred headings, two-column lists) and are left untouched.

Each change is recorded in log_edit_history (source='whitespace_trim') so
sync_book_lines.php pushes it to apps and it can be reverted like any edit.

Usage:
  python tools/line_insert/trim_trailing_whitespace.py --target docker|production [--min-len 100] [--apply]
Without --apply it only reports (dry run) and rolls back.
"""
import argparse
import os
import sys

sys.stdout.reconfigure(encoding="utf-8")
sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))
import pymysql  # noqa: E402

ap = argparse.ArgumentParser()
ap.add_argument("--target", choices=["docker", "production"], required=True)
ap.add_argument("--min-len", type=int, default=100)
ap.add_argument("--apply", action="store_true")
args = ap.parse_args()

if args.target == "production":
    from tri91_secrets import production_db_config  # noqa: E402
    cfg = production_db_config()
else:
    cfg = dict(host="127.0.0.1", port=33091, user="root",
               password=os.environ["TRI91_DOCKER_ROOT_PW"], database="tripitaka91_craft")

conn = pymysql.connect(**cfg, charset="utf8mb4", autocommit=False)
try:
    with conn.cursor() as cur:
        cur.execute("SELECT DATABASE()")
        print("database:", cur.fetchone()[0])
        cur.execute(
            "SELECT book_id, book_pages, book_pages_sub, book_lines, book_line, book_detail, book_detail_old "
            "FROM tripitaka91_91book_line "
            "WHERE CHAR_LENGTH(book_detail) >= %s AND book_detail REGEXP '[ \\t]$' "
            "FOR UPDATE", (args.min_len,))
        rows = cur.fetchall()
        changed = removed = 0
        for b, p, ps, l, bl, d, old in rows:
            new = d.rstrip(" \t")
            if new == d:
                continue
            n = cur.execute(
                "UPDATE tripitaka91_91book_line SET book_detail = %s, book_edit = NOW() "
                "WHERE book_id = %s AND book_pages = %s AND book_line = %s AND book_detail = %s",
                (new, b, p, bl, d))
            if n != 1:
                raise RuntimeError(f"row changed underneath us: {b}-{p}-{l}")
            cur.execute(
                "INSERT INTO log_edit_history (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, "
                "tripitaka91_line, book_detail_before, book_detail_old_before, book_detail_after, applied_by, source) "
                "VALUES (%s, %s, %s, %s, %s, %s, %s, 'admin', 'whitespace_trim')",
                (b, p, ps, l, d, old, new))
            changed += 1
            removed += len(d) - len(new)
        print(f"rows trimmed: {changed}, characters removed: {removed}")
        cur.execute(
            "SELECT COUNT(*) FROM tripitaka91_91book_line "
            "WHERE CHAR_LENGTH(book_detail) >= %s AND book_detail REGEXP '[ \\t]$'", (args.min_len,))
        print("remaining long rows with trailing whitespace:", cur.fetchone()[0])
    if args.apply:
        conn.commit()
        print("COMMITTED")
    else:
        conn.rollback()
        print("dry run - rolled back")
except BaseException:
    conn.rollback()
    print("ROLLED BACK")
    raise
finally:
    conn.close()
