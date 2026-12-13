# LLM-judge semantic review for the "safe" log_edit buckets

Status: **End-to-end proven for real against local** (submit → collect →
`--verdicts-file` gate → apply), **not yet run against production.**
Companion to `LOG_EDIT_BULK_REVIEW.md` (the bulk auto-apply tooling this
sits on top of) and `LOG_EDIT_MEMBER_REVIEW_FEATURE.md` (the member-review
queue this can feed into). Written 2026-12-07 at the user's request, after
they committed to this approach despite the time cost ("ถึงจะนานแต่ก็ลดเวลา
การตรวจได้เยอะ").

## Progress log

**2026-12-07** — Design written (this document). Confirmed Message Batches
API facts via the `claude-api` skill (limits, turnaround, cost, model
choice) before committing anything to this file.

**2026-12-09 to 2026-12-12** — Finalized tool name/shape
(`tools/log_edit_bulk_review/llm_review.py`, 4 subcommands), added the
rate-limit/interrupted-run resilience design, added `tripitaka91_dictbt`
(ฉบับประมวลศัพท์) as a second dictionary-hint source alongside
`tripitaka91_dict`, and the `log_edit_llm_verdict` DB table / `console.php`
tab design for surfacing results on the web admin side.

**2026-12-12** — Built `llm_review.py` for real:

- Added two small **additive** fields to `bulk_apply_safe.py`'s
  `classify_group()`/`eligibility()` (`"pairs"`: the actual `(wrong_word,
  correct_word)` tuple(s) behind an `auto_apply` result) — needed so the
  judge prompt can show the exact word pair, not just a diff of two lines.
  Purely additive: existing keys/behavior (`apply_safe()`, the dry-run
  report) are unchanged, verified by re-reading the diff.
- Installed `anthropic` (2.20.0) into the local Python environment;
  confirmed the Batches API import paths used in the design doc
  (`anthropic.types.message_create_params.MessageCreateParamsNonStreaming`,
  `anthropic.types.messages.batch_create_params.Request`) still match this
  SDK version.
- Wrote `llm_review.py` (`submit`/`status`/`collect`/`report`) per the
  finalized design: reuses `classify_all`/`fetch_chunk_data`/`eligibility`
  from `bulk_apply_safe.py` rather than duplicating logic, encodes
  `{bucket}:{book}:{page}:{page_sub}:{line}` as `custom_id` (so the bucket
  survives the round trip without a side table), looks up both dictionary
  tables for the hint, and persists state incrementally
  (`output/llm_batches.json`, `output/llm_verdicts.jsonl`) so any
  interruption is safe to resume from.
- **Verified end-to-end against `--target local`** with a deliberately
  invalid `ANTHROPIC_API_KEY`: DB connect, `classify_all` reuse, candidate
  collection (8 candidates: 7 `auto_apply` + 1 `manual_fulltext`),
  dictionary-hint lookups against both `tripitaka91_dict` and
  `tripitaka91_dictbt`, and request construction all completed cleanly: the
  run only failed at the real network call, with a clean `401
  invalid x-api-key` from Anthropic's server — i.e. it got all the way to
  the actual API boundary with no client-side bug, no cost incurred (a 401
  is rejected before billing), and no partial state written (confirmed
  `output/llm_batches.json` does not exist after the failed run — nothing
  is persisted until a batch is actually, successfully created).
- **Checked current production state** (read-only dry run,
  `bulk_apply_safe.py --target production`, no writes): **45,854 safe
  candidates** (45,362 `auto_apply` + 492 `manual_fulltext`) as of
  2026-12-12, against the same production target already configured in
  `tri91_config/secrets.php` (host/port/user/database all confirmed to
  match — **no host migration has happened yet**, despite the earlier
  "about to migrate" context; this is still the original production DB).
- **Confirmed the user's "cleared the previously-edited data" was the
  50-location Python canary from 2026-12-05, reverted cleanly**: queried
  `log_edit_history` directly — all 50 `source='bulk_auto_apply'` rows now
  carry `reverted_at = 2026-12-10 02:50:03`, `reverted_by = 'bulk_rollback'`
  in a single clean batch, and `log_edit.book_suscess` is back to `0` for
  every row (87,265 total). Not a chaotic reset — a clean, trackable revert
  of exactly the earlier test batch. The jump in safe-candidate count since
  the last production dry-run (45,430 → 45,854) is explained by these 50
  locations returning to the candidate pool plus new reports arriving
  over the intervening days, not by anything suspicious.
- **Found an existing `openai_api_key` already present in
  `tri91_config/secrets.php`** (gitignored, not printed here) while
  checking where an Anthropic key could live following the same pattern —
  directly relevant to the user's earlier question about using another AI
  provider for the LLM-judge step. Surfaced to the user as a decision point
  (use Claude only, pending a new Anthropic key; switch to the
  already-available OpenAI key now; or run both in parallel) rather than
  assumed.

**2026-12-12, continued** — User provided an Anthropic API key, added to
`tri91_config/secrets.php` as `'anthropic_api_key'`. Added
`tri91_secrets.anthropic_api_key()` (env var first, then that file, same
precedence pattern as `production_db_config()`) and wired `llm_review.py`'s
three client-construction sites through it instead of a bare
`anthropic.Anthropic()`. Verified the key authenticates via a **free**
`client.models.retrieve()` metadata call (no tokens billed) before spending
anything.

**Found and fixed a real bug on the first real submission attempt**:
`client.messages.batches.create()` rejected the original `custom_id`
scheme (`"{bucket}:{book}:{page}:{page_sub}:{line}"`) with `400 ...
custom_id: String should match pattern '^[a-zA-Z0-9_-]{1,64}$'`. Worse than
just the colons: `book_pages_sub` can contain **Thai letters** (the
lettered-sub-page feature), which would never fit that pattern at all, even
with a different separator. **Fix**: `custom_id` is now an opaque
`uuid.uuid4().hex`; the real `(bucket, key)` mapping lives in each batch's
`"items"` list inside `llm_batches.json` and is looked up there at collect
time, rather than encoded into the ID string itself. This is exactly the
kind of thing only a real API call surfaces — the structural dry-run with a
bad key the day before couldn't have caught it, since it fails before
request validation.

**First real end-to-end run, against `--target local` (8 candidates, a
fraction of a cent)** — `submit` → `status` (polled in the background every
10s) → `collect` → `report`:

```
Bucket x verdict:
  auto_apply: suspicious 7
  manual_fulltext: ok 1
```

Reading `output/llm_verdicts.jsonl` directly (not the terminal, which
mangles Thai text under this environment's console codepage — a known,
harmless display-only issue from earlier in this project): the LLM
correctly flagged **all 7** `auto_apply` candidates as suspicious, with
reasons like *"the proposed replacement is a multi-sentence block of new
text, not a single-word typo fix, and changes the line's meaning"* —
**and these are exactly the same 7 locations already known from
`LOG_EDIT_BULK_REVIEW.md` as the VARCHAR(150)-overflow edge cases** (word
substitutions that happened to produce an over-length line). The mechanical
classifier and the LLM semantic review converged on the same "don't
auto-apply this" verdict for the same 7 locations, via two completely
independent methods (a column-length check vs. a meaning judgment) — real
evidence the LLM layer catches what it's meant to catch. (It also means: if
one of these bad "corrections" had produced a *shorter* line, under 150
chars, the VARCHAR check would never have caught it and the old pipeline
would have silently applied it. The LLM layer is exactly the gate needed
for that case.)

