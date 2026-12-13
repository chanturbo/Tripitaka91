-- Migration for tools/log_speak_review/llm_review.py's verdicts + the new
-- "needs_fix"/"uncertain" review queue in public_site/console.php.
--
-- Unlike log_edit_llm_verdict (read-only reporting table -- applying a
-- correction stays bulk_apply_safe.py's job), this table IS written from
-- the PHP side: console.php's new review tab lets an admin accept/edit/
-- reject each needs_fix/uncertain row, which writes resolved_at/
-- resolved_by here AND (only on accept/edit-and-accept) updates
-- log_speak.words_speak + speak_suscess directly. See
-- LOG_SPEAK_LLM_REVIEW.md for the full design -- this table is the queue,
-- not a second place the gate is enforced: an "ok" verdict never touches
-- this table at all (ok rows are applied straight to log_speak by
-- llm_review.py's apply step, never routed through this queue).
--
-- Run against the local Docker MariaDB first, verify, then against
-- production (same credentials as public_site/workspace/db_connect.php).

CREATE TABLE log_speak_llm_verdict (
    words VARCHAR(255) NOT NULL,
    verdict ENUM('ok','needs_fix','uncertain') NOT NULL,
    suggested_words_speak VARCHAR(255) NULL,
    source_words_speak VARCHAR(255) NULL,
    reason VARCHAR(255) NULL,
    reviewed_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    resolved_by VARCHAR(25) NULL,
    PRIMARY KEY (words),
    KEY idx_speak_llm_verdict_verdict (verdict),
    KEY idx_speak_llm_verdict_resolved (resolved_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
