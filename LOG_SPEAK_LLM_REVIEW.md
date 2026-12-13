# LLM-judge + LLM-author review for `log_speak` pronunciation reports

Status: **`submit`/`status`/`collect`/`report`/`apply` built and verified
end-to-end against `local` (real Batch API call, real DB write). Migration
run on both `local` and `production`. Not yet run against production data
(`submit --target production` needs its own go-ahead).** Companion to
`LOG_EDIT_LLM_SEMANTIC_REVIEW.md` (the proven sibling system for typo
corrections) and `log_speak_review_status` memory (the original backlog
finding: 42,503 rows, 0 ever applied, apply path was a no-op on real audio
until the `applyConfirmedPronunciations()` redesign in `speech.php`/
`speech_m.php` this session).

## Why this is different from the log_edit LLM review

`log_edit`'s LLM review only ever **judges a human's own correction** — it
never writes content the model invented. This task is different: the user
explicitly asked the LLM to also **author** a corrected pronunciation
(`words_speak`), written with syllables separated by `-`. That's riskier —
`Tawatchai74` (source of 42,499 of the 42,503 rows) is a trusted domain
expert; an LLM-invented replacement needs a stronger gate than "the
mechanical check says this is fine," because there's no mechanical check
for "is this the right Pali reading" at all.

## Current data (read-only, confirmed 2026-12-12 against production)

- 42,503 total rows, **all `speak_suscess = 0`** (same unworked state as the
  last check).
