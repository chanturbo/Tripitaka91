"""
LLM-judge semantic review for the "safe" log_edit buckets (auto_apply +
manual_fulltext). Sits between the mechanical classification in
bulk_apply_safe.py (classify_all/eligibility -- reused here, not duplicated)
and the actual write step (apply_safe()). Never writes to
tripitaka91_91book_line or log_edit -- `collect` does upsert into the
read-only reporting table log_edit_llm_verdict (surfaced in console.php's
"ผลตรวจสอบ AI" tab), but that table is never consulted by the apply gate;
applying a correction stays bulk_apply_safe.py's job (--verdicts-file) per
the closed-scope principle. See LOG_EDIT_LLM_SEMANTIC_REVIEW.md for the
full design and the reasoning behind every choice below (closed-scope
principle, resumability, the two dictionary tables used as hints,
cost/time estimate).

Requires: pip install anthropic
Requires: Anthropic credentials -- either `ant auth login`, or the
ANTHROPIC_API_KEY environment variable set. Nothing in this script can
supply that for you.

Usage:
    python llm_review.py submit --target {local,production}
    python llm_review.py status
    python llm_review.py collect
    python llm_review.py report

submit/status/collect are all safe to re-run after an interruption (rate
limit, lost connection, closed terminal) -- state is saved incrementally to
output/llm_batches.json and output/llm_verdicts.jsonl, and already-covered
keys are always skipped rather than resubmitted.
"""

import argparse
import json
import os
import re
import sys
import uuid
from collections import defaultdict

import anthropic
from anthropic.types.message_create_params import MessageCreateParamsNonStreaming
from anthropic.types.messages.batch_create_params import Request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
from bulk_apply_safe import TARGETS, classify_all, connect, eligibility, fetch_chunk_data  # noqa: E402
from tri91_secrets import anthropic_api_key  # noqa: E402


def anthropic_client():
    """ANTHROPIC_API_KEY env var takes precedence (same as the SDK's own
    default); falls back to tri91_config/secrets.php's 'anthropic_api_key'
    entry -- see tri91_secrets.anthropic_api_key()."""
    return anthropic.Anthropic(api_key=anthropic_api_key())

OUTDIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), "output")
BATCHES_STATE_PATH = os.path.join(OUTDIR, "llm_batches.json")
VERDICTS_PATH = os.path.join(OUTDIR, "llm_verdicts.jsonl")

MODEL = "claude-haiku-5-5"
# Batch API limit is 100,000 requests/batch -- chunked well below that so a
# single chunk is still easy to inspect/resubmit on its own (design doc:
# "Splitting into sub-batches").
CHUNK_SIZE = 5000
# Haiku 5.5 thinks by default even at low effort, and that thinking counts
# toward max_tokens -- generous headroom here costs nothing extra (Batch API
# bills actual tokens used, not the cap) but avoids truncation turning a
# clean verdict into an unparseable one. Measured: a whole-page-context retry
# prompt pushed thinking alone to ~880 tokens, truncating the JSON at 1024 --
# bumped with real headroom above that.
MAX_TOKENS = 2048

