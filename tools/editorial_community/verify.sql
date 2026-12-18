-- All differences must be zero. Run during write freeze.
SELECT kind,COUNT(*) AS events FROM review_event GROUP BY kind;
SELECT enabled,ready,schema_version FROM review_settings;
SELECT COUNT(*) AS missing_or_changed FROM log_edit_history h LEFT JOIN review_event e
 ON e.history_id=h.id AND e.kind='apply'
 WHERE e.id IS NULL OR NOT(BINARY e.body <=> BINARY h.book_detail_after)
 OR NOT(BINARY e.previous_text <=> BINARY h.book_detail_before)
 OR (e.book,e.page_no,e.sub,e.line_no)<>(h.tripitaka91_book,h.tripitaka91_page,h.tripitaka91_page_sub,h.tripitaka91_line);
SELECT COUNT(*) AS missing_reverts FROM log_edit_history h LEFT JOIN review_event e
 ON e.history_id=h.id AND e.kind='revert' WHERE h.reverted_at IS NOT NULL AND
 (e.id IS NULL OR NOT(BINARY e.body <=> BINARY h.book_detail_before) OR NOT(BINARY e.previous_text <=> BINARY h.book_detail_after));
SELECT COUNT(*) AS broken_sequences FROM (
 SELECT 1 FROM review_event WHERE revision_no IS NOT NULL GROUP BY book,page_no,sub,line_no
 HAVING MAX(revision_no)<>COUNT(*) OR MIN(revision_no)<>1
) gaps;
SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE();
