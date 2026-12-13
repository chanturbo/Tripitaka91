"""
LLM judge + LLM author review for `log_speak` pronunciation reports.

Sibling to tools/log_edit_bulk_review/llm_review.py, same four-subcommand
shape and Batches API mechanics, but a different task: log_edit's reviewer
only ever judges a human's own correction, while this one is also asked to
*author* a corrected reading (`suggested_words_speak`, hyphen-separated by
syllable) when the submitted one looks wrong. That's why the apply policy
is asymmetric -- see LOG_SPEAK_LLM_REVIEW.md for the full design:

- verdict "ok"        -> safe to auto-apply (this script's own apply step
                          writes words_speak = suggested_words_speak,
                          speak_suscess = 1 -- content unchanged except for
                          hyphenation, user-approved as safe).
- verdict "needs_fix"/"uncertain" -> never auto-applied. Written only to
                          log_speak_llm_verdict for the new console.php
                          review queue (accept / edit-and-accept / reject),
                          which is the only thing allowed to write
                          log_speak.words_speak for these rows.

Requires: pip install anthropic pymysql
Requires: Anthropic credentials -- ANTHROPIC_API_KEY env var, or
tri91_config/secrets.php's 'anthropic_api_key' entry (see tri91_secrets.py).

Usage:
    python llm_review.py submit --target {local,production} [--limit N]
    python llm_review.py status
    python llm_review.py collect
    python llm_review.py report
    python llm_review.py apply --target {local,production} [--limit N] [--apply --yes]

submit/status/collect are all safe to re-run after an interruption -- state
is saved incrementally to output/llm_batches.json and
output/llm_verdicts.jsonl, and already-covered keys are always skipped
rather than resubmitted. `apply` defaults to a dry run; pass --apply --yes
to actually write.
"""

import argparse
import json
import os
import sys
import uuid
from collections import defaultdict

import anthropic
import pymysql
from anthropic.types.message_create_params import MessageCreateParamsNonStreaming
from anthropic.types.messages.batch_create_params import Request

sys.path.insert(0, os.path.join(os.path.dirname(os.path.abspath(__file__)), ".."))
from tri91_secrets import anthropic_api_key, production_db_config, secret  # noqa: E402

# Same local Docker test DB tools/log_edit_bulk_review/bulk_apply_safe.py
# uses -- it already carries a log_speak table (a smaller snapshot, 5,013
# rows as of 2026-12-12, not a live mirror of production's 42,503).
TARGETS = {
    "local": dict(
        host="127.0.0.1",
        port=33091,
        user="craft_user",
        password=None,  # filled lazily: secrets.php local_db_pass / env TRI91_LOCAL_DB_PASS
        database="tripitaka91_craft",
    ),
    "production": None,  # filled lazily from tri91_config/secrets.php
}


def connect(target):
    if target == "production":
        cfg = production_db_config()
    else:
        cfg = dict(TARGETS[target], password=secret("local_db_pass", "TRI91_LOCAL_DB_PASS"))
    return pymysql.connect(charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor, **cfg)


def anthropic_client():
    return anthropic.Anthropic(api_key=anthropic_api_key())


OUTDIR = os.path.join(os.path.dirname(os.path.abspath(__file__)), "output")
BATCHES_STATE_PATH = os.path.join(OUTDIR, "llm_batches.json")
VERDICTS_PATH = os.path.join(OUTDIR, "llm_verdicts.jsonl")

MODEL = "claude-haiku-5-5"
CHUNK_SIZE = 5000
MAX_TOKENS = 2048