JUDGE_SYSTEM_PROMPT = """\
คุณเป็นผู้ตรวจทานคำแก้ไขในพระไตรปิฎกและอรรถกถาแปล (ภาษาไทยปนคำบาลี)
มีผู้แจ้งว่าคำหนึ่งในบรรทัดพิมพ์ผิด และเสนอคำที่ถูกต้องมาแทน

หน้าที่ของคุณคือตัดสินว่าการแก้ไขนี้สมเหตุสมผลหรือไม่ -- ไม่ใช่ตรวจว่า
ประโยคสมบูรณ์แบบทางไวยากรณ์ แต่ตรวจว่าคำที่เสนอมาเป็นคำที่ควรอยู่ใน
บริบทนี้จริง ๆ (เช่น เป็นคำบาลี/ไทยที่สมเหตุสมผลตามความหมายและบริบทของ
ประโยค ไม่ใช่คำที่เปลี่ยนความหมายไปคนละเรื่อง ไม่ใช่การแก้ที่ผิดซ้อนผิด
และไม่ใช่การเปลี่ยนคำบาลีที่ถูกต้องอยู่แล้วให้เป็นคำอื่นที่ดูคล้ายกัน)

ตอบเป็น JSON เท่านั้น บรรทัดเดียว ไม่มีข้อความอื่นนอกเหนือจาก JSON
ตามสคีมานี้:
{"verdict": "ok" | "suspicious" | "uncertain", "reason": "<เหตุผลสั้น ๆ ภาษาไทย ไม่เกิน 1 ประโยค>"}

- "ok" = การแก้ไขนี้สมเหตุสมผล น่าเชื่อว่าเป็นการแก้ typo จริง
- "suspicious" = สงสัยว่าคำที่ "แก้" เองนั้นผิด หรือเปลี่ยนความหมายไปคนละเรื่อง
- "uncertain" = ข้อมูลไม่พอให้ตัดสินมั่นใจ (บรรทัดสั้นเกินไป เป็นชื่อเฉพาะ
  หรือศัพท์บาลีที่กำกวม)

สำคัญเรื่องรูปแบบคำตอบ (ห้ามฝ่าฝืนแม้แต่ข้อเดียว):
- ห้ามใส่ ```  หรือ ```json หรือเครื่องหมาย code block ใด ๆ ล้อม JSON
- ห้ามมีคำอธิบาย คำนำ หรือข้อความใด ๆ ก่อนหรือหลัง JSON
- ห้ามขึ้นบรรทัดใหม่ภายใน JSON -- ต้องเป็น JSON object เดียวบรรทัดเดียวเท่านั้น
- ถ้าไม่มั่นใจว่าจะตอบอย่างไร ให้ตอบ {"verdict": "uncertain", "reason": "..."}
  แทน -- ห้ามตอบเป็นข้อความอธิบายแทน JSON โดยเด็ดขาด

ตัวอย่างคำตอบที่ถูกต้อง (ทั้งบรรทัด ไม่มีอะไรอื่นเลย):
{"verdict": "ok", "reason": "คำที่แก้เป็นศัพท์บาลีที่ถูกต้องตามบริบท"}
"""


_JSON_OBJECT_RE = re.compile(r"\{.*\}", re.DOTALL)


def parse_verdict_text(text):
    """Parses the judge's reply into (verdict, reason). Tries a strict parse
    first (the common case); on failure, strips markdown code fences and
    retries, then falls back to extracting the first {...} substring (covers
    a stray preamble/trailing sentence around otherwise-valid JSON). Raises
    ValueError if nothing yields a valid verdict -- caller treats that as
    "uncertain" (fail-closed), same as before."""
    candidates = [text.strip()]

    fenced = text.strip()
    if fenced.startswith("```"):
        fenced = re.sub(r"^```[a-zA-Z]*\n?", "", fenced)
        fenced = re.sub(r"```$", "", fenced).strip()
        candidates.append(fenced)

    match = _JSON_OBJECT_RE.search(text)
    if match:
        candidates.append(match.group(0))

    for candidate in candidates:
        try:
            parsed = json.loads(candidate)
        except (json.JSONDecodeError, AttributeError):
            continue
        if not isinstance(parsed, dict) or "verdict" not in parsed:
            continue
        verdict = parsed.get("verdict", "uncertain")
        reason = parsed.get("reason", "")
        if verdict not in ("ok", "suspicious", "uncertain"):
            return "uncertain", f"unexpected verdict value: {verdict!r}"
        return verdict, reason

    raise ValueError("could not parse LLM response as JSON")


def new_custom_id():
    """Batch API requires custom_id to match ^[a-zA-Z0-9_-]{1,64}$ -- a
    location key can't be encoded directly into it, since book_pages_sub can
    contain Thai letters (the lettered-sub-page feature) which don't fit
    that pattern at all. Use an opaque UUID instead; the real
    (bucket, key) mapping lives in the batch's "items" list in
    llm_batches.json, looked up by custom_id at collect time."""
    return uuid.uuid4().hex


def load_json(path, default):
    if not os.path.exists(path):
        return default
    with open(path, "r", encoding="utf-8") as f:
        return json.load(f)


def save_json(path, data):
    os.makedirs(OUTDIR, exist_ok=True)
    with open(path, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=2)


def load_verdicts():
    """{key_tuple: {"key","bucket","verdict","reason"}}; later lines win."""
    verdicts = {}
    if os.path.exists(VERDICTS_PATH):
        with open(VERDICTS_PATH, "r", encoding="utf-8") as f:
            for line in f:
                line = line.strip()
                if not line:
                    continue
                row = json.loads(line)
                verdicts[tuple(row["key"])] = row
    return verdicts


