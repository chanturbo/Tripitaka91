# Member-facing collaborative review for the "unsafe" log_edit buckets

Status as of 2026-12-05/06. Builds on the classification work in
`tools/log_edit_bulk_review/analyze_log_edit.py` and `LOG_EDIT_BULK_REVIEW.md`,
and is a prerequisite/companion to the bulk-apply tooling documented in
`LOG_EDIT_BULK_REVIEW.md`'s "Status update" section. User asked for a PHP
feature that surfaces the same 7-bucket classification clearly so that
regular **members** (not just an admin) can help resolve the ~16% of
locations automation can't safely apply on its own.

## What this adds

A reusable classifier, `public_site/workspace/log_edit_classifier.php`,
ports `analyze_log_edit.py`'s bucket logic into PHP with two deliberate
refinements over the original script:

- Groups by `(book, page, page_sub, line)`, not `(book, page, line)` — the
  Python script predates the lettered-sub-page migration.
- Splits `manual_fulltext` into two bucket names by `matches_old`:
  `manual_fulltext` (reported old text still matches current content — safe)
  vs. `manual_fulltext_changed` (content has since changed — needs a human).
  This lets the cached `bucket` column be filtered/counted directly instead
  of needing a secondary flag check everywhere.

Buckets: `auto_apply`, `manual_fulltext`, `manual_fulltext_changed`,
`conflict`, `ambiguous_occurrence`, `no_match`, `noop_or_empty`,
`line_not_found`. Classification result is cached on two new `log_edit`
columns (`bucket`, `bucket_computed_at`) rather than recomputed per page
load — refreshed via an admin "recompute all" action, and kept fresh
automatically after any member action that changes a location's rows.

### Member-facing (`public_site/member.php`)

New panel, "ช่วยตรวจสอบรายการที่ต้องใช้คนตัดสิน", with tabs for each
unsafe bucket family. Per-bucket actions, all via new session-authenticated
`member_api.php` actions:

- `review_list` — paginated, bucket-filterable, live per-row detail.
- `review_propose` — member types/picks a full-line correction (does **not**
  reproduce `update_logedit.php`'s hard-reset bug: only sets
  `book_confirm=1` if it was `0`).
- `review_confirm` — confirm an existing proposed correction.
- `review_flag_invalid` — flag a `no_match`/`noop_or_empty`/`line_not_found`
  report as likely wrong (new `log_edit_invalid_flag` table, unique per
  member per location).

Members can only ever reach "proposed/confirmed" state, same as the
existing single-correction flow — `confirm_correct.php` remains the only
thing that ever mutates live scripture text.

### Admin-facing (`public_site/console.php`)

New "ปักหมุดไม่ตรง" tab: a recompute-all-buckets button
(`review_recompute_all` admin action) and an approve/reject screen for
member-submitted invalid-flags (`review_flags_list`/`review_flags_resolve`
admin actions — approve deletes the unresolved `log_edit` rows at that
location; a hard error, not a silent skip, if any row there is already
`book_suscess=1`, since that would mean the cached bucket was stale).

## Migration

`tools/log_edit_review_migration/migration.sql`: adds `log_edit.bucket` /
`bucket_computed_at` (+ index), and a new `log_edit_invalid_flag` table.
**Applied to the local dev DB copy only — not yet applied to production.**
(Verified beforehand that the originally-planned `log_edit_confirm` unique
key and `tripitaka91_91book_line` sub-page index were unnecessary — both
already exist from the earlier lettered-sub-page migration.)

## Two real performance bugs found and fixed during verification

Tested against a local copy with 74,285 real `log_edit` rows / 42,309
distinct locations (same dataset used throughout this and the bulk-apply
work):

1. **One `UPDATE` per group**: `le_recompute_all()`'s first version issued
   one `UPDATE` per location (~42,000 round-trips), measured at 655s. Fixed
   by batching into ~26 `UPDATE`s grouped by bucket (one per 2000-location
   chunk).
2. **The real bottleneck — turned out not to be PDO's emulated prepares**:
   batching alone only got to ~240-370s. `SHOW FULL PROCESSLIST` first
   pointed at PDO's emulated-prepares layer silently quoting `PARAM_INT`
   binds as strings (confirmed via `db_connect.php` never disabling
   `PDO::ATTR_EMULATE_PREPARES`) — disabling it made no real difference
   (327s). Detailed per-chunk profiling then showed the actual cost was
   MySQL's range optimizer re-planning a "2000-way OR-chain"
   `WHERE (a=? AND b=? ...) OR (...) OR ...` query from scratch every
   execution (9-63s per chunk, wildly inconsistent, ~348s of the ~368s
   total). **Fix**: replaced the OR-chain with a `CREATE TEMPORARY TABLE` +
   batched key `INSERT` + single `JOIN SELECT` — final time **~27s**,
   consistent across repeated runs, bucket counts unchanged. This lesson
   carried directly into the bulk-apply tooling (see
   `LOG_EDIT_BULK_REVIEW.md`).

## Deployment status — IMPORTANT

**Not deployed.** Same situation as every other `public_site/workspace/`
change in this project: this repo is a local staging copy, not auto-synced
to the live server. Before any of this works against production:

1. Run `tools/log_edit_review_migration/migration.sql` against production.
2. Upload `log_edit_classifier.php` (new), `member_api.php`, `admin_api.php`,
   `member.php`, `console.php` to the live server.
3. Run the `review_recompute_all` admin action once to populate `bucket` for
   the existing backlog.

## Verification done

- `php -l` (Docker PHP 8.2 image) clean on all touched/new files.
- Dedicated unit-test harness covering all 8 bucket outcomes (including the
  `manual_fulltext`/`manual_fulltext_changed` split and the PUA fallback for
  ฐ) plus a DB round-trip proving the page_sub-aware grouping fix actually
  prevents cross-contamination between sub-pages sharing the same page/line.
- Full-scale `le_recompute_all` run against the local copy: ~27s, correct
  bucket counts (`line_not_found:32, manual_fulltext:498,
  noop_or_empty:192, auto_apply:34544, conflict:3058, no_match:2766,
  ambiguous_occurrence:1219`, total 42,309).
- **Not done**: interactive testing of the actual member/admin UI panels
  from a running browser, and the real PHP endpoints over HTTP (blocked on
  the deployment step above, same limitation as every other feature in this
  project documented this way).

## Next step

Deploy (migration + the 5 files above), then do a real end-to-end pass from
the live site with a logged-in test member account and a logged-in admin
account.
