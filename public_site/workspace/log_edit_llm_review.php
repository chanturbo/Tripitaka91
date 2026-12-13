<?php
/**
 * log_edit_llm_review.php
 *
 * อ่านอย่างเดียว (read-only) -- สรุปผลตรวจสอบของ tools/log_edit_bulk_review/
 * llm_review.py จากตาราง log_edit_llm_verdict ซึ่ง `llm_review.py collect`
 * เขียนไว้คู่กับ output/llm_verdicts.jsonl (ดู
 * tools/log_edit_llm_verdict_migration/migration.sql) -- สคริปต์ Python รัน
 * จากเครื่องผู้ใช้เอง ไม่สามารถเข้าถึงไฟล์นั้นจาก console.php ที่รันบนเว็บ
 * เซิร์ฟเวอร์ได้ จึงต้องมีตารางนี้เป็นจุดกลางที่ทั้งสองฝั่งเข้าถึงร่วมกัน
 *
 * ไม่มีปุ่ม apply ในหน้านี้ -- การนำไปใช้จริงยังเป็นหน้าที่ของ
 * bulk_apply_safe.py --verdicts-file เท่านั้น ตาม closed-scope principle ใน
 * LOG_EDIT_LLM_SEMANTIC_REVIEW.md หน้านี้เป็นแค่มุมมองสรุปผลไว้ดูเฉยๆ
 */

/**
 * สรุปผล bucket x verdict + ตัวอย่างรายการที่ถูกตีว่า suspicious/uncertain
 * เทียบ log_edit_llm_verdict กับคอลัมน์ bucket ที่แคชไว้ของ log_edit
 * (เฉพาะตำแหน่งที่ book_suscess=0 เท่านั้น -- ตำแหน่งที่ถูกแก้ไปแล้วจะไม่มี
 * bucket ให้จับคู่ กลายเป็น bucket คอลัมน์ null -- แสดงเป็น 'ถูกแก้ไปแล้ว')
 */
function le_llm_review_summary(PDO $conn, int $limit = 50, int $page = 1, array $input = []): array
{
    require_once __DIR__ . '/web_list_page.php';
    $crossTab = [];
    $stmtCross = $conn->query(
        "SELECT COALESCE(d.bucket, '__resolved__') AS bucket, v.verdict, COUNT(*) AS n
         FROM log_edit_llm_verdict v
         LEFT JOIN (
             SELECT DISTINCT tripitaka91_book AS book_id, tripitaka91_page AS book_pages,
                    tripitaka91_page_sub AS book_pages_sub, tripitaka91_line AS book_lines, bucket
             FROM log_edit WHERE book_suscess = 0
         ) d ON d.book_id = v.book_id AND d.book_pages = v.book_pages
             AND d.book_pages_sub = v.book_pages_sub AND d.book_lines = v.book_lines
         GROUP BY bucket, v.verdict"
    );
    $total = 0;
    foreach ($stmtCross->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $crossTab[$row['bucket']][$row['verdict']] = (int) $row['n'];
        $total += (int) $row['n'];
    }

    $sql = "SELECT v.book_id, v.book_pages, v.book_pages_sub, v.book_lines, v.verdict, v.reason, v.reviewed_at,
                d.bucket
         FROM log_edit_llm_verdict v
         LEFT JOIN (
             SELECT DISTINCT tripitaka91_book AS book_id, tripitaka91_page AS book_pages,
                    tripitaka91_page_sub AS book_pages_sub, tripitaka91_line AS book_lines, bucket
             FROM log_edit WHERE book_suscess = 0
         ) d ON d.book_id = v.book_id AND d.book_pages = v.book_pages
             AND d.book_pages_sub = v.book_pages_sub AND d.book_lines = v.book_lines
         WHERE v.verdict IN ('suspicious', 'uncertain')";
    $order = web_list_order($input, [
        'position' => ['v.book_id', 'v.book_pages', 'v.book_pages_sub', 'v.book_lines'],
        'group' => 'd.bucket', 'verdict' => 'v.verdict', 'note' => 'v.reason', 'date' => 'v.reviewed_at',
    ], 'v.reviewed_at DESC, v.book_id, v.book_pages, v.book_pages_sub, v.book_lines, d.bucket');
    $result = web_list_page($conn, $sql, $order, [], $page, $limit);

    return [
        'total_reviewed' => $total,
        'cross_tab' => $crossTab,
    ] + $result;
}
