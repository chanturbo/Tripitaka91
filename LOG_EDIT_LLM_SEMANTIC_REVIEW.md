# LLM-judge semantic review for the "safe" log_edit buckets

Status: **design only, not built yet**. Companion to `LOG_EDIT_BULK_REVIEW.md`
(the bulk auto-apply tooling this sits on top of) and
`LOG_EDIT_MEMBER_REVIEW_FEATURE.md` (the member-review queue this can feed
into). Written 2026-12-07 at the user's request, after they committed to
this approach despite the time cost ("ถึงจะนานแต่ก็ลดเวลาการตรวจได้เยอะ").

## Why this exists

`log_edit_classifier.php` / `bulk_apply_safe.py` classify a correction as
`auto_apply` when every reporter at a location agrees on the same
word→word substitution and that substring match is unambiguous in the
current line. That is a **mechanical** check — it proves the substitution
is well-formed and unanimous, not that the "corrected" word is actually
the right Pali/Thai word for that sentence. A typo report can be
mechanically clean and still wrong (e.g. a reporter "corrects" a rare but
legitimate archaic/Pali spelling into a more common word that doesn't
belong there, or two reporters independently make the *same* mistaken
correction). The classifier has no way to catch this — it never reads the
line for meaning. This is an additional gate, not a replacement for
anything in `LOG_EDIT_BULK_REVIEW.md`.

## Where it fits in the pipeline

```
classify_all() / le_bulk_apply_preview()   (existing, mechanical)
        │  produces the candidate list: auto_apply + manual_fulltext
        ▼
LLM semantic review   (new, this document)
        │  produces a verdict per candidate: ok / suspicious / uncertain
        ▼
apply_safe() / le_bulk_apply_execute()     (existing, re-validates live)
        │  only ever applies a location that is BOTH "ok" AND still
        │  eligible right now — never trusts either snapshot alone
        ▼
tripitaka91_91book_line + log_edit_history
```

The LLM review is read-only and sits entirely *before* the write step. It
changes nothing about how `apply_safe`/`le_bulk_apply_execute` write —
it only shrinks (never silently grows) the set of locations they're
allowed to touch.

## Mechanism: Anthropic Message Batches API

Chosen over manually orchestrating parallel subagent calls inside a chat
session, because this job is large (tens of thousands of short, independent
judgments), not latency-sensitive (the user explicitly said taking a while
is fine), and asynchronous batch processing is exactly what the Batches API
is for — it also removes the need to hand-manage concurrency/retries.

Key facts (confirmed via the `claude-api` skill, 2026-12-07):

- **Limits**: up to 100,000 requests or 256 MB per batch. The entire
  production backlog (~45,440 candidates as of the last dry-run) fits in a
  **single** batch with room to spare.
- **Turnaround**: most batches finish within 1 hour; worst case 24 hours.
  Results stay retrievable for 29 days after creation.
- **Cost**: automatic 50% discount on both input and output tokens vs.
  standard pricing for the same model.
- **Retrieval**: poll `client.messages.batches.retrieve(id).processing_status`
  until it's `"ended"`, then stream `client.messages.batches.results(id)`.
  **Results arrive in arbitrary order** — always key by `custom_id`, never
  by position.
- **Model**: `claude-haiku-5-5` ($0.10 / $2.50 per MTok before the batch
  discount). This is a short, bounded judgment task (does this one-word
  substitution make sense in this one line of Pali/Thai scripture?), not a
  task that needs Opus-tier reasoning — Haiku 5.5 is the right cost/quality
  point. Set `output_config: {"effort": "low"}` — Haiku 5.5 thinks by
  default and that thinking counts toward `max_tokens`, so an explicit low
  effort keeps each request cheap and fast without disabling thinking
  entirely (which isn't supported above `high` effort anyway, and isn't
  needed here).

### Splitting into sub-batches

Even though everything fits in one batch, submit in **chunks of ~5,000-
10,000 requests** instead of one 45,000-request batch:

- A single giant batch is all-or-nothing to inspect mid-flight — if you want
  to spot-check the first chunk's verdicts before committing API spend to
  the rest, smaller chunks let you do that.
- Resumability: if the process is interrupted between chunks (laptop
  sleeps, session ends), only the in-flight chunk needs re-submitting, not
  the whole backlog.

