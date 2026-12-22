"""One-off: revert every not-yet-reverted bulk_auto_apply_script correction,
so each report goes back to the pending queue for a human to confirm by hand.

Per key, walks log_edit_history newest-first and only unwinds entries that are
still applied_by='bulk_auto_apply_script' and whose book_detail_after matches
the text immediately above it in the chain (live text for the newest entry).
Stops at the first mismatch or non-bulk_auto_apply_script entry, so anything
edited afterward by another source is left untouched.
"""
import sys
import bulk_apply_safe as b

REVERTED_BY = "revert_bulk_auto_apply_script_2026-12-22"
CHUNK = 500


def fetch_all_keys(conn):
    with conn.cursor() as cur:
        cur.execute(
            """SELECT DISTINCT tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line
               FROM log_edit_history
               WHERE applied_by="bulk_auto_apply_script" AND reverted_at IS NULL"""
        )
        return [
            (r["tripitaka91_book"], r["tripitaka91_page"], r["tripitaka91_page_sub"], r["tripitaka91_line"])
            for r in cur.fetchall()
        ]


def revert_key(conn, key):
    """Returns (status, reverted_count). Must run inside an open transaction."""
    book, page, page_sub, line = key
    with conn.cursor() as cur:
        cur.execute(
            """SELECT book_detail FROM tripitaka91_91book_line
               WHERE book_id=%s AND book_pages=%s AND book_pages_sub=%s AND book_lines=%s FOR UPDATE""",
            (book, page, page_sub, line),
        )
        row = cur.fetchone()
        if not row:
            return "no_line", 0
        current_text = row["book_detail"]

        cur.execute(
            """SELECT id, book_detail_before, book_detail_old_before, book_detail_after, applied_by, reverted_at
               FROM log_edit_history
               WHERE tripitaka91_book=%s AND tripitaka91_page=%s AND tripitaka91_page_sub=%s AND tripitaka91_line=%s
               ORDER BY id DESC""",
            (book, page, page_sub, line),
        )
        hist = cur.fetchall()

    reverted_ids = []
    text = current_text
    old_text = None
    for h in hist:
        if h["book_detail_after"] != text:
            break
        if h["applied_by"] != "bulk_auto_apply_script" or h["reverted_at"] is not None:
            break
        reverted_ids.append(h["id"])
        text = h["book_detail_before"]
        old_text = h["book_detail_old_before"]

    if not reverted_ids:
        return "no_change", 0

    with conn.cursor() as cur:
        cur.execute(
            """UPDATE tripitaka91_91book_line SET book_detail=%s, book_detail_old=%s
               WHERE book_id=%s AND book_pages=%s AND book_pages_sub=%s AND book_lines=%s""",
            (text, old_text, book, page, page_sub, line),
        )
        cur.execute(
            "UPDATE log_edit_history SET reverted_at=NOW(), reverted_by=%s WHERE id IN ("
            + ",".join(["%s"] * len(reverted_ids))
            + ")",
            [REVERTED_BY] + reverted_ids,
        )
        cur.execute(
            """UPDATE log_edit SET book_suscess=0
               WHERE tripitaka91_book=%s AND tripitaka91_page=%s AND tripitaka91_page_sub=%s AND tripitaka91_line=%s""",
            (book, page, page_sub, line),
        )
    return "reverted", len(reverted_ids)


def main():
    conn = b.connect("production")
    keys = fetch_all_keys(conn)
    print(f"{len(keys)} distinct keys to process", flush=True)

    counts = {"reverted": 0, "no_change": 0, "no_line": 0}
    total_history_reverted = 0
    skipped_keys = []

    for i in range(0, len(keys), CHUNK):
        chunk = keys[i : i + CHUNK]
        conn.begin()
        try:
            for key in chunk:
                status, n = revert_key(conn, key)
                counts[status] += 1
                total_history_reverted += n
                if status == "no_change":
                    skipped_keys.append(key)
            conn.commit()
        except Exception as e:
            conn.rollback()
            print(f"CHUNK FAILED at offset {i}: {e}", file=sys.stderr)
            raise
        print(
            f"  {min(i + CHUNK, len(keys))}/{len(keys)} keys processed "
            f"(reverted={counts['reverted']} no_change={counts['no_change']} no_line={counts['no_line']})",
            flush=True,
        )

    conn.close()
    print("\nDone.")
    print("counts:", counts)
    print("total history rows marked reverted:", total_history_reverted)

    with open("output/_revert_skipped_keys.txt", "w", encoding="utf-8") as f:
        for k in skipped_keys:
            f.write(f"{k}\n")
    print(f"skipped (no_change) keys written to output/_revert_skipped_keys.txt: {len(skipped_keys)}")


if __name__ == "__main__":
    main()
