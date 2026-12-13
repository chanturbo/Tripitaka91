-- Migration for surfacing tools/log_edit_bulk_review/llm_review.py's verdicts
-- inside the PHP admin console (public_site/console.php, "ผลตรวจสอบ AI" tab).
--
-- llm_review.py runs from the user's own machine against a target DB
-- (local/production), writing verdicts to a local JSONL file for its own
-- resumability. console.php runs on the live web server, which has no
-- access to that local file -- so verdicts also need to live in this table,
-- which both sides share. `llm_review.py collect` upserts into this table
-- (same target DB it reviewed) in addition to appending to the JSONL.
--
-- Read-only on the PHP side: this table is never written by console.php or
-- admin_api.php. Applying a correction stays bulk_apply_safe.py's job
-- (--verdicts-file), per LOG_EDIT_LLM_SEMANTIC_REVIEW.md's closed-scope
-- principle -- this table is a reporting view on top of that, not a second
-- place the gate is enforced.
--
-- Run against the local Docker MariaDB first, verify, then against
-- production (same credentials as public_site/workspace/db_connect.php).

CREATE TABLE log_edit_llm_verdict (
    book_id INT NOT NULL,
    book_pages INT NOT NULL,
    book_pages_sub VARCHAR(5) NOT NULL DEFAULT '',
    book_lines INT NOT NULL,
    verdict ENUM('ok','suspicious','uncertain') NOT NULL,
    reason VARCHAR(255) NULL,
    reviewed_at DATETIME NOT NULL,
    PRIMARY KEY (book_id, book_pages, book_pages_sub, book_lines),
    KEY idx_llm_verdict_verdict (verdict)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