### Resilience to API rate limits / interrupted runs

`submit` can be interrupted partway through (rate limit on batch creation,
network drop, laptop sleeps) without losing or duplicating work:

- The Anthropic SDK already retries transient failures, including 429
  rate-limit responses, with backoff (`max_retries`, default 2) — most
  momentary rate-limit hits during `batches.create`/`retrieve`/`results`
  never surface as an error at all.
- The heavy part of this workload (tens of thousands of per-location
  judgments) runs on Anthropic's side asynchronously once a batch is
  accepted — it is not subject to the normal per-minute request/token
  limits that apply to real-time Messages API calls. Rate limits can only
  realistically bite the handful of `batches.create` calls themselves (one
  per ~5,000-10,000-request chunk, so a few per full run), not the judging
  itself.
- If a chunk's `batches.create` call still fails after the SDK's retries
  are exhausted: `submit` writes each successfully-created batch ID to a
  state file (`tools/log_edit_bulk_review/output/llm_batches.json`)
  **immediately after that chunk's `create` call succeeds**, before moving
  to the next chunk. Re-running `submit` later re-reads that state file,
  skips any chunk whose keys are already covered by a recorded batch ID,
  and only creates batches for the chunks that never got submitted — so a
  `submit` that dies partway through (rate limit, lost connection, closed
  terminal) is always safe to just re-run, never double-submits a chunk
  that already went through.
- `status`/`collect` are cheap, low-frequency polling calls (one per batch,
  run occasionally) — essentially no realistic exposure to rate limits
  either way, and the same SDK-level retry covers them regardless.

### Request shape

One request per candidate location — **not** packed 30-50 per prompt. A
dedicated request per location gives the model a focused judgment and keeps
parsing trivial (no need to split one response back into N verdicts), and
the Batches API already absorbs the "many small calls" cost/throughput
problem that motivated packing in the first place.

```python
custom_id = f"{book}:{page}:{page_sub or '_'}:{line}"   # stable, parseable key

Request(
    custom_id=custom_id,
    params=MessageCreateParamsNonStreaming(
        model="claude-haiku-5-5",
        max_tokens=300,
        output_config={"effort": "low"},
        system=JUDGE_SYSTEM_PROMPT,   # see below, identical across all requests → cacheable
        messages=[{"role": "user", "content": (
            f"บรรทัดเดิม: {old_text}\n"
            f"บรรทัดใหม่ (หลังแก้): {new_text}\n"
            f"คำที่แจ้งว่าผิด: {wrong_word}\n"
            f"คำที่แจ้งว่าถูก: {correct_word}\n"
            f"พบคำว่า \"{correct_word}\" ในพจนานุกรมหรือไม่: {dict_hint}\n"
        )}],
    ),
)
```

`dict_hint` is a cheap optional enhancement: look `correct_word` up against
**both** dictionary tables before building the prompt, and pass the result
as one more data point for the model:

- `tripitaka91_dict` (`buddic_word`/`buddic_detail`/`buddic_opt`) — the
  general Thai-Pali dictionary bundled with the app (`db_helper.dart`).
- `tripitaka91_dictbt` (`buddic_bt_word`/`buddic_bt_detail`) — "พจนานุกรม
  ฉบับประมวลศัพท์", a separate, more technical Buddhist-terminology glossary
  (served via `showdictbtall.php`/`showdictbtsearch.php`; not bundled
  offline today, but it's a production MySQL table `llm_review.py` can
  query directly like any other table since it runs against the DB
  connection, not through the app/API).

Build `dict_hint` as e.g. `"พบในฉบับประมวลศัพท์"` /
`"พบในพจนานุกรมทั่วไป"` / `"พบทั้งสองแหล่ง"` / `"ไม่พบในทั้งสองแหล่ง"` — a
match in `tripitaka91_dictbt` specifically is stronger evidence (it's the
more authoritative, technical-terms source), so naming which dictionary
matched (not just "found: yes/no") gives the model a more useful signal.
This doesn't gate anything by itself (an unrecognized word may still be a
legitimate proper noun or compound), it's just evidence for the model —
combining the dictionary-lookup idea from the earlier conversation with the
LLM-judge idea, rather than treating them as two separate competing
approaches.