**Built and verified `--verdicts-file`** (build order step 4) in
`bulk_apply_safe.py`: new `load_verdicts_file()`, `apply_safe()` now takes
an optional `verdicts` dict and applies the closed-scope principle (missing
from the file → skipped as `"not yet LLM-reviewed"`; present but not `"ok"`
→ skipped as `"LLM flagged: <verdict>"`; both are reported, never silent).
Ran `bulk_apply_safe.py --target local --apply --yes --verdicts-file
output/llm_verdicts.jsonl` for real: applied exactly the 1 `manual_fulltext`
location verdicted `"ok"`, skipped all 7 `suspicious` ones with the correct
reason, and a direct `log_edit_history` query confirmed the one write
matches the LLM-approved content exactly.

**Still not built**: the `log_edit_llm_verdict` DB table / `console.php`
surfacing (build order step 6) — not needed for the CLI-only flow proven
above.

**2026-12-12, production run** — User gave explicit go-ahead
("เริ่ม submit --target production เลย"). Ran `submit --target production`
for real: **45,847 requests submitted** across 10 batches (5,000/batch,
last one 847) — automatically skipped 7 of the 8 locations already
verdicted from the earlier local test (the 8th wasn't a current production
candidate, e.g. already resolved there independently — expected, since
local is a static copy, not a live mirror). Polled status every 60s via a
background task; **all 10 batches ended within a few minutes, 0 errored**.
Ran `collect` (45,847 new verdicts) then `report`:

