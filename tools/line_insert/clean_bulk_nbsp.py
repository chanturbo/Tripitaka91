"""Replace non-breaking spaces (U+00A0) that the 2026-12-12 bulk auto-apply
copied into book lines from reporters' corrections.

Rule per run of NBSPs:
  * touching a normal space/tab or the start/end of the line -> removed
  * between two non-space characters -> same number of normal spaces
  * REMOVE_JOIN lines: the original text had no gap there -> removed
Each change is logged in log_edit_history (source='nbsp_cleanup').

Usage: python tools/line_insert/clean_bulk_nbsp.py --target docker|production [--apply]
"""
import argparse
import os
import re
import sys

sys.stdout.reconfigure(encoding="utf-8")
sys.path.insert(0, os.path.join(os.path.dirname(__file__), ".."))
import pymysql  # noqa: E402

REMOVE_JOIN = {(78, 1017, 19), (3, 1075, 21)}


def clean(text, join):
    def repl(m):
        s, e = m.start(), m.end()
        before = text[s - 1] if s > 0 else ""
        after = text[e] if e < len(text) else ""
        if join or before in ("", " ", "\t") or after in ("", " ", "\t"):
            return ""
        return " " * (e - s)
    out = re.sub("\u00a0+", repl, text)
    if text.endswith("\u00a0"):
        out = out.rstrip(" ")
    return out


ap = argparse.ArgumentParser()
ap.add_argument("--target", choices=["docker", "production"], required=True)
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
    cur = conn.cursor()
    cur.execute("""SELECT DISTINCT t.book_id, t.book_pages, t.book_pages_sub, t.book_lines, t.book_detail, t.book_detail_old
        FROM log_edit_history h JOIN tripitaka91_91book_line t
          ON t.book_id = h.tripitaka91_book AND t.book_pages = h.tripitaka91_page
         AND t.book_pages_sub = h.tripitaka91_page_sub AND t.book_lines = h.tripitaka91_line
        WHERE h.source = 'bulk_auto_apply' AND h.reverted_at IS NULL
          AND INSTR(h.book_detail_after, UNHEX('C2A0')) > 0 AND INSTR(h.book_detail_before, UNHEX('C2A0')) = 0
          AND INSTR(t.book_detail, UNHEX('C2A0')) > 0""")
    rows = cur.fetchall()
    n = 0
    for b, p, ps, l, d, old in rows:
        new = clean(d, (b, p, l) in REMOVE_JOIN)
        assert "\u00a0" not in new and new != d
        print(f"{b}-{p}-{l}{ps}\n   {d!r}\n-> {new!r}")
        cur.execute("UPDATE tripitaka91_91book_line SET book_detail=%s, book_edit=NOW() "
                    "WHERE book_id=%s AND book_pages=%s AND book_pages_sub=%s AND book_lines=%s "
                    "AND BINARY book_detail = BINARY %s", (new, b, p, ps, l, d))
        if cur.rowcount != 1:
            raise RuntimeError(f"{b}-{p}-{l}: expected 1 row, got {cur.rowcount}")
        cur.execute("INSERT INTO log_edit_history (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, "
                    "tripitaka91_line, book_detail_before, book_detail_old_before, book_detail_after, applied_by, source) "
                    "VALUES (%s,%s,%s,%s,%s,%s,%s,'admin','nbsp_cleanup')", (b, p, ps, l, d, old, new))
        n += 1
    print("rows cleaned:", n)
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