Use structured output (`output_config: {"format": {...}}`, a JSON schema)
for the verdict so parsing never depends on free-text matching:

```json
{"verdict": "ok" | "suspicious" | "uncertain", "reason": "<short Thai string>"}
```

- `ok` — the correction is a plausible, contextually sound fix.
- `suspicious` — the model thinks the "correction" is itself wrong, or
  changes the meaning in a way that doesn't look like fixing a typo.
- `uncertain` — not enough context to judge confidently (short line, name/
  proper-noun-heavy line, ambiguous Pali term). Treated the same as
  `suspicious` downstream — i.e. "don't auto-apply," not "assume ok."

### System prompt (sketch)

Frame the model as a proofreading judge for this specific corpus, not a
general grammar checker — it needs to know what kind of "wrong" it's
looking for:

> คุณเป็นผู้ตรวจทานคำแก้ไขในพระไตรปิฎกและอรรถกถาแปล (ภาษาไทยปนคำบาลี) มีผู้แจ้งว่าคำหนึ่งในบรรทัดพิมพ์ผิด และเสนอคำที่ถูกต้องมาแทน หน้าที่ของคุณคือตัดสินว่าการแก้ไขนี้สมเหตุสมผลหรือไม่ — ไม่ใช่ตรวจว่าประโยคสมบูรณ์แบบทางไวยากรณ์ แต่ตรวจว่าคำที่เสนอมาเป็นคำที่ควรอยู่ในบริบทนี้จริง ๆ (เช่น คำบาลี/ไทยที่สมเหตุสมผลตามความหมายและบริบทของประโยค ไม่ใช่คำที่เปลี่ยนความหมายไปคนละเรื่อง หรือเป็นการแก้ที่ผิดซ้อนผิด) ตอบเป็น JSON ตามสคีมาที่กำหนดเท่านั้น

(Exact wording to be refined when actually building this — the point to
preserve is: judge *plausibility of the fix*, not *prose quality*, and
answer in the fixed schema.)

## Output integration (closed-scope principle)

Write every verdict to a local resumable file, e.g.
`tools/log_edit_bulk_review/output/llm_verdicts.jsonl`, one line per
location: `{"key": "37:64:_:1", "verdict": "ok", "reason": "..."}`. Before
submitting a chunk, skip any key that already has a stored verdict — this
is what makes re-running after an interruption cheap and safe.

Extend `bulk_apply_safe.py` with a new optional flag:

```
--verdicts-file tools/log_edit_bulk_review/output/llm_verdicts.jsonl
```

When given, `--apply` restricts itself to the **intersection** of:

1. locations present in the verdicts file with `verdict == "ok"`, **and**
2. locations that pass the existing live `eligibility()` re-check at
   write-time (unchanged — this is the safety net from
   `LOG_EDIT_BULK_REVIEW.md`, not new).

Critically: a candidate that is `auto_apply`/`manual_fulltext`-eligible
*right now* but is **absent** from the verdicts file (because it didn't
exist yet when the LLM review ran, or the review covered a different
snapshot) is **not** applied — it's reported as "not yet LLM-reviewed,"
same bucket as a `suspicious`/`uncertain` verdict. The verdicts file is a
closed allow-list, never silently expanded. This one rule is what makes
the answer to the next section's question "yes, safe" rather than "usually
safe." Without it, a new report that turns a location into a fresh
`auto_apply` candidate *after* the LLM pass ran would get bulk-applied with
no LLM review at all, defeating the point of adding this gate.

## Surfacing results in the PHP admin console (`console.php`)

`llm_review.py` runs from the user's own machine against a target DB
(`local`/`production`), writing `llm_verdicts.jsonl` to local disk.
`console.php` runs on the live web server — a different machine, with no
access to that local file. So showing results there means the verdicts
need to live in the **database** both sides already share, not just a
local file.

New table (migration TBD, same style as
`tools/log_edit_review_migration/migration.sql`):

```sql
CREATE TABLE log_edit_llm_verdict (
    book_id INT NOT NULL,
    book_pages INT NOT NULL,
    book_pages_sub VARCHAR(5) NOT NULL DEFAULT '',
    book_lines INT NOT NULL,
    verdict ENUM('ok','suspicious','uncertain') NOT NULL,
    reason VARCHAR(255) NULL,
    reviewed_at DATETIME NOT NULL,
    PRIMARY KEY (book_id, book_pages, book_pages_sub, book_lines)
) ENGINE=InnoDB;
```