JUDGE_SYSTEM_PROMPT = """\
คุณเป็นผู้ตรวจทานคำอ่านออกเสียงคำบาลีในพระไตรปิฎกและอรรถกถาแปล
(ภาษาไทยปนคำบาลี) แต่ละคำสะกดแบบไทยใส่เครื่องหมายพินทุ (เช่น "พฺรหฺมณ")
และมีผู้เสนอคำอ่านแบบไทยธรรมดาไว้ให้ระบบอ่านออกเสียง (text-to-speech)

หน้าที่ของคุณคือตัดสินว่าคำอ่านที่เสนอไว้ถูกต้องหรือไม่ในฐานะคำอ่านภาษา
บาลี/ไทยของคำนั้น (ไม่ใช่ตรวจไวยากรณ์ แต่ตรวจว่าออกเสียงตรงกับคำบาลีเดิม
จริง ๆ) ถ้าเห็นว่าไม่ถูกต้อง ให้เสนอคำอ่านที่ถูกต้องแทน

ไม่ว่าคำอ่านที่เสนอไว้จะถูกหรือต้องแก้ ให้เขียนคำอ่าน (ในช่อง
suggested_words_speak) โดยเว้นวรรคระหว่างพยางค์ด้วยเครื่องหมายขีด (-) เสมอ
เช่น "ปัน-ยิน-ซี" ไม่ใช่ "ปันยินซี"

ตอบเป็น JSON เท่านั้น บรรทัดเดียว ไม่มีข้อความอื่นนอกเหนือจาก JSON
ตามสคีมานี้:
{"verdict": "ok" | "needs_fix" | "uncertain", "suggested_words_speak": "<คำอ่านเว้นวรรคด้วยขีด>", "reason": "<เหตุผลสั้น ๆ ภาษาไทย ไม่เกิน 1 ประโยค>"}

- "ok" = คำอ่านที่เสนอไว้ถูกต้องอยู่แล้ว (suggested_words_speak คือคำอ่าน
  เดิม แค่จัดรูปแบบใหม่ด้วยขีดคั่นพยางค์ ไม่เปลี่ยนเสียง)
- "needs_fix" = คำอ่านที่เสนอไว้ผิด เสนอคำอ่านที่ถูกต้องแทนใน
  suggested_words_speak
- "uncertain" = ข้อมูลไม่พอให้ตัดสินมั่นใจ (เช่น ชื่อเฉพาะหรือศัพท์บาลีที่
  กำกวม ไม่พบในพจนานุกรมทั้งสองฉบับเลย) -- ใส่ suggested_words_speak เป็น
  ค่าว่าง "" ถ้าไม่มั่นใจจริง ๆ ว่าจะเสนออะไรดี
"""


def new_custom_id():
    """Batch API requires custom_id to match ^[a-zA-Z0-9_-]{1,64}$ -- `words`
    can be long/contain characters outside that pattern, so use an opaque
    UUID instead; the real word lives in the batch's "items" list in
    llm_batches.json, looked up by custom_id at collect time. Same fix as
    tools/log_edit_bulk_review/llm_review.py (see its new_custom_id())."""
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
    """{words: {"words","verdict","suggested_words_speak","reason"}}; later
    lines win (collect is append-only, re-running overwrites on read)."""
    verdicts = {}
    if os.path.exists(VERDICTS_PATH):
        with open(VERDICTS_PATH, "r", encoding="utf-8") as f:
            for line in f:
                line = line.strip()
                if not line:
                    continue
                row = json.loads(line)
                verdicts[row["words"]] = row
    return verdicts


def append_verdicts(rows):
    os.makedirs(OUTDIR, exist_ok=True)
    with open(VERDICTS_PATH, "a", encoding="utf-8") as f:
        for row in rows:
            f.write(json.dumps(row, ensure_ascii=False) + "\n")


def upsert_verdicts_to_db(conn, rows):
    """Mirrors `rows` into log_speak_llm_verdict on `conn`'s target DB, so
    console.php's new review tab (which runs on the web server, with no
    access to the local llm_verdicts.jsonl file) can read them too. "ok"
    rows are upserted here too (reviewed_at bookkeeping) even though they're
    never routed through the console review queue -- harmless, and useful
    as an audit trail of what was reviewed and when."""
    chunk_size = 500
    with conn.cursor() as cur:
        for i in range(0, len(rows), chunk_size):
            chunk = rows[i : i + chunk_size]
            cur.executemany(
                """
                INSERT INTO log_speak_llm_verdict
                    (words, verdict, suggested_words_speak, source_words_speak, reason, reviewed_at)
                VALUES (%s, %s, %s, %s, %s, NOW())
                ON DUPLICATE KEY UPDATE
                    resolved_at = IF(BINARY source_words_speak <=> BINARY VALUES(source_words_speak), resolved_at, NULL),
                    resolved_by = IF(BINARY source_words_speak <=> BINARY VALUES(source_words_speak), resolved_by, NULL),
                    verdict = VALUES(verdict),
                    suggested_words_speak = VALUES(suggested_words_speak),
                    source_words_speak = VALUES(source_words_speak),
                    reason = VALUES(reason),
                    reviewed_at = VALUES(reviewed_at)
                """,
                [
                    (
                        row["words"],
                        row["verdict"],
                        (row.get("suggested_words_speak") or "")[:255] or None,
                        row.get("source_words_speak"),
                        (row.get("reason") or "")[:255],
                    )
                    for row in chunk
                ],
            )
    conn.commit()