def append_verdicts(rows):
    os.makedirs(OUTDIR, exist_ok=True)
    with open(VERDICTS_PATH, "a", encoding="utf-8") as f:
        for row in rows:
            f.write(json.dumps(row, ensure_ascii=False) + "\n")


def upsert_verdicts_to_db(conn, rows):
    """Mirrors `rows` (same shape as append_verdicts) into log_edit_llm_verdict
    on `conn`'s target DB, so console.php's "ผลตรวจสอบ AI" tab (which runs on
    the web server, with no access to the local llm_verdicts.jsonl file) can
    read them too. Chunked multi-row upsert, same shape as every other
    batched write in this project -- see tools/log_edit_llm_verdict_migration/
    migration.sql for the table.
    """
    chunk_size = 500
    with conn.cursor() as cur:
        for i in range(0, len(rows), chunk_size):
            chunk = rows[i : i + chunk_size]
            cur.executemany(
                """
                INSERT INTO log_edit_llm_verdict
                    (book_id, book_pages, book_pages_sub, book_lines, verdict, reason, reviewed_at)
                VALUES (%s, %s, %s, %s, %s, %s, NOW())
                ON DUPLICATE KEY UPDATE
                    verdict = VALUES(verdict), reason = VALUES(reason), reviewed_at = VALUES(reviewed_at)
                """,
                [
                    (row["key"][0], row["key"][1], row["key"][2], row["key"][3], row["verdict"], (row["reason"] or "")[:255])
                    for row in chunk
                ],
            )
    conn.commit()


def collect_candidates(conn, safe):
    """Re-derives old/new text + word pairs for every safe key (not just the
    20-sample classify_all() keeps for its own dry-run report)."""
    all_keys = safe["auto_apply"] + safe["manual_fulltext"]
    candidates = []
    read_chunk = 2000
    for i in range(0, len(all_keys), read_chunk):
        chunk = all_keys[i : i + read_chunk]
        rows_by_key, current_by_key = fetch_chunk_data(conn, chunk)
        for key in chunk:
            rows = rows_by_key.get(key)
            if not rows:
                continue
            current_text, _ = current_by_key.get(key, (None, None))
            elig = eligibility(rows, current_text)
            if elig is None:
                continue
            candidates.append({"key": key, **elig})
    return candidates


def dict_hint_lookup(conn, words):
    """words: correct-word strings to check. Returns {word: hint_string},
    distinguishing tripitaka91_dictbt (the more authoritative "ฉบับประมวล
    ศัพท์" glossary) from tripitaka91_dict (the general Thai-Pali dictionary)
    -- see LOG_EDIT_LLM_SEMANTIC_REVIEW.md."""
    words = sorted({w for w in words if w})
    if not words:
        return {}

    in_dict, in_dictbt = set(), set()
    with conn.cursor() as cur:
        for i in range(0, len(words), 500):
            chunk = words[i : i + 500]
            placeholders = ",".join(["%s"] * len(chunk))
            cur.execute(
                f"SELECT DISTINCT buddic_word FROM tripitaka91_dict WHERE buddic_word IN ({placeholders})",
                chunk,
            )
            in_dict.update(r["buddic_word"] for r in cur.fetchall())
            cur.execute(
                f"SELECT DISTINCT buddic_bt_word FROM tripitaka91_dictbt WHERE buddic_bt_word IN ({placeholders})",
                chunk,
            )
            in_dictbt.update(r["buddic_bt_word"] for r in cur.fetchall())

    hints = {}
    for w in words:
        if w in in_dictbt and w in in_dict:
            hints[w] = "พบทั้งสองแหล่ง"
        elif w in in_dictbt:
            hints[w] = "พบในฉบับประมวลศัพท์"
        elif w in in_dict:
            hints[w] = "พบในพจนานุกรมทั่วไป"
        else:
            hints[w] = "ไม่พบในทั้งสองแหล่ง"
    return hints