`llm_review.py collect` writes to **both** the local JSONL (its own
resumability/dedup bookkeeping, unchanged from the Output integration
section above) **and** upserts the same rows into
`log_edit_llm_verdict` on whichever `--target` DB it's reviewing — one
extra batched `INSERT ... ON DUPLICATE KEY UPDATE` per chunk, same
temp-table-free shape as everything else here since it's a plain keyed
upsert, not a lookup-heavy query.

New `console.php` tab, e.g. "ผลตรวจสอบ AI" (read-only, no apply button —
applying stays the Python script's job per the Output integration section):
a new `admin_api.php` action (`llm_review_summary`, GET, admin-gated) joins
`log_edit_llm_verdict` against the cached `bucket` column the same way
`le_bulk_apply_preview` already joins against live data, and returns the
bucket × verdict cross-tab plus a capped sample of `suspicious`/`uncertain`
rows for the panel to render — same shape as `report`'s CLI output, just
rendered as an HTML table instead of printed to a terminal.

(Not designed in further detail here — same "build after the Python side
works" ordering as everything else in Next steps below. Worth noting as a
side benefit: once verdicts live in `log_edit_llm_verdict`, a future
version of `bulk_apply_safe.py`/`log_edit_bulk_apply.php` could read
eligibility from that table directly instead of/alongside the JSONL file,
giving both the CLI and the PHP console one shared source of truth — not
required for the current one-time production cleanup, but a natural next
step if LLM review becomes a recurring part of the pipeline.)

## Rough cost/time estimate

For the ~45,440-candidate production backlog, one request per location,
`claude-haiku-5-5` at the batch 50%-discount rate ($0.05 / $1.25 per MTok):

- ~300 input tokens/request (system prompt mostly cached + short per-request
  data) × 45,440 ≈ 13.6M input tokens ≈ **$0.70**
- ~100-500 output tokens/request (JSON verdict + Haiku 5.5's default
  thinking at low effort) × 45,440 ≈ 4.5-22.7M output tokens ≈
  **$5.70-$28.40**

**Total: roughly $6-30 for the entire backlog** — cheap regardless of where
the output-token estimate lands, especially against the alternative of a
human eyeballing 45,000+ corrections by hand. Turnaround: likely under an
hour per sub-batch, worst case 24 hours each; running all ~5-9 sub-batches
back-to-back comfortably fits in "a while, that's fine."

## Open question answered: concurrent new reports / mid-process host migration

The user's question: while this (potentially hours-long, unattended) LLM
review runs, could a problem arise if (a) new typo reports keep arriving,
and/or (b) the database gets migrated to a new host before the approved
list is actually applied?

**Short answer: no major problem, for two reasons that already exist in
the code plus one rule that must be followed deliberately.**

### 1. The apply step never trusts a snapshot — it already re-validates live

Both `eligibility()` (Python) and `le_bulk_apply_eligibility()` (PHP)
re-derive the bucket classification **immediately before every write**,
from freshly-fetched `log_edit` rows and freshly-fetched
`tripitaka91_91book_line.book_detail` — never from the dry-run snapshot,
and (per this design) never from the LLM-review-time snapshot either. So:

- If a new report arrives for a location between the LLM review and the
  actual `--apply` run, and that changes its classification (e.g. a second,
  disagreeing report turns a clean `auto_apply` into a `conflict`), the
  live re-check at write-time catches this and skips the location — exactly
  the same way it already handles a location changing between dry-run and
  apply today. The LLM's earlier "ok" verdict is necessary but not
  sufficient; it's an extra gate stacked on top of the existing one, not a
  substitute for it.
- This means some fraction of LLM-approved locations will come back
  "skipped: no longer eligible at write-time" when `--apply` finally runs.
  **That is expected, normal behavior, not a bug** — it's the same
  reporting shape `LOG_EDIT_BULK_REVIEW.md`'s SAVEPOINT/skip-reason work
  already produces.

### 2. The one thing that must be deliberate: treat the verdicts file as closed

This is the "closed-scope principle" from the Output integration section
above, restated as the actual answer to the concurrency question: a new
report that makes a *previously-unreviewed* location newly eligible must
**not** be swept into `--apply` just because it now matches
`auto_apply`/`manual_fulltext`. It was never shown to the LLM, so letting it
through would silently bypass the entire point of this design. As long as
`--apply --verdicts-file ...` only ever considers keys that are actually
present in that file, this can't happen — new candidates simply sit
unreviewed until a future LLM-review pass covers them (or someone runs
`--apply` without a verdicts file, which is the existing, already-shipped
behavior documented in `LOG_EDIT_BULK_REVIEW.md`, unaffected by any of
this).

### 3. Host migration mid-process is safe for the same reason, with one manual step

`bulk_apply_safe.py`'s `TARGETS` dict holds each target's connection info
(`local`, `production`). After migrating production to a new host:

- Update (or add) the `TARGETS["production"]` entry to point at the new
  host/port/credentials **before** running `--apply` against it.
- Everything downstream works unchanged: the live re-validation at
  write-time queries whatever `--target` is pointed at, so it checks the
  *new* host's current data, not stale information carried over from
  before the migration.
- The verdicts file itself contains no DB connection info or snapshot of
  row state — just `(location key) → verdict` — so it's entirely portable
  across the migration. A location that was fine pre-migration but somehow
  changed in the export/import window is, again, just another "skipped: no
  longer eligible" case, caught the same way as any other concurrent edit.

The only failure mode this *doesn't* automatically catch is forgetting step
1 above (pointing `--apply` at the old host by mistake after the migration,
e.g. because the old host is still reachable and nothing errors). That's an
operator-discipline issue, not a code gap — worth calling out explicitly
when actually running the post-migration apply, but not something the
script can detect on its own (it has no way to know "this host is the
pre-migration one" vs. "this is intentionally still the target").

## Next steps (not started)

Tool name, decided: **`tools/log_edit_bulk_review/llm_review.py`** (sibling
to `analyze_log_edit.py` and `bulk_apply_safe.py`), one script with four
subcommands rather than separate files:

| Subcommand | Does |
|---|---|
| `llm_review.py submit --target {local,production}` | Pulls the current candidate list (reuse `classify_all()`/`le_bulk_apply_preview()`), looks up each `correct_word` against `tripitaka91_dict` for the optional hint, builds the batch requests (chunked ~5,000-10,000/batch, skipping any key already present in `llm_verdicts.jsonl`), submits via `client.messages.batches.create`, and records the returned batch ID(s) to a small state file so `status`/`collect` know what to check. |
| `llm_review.py status` | Polls `client.messages.batches.retrieve(id).processing_status` for every batch ID in the state file and prints progress. |
| `llm_review.py collect` | For every batch whose status is `"ended"`, streams `client.messages.batches.results(id)` and appends each verdict to `tools/log_edit_bulk_review/output/llm_verdicts.jsonl` (keyed by `custom_id`; safe to re-run — already-collected batches are skipped), **and** upserts the same rows into the `log_edit_llm_verdict` table on the target DB (see Surfacing results section below) so `console.php` can read them too. |
| `llm_review.py report` | Summarizes verdict counts **cross-tabbed with the original bucket** (`auto_apply`/`manual_fulltext`), not verdict counts alone — e.g. `auto_apply: ok 40,112 / suspicious 612 / uncertain 188`, `manual_fulltext: ok 471 / suspicious 14 / uncertain 7` — so risk concentration by bucket is visible, plus a sample of `suspicious`/`uncertain` entries for manual spot-checking. |

Build order:

1. `submit` — request-generation + batch submission.
2. `status` + `collect` — polling/result retrieval, writing
   `llm_verdicts.jsonl` incrementally.
3. `report` — spot-check a sample of `suspicious`/`uncertain` verdicts by
   eye before trusting the gate at scale, same discipline as every other
   bucket's verification in `LOG_EDIT_BULK_REVIEW.md`.
4. Add the `--verdicts-file` flag to `bulk_apply_safe.py` per the Output
   integration section above.
5. Only then: run against the production backlog.
6. `log_edit_llm_verdict` migration + the new `console.php` tab / `admin_api.php`
   action, per the Surfacing results section above — after step 5, since it's
   a read-only convenience view on top of data step 5 already produces, not
   a blocker for the actual production cleanup.