def fetch_candidates(conn):
    """Every log_speak row not yet applied, excluding the intentional
    no-op markers (words_speak == words, "read as spelled, no change
    needed") -- per user decision, those aren't a pronunciation question to
    review."""
    with conn.cursor() as cur:
        cur.execute(
            """
            SELECT words, words_speak FROM log_speak
            WHERE speak_suscess = 0
              AND words_speak IS NOT NULL AND words_speak != ''
              AND words_speak != words
            """
        )
        return cur.fetchall()


def dict_hint_lookup(conn, words):
    """words: the Pali terms themselves (not the proposed reading) to check
    against both dictionary tables -- same dual-source hint idea as
    tools/log_edit_bulk_review/llm_review.py's dict_hint_lookup(), see
    LOG_SPEAK_LLM_REVIEW.md."""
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


def build_prompt_text(cand, dict_hints):
    return (
        f"คำบาลี (สะกดแบบไทย): {cand['words']}\n"
        f"คำอ่านที่เสนอไว้: {cand['words_speak']}\n"
        f"พบคำนี้ในพจนานุกรมหรือไม่: {dict_hints.get(cand['words'], 'ไม่ทราบ')}\n"
    )


def cmd_submit(args):
    conn = connect(args.target)
    print(f"Connected to {args.target}")

    candidates = fetch_candidates(conn)
    print(f"Found {len(candidates)} candidates (speak_suscess=0, excluding no-op rows)")

    already_verdicted = {(key, row.get("source_words_speak")) for key, row in load_verdicts().items()}
    batches_state = load_json(BATCHES_STATE_PATH, [])
    already_in_flight = {(item["words"], item.get("source_words_speak"))
                         for b in batches_state if not b["collected"] for item in b["items"]}
    skip_words = already_verdicted | already_in_flight

    pending = [c for c in candidates if (c["words"], c["words_speak"]) not in skip_words]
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

    dict_hints = dict_hint_lookup(conn, [c["words"] for c in pending])
    conn.close()

    client = anthropic_client()

    for i in range(0, len(pending), CHUNK_SIZE):
        chunk = pending[i : i + CHUNK_SIZE]
        requests = []
        items = []
        for cand in chunk:
            custom_id = new_custom_id()
            items.append({"custom_id": custom_id, "words": cand["words"], "source_words_speak": cand["words_speak"]})
            requests.append(
                Request(
                    custom_id=custom_id,
                    params=MessageCreateParamsNonStreaming(
                        model=MODEL,
                        max_tokens=MAX_TOKENS,
                        output_config={"effort": "low"},
                        system=JUDGE_SYSTEM_PROMPT,
                        messages=[{"role": "user", "content": build_prompt_text(cand, dict_hints)}],
                    ),
                )
            )

        batch = client.messages.batches.create(requests=requests)
        print(f"Submitted batch {batch.id} with {len(requests)} requests ({i + len(chunk)}/{len(pending)})")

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
    db_conns = {}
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
            words = item["words"]
            if result.result.type == "succeeded":
                text = next(
                    (blk.text for blk in result.result.message.content if blk.type == "text"), ""
                )
                try:
                    parsed = json.loads(text.strip())
                    verdict = parsed.get("verdict", "uncertain")
                    suggested = parsed.get("suggested_words_speak", "")
                    reason = parsed.get("reason", "")
                    if verdict not in ("ok", "needs_fix", "uncertain"):
                        verdict, reason = "uncertain", f"unexpected verdict value: {verdict!r}"
                except (json.JSONDecodeError, AttributeError):
                    verdict, suggested, reason = "uncertain", "", "could not parse LLM response as JSON"
            else:
                # errored / canceled / expired -- fail closed, never assume "ok".
                verdict, suggested, reason = "uncertain", "", f"batch result type: {result.result.type}"

            rows.append(
                {"words": words, "verdict": verdict, "suggested_words_speak": suggested,
                 "source_words_speak": item.get("source_words_speak"), "reason": reason}
            )

        append_verdicts(rows)
        try:
            target = b["target"]
            if target not in db_conns:
                db_conns[target] = connect(target)
            upsert_verdicts_to_db(db_conns[target], rows)
        except Exception as e:  # noqa: BLE001 -- never let the DB mirror block jsonl-based progress tracking
            print(f"  WARNING: failed to upsert verdicts into log_speak_llm_verdict ({b['target']}): {e}")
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

    counts = defaultdict(int)
    flagged = []
    for row in verdicts.values():
        counts[row["verdict"]] += 1
        if row["verdict"] in ("needs_fix", "uncertain"):
            flagged.append(row)

    print("Verdict counts:")
    for verdict, n in sorted(counts.items()):
        print(f"  {verdict}: {n}")

    print(f"\n{len(flagged)} flagged (needs_fix/uncertain) out of {len(verdicts)} total. Sample:")
    for row in flagged[: args.sample_size]:
        print(
            f"  {row['words']!r} -> suggested {row['suggested_words_speak']!r} "
            f"[{row['verdict']}]: {row['reason']}"
        )