def build_prompt_text(cand, dict_hints, context_block=None):
    if cand["bucket"] == "auto_apply" and cand.get("pairs"):
        wrong = "; ".join(p[0] for p in cand["pairs"])
        correct = "; ".join(p[1] for p in cand["pairs"])
        hint = dict_hints.get(cand["pairs"][0][1], "ไม่ทราบ")
    else:
        wrong = "(แก้ทั้งบรรทัดโดยผู้ตรวจ ไม่ใช่คำเดียว)"
        correct = "(ดูบรรทัดใหม่)"
        hint = "ไม่เกี่ยวข้อง (เป็นการแก้ทั้งบรรทัด)"

    prefix = f"{context_block}\n\n" if context_block else ""
    return (
        f"{prefix}"
        f"บรรทัดเดิม: {cand['old_text']}\n"
        f"บรรทัดใหม่ (หลังแก้): {cand['new_text']}\n"
        f"คำที่แจ้งว่าผิด: {wrong}\n"
        f"คำที่แจ้งว่าถูก: {correct}\n"
        f"พบคำที่แจ้งว่าถูกในพจนานุกรมหรือไม่: {hint}\n"
    )


def fetch_page_text(conn, page_keys, insert_batch=2000):
    """page_keys: iterable of (book, page, page_sub). Returns
    {page_key: [(line_no, book_detail), ...]} ordered by book_lines -- used to
    give the judge the whole page as extra context on a retry (see
    build_page_context_block)."""
    page_keys = list(dict.fromkeys(page_keys))  # de-dup, keep order
    result = defaultdict(list)
    if not page_keys:
        return result
    with conn.cursor() as cur:
        cur.execute("DROP TEMPORARY TABLE IF EXISTS le_bulk_pages")
        cur.execute(
            """CREATE TEMPORARY TABLE le_bulk_pages (
                book_id INT NOT NULL,
                book_pages INT NOT NULL,
                book_pages_sub VARCHAR(5) NOT NULL DEFAULT '',
                PRIMARY KEY (book_id, book_pages, book_pages_sub)
            ) ENGINE=InnoDB"""
        )
        for i in range(0, len(page_keys), insert_batch):
            chunk = page_keys[i : i + insert_batch]
            placeholders = ",".join(["(%s,%s,%s)"] * len(chunk))
            params = [v for k in chunk for v in k]
            cur.execute(f"INSERT IGNORE INTO le_bulk_pages VALUES {placeholders}", params)
        cur.execute(
            """SELECT l.book_id, l.book_pages, l.book_pages_sub, l.book_lines, l.book_detail
               FROM le_bulk_pages t
               JOIN tripitaka91_91book_line l
                 ON l.book_id = t.book_id AND l.book_pages = t.book_pages AND l.book_pages_sub = t.book_pages_sub
               ORDER BY l.book_id, l.book_pages, l.book_pages_sub, l.book_lines"""
        )
        for row in cur.fetchall():
            key = (row["book_id"], row["book_pages"], row["book_pages_sub"])
            result[key].append((row["book_lines"], row["book_detail"] or ""))
        cur.execute("DROP TEMPORARY TABLE le_bulk_pages")
    return result


def build_page_context_block(page_lines, target_line):
    """page_lines: [(line_no, text), ...] for one page, from fetch_page_text.
    Marks the line under review with >> so the judge can tell it apart from
    the surrounding context it's allowed to read but not meant to re-judge."""
    if not page_lines:
        return None
    marked = "\n".join(
        f"{'>>' if ln == target_line else '  '} [บรรทัด {ln}] {text}" for ln, text in page_lines
    )
    return (
        "ข้อความทั้งหน้า (เพื่อใช้เป็นบริบทประกอบการตัดสินใจเท่านั้น -- "
        "บรรทัดที่ต้องตัดสินคือบรรทัดที่มีเครื่องหมาย >> กำกับ):\n" + marked
    )


