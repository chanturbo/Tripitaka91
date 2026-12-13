CREATE TABLE IF NOT EXISTS log_edit_audio_review (
    history_id INT NOT NULL PRIMARY KEY,
    queued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by VARCHAR(150) NULL,
    review_note TEXT NULL,
    KEY idx_audio_review_pending (reviewed_at, history_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS log_speak_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    words VARCHAR(255) NOT NULL,
    reading_before VARCHAR(255) NULL,
    reading_after VARCHAR(255) NULL,
    applied_before TINYINT NOT NULL,
    applied_after TINYINT NOT NULL,
    changed_by VARCHAR(150) NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_speak_history_word (words, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS log_speak_dispute (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    words VARCHAR(255) NOT NULL,
    username VARCHAR(150) NOT NULL,
    reading VARCHAR(255) NOT NULL,
    history_id BIGINT UNSIGNED NULL,
    reason TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    resolved_by VARCHAR(150) NULL,
    decision VARCHAR(32) NULL,
    KEY idx_speak_dispute_pending (resolved_at, id),
    KEY idx_speak_dispute_word (words, username, resolved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE IF EXISTS log_speak_llm_verdict
    ADD COLUMN IF NOT EXISTS source_words_speak VARCHAR(255) NULL;

DELIMITER //
CREATE TRIGGER IF NOT EXISTS log_edit_history_queue_audio AFTER INSERT ON log_edit_history FOR EACH ROW
BEGIN
    IF NOT (BINARY NEW.book_detail_before <=> BINARY NEW.book_detail_after) THEN
        INSERT INTO log_edit_audio_review (history_id) VALUES (NEW.id);
    END IF;
END//

CREATE TRIGGER IF NOT EXISTS log_speak_audit_application AFTER UPDATE ON log_speak FOR EACH ROW
BEGIN
    IF COALESCE(OLD.speak_suscess, 0) <> COALESCE(NEW.speak_suscess, 0)
        OR (NEW.speak_suscess = 1 AND NOT (BINARY OLD.words_speak <=> BINARY NEW.words_speak)) THEN
        INSERT INTO log_speak_history (words, reading_before, reading_after, applied_before, applied_after, changed_by)
        VALUES (NEW.words, OLD.words_speak, NEW.words_speak, COALESCE(OLD.speak_suscess, 0),
                COALESCE(NEW.speak_suscess, 0), COALESCE(NULLIF(@tri91_editor, ''), 'system'));
    END IF;
END//
DELIMITER ;
