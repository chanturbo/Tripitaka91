-- For the v2 installation only, during a write freeze. Retain all review data.
SET SESSION lock_wait_timeout=10;
DELIMITER //
BEGIN NOT ATOMIC
 IF NOT EXISTS(SELECT 1 FROM review_settings WHERE id=1 AND schema_version=2) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Not a review v2 installation';
 END IF;
END//
DELIMITER ;
UPDATE review_settings SET enabled=0,ready=0 WHERE id=1 AND schema_version=2;
DROP TRIGGER IF EXISTS tri91_review_apply;
DROP TRIGGER IF EXISTS tri91_review_revert;
DROP TRIGGER IF EXISTS tri91_review_report;
DROP TRIGGER IF EXISTS tri91_review_proposal;
DROP TRIGGER IF EXISTS tri91_review_confirm;
DROP TRIGGER IF EXISTS tri91_review_dispute;
DROP TRIGGER IF EXISTS tri91_review_resolve;
DROP TRIGGER IF EXISTS tri91_review_hold_bulk;
DROP TRIGGER IF EXISTS tri91_review_comment;
-- Do not resume audit capture after a write gap without reconciliation.