def cmd_apply(args):
    """Apply only "ok"-verdicted rows: words_speak = suggested_words_speak,
    speak_suscess = 1. needs_fix/uncertain rows are never touched here --
    those go through the console.php review queue instead (see
    LOG_SPEAK_LLM_REVIEW.md). Re-checks speak_suscess = 0 at write time,
    same "never trust the snapshot" discipline as bulk_apply_safe.py."""
    verdicts = load_verdicts()
    ok_rows = [r for r in verdicts.values() if r["verdict"] == "ok"
               and r.get("suggested_words_speak") and r.get("source_words_speak") is not None]
    if args.limit is not None:
        ok_rows = ok_rows[: args.limit]
    print(f"{len(ok_rows)} 'ok'-verdicted rows to apply (target={args.target})")

    if not args.apply:
        print("Dry run (pass --apply --yes to write). Sample:")
        for row in ok_rows[:10]:
            print(f"  {row['words']!r} -> {row['suggested_words_speak']!r}")
        return
    if not args.yes:
        print("Refusing to write without --yes (in addition to --apply).")
        return

    conn = connect(args.target)
    applied, skipped = 0, 0
    with conn.cursor() as cur:
        cur.execute("SET @tri91_editor = %s", ("speech_llm_batch",))
        for row in ok_rows:
            cur.execute(
                """
                UPDATE log_speak SET words_speak = %s, speak_suscess = 1
                WHERE words = %s AND speak_suscess = 0 AND BINARY words_speak = BINARY %s
                """,
                (row["suggested_words_speak"], row["words"], row["source_words_speak"]),
            )
            if cur.rowcount == 1:
                applied += 1
            else:
                skipped += 1  # already applied or no longer present -- not an error
        conn.commit()
    conn.close()
    print(f"Applied: {applied}  Skipped (no longer eligible): {skipped}")
    print(
        "NOTE: mp3 cache busting (sp_apply_one / speech_bulk_apply.php) is NOT "
        "run by this script -- wire that in before relying on this for real "
        "pronunciation changes to take effect in already-cached audio."
    )


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)

    p_submit = sub.add_parser("submit", help="Submit unreviewed candidates to the Batch API")
    p_submit.add_argument("--target", required=True, choices=sorted(TARGETS.keys()))
    p_submit.add_argument(
        "--limit", type=int, default=None, help="Only submit the first N pending candidates (canary run)"
    )

    sub.add_parser("status", help="Poll submitted batches for processing status")
    sub.add_parser("collect", help="Pull results of ended batches into llm_verdicts.jsonl")

    p_report = sub.add_parser("report", help="Summarize verdict counts and sample flagged entries")
    p_report.add_argument("--sample-size", type=int, default=20)

    p_apply = sub.add_parser("apply", help="Apply 'ok'-verdicted rows (dry run unless --apply --yes)")
    p_apply.add_argument("--target", required=True, choices=sorted(TARGETS.keys()))
    p_apply.add_argument("--limit", type=int, default=None)
    p_apply.add_argument("--apply", action="store_true")
    p_apply.add_argument("--yes", action="store_true")

    args = parser.parse_args()
    {
        "submit": cmd_submit,
        "status": cmd_status,
        "collect": cmd_collect,
        "report": cmd_report,
        "apply": cmd_apply,
    }[args.command](args)


if __name__ == "__main__":
    main()