- 42,499 from `Tawatchai74`, 3 from `Rotor206` (already has real human
  review per `log_speak_review_status`), **1 new row from `37factors`**
  (wasn't present in the 2026-12-05 snapshot — a report that arrived since).
- 12 rows are no-op markers (`words_speak == words`) — excluded from this
  review per user decision (review scope: **42,491 rows**).
- Format: `words` is Pali spelled in Thai script with พินทุ marks (e.g.
  `พฺรหฺมณ`, `อสฺมูหตุปฺปนฺนํ`); `words_speak` is the plain-Thai phonetic
  reading meant for TTS (e.g. `พระหะมะณะ`).
- **Only 2 of 42,503 rows already use a hyphen** (`ปัญญินทรีย์` →
  `ปัน-ยิน-ซี`, `พรรณนา` → `พัน-นะ -นา`) — the hyphen-per-syllable
  convention is almost entirely absent today. This review will reformat
  nearly the whole dataset, not just flag a minority.
- `tripitaka91_dict` / `tripitaka91_dictbt` have no dedicated phonetic
  field (`buddic_word`/`buddic_detail`/`buddic_opt` and the `_bt_`
  equivalents) — same dict-hint role as log_edit (existence + meaning as
  evidence), not a source of ground-truth pronunciation.

## Verdict schema (per user decisions)

```json
{"verdict": "ok" | "needs_fix" | "uncertain",
 "suggested_words_speak": "<hyphen-separated reading>",
 "reason": "<short Thai string>"}
```

- **`ok`** — the submitted reading is linguistically correct.
  `suggested_words_speak` is the same reading reformatted with `-` between
  syllables (content unchanged, just punctuation). **Auto-applied**: writes
  `words_speak = suggested_words_speak` and `speak_suscess = 1` directly —
  user confirmed this is safe (decision: "ใส่ขีดให้เลย").
- **`needs_fix`** — the model believes the submitted reading is wrong and
  proposes its own (already hyphenated). **Never auto-applied.** Goes to a
  new review queue (decision: new `console.php` tab) where the user sees
  original vs. AI-suggested side by side and explicitly confirms or edits
  before anything is written to `words_speak`/`speak_suscess`.
- **`uncertain`** — not enough context/confidence (e.g. an obscure proper
  noun with zero dictionary hits). Same non-apply path as `needs_fix`,
  routed to the same review queue, distinguishable by verdict so the queue
  can label it differently ("ไม่มั่นใจ" vs "LLM เสนอคำอ่านใหม่").

## Mechanism (reused wholesale from `llm_review.py`)

Same Anthropic Message Batches API setup already proven for log_edit:
`claude-haiku-5-5`, `output_config: {"effort": "low"}`, structured JSON
output, one request per `words` row (not packed), chunked ~5,000-10,000/
batch, resumable state file + incremental JSONL, `tri91_secrets.py` for
credentials (already confirmed to match the DB connection screenshot the
user provided — same production target, no new config needed).

Prompt sketch (system prompt frames the model as a Pali/Thai pronunciation
reviewer for this specific corpus, analogous to log_edit's judge prompt but
for phonetic correctness + syllable-hyphenation instead of word-substitution
plausibility):

```
คำบาลี (สะกดแบบไทย): {words}
คำอ่านที่เสนอไว้: {words_speak}
พบคำนี้ในพจนานุกรมหรือไม่: {dict_hint}

ตัดสินว่าคำอ่านที่เสนอไว้ถูกต้องหรือไม่ ถ้าไม่ถูกต้องให้เสนอคำอ่านที่ถูกต้อง
เขียนคำอ่านทุกกรณี (ไม่ว่าจะถูกหรือต้องแก้) โดยเว้นวรรคระหว่างพยางค์ด้วย
เครื่องหมายขีด (-) ตอบเป็น JSON ตามสคีมาที่กำหนดเท่านั้น
```

## Output integration / apply policy

New script: `tools/log_speak_review/llm_review.py` (sibling to
`tools/log_edit_bulk_review/llm_review.py`, same four-subcommand shape:
`submit`/`status`/`collect`/`report`), writing
`tools/log_speak_review/output/llm_verdicts.jsonl`.

Apply step, new `tools/log_speak_review/apply_safe.py` (or a `--apply` mode
on the same script — TBD at build time):

- `ok` rows: batched `UPDATE log_speak SET words_speak = :suggested,
  speak_suscess = 1 WHERE words = :words AND speak_suscess = 0` (re-checks
  `speak_suscess = 0` at write time — same "never trust the snapshot"
  discipline as `bulk_apply_safe.py`/`le_bulk_apply_execute`). This should
  then also trigger the existing cache-busting logic (`sp_apply_one` /
  `speech_bulk_apply.php`) so cached mp3s using the old reading get
  invalidated — needs wiring at build time, not yet decided whether the
  Python apply step calls the PHP endpoint or duplicates the cache-bust
  logic directly in Python.
- `needs_fix`/`uncertain` rows: written only to a new table
  `log_speak_llm_verdict` (mirroring `log_edit_llm_verdict`:
  PK `words`, `verdict` ENUM, `suggested_words_speak`, `reason`,
  `reviewed_at`) — never touches `log_speak.words_speak` directly. This
  table is what the new `console.php` tab reads from and writes resolution
  back to (e.g. a `resolved_at`/`resolved_by` pair once the human
  confirms/edits/rejects).

## New `console.php` tab (decision: build it, not a flat file)

Mirrors the "ผลตรวจสอบ AI" read-only tab built for log_edit, but this one
needs a **write** action (unlike log_edit's which is read-only), since the
whole point is letting the user confirm or hand-edit the AI's suggested
reading before it goes live:

- List `log_speak_llm_verdict` rows with `verdict IN ('needs_fix',
  'uncertain')` and no `resolved_at` yet, showing `words` /
  current `words_speak` / `suggested_words_speak` / `reason` side by side.
- Per-row actions: **accept suggestion** (writes `suggested_words_speak`
  into `log_speak.words_speak`, sets `speak_suscess = 1`, marks
  `resolved_at`), **edit and accept** (admin types their own corrected
  reading instead of the AI's), **reject** (marks resolved, leaves
  `log_speak` untouched — stays `speak_suscess = 0`).
- Admin-session-gated + CSRF-checked, same pattern as every other write
  action in `admin_api.php`.

## Build order (not started)

1. `tools/log_speak_review/llm_review.py` — port `submit`/`status`/
   `collect`/`report` from the log_edit version, swap the classify/fetch
   logic for the much simpler `log_speak` query (no bucket/eligibility
   logic needed — just `SELECT words, words_speak FROM log_speak WHERE
   speak_suscess = 0 AND words_speak != words`).
2. `tools/log_speak_review_migration/migration.sql` — new
   `log_speak_llm_verdict` table.
3. Apply step for `ok` verdicts (batched UPDATE + cache-bust wiring).
4. `admin_api.php` actions (`speak_llm_review_summary` GET,
   `speak_llm_resolve` POST) + new `console.php` tab.
5. Dry run against `local` target first (same discipline as every other
   bulk tool in this project), spot-check a sample of verdicts by reading
   the JSONL file directly (never the terminal — known Thai-text mangling
   issue from the console codepage), **then** ask for explicit go-ahead
   before `submit --target production` (real API spend) and again before
   any `ok`-verdict batched UPDATE against production.

Each of those last two production actions needs its own separate
go-ahead, same as every other production-write step in this project's
history (log_edit's bulk apply, the LLM-gated apply) — not implied by this
design doc being approved.

## Progress log

**2026-12-12** — Built step 1-3 (`tools/log_speak_review/llm_review.py`
with `submit`/`status`/`collect`/`report`/`apply`,
`tools/log_speak_review_migration/migration.sql`). Verified for real
against `--target local`:

- `submit --target local --limit 3`: 3 real Batch API requests, a fraction
  of a cent. Batch ended within ~45s (`succeeded=3, errored=0`).
- `collect`: verdicts (read from `llm_verdicts.jsonl` directly, not the
  terminal, which mangles Thai under this environment's console codepage)
  — `กกุธํ` → `ok`, suggested `กะ-กุ-ธัง` (reasoned via Pali romanization
  `ka-ku-dhaṃ` even though not in either dictionary); 2 others → `uncertain`,
  correctly flagged "not found in either dictionary, can't confirm" rather
  than guessing. Upsert into `log_speak_llm_verdict` on `local` confirmed
  via direct query.
- `apply --target local --apply --yes`: wrote `words_speak = 'กะ-กุ-ธัง'`,
  `speak_suscess = 1` for the one `ok` row. Re-verified directly against
  the DB — matches exactly. (Note printed by the script itself: mp3
  cache-busting via `sp_apply_one`/`speech_bulk_apply.php` is **not** wired
  into this apply step yet — needed before this reaches real cached audio.)

**Migration run on production** (user approved explicitly, schema-only —
`CREATE TABLE log_speak_llm_verdict`, no existing rows touched): confirmed
via `DESCRIBE`, schema matches `local` exactly.

**Not yet done**: `submit --target production` (real API spend across
~42,491 candidates — needs its own go-ahead per the closed-scope
discipline above), the `ok`-verdict apply against production, the
`admin_api.php`/`console.php` review-queue tab for `needs_fix`/`uncertain`
rows (build order step 4), and wiring mp3 cache-busting into the apply
step.

**2026-12-12, continued — build order step 4 done**: added
`public_site/workspace/log_speak_llm_review.php`
(`sl_llm_review_summary()`, `sl_apply_ok_verdicts()`, `sl_resolve_verdict()`,
`sl_mark_resolved()`), 3 new `admin_api.php` actions
(`speak_llm_review_summary` GET, `speak_llm_apply_ok` POST batched at 300/
call — loops client-side via `remaining` flag to avoid a single PHP
request running long across tens of thousands of rows, `speak_llm_resolve`
POST with `resolve_action` ∈ `accept`/`edit_accept`/`reject`), and a new
`console.php` tab ("ตรวจคำอ่าน AI") with a bulk apply-ok button + a
per-row needs_fix/uncertain queue (accept / edit-and-accept via modal /
reject).

Unlike the Python `apply` subcommand (DB-only, explicitly notes it doesn't
cache-bust), **this PHP path reuses `sp_apply_one()`** (from
`speech_bulk_apply.php`, the same function the existing single-word
"ใช้งานจริง" admin action already calls) for the `speak_suscess` flip +
mp3 cache-busting + legacy `book_speak`/`log_speak_result` bookkeeping —
the only new part is writing `log_speak.words_speak` itself first (which
`sp_apply_one` never does, since the existing flow assumes the reporter's
own `words_speak` is already what should go live). So this PHP route is
the one that should actually be used for real production apply, not the
Python `apply` subcommand, which stays useful only for cheap local testing
without needing a live web server.

Verified (not via live PHP execution — no browser/session available in
this environment, same limitation as every other PHP admin console change
in this project's history):
- `php -l` clean on all 3 touched/new PHP files, via the local
  `craft_tripitaka91_web` Docker container (PHP 8.2.35).
- Every SQL statement in the new functions replicated and run directly via
  Python/pymysql against the same `local` Docker DB used by
  `llm_review.py`: the counts query, the `pending_sample` join, the
  apply-ok "skip already-applied" path (re-ran against the row already
  applied by the earlier `llm_review.py apply` test — confirmed it
  correctly matches 0 rows and marks `resolved_at` instead of erroring),
  and the `edit_accept` write path (confirmed `words_speak` write +
  `resolved_at` marking on a fresh `uncertain` row). The `sp_apply_one()`
  call itself is unchanged existing code already proven via the live
  single-word "ใช้งานจริง" action.

**Not yet done**: `submit --target production`, the `ok`-verdict apply
against production (now has a real PHP path via `console.php`, still
needs its own go-ahead), deploying any of this PHP to the live web server.
