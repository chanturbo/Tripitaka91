"""
One-time backfill for tripitaka91_91book_line.book_pages_sub on the 2 known
lettered-sub-page buckets (book 82 page 18, book 68 page 177). Run AFTER
Stage A of migration.sql has added the column.

Detects each lettered sub-page boundary via the inline header text embedded
in book_detail (e.g. "...หน้าที่ 18ก") and assigns that letter to every row
from the header onward, until the next header or end of the bucket. Rows
before the first header get '' (the plain, unlettered page).

Reads DB credentials from public_site/workspace/db_connect.php (single
source of truth, not duplicated here) and connects via the external dev
tunnel, same style as tools/log_edit_bulk_review/analyze_log_edit.py.
"""

import os
import re

import pymysql

REPO_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), "..", ".."))
DB_CONNECT_PHP = os.path.join(REPO_ROOT, "public_site", "workspace", "db_connect.php")

with open(DB_CONNECT_PHP, "r", encoding="utf-8") as f:
    _db_connect_src = f.read()

DB_USER = re.search(r"\$DBuser\s*=\s*'([^']*)'", _db_connect_src).group(1)
DB_PASS = re.search(r"\$DBpass\s*=\s*'([^']*)'", _db_connect_src).group(1)
DB_NAME = re.search(r"\$DB\s*=\s*'([^']*)'", _db_connect_src).group(1)

HEADER_RE = re.compile(r"หน้าที่\s*(\d+)([ก-ฮ])")
BUCKETS = [(82, 18), (68, 177)]

conn = pymysql.connect(
    host="45.91.133.62",
    port=33062,
    user=DB_USER,
    password=DB_PASS,
    database=DB_NAME,
    charset="utf8mb4",
    cursorclass=pymysql.cursors.DictCursor,
)

try:
    for book_id, book_pages in BUCKETS:
        with conn.cursor() as cur:
            cur.execute(
                """
                SELECT book_line, book_detail FROM tripitaka91_91book_line
                WHERE book_id=%s AND book_pages=%s ORDER BY book_line
                """,
                (book_id, book_pages),
            )
            rows = cur.fetchall()

        current_sub = ""  # rows before the first header -> '' (plain page)
        updates = []
        for r in rows:
            m = HEADER_RE.search(r["book_detail"] or "")
            if m and int(m.group(1)) == book_pages:
                current_sub = m.group(2)
            updates.append((r["book_line"], current_sub))

        with conn.cursor() as cur:
            for book_line, sub in updates:
                cur.execute(
                    """
                    UPDATE tripitaka91_91book_line SET book_pages_sub=%s
                    WHERE book_id=%s AND book_pages=%s AND book_line=%s
                    """,
                    (sub, book_id, book_pages, book_line),
                )
        conn.commit()

        distinct_subs = sorted(set(s for _, s in updates))
        print(
            f"book_id={book_id} page={book_pages}: {len(updates)} rows updated, "
            f"{len(distinct_subs)} distinct sub-pages = {distinct_subs}"
        )
finally:
    conn.close()
