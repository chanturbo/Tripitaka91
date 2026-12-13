-- Run after migration.sql. Queue the latest active revision at each position
-- only when the live text still matches that revision. Keep existing reviews.
INSERT INTO log_edit_audio_review (history_id)
SELECT revision.id
FROM (
    SELECT h.*,
           ROW_NUMBER() OVER (
               PARTITION BY tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line
               ORDER BY applied_at DESC, id DESC
           ) AS revision_rank
    FROM log_edit_history h
    WHERE reverted_at IS NULL
) revision
WHERE revision.revision_rank = 1
  AND NOT (BINARY revision.book_detail_before <=> BINARY revision.book_detail_after)
  AND EXISTS (
      SELECT 1
      FROM tripitaka91_91book_line line
      WHERE line.book_id = revision.tripitaka91_book
        AND line.book_pages = revision.tripitaka91_page
        AND line.book_pages_sub = revision.tripitaka91_page_sub
        AND line.book_lines = revision.tripitaka91_line
        AND BINARY line.book_detail = BINARY revision.book_detail_after
  )
ON DUPLICATE KEY UPDATE history_id = log_edit_audio_review.history_id;
