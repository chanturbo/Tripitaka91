-- One-time fix for databases installed with the first v2 migration.sql (2026-12-15).
-- Bulk hold now matches the expert queue: only visible requests with status 'pending'.
-- Hidden, withdrawn or reviewed requests no longer hold bulk_auto_apply.
-- Pause batch jobs, then run with the MariaDB CLI in batch mode (no --force).
SET NAMES utf8mb4;
SET SESSION lock_wait_timeout=10;
DELIMITER //
BEGIN NOT ATOMIC
 IF NOT EXISTS(SELECT 1 FROM review_settings WHERE id=1 AND schema_version=2 AND ready=1) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Not a ready review v2 installation';
 END IF;
 IF EXISTS(SELECT 1 FROM review_event e WHERE e.kind='request' AND e.status='pending'
   AND EXISTS(SELECT 1 FROM review_event r WHERE r.parent_id=e.id AND r.kind='verdict')) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Request with verdict still pending. Reconcile first.';
 END IF;
END//
CREATE OR REPLACE TRIGGER tri91_review_hold_bulk BEFORE INSERT ON log_edit_history FOR EACH ROW
BEGIN
 IF NEW.source='bulk_auto_apply' AND EXISTS (SELECT 1 FROM review_settings WHERE id=1 AND ready=1 AND enabled=1) AND EXISTS (
    SELECT 1 FROM review_event e WHERE e.book=NEW.tripitaka91_book AND e.page_no=NEW.tripitaka91_page
    AND e.sub=NEW.tripitaka91_page_sub AND e.line_no=NEW.tripitaka91_line AND e.kind='request'
    AND e.status='pending' AND e.hidden_at IS NULL
 ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Pending expert review';
 END IF;
END//
DELIMITER ;
SELECT TRIGGER_NAME,ACTION_STATEMENT LIKE '%e.status=''pending''%' AS upgraded
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME='tri91_review_hold_bulk';
SELECT COUNT(*) AS review_triggers FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
 AND TRIGGER_NAME REGEXP '^tri91_review_(apply|revert|report|proposal|confirm|dispute|resolve|hold_bulk|comment)$';