def cmd_submit(args):
    conn = connect(args.target)
    print(f"Connected to {args.target}")

    print("Classifying candidates (reusing bulk_apply_safe.classify_all)...")
    _counts, _samples, safe = classify_all(conn)
    candidates = collect_candidates(conn, safe)
    print(
        f"Found {len(candidates)} safe candidates "
        f"({len(safe['auto_apply'])} auto_apply + {len(safe['manual_fulltext'])} manual_fulltext)"
    )

    verdict_rows = load_verdicts()
    already_verdicted = set(verdict_rows.keys())
    batches_state = load_json(BATCHES_STATE_PATH, [])
    already_in_flight = {
        tuple(item["key"]) for b in batches_state if not b["collected"] for item in b["items"]
    }

    retry_uncertain_keys = set()
    if args.retry_reason:
        retry_keys = {
            k for k, row in verdict_rows.items() if row.get("reason") == args.retry_reason
        }
        retry_keys -= already_in_flight  # never double-submit something still mid-flight
        already_verdicted -= retry_keys
        print(f"--retry-reason: re-queuing {len(retry_keys)} previously-verdicted candidates for resubmission")

    if args.retry_uncertain:
        retry_uncertain_keys = {k for k, row in verdict_rows.items() if row.get("verdict") == "uncertain"}
        retry_uncertain_keys -= already_in_flight
        already_verdicted -= retry_uncertain_keys
        print(
            f"--retry-uncertain: re-queuing {len(retry_uncertain_keys)} previously-uncertain candidates "
            "for resubmission with whole-page context"
        )

    skip_keys = already_verdicted | already_in_flight

    pending = [c for c in candidates if c["key"] not in skip_keys]
    print(
        f"{len(pending)} candidates not yet reviewed "
        f"(skipping {len(candidates) - len(pending)} already verdicted or in-flight)"
    )
    if args.limit is not None:
        pending = pending[: args.limit]
        print(f"--limit {args.limit}: submitting only the first {len(pending)}")
    if not pending:
        print("Nothing new to submit.")
        conn.close()
        return

    correct_words = [
        p[1]
        for c in pending
        if c["bucket"] == "auto_apply" and c.get("pairs")
        for p in c["pairs"]
    ]
    dict_hints = dict_hint_lookup(conn, correct_words)

    page_text_by_key = {}
    if retry_uncertain_keys:
        page_keys_needed = [
            (c["key"][0], c["key"][1], c["key"][2]) for c in pending if c["key"] in retry_uncertain_keys
        ]
        page_text_by_page = fetch_page_text(conn, page_keys_needed)
        for c in pending:
            if c["key"] in retry_uncertain_keys:
                page_key = (c["key"][0], c["key"][1], c["key"][2])
                page_text_by_key[c["key"]] = page_text_by_page.get(page_key, [])

    conn.close()

    client = anthropic_client()

    for i in range(0, len(pending), CHUNK_SIZE):
        chunk = pending[i : i + CHUNK_SIZE]
        requests = []
        items = []
        for cand in chunk:
            custom_id = new_custom_id()
            items.append({"custom_id": custom_id, "bucket": cand["bucket"], "key": list(cand["key"])})
            context_block = None
            if cand["key"] in page_text_by_key:
                context_block = build_page_context_block(page_text_by_key[cand["key"]], cand["key"][3])
            requests.append(
                Request(
                    custom_id=custom_id,
                    params=MessageCreateParamsNonStreaming(
                        model=MODEL,
                        max_tokens=MAX_TOKENS,
                        output_config={"effort": "low"},
                        system=JUDGE_SYSTEM_PROMPT,
                        messages=[{"role": "user", "content": build_prompt_text(cand, dict_hints, context_block)}],
                    ),
                )
            )

        batch = client.messages.batches.create(requests=requests)
        print(f"Submitted batch {batch.id} with {len(requests)} requests ({i + len(chunk)}/{len(pending)})")

        # Save immediately after this chunk's create() succeeds, before the
        # next chunk -- a later failure never loses track of batches already
        # submitted (design doc: "Resilience to API rate limits").
        batches_state.append(
            {"batch_id": batch.id, "target": args.target, "items": items, "collected": False}
        )
        save_json(BATCHES_STATE_PATH, batches_state)

    print(f"\nDone. State recorded in {BATCHES_STATE_PATH}")
    print("Run `llm_review.py status` to check progress, then `collect` once batches end.")


def cmd_status(args):
    batches_state = load_json(BATCHES_STATE_PATH, [])
    if not batches_state:
        print("No batches submitted yet.")
        return

    client = anthropic_client()
    for b in batches_state:
        if b["collected"]:
            print(f"{b['batch_id']}: already collected ({len(b['items'])} requests)")
            continue
        batch = client.messages.batches.retrieve(b["batch_id"])
        print(
            f"{b['batch_id']}: {batch.processing_status} "
            f"(succeeded={batch.request_counts.succeeded}, "
            f"errored={batch.request_counts.errored}, "
            f"processing={batch.request_counts.processing})"
        )


