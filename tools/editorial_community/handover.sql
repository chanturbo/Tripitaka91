-- Run on the live source after pausing writes and again on the restored destination.
-- Compare both outputs. Includes no account names, credentials or actual passage text.
START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY;
SELECT VERSION() AS server_version, @@character_set_database AS db_charset, @@time_zone AS session_zone;
SELECT COUNT(*) AS tables_total FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE';
SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME;
SELECT schema_version,ready,enabled FROM review_settings WHERE id=1;
SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,
       SHA2(ACTION_STATEMENT,256) AS body_hash
FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() ORDER BY TRIGGER_NAME;
SELECT COUNT(*) AS events, MAX(id) AS last_event FROM review_event;
SELECT kind,COUNT(*) AS total,MAX(id) AS last_id FROM review_event GROUP BY kind ORDER BY kind;
SELECT COUNT(*) AS lines_total,
       BIT_XOR(CRC32(CONCAT_WS('|',book_id,book_pages,book_pages_sub,book_line,book_lines,book_detail))) AS text_check
FROM tripitaka91_91book_line;
SELECT (SELECT COUNT(*) FROM users) AS accounts,
       (SELECT COUNT(*) FROM log_edit) AS reports,
       (SELECT COUNT(*) FROM log_edit_history) AS history_rows,
       (SELECT COUNT(*) FROM log_edit_confirm) AS confirmations,
       (SELECT COUNT(*) FROM log_edit_dispute) AS disputes,
       (SELECT COUNT(*) FROM log_edit_audio_review) AS audio_queue;
SELECT COUNT(*) AS missing_or_changed_versions FROM log_edit_history h
LEFT JOIN review_event e ON e.history_id=h.id AND e.kind='apply'
WHERE e.id IS NULL OR NOT(BINARY e.body <=> BINARY h.book_detail_after)
 OR NOT(BINARY e.previous_text <=> BINARY h.book_detail_before)
 OR (e.book,e.page_no,e.sub,e.line_no)<>(h.tripitaka91_book,h.tripitaka91_page,h.tripitaka91_page_sub,h.tripitaka91_line);
ROLLBACK;