```
Bucket x verdict:
  auto_apply:       ok 38963   suspicious 4952   uncertain 1447
  manual_fulltext:  ok   444   suspicious   32   uncertain   17
```

**6,448 of 45,855 (14.1%) flagged** suspicious/uncertain — i.e. the
mechanical classifier's "safe" bucket was wrong (or at least not
provably right) for roughly 1 in 7 locations. Spot-checked fresh samples
(not the 8 already-seen local-test ones) by reading the JSONL file directly
(not the terminal, which mangles Thai text under this environment's console
codepage): the reasoning holds up well, and includes real, specific finds —
e.g. flagging a reporter's "correction" of `ปจฺจูสสมย` → `ปัจจุสมัย` as
*introducing* an error (the original spelling was the correct one), and a
case where the reported-wrong word itself was closer to correct than the
proposed fix (`ขันภก` → `ขันธกวรรค` is wrong; the real fix is `ขันธกวรรค`
with a `ธ`, something no purely mechanical check could ever catch). This is
exactly the class of error the whole system exists to catch.

**One parsing issue found, already handled safely**: 579 of the 1,464
`uncertain` verdicts (≈1.3% of all 45,855) are tagged `"could not parse LLM
response as JSON"` rather than a genuine linguistic judgment — a minority
of responses didn't come back as clean single-line JSON. The existing
fail-closed fallback (`collect`'s `except (json.JSONDecodeError,
AttributeError)` branch) already treats these as `uncertain`, i.e. **never
auto-applied, same as a genuine "not sure"** — correct, safe behavior, just
worth knowing the number includes some parsing noise, not only genuine
model uncertainty. A future improvement (structured outputs / stricter
prompting) could reduce this, but isn't a blocker.

**Not yet done**: the actual `--apply --verdicts-file ...` write against
production (would apply ~39,407 `ok`-verdicted locations) — this is the one
remaining step that actually changes live scripture text, and needs its own
explicit go-ahead separate from the review step above.

### 2026-12-12: production apply, LLM-gated — done

User gave explicit go-ahead ("เริ่ม submit --target production เลย" then
"ดำเนินการตามคำแนะนำของคุณเลย" for the apply step). Ran `bulk_apply_safe.py
--target production --apply --yes --verdicts-file output/llm_verdicts.jsonl`
in two stages, per this project's standard canary-then-full discipline:

1. **Canary, `--limit 100`**: 100/100 `auto_apply` locations applied in
   6.2s, 0 skipped within the limited batch. Verified via
   `log_edit_history` (100 new `source='bulk_auto_apply'` rows) and
   `log_edit.book_suscess=1` count.
2. **Full run, no limit**: 45,754 remaining candidates, ran unattended in
   the background for 2404.9s (~40 min):
   ```
   Applied: {'auto_apply': 38863, 'manual_fulltext': 443}
   Skipped: 6448  (skip reasons: {'LLM flagged:*': 6448})
   ```
   Exit code 0, 0 errors. The skip count (6,448) exactly matches the full
   backlog's `suspicious`/`uncertain` total from the `report` step above —
   confirming the closed-scope gate filtered correctly before any write was
   attempted, with zero additional write-time skips (no "no longer
   eligible" or "text exceeds column limit" cases arose during the ~40
   minute run).

**Combined total: 39,406 corrections applied to production**
(100 canary + 38,863 + 443 = 39,406 auto_apply + manual_fulltext, vs.
39,407 `ok`-verdicted candidates from the report step — the 1-location gap
is an artifact of the local-test verdicts mixed into the same
`llm_verdicts.jsonl` file, not a missed correction).

Post-run verification against production:
- `log_edit_history` rows with `source='bulk_auto_apply'` applied
  2026-12-12: **39,406** — matches exactly.
- `log_edit.book_suscess=1` total: 63,389.
- `log_edit.book_suscess=0` remaining (the backlog not yet resolved by this
  run — includes everything the LLM flagged, plus every non-safe bucket
  like `conflict`/`no_match`/`ambiguous_occurrence`, which this tool never
  touches): 23,876.

This closes out the originally-requested production LLM-review-gated bulk
apply cycle. **Still deferred, not started**: deploying the PHP admin
console bulk-apply tool (`log_edit_bulk_apply.php`/`admin_api.php`/
`console.php`) to the live server. Any further production write
(re-running LLM review on newly arrived reports, applying any remaining
non-flagged locations, revisiting the 7 VARCHAR(150) over-length cases)
needs its own fresh go-ahead.

### 2026-12-12: build-order step 6 -- `log_edit_llm_verdict` table + console.php tab

User asked to continue with the originally-deferred step: a read-only view
of the LLM verdicts inside the PHP admin console, per the Surfacing results
section above. Built exactly as designed, no scope changes:

- **`tools/log_edit_llm_verdict_migration/migration.sql`**: new table
  `log_edit_llm_verdict` (PK `book_id, book_pages, book_pages_sub,
  book_lines`, `verdict` ENUM, `reason` VARCHAR(255), `reviewed_at`
  DATETIME). Ran against both `local` and `production` -- confirmed via
  `DESCRIBE`.
- **`llm_review.py`**: added `upsert_verdicts_to_db()`, called from
  `cmd_collect` right after `append_verdicts()` for each batch (using the
  batch's own recorded `target`, chunked 500/batch, `INSERT ... ON
  DUPLICATE KEY UPDATE`, `reason` truncated to 255 chars for this column
  only -- the JSONL file keeps the full, untruncated reason). A DB-upsert
  failure is caught and printed as a warning, not fatal -- it must never
  block the JSONL-based `collected` bookkeeping that the resumability
  design depends on.
- **Backfill (one-off, not part of the script)**: the 8 local + 45,847
  production verdicts already collected before this upsert code existed
  were backfilled from `output/llm_batches.json` (which already recorded
  `target` per batch) cross-referenced with `output/llm_verdicts.jsonl`.
  Confirmed row counts after backfill, by verdict:
  - local: 8 total (`ok` 1, `suspicious` 7) -- matches exactly.
  - production: 45,847 total (`ok` 39,406, `suspicious` 4,977, `uncertain`
    1,464) -- matches the `report` cross-tab exactly. (`ok` count,
    39,406, is also exactly the number of corrections already applied to
    production per the 2026-12-12 apply entry above -- expected, since
    every `ok`-verdicted candidate from that review pass was applied.)
- **`public_site/workspace/log_edit_llm_review.php`** (new):
  `le_llm_review_summary()` -- joins `log_edit_llm_verdict` against a
  derived table of `log_edit`'s cached `bucket` column
  (`book_suscess = 0` only; a verdicted location with no matching bucket
  row means it's already been resolved/applied since the review ran --
  surfaced as `__resolved__`, not an error). Returns the bucket x verdict
  cross-tab plus a capped sample of `suspicious`/`uncertain` rows. No
  write/apply function in this file at all -- the closed-scope principle
  stays enforced in exactly one place (`bulk_apply_safe.py
  --verdicts-file`), this is purely a reporting view on top of it.
- **`admin_api.php`**: `require_once 'log_edit_llm_review.php'` + new
  action `llm_review_summary` (GET, same admin-session gate every other
  action in this file already uses, no CSRF needed since it's read-only).
- **`console.php`**: new tab "ผลตรวจสอบ AI" (`panel-llm-review`), registered
  in `panelLoaders` so it loads automatically on first open (unlike the
  bulk-apply tab's dry-run, this is a cheap read against an already-small
  table, not a full backlog scan) -- renders the cross-tab table and the
  flagged-sample table, no apply button.

**Verified against the local Docker DB** (PHP 8.2.35 inside the
`craft_tripitaka91_web` container, reaching the DB container directly by
its Docker network name): `php -l` clean on all three touched/new PHP
files, and `le_llm_review_summary()` called directly against the real
local DB returned the correct cross-tab (`auto_apply: suspicious 7`,
`__resolved__: ok 1` -- matching the known local test data exactly) and all
7 flagged samples with intact Thai reason text.

**Not yet done**: deploying any of this (`log_edit_llm_review.php` /
`admin_api.php` / `console.php` changes, or the migration itself beyond
the two DBs already migrated above) to the live web server -- same
not-yet-deployed status as the rest of the PHP admin console per
`LOG_EDIT_BULK_REVIEW.md`.

### 2026-12-12: retried the 579 "could not parse LLM response as JSON" rows

User asked what that reason string meant (answer: `cmd_collect`'s
fail-closed fallback when the judge's reply wasn't the expected single-line
JSON -- a formatting failure of the model's own output, not a judgment
about the correction, always downgraded to `uncertain` so nothing gets
auto-applied on a parse failure), then asked to tighten the prompt and
retry just those 579 rows (all in `production`; `local`'s 8 rows had none of
this reason).

- **`JUDGE_SYSTEM_PROMPT`**: added an explicit "no code fences, no preamble,
  no explanation before/after the JSON, no newlines inside it, answer with
  `{"verdict":"uncertain",...}` instead of prose if unsure" block plus a
  worked example, directly above the schema.
- **`parse_verdict_text()`** (new): `cmd_collect`'s parse step now tries a
  strict parse first, then strips a ```` ``` ```` / ```` ```json ```` fence
  and retries, then falls back to extracting the first `{...}` substring --
  covers a stray sentence wrapped around otherwise-valid JSON. Still raises
  (caught as `uncertain` / `"could not parse LLM response as JSON"`, same
  fail-closed behavior as before) if none of those parse.
- **`submit --retry-reason TEXT`** (new flag): re-queues candidates that are
  *already* verdicted with that exact `reason` string, on top of the normal
  not-yet-reviewed set -- lets a prompt fix be retried narrowly without
  resubmitting the whole backlog. Found and fixed a bug while building this:
  `already_in_flight` was computed from every batch's `items`, including
  already-`collected` ones, which silently zeroed out the retry set the
  first time this flag was used (`already_in_flight` must only count batches
  still awaiting `collect`). Fixed by filtering on `not b["collected"]`.
- **Unrelated blocker hit and worked around**: `bulk_apply_safe.py`'s
  `fetch_chunk_data()` selects `le.bucket` from `log_edit`, but production's
  `log_edit` table currently has neither `bucket` nor `bucket_computed_at`
  (confirmed via `information_schema.columns`; `local`'s Docker DB has both)
  -- those columns belong to the not-yet-deployed-to-production dispute
  feature (`LOG_EDIT_DISPUTE_FEATURE.md`), so nothing could have set
  `bucket = 'returned_for_revision'` on production through any real
  workflow yet anyway. Rather than `ALTER TABLE` production (out of scope,
  and the user had already said to just report after the backfill, not do
  more deploys), added `_log_edit_has_bucket_column()` -- detects the
  column live per-connection and selects `NULL AS bucket` when it's absent,
  so the `returned_for_revision` check just sees "no flag" on targets
  missing the column instead of erroring. This also means a fresh
  `classify_all()`/`submit` run against production today only sees 6,448
  candidates (6,399 `auto_apply` + 49 `manual_fulltext`), not 45,855 --
  expected, since the 39,406 `ok`-verdicted ones were already applied in
  the production-apply pass above, leaving only the still-pending
  `suspicious`/`uncertain` set (6,441 per the Excel export, +7 reclassified
  since).
- **Result**: submitted exactly the 579 retry candidates in one batch,
  collected after it ended. Of the 579: **305 now `ok`, 171 `suspicious`,
  103 `uncertain`** (only 78 of those 103 still carry the literal
  `"could not parse LLM response as JSON"` reason -- down from all 579).
  Production's `log_edit_llm_verdict` totals after this retry: `ok` 39,711
  (+305), `suspicious` 5,148 (+171), `uncertain` 988 (was 1,464; net -476 =
  -579 removed + 103 re-added as genuinely uncertain). Total row count
  unchanged (45,847) -- this was a reclassification of existing rows, not
  new candidates.
- **Not done**: a further retry of the remaining 78 still-unparseable rows
  (would need a different fix, since the prompt tightening already applied
  evidently isn't enough for all of them).
- **Follow-up, same day**: user asked to add the missing `bucket` /
  `bucket_computed_at` columns to production for real, rather than just
  working around their absence in Python. Ran the exact `ALTER TABLE`
  from `tools/log_edit_review_migration/migration.sql` (part 1 only --
  not the `log_edit_invalid_flag` table from that same migration, which
  belongs to the still-undeployed member-review feature and wasn't asked
  for) against production: `ADD COLUMN bucket VARCHAR(30) DEFAULT NULL`,
  `ADD COLUMN bucket_computed_at TIMESTAMP NULL DEFAULT NULL`, `ADD INDEX
  idx_log_edit_bucket (book_suscess, bucket)`. Confirmed via `SHOW CREATE
  TABLE` -- production's `log_edit` now matches `local`'s exactly. Both
  new columns are `NULL` for all 87,265 existing rows (nothing has
  computed them yet -- `log_edit_classifier.php`'s `le_recompute_all()`,
  which populates `bucket`, is still not deployed to the live web server),
  which is a safe starting state: `_log_edit_has_bucket_column()` will now
  just read real (all-NULL-for-now) values instead of synthesizing `NULL
  AS bucket`, with identical effect either way until that PHP is deployed
  and actually populates the column.

### 2026-12-13: exported flagged rows again, then found a likely LLM false-positive class (PUA-ฐ)

Two follow-ups from the Excel export (now `log_edit_llm_flagged_production_
2026-12-13.xlsx`, regenerated after the retry above -- current totals
`suspicious` 5,148 + `uncertain` 988 = 6,136, all matched live):

1. User asked how many of those 6,136 involve a reported "correct word"
   containing ฐ. Answer: **635** locations (`suspicious` 569 + `uncertain`
   66; 665 individual report rows, since a few locations have duplicate
   reports). Exported separately on request? No -- user instead asked to
   mechanically (pre-LLM) re-check just those 635.
2. Ran `classify_group()` (same logic as `le_classify_group()` in
   `log_edit_classifier.php`) directly on those 635 locations' live data.
   Result: **634 -> `auto_apply`, 1 -> `manual_fulltext`, zero in any risky
   bucket** -- i.e. the mechanical/pre-LLM pipeline considers **100% of
   these 635 "safe"**, directly contradicting the LLM's suspicious/
   uncertain verdict on all of them. Root-caused the split:
   - **605 of 634 `auto_apply` pairs**: the location's current text still
     has the legacy private-use-area codepoint (`U+F700`, one of
     `PUA_FOR_THO`) standing in for ฐ, and the report is simply "replace
     this PUA codepoint with real ฐ" -- a pure encoding fix, not a Pali
     spelling question at all. The LLM judge has no knowledge of this
     known PUA bug, so when it sees the proposed ฐ-containing word in
     isolation it frequently judges the *spelling* as nonstandard or
     "not found in either dictionary" and flags `suspicious`/`uncertain` --
     a **likely false-positive class** caused by missing context, not a
     real defect in the correction.
   - **29 of 634 `auto_apply` pairs**: the *reported-wrong* word already
     had a literal ฐ (not a PUA artifact) -- these are genuine
     ฏฐ/ฎฐ/ฐก-type Pali spelling disputes (e.g. `อฏัฐภัต -> อฏัฐกภัต`,
     `วาเสฏฐ -> วาเสฏฐะ`, `มิจฉาทิฏฐิก -> มิจฉาทิฏฐิ`). The LLM's
     `suspicious` call on these looks far more credible -- no PUA
     involvement, just a real linguistic judgment call.
   - **1 `manual_fulltext`**: this single location has two separate
     reports -- one is the PUA-ฐ word fix, the other is an unrelated full-
     line rewrite (`สาโกเก -> สาโลเก`, a ก/ล consonant question).
     `classify_group()` prioritizes the full-text report, so the LLM's
     `uncertain` verdict here is actually about the ก/ล question, not ฐ.
   Not yet done: re-prompting the LLM with explicit PUA-ฐ context and
   re-reviewing just the 605 (or exporting the two sub-groups to separate
   Excel files) -- offered to the user, no decision yet.

### 2026-12-13: applied the pure-PUA subset to production

User asked to actually write the `auto_apply` ones to the DB. Confirmed
scope via `AskUserQuestion` -- only the subset that is unambiguously a PUA
encoding fix (every surviving `pairs` entry at the location has `U+F700`
in the reported-wrong word and literal ฐ in the reported-correct word), not
the 29 with a literal ฐ already in the wrong word (those stay flagged --
the LLM's suspicion on them looks credible, a real spelling question, not
an encoding artifact). Re-deriving this fresh from live data (never trust
the earlier snapshot) gave **592** locations, not 605 -- that number was a
looser per-pair count; requiring *all* surviving pairs at a location to be
pure-PUA excludes 36 mixed locations and 6 where the surviving match
turned out not to involve ฐ at all.

- Hit a blocker reusing `apply_safe()` as-is: it unconditionally does
  `INSERT IGNORE INTO log_edit_audio_review` after every `log_edit_history`
  insert, but **that table existed on neither `local` nor `production`** --
  not a local/production drift this time, just a never-deployed dependency.
  Traced it to `tools/editorial_workflow_migration/migration.sql`, which
  also creates `log_speak_history`/`log_speak_dispute` (unrelated
  pronunciation-review tables) and two triggers -- out of scope for this
  task; the user explicitly pointed out those don't belong to a text-
  correction fix. Created **only** `log_edit_audio_review` (the one table
  `apply_safe.py` actually needs) on both `local` and `production`, matching
  that migration file's exact DDL, nothing else from it.
- Applied the 592 keys directly via `apply_safe()`, bypassing the
  `--verdicts-file` gate on purpose for this manually-audited subset
  (`applied_by='pua_tho_override_2026-12-13'`, so the override is
  identifiable in `log_edit_history` separately from the normal LLM-gated
  `bulk_auto_apply` runs). Result: **592 applied, 0 skipped**. Verified: 592
  `log_edit_history` rows + 592 `log_edit_audio_review` queue rows under
  that `applied_by` tag; spot-checked several `book_detail_before`/
  `book_detail_after` pairs -- the `U+F700` PUA codepoint is gone, replaced
  with real ฐ, rest of the line untouched.
- No change needed to `log_edit_llm_verdict` -- those 592 rows keep their
  historical `suspicious`/`uncertain` verdict there as a record; since
  `book_suscess=1` now, `le_llm_review_summary()`'s cross-tab (which joins
  against unresolved `log_edit` rows) will surface them as `__resolved__`,
  exactly as designed for a verdicted location that's since been resolved.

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

## Policy: what to do about over-length corrections (VARCHAR(150))

`tripitaka91_91book_line.book_detail` / `log_edit_history.book_detail_before`/
`book_detail_after` are all `VARCHAR(150)` (`LOG_EDIT_BULK_REVIEW.md`).
`apply_safe()` already refuses to write anything over that limit rather than
truncate scripture text — these accumulate as a skip reason instead.
**Widening the column is not, by itself, the fix** for the known cases: the
real production run (2026-12-12, local) showed all 7 over-length locations
got an LLM verdict of `suspicious` — e.g. a reporter's "correction" was
actually an unrelated passage from a different Vinaya rule pasted in, or
came with a stray HTML footnote tag attached. These are **wrong reports**,
not legitimate-but-long corrections; widening the column would let genuinely
bad content (duplicated passages, stray markup) get written into the
scripture text, not fix anything.

The length-skip message now includes the LLM verdict for exactly this
reason (`"... needs manual handling (LLM verdict: suspicious)"` etc.), so a
human triaging the skip list can tell the two real cases apart without
cross-referencing `llm_verdicts.jsonl` by hand:

- **Verdict `suspicious`/`uncertain`/`not LLM-reviewed`** (the only case
  seen so far, 7/7): the report itself is bad. Route to the existing
  member-review panel's invalid-report flagging
  (`LOG_EDIT_MEMBER_REVIEW_FEATURE.md`'s `review_flag_invalid`), not a
  schema change. No column width would make a pasted-in unrelated passage
  the right thing to write.
- **Verdict `ok`** (not seen yet, but the case a schema change would
  actually be for): a genuinely long, semantically sound correction that
  only fails on raw length. Handle as a one-off through the normal
  single-location admin correction flow (`confirm_correct.php`) first —
  it's one row, not a reason to touch a schema used across ~1.28M rows. If
  this pattern recurs often enough to matter, *then* revisit widening the
  column, which needs: (1) checking app/UI code for anything assuming a
  150-char max, and (2) rebuilding/re-exporting the bundled offline SQLite
  asset (`assets/db/tripitaka91.zip`) — a schema change to the production
  MySQL column alone does not reach the separate bundled database file the
  app actually reads offline.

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
6. **Done (2026-12-12)**: `log_edit_llm_verdict` migration + the new
   `console.php` tab / `admin_api.php` action, per the Surfacing results
   section above and the 2026-12-12 progress log entry. Migrated + verified
   on both `local` and `production` DBs; PHP changes verified locally, not
   yet deployed to the live web server (see that entry).