def cmd_collect(args):
    batches_state = load_json(BATCHES_STATE_PATH, [])
    if not batches_state:
        print("No batches submitted yet.")
        return

    client = anthropic_client()
    db_conns = {}  # target -> open connection, reused across batches of the same target
    any_collected = False
    for b in batches_state:
        if b["collected"]:
            continue
        batch = client.messages.batches.retrieve(b["batch_id"])
        if batch.processing_status != "ended":
            print(f"{b['batch_id']}: not ended yet ({batch.processing_status}), skipping")
            continue

        item_by_id = {item["custom_id"]: item for item in b["items"]}
        rows = []
        for result in client.messages.batches.results(b["batch_id"]):
            item = item_by_id.get(result.custom_id)
            if item is None:
                print(f"  WARNING: unknown custom_id {result.custom_id!r} in results, skipping")
                continue
            bucket, key = item["bucket"], tuple(item["key"])
            if result.result.type == "succeeded":
                text = next(
                    (blk.text for blk in result.result.message.content if blk.type == "text"), ""
                )
                try:
                    verdict, reason = parse_verdict_text(text)
                except ValueError:
                    verdict, reason = "uncertain", "could not parse LLM response as JSON"
            else:
                # errored / canceled / expired -- fail closed, never assume "ok".
                verdict, reason = "uncertain", f"batch result type: {result.result.type}"

            rows.append({"key": list(key), "bucket": bucket, "verdict": verdict, "reason": reason})

        append_verdicts(rows)
        try:
            target = b["target"]
            if target not in db_conns:
                db_conns[target] = connect(target)
            upsert_verdicts_to_db(db_conns[target], rows)
        except Exception as e:  # noqa: BLE001 -- never let the DB mirror block jsonl-based progress tracking
            print(f"  WARNING: failed to upsert verdicts into log_edit_llm_verdict ({b['target']}): {e}")
        b["collected"] = True
        save_json(BATCHES_STATE_PATH, batches_state)
        print(f"{b['batch_id']}: collected {len(rows)} verdicts")
        any_collected = True

    for conn in db_conns.values():
        conn.close()

    if not any_collected:
        print("Nothing new to collect (no ended, uncollected batches).")


def cmd_report(args):
    verdicts = load_verdicts()
    if not verdicts:
        print("No verdicts collected yet.")
        return

    cross = defaultdict(lambda: defaultdict(int))
    flagged = []
    for row in verdicts.values():
        cross[row["bucket"]][row["verdict"]] += 1
        if row["verdict"] in ("suspicious", "uncertain"):
            flagged.append(row)

    print("Bucket x verdict:")
    for bucket, counts in cross.items():
        parts = ", ".join(f"{v} {n}" for v, n in sorted(counts.items()))
        print(f"  {bucket}: {parts}")

    print(f"\n{len(flagged)} flagged (suspicious/uncertain) out of {len(verdicts)} total. Sample:")
    for row in flagged[: args.sample_size]:
        print(f"  {row['key']} [{row['bucket']}] {row['verdict']}: {row['reason']}")


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)

    p_submit = sub.add_parser("submit", help="Submit unreviewed candidates to the Batch API")
    p_submit.add_argument("--target", required=True, choices=sorted(TARGETS.keys()))
    p_submit.add_argument(
        "--limit", type=int, default=None, help="Only submit the first N pending candidates (canary run)"
    )
    p_submit.add_argument(
        "--retry-reason",
        default=None,
        help="Also resubmit candidates already verdicted with this exact reason string "
        "(e.g. 'could not parse LLM response as JSON', to retry after tightening the prompt)",
    )
    p_submit.add_argument(
        "--retry-uncertain",
        action="store_true",
        help="Also resubmit every candidate currently verdicted 'uncertain', this time giving the "
        "judge the whole page as extra context (not just the single line) -- for cases flagged as "
        "too short / out of context to judge alone",
    )

    sub.add_parser("status", help="Poll submitted batches for processing status")
    sub.add_parser("collect", help="Pull results of ended batches into llm_verdicts.jsonl")

    p_report = sub.add_parser("report", help="Summarize verdicts (bucket x verdict) and sample flagged entries")
    p_report.add_argument("--sample-size", type=int, default=20)

    args = parser.parse_args()
    {"submit": cmd_submit, "status": cmd_status, "collect": cmd_collect, "report": cmd_report}[args.command](args)


if __name__ == "__main__":
    main()
