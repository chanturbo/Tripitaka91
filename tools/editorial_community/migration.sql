-- MariaDB 10.6.20. Pause writes for installation. Run with utf8mb4.
SET NAMES utf8mb4;
SET SESSION lock_wait_timeout=10;
-- Stop on first SQL error. Never execute an unrelated routine left under our name.
DELIMITER //
BEGIN NOT ATOMIC
 IF EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_event')
 AND NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_event' AND COLUMN_NAME='revision_no') THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Older review schema. Stop and reconcile.';
 END IF;
END//
DELIMITER ;
CREATE TABLE IF NOT EXISTS review_event (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 book INT NOT NULL, page_no INT NOT NULL, sub VARCHAR(5) NOT NULL, line_no INT NOT NULL,
 kind VARCHAR(32) NOT NULL, actor VARCHAR(150), body TEXT, previous_text TEXT,
 category VARCHAR(32), url VARCHAR(1500), parent_id BIGINT UNSIGNED,
 history_id INT NULL, revision_no BIGINT UNSIGNED NULL, source VARCHAR(64) NOT NULL DEFAULT 'legacy',
 reason TEXT, status VARCHAR(24) NOT NULL DEFAULT 'recorded',
 edited_at DATETIME NULL, hidden_at DATETIME NULL, hidden_by VARCHAR(150),
 KEY queue_line(book,page_no,sub,line_no,kind),
 UNIQUE KEY history_kind(history_id,kind),
 UNIQUE KEY line_revision(book,page_no,sub,line_no,revision_no),
 happened DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(parent_id) REFERENCES review_event(id),
 KEY location (book,page_no,sub,line_no,id), KEY replies(parent_id), KEY queue(kind,id), KEY author(actor,kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS review_watch (
 actor VARCHAR(150) NOT NULL, book INT NOT NULL, page_no INT NOT NULL, sub VARCHAR(5) NOT NULL,
 line_no INT NOT NULL, since_id BIGINT UNSIGNED NOT NULL, started_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(actor,book,page_no,sub,line_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS review_seen (
 actor VARCHAR(150) NOT NULL, event_id BIGINT UNSIGNED NOT NULL, seen_at DATETIME DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(actor,event_id), FOREIGN KEY(event_id) REFERENCES review_event(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS review_expert (
 actor VARCHAR(150) PRIMARY KEY, specialty VARCHAR(150), appointed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 appointed_by VARCHAR(150), active TINYINT NOT NULL DEFAULT 1, expires_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS review_vote (
 actor VARCHAR(150) NOT NULL, event_id BIGINT UNSIGNED NOT NULL, value TINYINT NOT NULL CHECK(value BETWEEN -1 AND 1), changed_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(actor,event_id), KEY tally(event_id,value), FOREIGN KEY(event_id) REFERENCES review_event(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_settings (
 id TINYINT PRIMARY KEY CHECK(id=1), schema_version INT NOT NULL,
 enabled TINYINT NOT NULL DEFAULT 0, ready TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB;
INSERT IGNORE INTO review_settings(id,schema_version) VALUES(1,2);
CREATE TABLE IF NOT EXISTS review_reference (
 event_id BIGINT UNSIGNED PRIMARY KEY, title VARCHAR(250), edition VARCHAR(150),
 published_year VARCHAR(30), publisher VARCHAR(200), citation VARCHAR(250),
 excerpt TEXT, image_url VARCHAR(1500), verified_by VARCHAR(150), verified_at DATETIME,
 FOREIGN KEY(event_id) REFERENCES review_event(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS review_comment_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, event_id BIGINT UNSIGNED NOT NULL,
 previous_body TEXT, next_body TEXT, changed_by VARCHAR(150), reason TEXT,
 changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(event_id) REFERENCES review_event(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DELIMITER //
CREATE PROCEDURE tri91_seed_review()
BEGIN
 DECLARE EXIT HANDLER FOR SQLEXCEPTION BEGIN ROLLBACK; RESIGNAL; END;
 IF NOT EXISTS (SELECT 1 FROM review_settings WHERE id=1 AND schema_version=2) THEN
   SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Review version mismatch';
 END IF;
 IF NOT EXISTS (SELECT 1 FROM review_event) THEN
 START TRANSACTION;
 INSERT INTO review_event(book,page_no,sub,line_no,kind,actor,body,previous_text,happened,history_id,source,revision_no)
 SELECT b,p,s,l,k,a,txt,prev,ts,h,src,
 ROW_NUMBER() OVER (PARTITION BY b,p,s,l ORDER BY ts,h,k)
 FROM (
 SELECT tripitaka91_book b,tripitaka91_page p,tripitaka91_page_sub s,tripitaka91_line l,
 'apply' k,applied_by a,book_detail_after txt,book_detail_before prev,applied_at ts,id h,COALESCE(source,'legacy') src
 FROM log_edit_history
 UNION ALL SELECT tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,'revert',reverted_by,book_detail_before,book_detail_after,reverted_at,id,'legacy_revert'
 FROM log_edit_history WHERE reverted_at IS NOT NULL
 ) versions;
 INSERT INTO review_event(book,page_no,sub,line_no,kind,actor,body,previous_text,happened)
 SELECT tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,'report',tripitaka91_user,tripitaka91_wordcorrect,tripitaka91_wordincorrect,tripitaka91_dateadd FROM log_edit
 UNION ALL SELECT tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,'confirm',tripitaka91_user,NULL,NULL,tripitaka91_dateconfirm FROM log_edit_confirm
 UNION ALL SELECT tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,'dispute',tripitaka91_user,NULL,NULL,tripitaka91_dateadd FROM log_edit_dispute
 UNION ALL SELECT tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,IF(status=1,'accepted','rejected'),resolved_by,NULL,NULL,resolved_at FROM log_edit_dispute WHERE resolved_at IS NOT NULL;
 COMMIT;
 END IF;
END//
CALL tri91_seed_review()//
DROP PROCEDURE tri91_seed_review//
CREATE TRIGGER IF NOT EXISTS tri91_review_apply AFTER INSERT ON log_edit_history FOR EACH ROW
BEGIN
 DECLARE next_revision BIGINT;
 SELECT COALESCE(MAX(revision_no),0)+1 INTO next_revision FROM review_event WHERE book=NEW.tripitaka91_book AND page_no=NEW.tripitaka91_page AND sub=NEW.tripitaka91_page_sub AND line_no=NEW.tripitaka91_line;
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,history_id,revision_no,source,reason,happened)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,'apply',NEW.applied_by,NEW.book_detail_after,NEW.book_detail_before,NEW.id,next_revision,COALESCE(NEW.source,'legacy'),NULLIF(@tri91_reason,''),NEW.applied_at);
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_revert AFTER UPDATE ON log_edit_history FOR EACH ROW
BEGIN
 DECLARE next_revision BIGINT;
 IF OLD.reverted_at IS NULL AND NEW.reverted_at IS NOT NULL THEN
 SELECT COALESCE(MAX(revision_no),0)+1 INTO next_revision FROM review_event WHERE book=NEW.tripitaka91_book AND page_no=NEW.tripitaka91_page AND sub=NEW.tripitaka91_page_sub AND line_no=NEW.tripitaka91_line;
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,history_id,revision_no,source,reason,happened)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,'revert',NEW.reverted_by,NEW.book_detail_before,NEW.book_detail_after,NEW.id,next_revision,'revert',NULL,NEW.reverted_at);
 END IF;
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_report AFTER INSERT ON log_edit FOR EACH ROW
BEGIN
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,source)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,'report',NEW.tripitaka91_user,NEW.tripitaka91_wordcorrect,NEW.tripitaka91_wordincorrect,COALESCE(@tri91_origin,'legacy'));
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_proposal AFTER UPDATE ON log_edit FOR EACH ROW
BEGIN
 IF NOT (BINARY NEW.book_detail_new <=> BINARY OLD.book_detail_new) AND COALESCE(NEW.book_detail_new,'') <> '' THEN
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,source)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,'proposal',NULLIF(@tri91_editor,''),NEW.book_detail_new,OLD.book_detail_new,COALESCE(@tri91_origin,'legacy'));
 END IF;
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_confirm AFTER INSERT ON log_edit_confirm FOR EACH ROW
BEGIN
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,source)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,'confirm',NEW.tripitaka91_user,NULL,NULL,COALESCE(@tri91_origin,'legacy'));
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_dispute AFTER INSERT ON log_edit_dispute FOR EACH ROW
BEGIN
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,source)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,'dispute',NEW.tripitaka91_user,NULL,NULL,COALESCE(@tri91_origin,'legacy'));
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_resolve AFTER UPDATE ON log_edit_dispute FOR EACH ROW
BEGIN
 IF OLD.status=0 AND NEW.status<>0 THEN
 INSERT INTO review_event (book, page_no, sub, line_no,kind,actor,body,previous_text,source)
 VALUES (NEW.tripitaka91_book, NEW.tripitaka91_page, NEW.tripitaka91_page_sub, NEW.tripitaka91_line,IF(NEW.status=1,'accepted','rejected'),NEW.resolved_by,NULL,NULL,COALESCE(@tri91_origin,'legacy'));
 END IF;
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_hold_bulk BEFORE INSERT ON log_edit_history FOR EACH ROW
BEGIN
 IF NEW.source='bulk_auto_apply' AND EXISTS (SELECT 1 FROM review_settings WHERE id=1 AND ready=1 AND enabled=1) AND EXISTS (
    SELECT 1 FROM review_event e WHERE e.book=NEW.tripitaka91_book AND e.page_no=NEW.tripitaka91_page
    AND e.sub=NEW.tripitaka91_page_sub AND e.line_no=NEW.tripitaka91_line AND e.kind='request'
    AND e.status='pending' AND e.hidden_at IS NULL
 ) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Pending expert review';
 END IF;
END//
CREATE TRIGGER IF NOT EXISTS tri91_review_comment BEFORE UPDATE ON review_event FOR EACH ROW
BEGIN
 IF OLD.kind='comment' AND (NOT (BINARY OLD.body <=> BINARY NEW.body) OR NOT (OLD.hidden_at <=> NEW.hidden_at)) THEN
   INSERT INTO review_comment_history(event_id,previous_body,next_body,changed_by,reason)
   VALUES(OLD.id,OLD.body,NEW.body,COALESCE(@tri91_editor,NEW.actor),NEW.reason);
   SET NEW.edited_at=NOW();
 END IF;
END//
DELIMITER ;
UPDATE review_settings SET ready=1 WHERE id=1 AND schema_version=2 AND
 (SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
 AND TRIGGER_NAME REGEXP '^tri91_review_(apply|revert|report|proposal|confirm|dispute|resolve|hold_bulk|comment)$')=9;
