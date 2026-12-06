-- Migration for the member-facing collaborative review feature of the
-- "unsafe" log_edit buckets (conflict / ambiguous_occurrence / no_match /
-- changed manual_fulltext / noop_or_empty / line_not_found).
--
-- Run against the local Docker MariaDB first, verify, then against
-- production (same credentials as public_site/workspace/db_connect.php).

-- 1. Cache the bucket classification directly on log_edit so review_list
--    can filter/sort on an indexed column instead of regrouping all rows
--    on every page load. Kept fresh by log_edit_classifier.php's
--    le_recompute_group()/le_recompute_all().
ALTER TABLE log_edit
  ADD COLUMN bucket VARCHAR(30) DEFAULT NULL,
  ADD COLUMN bucket_computed_at TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX idx_log_edit_bucket (book_suscess, bucket);

-- 2. (Nothing to do here.) Verified against the local DB copy:
--    log_edit_confirm's PRIMARY KEY is already
--    (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user)
--    from the earlier lettered-sub-page migration — it already acts as the
--    unique-per-location-per-member constraint review_confirm relies on
--    (catches PDOException code 23000). No new key needed.

-- 3. New table: lets members flag a no_match/noop_or_empty/line_not_found
--    report as likely invalid; an admin reviews flagged locations and
--    either deletes the underlying log_edit rows or rejects the flag.
CREATE TABLE log_edit_invalid_flag (
  id INT(11) NOT NULL AUTO_INCREMENT,
  tripitaka91_book INT(11) NOT NULL,
  tripitaka91_page INT(11) NOT NULL,
  tripitaka91_page_sub VARCHAR(5) NOT NULL DEFAULT '',
  tripitaka91_line INT(11) NOT NULL,
  tripitaka91_user VARCHAR(150) NOT NULL,
  bucket_at_flag_time VARCHAR(30) NOT NULL,
  reason TEXT DEFAULT NULL,
  tripitaka91_ip VARCHAR(50) DEFAULT NULL,
  tripitaka91_dateadd TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP(),
  status TINYINT(1) NOT NULL DEFAULT 0,  -- 0=pending, 1=approved+deleted, 2=rejected
  resolved_by VARCHAR(150) DEFAULT NULL,
  resolved_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uniq_flag_per_user_line
    (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user),
  KEY idx_flag_line_status
    (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 4. (Nothing to do here.) Verified against the local DB copy:
--    idx_book_pages_sub_lines (book_id, book_pages, book_pages_sub, book_lines)
--    on tripitaka91_91book_line already exists from the Phase 1
--    lettered-sub-page migration — the classifier's current-text lookup
--    already benefits from it.
