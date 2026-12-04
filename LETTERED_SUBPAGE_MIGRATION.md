# Lettered sub-page ambiguity fix (book 82 p.18, book 68 p.177)

Status as of 2026-11-29. Phases 1, 2, and 3 all implemented per the plans
the user approved this session (full plan text also available in this
session's plan file; this doc is the durable record).

## Phase 1

## What this fixes

Two pages in the 91-volume corpus were printed with extra lettered
sub-pages inserted without renumbering: book 82 page 18 (`18`, `18ก`...`18ซ`,
9 sub-pages) and book 68 page 177 (`177`, `177ก`...`177ง`, 5 sub-pages). The
digitized `tripitaka91_91book_line` table stuffed every sub-page of a bucket
into one `book_pages` integer, distinguishing them only by an inline header
line embedded in `book_detail` text (e.g. `"...หน้าที่ 18ก"`) and by
`book_lines` (the citation line counter) resetting to 1 at each boundary.
`book_lines` was therefore **not unique** within these 2 buckets — the same
line number existed on up to 9 different physical lines.

This broke every place that looked up or wrote a specific line by
`(book, page, book_lines)` alone. The two most serious cases:
`confirm_correct.php` and `resolve_logedit_dispute.php`'s revert action both
ran an `UPDATE tripitaka91_91book_line ... WHERE book_pages=? AND
book_lines=?` with **no sub-page filter** — applying/reverting a correction
on either page could silently touch the wrong physical line. Confirmed via
direct testing (see below) that before this fix such an `UPDATE` would hit
*every* sub-page sharing that line number at once.

One reporter (`Rotor206`) had already hit this and improvised a workaround
by hand-writing the sub-page letter into the free-text wrong-word field
(`"สูญญา [177ข]"`) — confirming this was a real, already-encountered pain
point, not a hypothetical.

Verified via `SELECT book_id,book_pages,COUNT(*) FROM
tripitaka91_91book_line WHERE book_lines=1 GROUP BY 1,2 HAVING COUNT(*)>1`
that these are the **only 2** affected pages in the whole corpus, and
exactly **4** existing `log_edit` rows referenced them (all unconfirmed,
`book_confirm=0, book_suscess=0` — zero live-content risk from the backfill
itself).

## Phase 1 scope (this doc) vs. Phase 2 (not done)

**Phase 1** (done): DB schema + backfill + every PHP backend endpoint that
reads/writes `tripitaka91_91book_line`/`log_edit`/`log_edit_confirm`/
`log_edit_history`/`log_edit_dispute` by book+page+line now also takes/
matches a sub-page value, defaulting to `''` so every existing caller
(including the Flutter app, untouched in this phase) keeps working exactly
as before.

**Phase 2** (separate, later, not started): public website rendering/URL
parsing (`tripitaka91.php`, `tri91_process.php` — `.htaccess`'s rewrite
already passes a trailing Thai letter through syntactically, but
`is_numeric($_REQUEST['page'])` resets it to page 1 silently) and all
Flutter app changes (reading view, report-a-typo UI, citation URL
builders). This Phase 1's column/param naming is the contract Phase 2 must
target.

## Schema changes (already applied to production)

```sql
ALTER TABLE tripitaka91_91book_line
  ADD COLUMN book_pages_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER book_pages,
  ADD INDEX idx_book_pages_sub_lines (book_id, book_pages, book_pages_sub, book_lines);

ALTER TABLE log_edit          ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;
ALTER TABLE log_edit_confirm  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;
ALTER TABLE log_edit_history  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;
ALTER TABLE log_edit_dispute  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;

-- after backfill (below) was verified:
ALTER TABLE log_edit
  DROP PRIMARY KEY, ADD PRIMARY KEY (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user);
ALTER TABLE log_edit_confirm
  DROP PRIMARY KEY, ADD PRIMARY KEY (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user);
```

`NOT NULL DEFAULT ''` (not nullable) because the column is compared with
plain `=` everywhere — `NULL` would need `COALESCE`/`IS NULL` handling
throughout. `log_edit_history`/`log_edit_dispute` keep their surrogate `id`
PK (no change needed there).

`tools/lettered_subpage_migration/backfill_book_line_subpages.py` (pymysql,
reads DB credentials from `public_site/workspace/db_connect.php` rather
than duplicating them) detected each sub-page boundary via the
`หน้าที่\s*(\d+)([ก-ฮ])` header pattern and backfilled `book_pages_sub` for
all 154 rows of book 82/page 18 (9 groups: `''`,`ก`..`ช`/`ซ`) and all 84
rows of book 68/page 177 (5 groups: `''`,`ก`,`ข`,`ค`,`ง`) — verified by
re-dumping both buckets and checking each group's `book_lines` restarts at 1
and the boundaries match the known raw-dump structure from this session's
investigation.

The 4 known `log_edit` rows were backfilled by hand (also stripping
Rotor206's manual `[177ก]`/`[177ข]` bracket workaround now that a real field
exists):

| book | page | line | user | page_sub | wordincorrect (after) |
|---|---|---|---|---|---|
| 68 | 177 | 6 | Rotor206 | ข | สูญญา |
| 68 | 177 | 14 | Rotor206 | ก | โทตะ |
| 82 | 18 | 1 | chanturbo | ก | ยมกปฺปกรณฏฺกถา |
| 82 | 18 | 7 | chanturbo | ก | ฉฏฺานเทสโก,อฏฺํ |

## PHP files changed (`public_site/workspace/`)

Each gets a new POST param defaulted to `''` via the file's own existing
`isset($_POST[...]) ? ... : ''` idiom — `pagesub` everywhere that already
uses `bookid`/`bookpage`/`bookline`, `page_sub` in `member_api.php` (which
uses the shorter `book`/`page`/`line` names).

- **`confirm_correct.php`**, **`resolve_logedit_dispute.php`** — highest
  priority: these are the two files whose `UPDATE tripitaka91_91book_line`
  had no sub-page filter at all (the actual corruption vector). Every
  `WHERE`/`INSERT` touching `log_edit`/`log_edit_history`/
  `tripitaka91_91book_line`/`log_edit_confirm`/`log_edit_dispute` in both
  files now also matches on the sub-page.
- `save_logedit.php` — `tripitaka91_page_sub` read from each JSON record
  (default `''`), added to the `INSERT` column list (not the
  `ON DUPLICATE KEY UPDATE` list — it's a key column now), added to the
  reset `UPDATE`.
- `save_logedit_dispute.php` and `member_api.php`'s `submit_dispute` action
  (independent duplicate implementation — kept in sync, duplication itself
  not fixed) — guard SELECT, dup-check SELECT, `INSERT INTO
  log_edit_dispute`.
- `update_logedit.php`, `update_logedit_confirm.php` — `UPDATE log_edit`
  WHERE + `INSERT INTO log_edit_confirm` column/value list.
- `showuserinpagecorrect.php`, `showuserinpage.php` — added to their
  `WHERE`.
- `showbookline.php` — added to both branches' `SELECT`. Behavior change on
  these 2 pages specifically: old callers that don't send `pagesub` now get
  the narrower (correct) plain-page result instead of the old ambiguous
  multi-row result.
- `show_logedit_withall.php`, `show_logedit_withpage.php` — different fix
  shape (no new required param): `LEFT JOIN log_edit_confirm` condition and
  `GROUP BY` both gained `tripitaka91_page_sub`, and it's now in the
  `SELECT` list so sub-pages don't silently merge into one group.
  `show_logedit_withpage.php` additionally accepts an *optional* `pagesub`
  (only applied to `WHERE` when non-empty).
- `show_logedit_dispute_withall.php` — same JOIN/GROUP BY/SELECT treatment
  against `tripitaka91_91book_line`.
- **No change needed**: `show_logedit_withuser.php` (plain `SELECT *`, no
  JOIN/GROUP BY on page/line — gets the column for free). `confirm_speak.php`
  / `log_speak_result` — same ambiguity exists but not trivial to fix
  without its own schema change; explicitly deferred past Phase 1.

## New files

- `tools/lettered_subpage_migration/migration.sql` — the schema SQL above,
  staged (A: additive columns+index, then backfill, then B: PK widening).
- `tools/lettered_subpage_migration/backfill_book_line_subpages.py` — the
  one-time backfill script described above.

## Deployment status — IMPORTANT

**The schema migration and both backfills are live on production** (same
dev-tunnel connection used throughout this session: MariaDB 10.6.20,
`tripitaka91_dbnew` at `45.91.133.62:33062`).

**The PHP changes are NOT deployed.** Same situation as every other PHP
change this session: `public_site/workspace/` is a local staging copy, not
auto-deployed to `https://www.tripitaka91.com/workspace/`. The user needs to
upload all 13 touched files themselves before any of this takes effect
against the real site. Until uploaded, the live site keeps running the
pre-fix code — i.e. the corruption-risk window in `confirm_correct.php`/
`resolve_logedit_dispute.php` remains open on the live server until this
upload happens, even though the DB schema is already in place.

## Verification done this session

Two passes. First, at the SQL level directly against the production DB
(local `php` is 5.2.6 — `php -l` fails on the pre-existing short-array
syntax in every file, touched or not, same limitation noted in
`LOG_EDIT_DISPUTE_FEATURE.md`), then, once the user pointed out their local
`craft_tripitaka91` Docker stack (PHP 8.2-apache + MariaDB 10.11, at
`D:\WebTripitaka91\CraftTripitaka91\docker-compose.yml`), a second pass
actually running the real endpoints over HTTP on PHP 8.2.

**SQL-level pass** (production DB via the dev tunnel, disposable
`book_id=9999` rows, cleaned up afterward — nothing real touched):
replicated `confirm_correct.php`'s and `resolve_logedit_dispute.php`'s
critical `UPDATE tripitaka91_91book_line` statements, `showbookline.php`'s
`SELECT`, and `save_logedit.php`'s `INSERT ... ON DUPLICATE KEY UPDATE`
directly — all behaved as designed (see prior revision of this doc for the
detailed walkthrough; superseded by the HTTP pass below, which exercises
the same logic plus the actual PHP execution).

**HTTP-level pass on PHP 8.2** (`craft_tripitaka91-web` image, PHP 8.2.35):
applied this same Stage A + backfill + Stage B migration to the local
`craft_tripitaka91_db` container (`tripitaka91_craft` database, seeded from
a 2026-11-15 dump — 2 of the 4 known rows existed there, backfilled the
same way), started a throwaway container from the existing
`craft_tripitaka91-web` image with the real `public_site/workspace/`
directory bind-mounted as the docroot, overlaying only `db_connect.php`
with a test-only copy pointed at the local DB (hostname `db`, matching this
docker-compose's service name — never written into the repo), on the same
`craft_tripitaka91_default` network. Using synthetic `book_id=9999` rows
and real `curl` POSTs with the real token from `websiteconfig.php`:

- `showbookline.php` — `pagesub` omitted vs. `pagesub=ก` (URL-encoded;
  Thai text passed via a raw-bytes file to dodge a Bash/curl shell-encoding
  artifact, not a PHP issue) each returned exactly the one correct
  sub-page's text.
- `confirm_correct.php` — POSTed a real apply against a synthetic
  2-sub-page bucket: response `success:true`, and the DB afterward showed
  **only** the targeted sub-page's `book_detail` changed, its `log_edit`
  row flipped to `book_suscess=1`, and a `log_edit_history` row was written
  with the correct `tripitaka91_page_sub` — the other sub-page's row was
  completely untouched. This is the direct proof the corruption bug is
  closed, running the actual PHP code rather than a simulation.
- `resolve_logedit_dispute.php` (`action=revert`) — seeded a dispute on the
  same synthetic sub-page, POSTed the revert: response `success:true`,
  `book_detail` restored, `log_edit` reset to `book_confirm=0,
  book_suscess=0`, dispute `status=1` — the other sub-page's row untouched
  throughout.
- `save_logedit.php` — POSTed a JSON record with
  `tripitaka91_page_sub` set to a new value: inserted as a **separate** row
  rather than colliding with the existing `(book,page,line,user)` row at a
  different `page_sub`, confirming the Stage B primary-key widening works
  correctly under real PHP 8.2 execution (not just the SQL simulation).

All synthetic `book_id=9999` rows deleted afterward (verified 0 remaining
in every table on the local DB), and the throwaway container
(`tri91_phase1_phptest`) stopped/auto-removed (`--rm`). The local docker
DB's schema migration itself (Stage A/B + the 2 known real rows it had)
was **left in place** — it's the user's own dev environment and matches
what they'll want there anyway.

**Still not done**: testing against the actual production PHP runtime over
HTTP (blocked on the deployment step below) and interactive Flutter testing
(out of scope — Phase 1 doesn't touch the app).

## QA pass between Phase 1 and Phase 2 (2026-11-29, same session)

Ran `/code-review` (effort: high) against the full working-tree diff at
this point. Most findings were about unrelated, pre-existing in-progress
work (an account-deletion feature in `lib/widget/login/show_member.dart`,
`public_site/workspace/member_api.php`'s `delete_account` action, and
`public_site/member.php` — none of these files are part of this sub-page
fix). Fixed anyway per explicit user request, since they were legitimate
bugs surfaced while reviewing:

- **`show_member.dart`**: the "ยืนยันด้วย Google แทน" account-deletion path
  popped the confirmation dialog *before* attempting Google auth, so a
  failed/cancelled auth left the user with no dialog and no feedback at
  all (indistinguishable from "it worked"). Also, a successful Google auth
  deleted the account immediately with no second confirmation step, unlike
  the password path's explicit "ลบ" button click. Fixed: the dialog now
  stays open across the Google auth attempt (showing an error dialog and
  staying open on failure/cancellation instead of just vanishing), and a
  successful auth now shows the same "ยืนยันการลบบัญชี...ใช่หรือไม่" dialog
  the password path already shows, before actually deleting.
- **`member_api.php`**'s `delete_account` action queried the `users` table
  twice for the same row (once to peek at `google_sub`, once more inside
  `verify_account_owner()` to check the password) — merged into one query
  that fetches `password` alongside `email`/`google_sub`, with the
  password check inlined via `password_verify()` directly.
- **`public_site/member.php`**: `$needsPasswordToDelete` was read from the
  PHP session cache (`$me['google_sub']`), which is stale for any session
  created before this caching existed — such a user would be shown/forced
  to fill in a password field they never had, even though the backend's
  own fresh DB check would have let them through without one. Fixed: now
  queries `google_sub` fresh from the DB on every page load (one indexed
  column, negligible cost) instead of trusting the session cache.

Verified: `flutter analyze` clean on `show_member.dart`; both PHP files
pass `php -l` under PHP 8.2 (via the same Docker setup used for Phase 1/2
verification, since the local `php` here is 5.2.6).

## Phase 2

Made the public website and the Flutter app themselves sub-page-aware,
building on Phase 1's DB/backend groundwork. Scope: **(1)** the
report-a-typo save flow end-to-end (closes the actual motivating problem),
**(2)** the website's URL parsing/highlight/citation-link handling for
these 2 pages, **(3)** the app's own copy/share citation-link builders,
**(4)** the search-result "before/after context" neighbor-line lookup,
both offline (Dart) and online (PHP) variants. Explicitly out of scope,
left as pre-existing (not worsened): topic/title-table-driven navigation,
audio filenames, the admin in-page correction dialog.

### Website (`public_site/`)

- **`tripitaka91.php`**, **`tripitaka.php`** (identical edit in both): the
  page-param parser now splits a value like `18ก` into `$book_pages=18` +
  `$book_pages_sub='ก'` via `preg_match('/^(\d+)([ก-ฮ]?)$/u', ...)` instead
  of resetting straight to page 1 on anything non-numeric. Threaded through
  the citation `href`, the initial `sendData()` bootstrap call, and
  `sendData()`'s own signature/POST body (new `book_page_sub` field,
  defaulted to `''` so the next/prev/append/prepend button handlers don't
  need to change at all — crossing to a different page bucket already
  shows the whole next bucket, which has no single sub-page).
- **`tri91_process.php`**: reads the new `book_page_sub` POST field; the
  per-page query already does `SELECT *` so `$row["book_pages_sub"]` needed
  no SQL change. Fixed the "highlight the requested line" condition to
  also require the row's own sub-page to match — previously, on these 2
  pages, only the *first* occurrence of a given line number anywhere in
  the whole 9-or-5-variant bucket ever got highlighted, regardless of
  which sub-page was actually cited.
- **`public_site/workspace/show_search_tri91.php`** (online search context
  snippet — found while fixing the offline equivalent, not originally
  scoped, fixed anyway as a bonus since it's the same bug): also had a
  **pre-existing, more severe bug** unrelated to sub-pages — it compared
  a `book_lines`-derived arithmetic value against the `book_line` (raw,
  continuous, whole-book) column instead of `book_lines` (per-page
  counter), so the before/after context was already silently empty for
  essentially every search hit beyond page 1. Fixed the column comparison
  and added the `book_pages_sub` scoping in the same pass, and appended
  the sub-page letter as a 5th pipe-delimited field to match the Dart-side
  output format exactly (see below).

### Flutter models (`lib/utils/models/`)

Added `bookPagesSub`/`tripitaka91PageSub` fields to `BookTri91`, `Logedit`,
`LogeditSave` (default `''`). No PHP changes needed to populate these —
`showbook.php`, `show_logedit.php`, and the Phase-1-touched
`show_logedit_withall.php`/`show_logedit_withpage.php` all already do a
full-column fetch, so the column comes along for free once the Dart model
reads it.

### Report-a-typo save flow (`lib/features/book/pageviews_edit.dart`)

The core fix. Each row's `BookTri91` already carries its own
`bookPagesSub`; stashed it into a new 8th `TextEditingController` slot per
row (`controllersList[index][7]`) at fetch time, read back at save time
into `LogeditSave.tripitaka91PageSub`. Also scoped the existing
confirm/fixed-status and word-pair pre-population matches (`logAll`/`log`
loops) to also require the sub-page to match, so a report on one sub-page
no longer visually bleeds into another sub-page's row sharing the same
`bookLines` number.

### Reading view (`lib/features/book/pageviews_html.dart`)

Added an optional `triBookPageSub` constructor param (default `''`) and a
`tribookpagesub` state field, threaded alongside `tribookline` everywhere
it already flows — initialized from the widget param, reset to `''` when
navigating via the in-app title/search list (which has no sub-page source
of its own, so resetting avoids a stale value bleeding into unrelated
pages). Fixed the current-line highlight match and the typo-annotation
attach point to also require the sub-page to match, and the 2 copy/share
citation-URL builders to splice the sub-page letter into the page segment
(`82-18ก-5.htm`) when the screen is still parked on the originally-targeted
line.

### Search-result navigation (bonus — found while tracing the above)

Discovered that `lib/widget/search/search_show_tri91.dart` and
`search_show_tri91_onpage.dart` both navigate to the reader
(`Tri91PageViewHtml(...)`) using `TextTitleReplace.getBookId/getPageId/getLineId`
parsed straight out of `fetchTri91`'s pipe-delimited output — i.e. tapping
a search result is a real, direct path onto one of these 2 pages. Extended
`fetchTri91` (`lib/utils/db_helper/db_helper.dart`) to append the matched
row's `book_pages_sub` as a 5th pipe-delimited field (matching
`show_search_tri91.php`'s now-identical output shape), added a new
`TextTitleReplace.getPageSub()` accessor (reads `parts[4]`, only valid for
this 4-field-plus-sub shape, not the unrelated 11-field title/topic format
`TextTitleReplace` also parses), and wired `triBookPageSub:
textTitleReplace.getPageSub(data[index])` into both navigation call sites.
Also fixed `fetchTri91`'s before/after neighbor-line lookups to filter by
the matched row's own `book_pages_sub`, so search context snippets never
cross into an unrelated sub-page.

### Verification

- `flutter analyze` clean on all 9 touched Dart files.
- `php -l` clean on all 4 touched PHP files (PHP 8.2, via Docker — same
  reason as Phase 1: local `php` is 5.2.6).
- Regex parser tested standalone: `18ก`→`(18,'ก')`, `18`→`(18,'')`,
  `177ง`→`(177,'ง')`, and malformed input (`garbage`, `0`, `18กข`) all
  safely fall back to `(1,'')`, matching the original behavior for
  anything not shaped like a valid page.
- `tri91_process.php` tested end-to-end over real HTTP (PHP 8.2, same
  Docker setup as Phase 1, disposable `book_id=9999` rows): requesting
  line 1 with `book_page_sub=ก` highlights only that sub-page's line 1,
  not the plain page's own line 1 (which shares the same `book_lines`
  value) — the core regression test for this phase. Confirmed the
  no-`book_page_sub` legacy case still highlights the plain page's line
  exactly as before.
- `show_search_tri91.php` tested the same way: a search hit on both a
  plain-page row and a sub-page row correctly stitched together
  before/current/after text *within* each one's own sub-page, with no
  cross-contamination — and confirmed non-empty before/after text at all,
  proving the pre-existing column-mismatch bug is genuinely fixed (it
  returned empty neighbor text unconditionally before this fix, for any
  page beyond page 1).
- All synthetic `book_id=9999` rows cleaned up afterward (verified 0
  remaining); both throwaway test containers stopped/removed.
- **Not done**: an interactive Flutter run (device/emulator) exercising
  the report-a-typo save flow end-to-end, and testing against the actual
  production PHP runtime over HTTP (blocked on deployment, same as
  Phase 1).

## Phase 3

Covered the 3 areas Phase 2 explicitly deferred. All pure Dart-side — no
PHP changes needed, since Phase 1's backend already accepts `pagesub`
everywhere this phase touches.

### A. Topic/title navigation

`tripitaka91_91title.tripitaka91_page` is a plain `int`, untouched by
Phase 1's migration — structurally no room for a letter. Checked the live
DB: only **2** rows in the entire table point at these 2 pages, and both
already carry the sub-page letter as a human-written citation suffix
*inside the title text itself* (`tripitaka91_title` ending in
`"...82/18ข./3"` / `"...82/18ฉ./12"` — confirmed via `REGEXP` these are the
only 2 rows in the whole table shaped like this). Added
`TextTitleReplace.getPageSubFromTitle(fullText, expectedBook, expectedPage)`
(`lib/utils/text_title_replace/text_title_replace.dart`) to parse that
suffix, validated against the structured book/page columns as a defensive
guard (title text is free prose) — verified standalone against 5 cases
(matching suffix, no suffix, mismatched book/page, different book/page)
before wiring in. Threaded into every title-row-driven
`Tri91PageViewHtml(...)` construction, citation-URL (copy/share/`.htm`)
builder, and per-title audio filename across `bookshow_title.dart`,
`show_title_list.dart`, `show_title_sub.dart` (manual page-jump dialogs,
which pass a user-typed page number rather than a title row, were left
alone — no sub-page to attach there).

### B. `pageviews_html.dart`'s "read whole page aloud" filename

The real, broader bug in this phase — not just the 2 title rows above.
The filename cache key (`'$bookId-$bookPages-$line'`) never included the
sub-page, so every lettered variant of these 2 pages shared the exact same
cache key per line number; the wrong sub-page's spoken audio could get
served. Fixed by fusing the matched row's own `bookPagesSub` into the page
segment (`'$bookId-$bookPages$bookPagesSub-$line'`) in both near-duplicate
branches of the "read from here" handler — confirmed via
`create_folder.php`'s `FolderCreator` (exactly-3-hyphen-segments
requirement) that fusing into the existing segment rather than adding a
4th was the safe choice. Deliberately did **not** touch the text-assembly
loop itself (which currently reads continuously across all of a page
bucket's lettered variants from the cited line onward) — that matches
Phase 2's own design principle that continuous reading across sub-page
variants is correct, intended behavior, not a bug.

### C. In-page correction dialog (`show_logedit_save_with_page.dart`)

Confirmed first that all 6 PHP endpoints this screen calls already accept
an optional `pagesub` param (added in Phase 1) — this phase only needed to
make the Dart side actually send/use it. `ShowCorrectSaveWithPage` gained
a `pagesub` constructor param (used to scope the initial fetch to the
reader's current sub-page); every per-row action method
(`_fetchUpdateInsertDataCorrect`, `_fetchUpdateInsertDataCorrectConfirm`,
`_fetchDataUser`, `_fetchDataUserCorrect`, `_fetchConfirmSuscess`, plus the
two dialog wrappers `_showDialogUser`/`_showDialogUserCorrect` and
`_showInputDialog` that sit between them and their call sites) gained a
`pagesub` parameter threaded from `dataTitle[index]['tripitaka91_page_sub']`
— a field the backend already returns and this screen was silently
dropping. The single construction site (`pageviews_html.dart`'s "item3"
popup-menu handler) now passes `pagesub: tribookpagesub`.

### Verification

`flutter analyze` clean on all 6 touched files. `getPageSubFromTitle`
tested standalone via `dart run` against 5 cases (2 real matching
suffixes, no suffix present, suffix present but book/page mismatched,
different book/page with a valid suffix) — all passed, including the
defensive mismatch guard correctly returning `''`. Part B's filename
fusion and Part C's parameter threading were verified by code
reading/compilation only (not a live device run) — consistent with
Phase 2's "not done" item (an interactive Flutter run of the
report-a-typo flow remains outstanding across all 3 phases).

## QA pass on Phase 3, and Phase 4 (2026-11-29, same session)

Ran `/code-review` (effort: high) on the Phase 1-3 diff as a whole. Two
findings were critical enough to fix immediately, before starting
Phase 4:

- **Critical, found and fixed**: the bundled offline SQLite asset
  (`assets/db/tripitaka91.zip`, dated well before this session) was never
  migrated — only production MySQL was. Confirmed by extracting the zip
  and running `PRAGMA table_info` directly: no `book_pages_sub` column
  exists, and it's missing several other columns the production schema
  has too (`book_detail_old` among them). Phase 2's `db_helper.dart`
  `fetchTri91` neighbor-line lookup explicitly names `book_pages_sub` in
  its `WHERE` clause, which `sqflite` sends straight through to SQLite —
  confirmed via a direct Python `sqlite3` test against the real asset file
  that this throws `OperationalError: no such column: book_pages_sub`.
  Every offline in-book search that returned at least one hit would have
  failed. Fixed with a `try`/`catch` around the sub-page-aware neighbor
  query that falls back to the pre-Phase-2 query shape (no
  `book_pages_sub` filter) on any exception — re-verified the fallback
  query succeeds against the real asset file. The bundled asset itself
  still needs regenerating/re-migrating at some point (outside this
  session's reach — it's a build asset, not something fixed by editing
  code), but the app no longer crashes in the meantime.
- **Found and fixed**: `pageviews_html.dart`'s `titleCardSub` (the "related
  topic card" highlight inside the reading view, separate from the main
  `isTriLineMatch` highlight Phase 2 already fixed) still compared only
  `pageId`/`bookLine`, missing the same `tribookpagesub` check applied
  elsewhere in the same file. Fixed using the same `getPageSubFromTitle`
  helper Phase 3 Part A introduced.
- **Noted, not fixed (out of scope — not this session's files)**:
  `public_site/.htaccess` has an IP-blocklist removed and `admin_api.php`
  (a new, untracked admin console) duplicating `confirm_speak.php`'s
  logic — both confirmed via `git diff`/`git log` to be the user's own
  parallel work on an unrelated admin-console feature, not touched by any
  phase of this work. Flagged to the user directly, not acted on.
- **Considered, not changed**: `show_search_tri91.php`'s `sanitizeString()`
  call deliberately excludes the appended `book_pages_sub` field from
  sanitization (same reasoning as the Dart-side `fetchTri91` append) —
  the QA pass read this as a misplaced parenthesis, but `book_pages_sub`
  is always either `''` or a single Thai letter by construction
  (`VARCHAR(5)`, populated only by the Phase 1 backfill script and this
  column's own narrow write paths), so there's no realistic input that
  would need sanitizing. Left as-is.

This led directly into **Phase 4**: the QA pass also found that the exact
sub-page gap Phase 3 Part C closed in `show_logedit_save_with_page.dart`
was still open in two more screens built on the identical pattern —
`show_logedit_dispute.dart` (admin dispute review) and
`show_logedit_save.dart` (the member's own "รายการที่ฉันแจ้ง" screen, the
largest of the three with 6 HTTP-calling methods and their dialog/tap
wrappers). Both fixed the same way: thread a `pagesub` parameter from
each screen's already-fetched `record`/`dataTitle` map through every
method and wrapper down to the POST body, reusing the `tripitaka91_page_sub`
field the backend has returned since Phase 1.

Separately, `resolve_logedit_dispute.php`'s reject branch (and, on
inspection, its revert branch too) committed and returned `success:true`
without checking whether the `pagesub`-filtered `UPDATE` actually matched
any rows. Added `rowCount()` checks after all three sensitive statements
(reject's status update, revert's content-restore update, revert's
final dispute-resolve update) — on 0 rows, roll back (or for the last
one, where content was already safely restored, commit but warn) instead
of silently reporting success.

Verified in two passes. First, directly against the dev DB tunnel:
replicated the exact `UPDATE ... WHERE ... AND pagesub = ?` statement with
a deliberately wrong `pagesub` (0 rows affected) and the correct one (1
row affected) — this was done while Docker Desktop was temporarily down.
Once Docker came back, re-verified at the full HTTP level (PHP 8.2, same
Docker setup as Phases 1-3) against 5 scenarios with disposable
`book_id=9999` rows: **(1)** revert with a `pagesub` that matches no
`log_edit_history` row at all — correctly blocked by Phase 1's existing
"not found" guard; **(2)** revert with a `pagesub` that *does* match
`log_edit_history` but has no corresponding `tripitaka91_91book_line` row
(deleted the row to force this) — this is the one that specifically
exercises the Phase 4 content-restore `rowCount()` check, and it fired
correctly (`success:false`, dispute stayed `status=0`, nothing falsely
marked resolved); **(3)** revert with everything correct — `success:true`,
content restored, dispute flipped to `status=1`; **(4)** reject with a
mismatched `pagesub` — the new check fired (`success:false`, dispute
stayed `status=0`); **(5)** reject with the correct `pagesub` —
`success:true`, dispute flipped to `status=2`. All 5 behaved exactly as
designed. `flutter analyze` clean on both touched Dart files; `php -l`
clean on `resolve_logedit_dispute.php`. All synthetic rows cleaned up
afterward (verified 0 remaining), test container stopped.

## Next step

Upload all touched `public_site/*.php` and `public_site/workspace/*.php`
files to the live server (Phase 1's 13 workspace files + Phase 2's
`tripitaka91.php`, `tripitaka.php`, `tri91_process.php`,
`show_search_tri91.php` + the QA-fix files `member_api.php`/`member.php`
+ Phase 4's `resolve_logedit_dispute.php`). Separately, regenerate/
re-migrate the bundled offline DB asset (`assets/db/tripitaka91.zip`) at
some point — the app no longer crashes without it, but offline search
still can't disambiguate the 2 lettered-sub-page buckets until it's
updated. Then, when practical, do a real device/emulator run of the
report-a-typo and dispute-resolution flows and a live-server HTTP pass,
per the "not done" items noted throughout.
