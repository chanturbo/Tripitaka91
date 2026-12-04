-- Phase 1 schema migration for the lettered-sub-page ambiguity fix
-- (book 82 page 18 = 18,18ก..18ซ; book 68 page 177 = 177,177ก..177ง).
-- Run by hand against production (no migration runner in this project).
-- Run STAGE A first, then backfill_book_line_subpages.py, then the 4-row
-- log_edit backfill below, verify, THEN run STAGE B. See
-- LETTERED_SUBPAGE_MIGRATION.md for the full writeup.

-- ===================== STAGE A (safe, additive) =====================

ALTER TABLE tripitaka91_91book_line
  ADD COLUMN book_pages_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER book_pages,
  ADD INDEX idx_book_pages_sub_lines (book_id, book_pages, book_pages_sub, book_lines);

ALTER TABLE log_edit
  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;

ALTER TABLE log_edit_confirm
  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;

ALTER TABLE log_edit_history
  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;

ALTER TABLE log_edit_dispute
  ADD COLUMN tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '' AFTER tripitaka91_page;

-- ============== 4-row log_edit backfill (run after the Python ==============
-- ============== backfill_book_line_subpages.py script, after Stage A) ======

UPDATE log_edit SET tripitaka91_page_sub='ข', tripitaka91_wordincorrect='สูญญา'
  WHERE tripitaka91_book=68 AND tripitaka91_page=177 AND tripitaka91_line=6  AND tripitaka91_user='Rotor206';
UPDATE log_edit SET tripitaka91_page_sub='ก', tripitaka91_wordincorrect='โทตะ'
  WHERE tripitaka91_book=68 AND tripitaka91_page=177 AND tripitaka91_line=14 AND tripitaka91_user='Rotor206';
UPDATE log_edit SET tripitaka91_page_sub='ก'
  WHERE tripitaka91_book=82 AND tripitaka91_page=18  AND tripitaka91_line=1  AND tripitaka91_user='chanturbo';
UPDATE log_edit SET tripitaka91_page_sub='ก'
  WHERE tripitaka91_book=82 AND tripitaka91_page=18  AND tripitaka91_line=7  AND tripitaka91_user='chanturbo';

-- ===================== STAGE B (run only after the above is =====================
-- ===================== verified correct) =====================

ALTER TABLE log_edit
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user);

ALTER TABLE log_edit_confirm
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user);
