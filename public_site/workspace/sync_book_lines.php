<?php

require_once 'db_connect.php';
require_once 'websiteconfig.php';
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

try {
    $webconfig = new WebsiteConfig();
    $token = isset($_POST["token"]) ? $_POST["token"] : '';
    $bookid = isset($_POST["bookid"]) ? $_POST["bookid"] : '';
    $since = isset($_POST["since"]) ? $_POST["since"] : '';

    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า Token ไม่ถูกต้อง
    }

    if (empty($bookid)) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลที่ส่งมา bookid'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    $db = new Database();
    $conn = $db->getConnection();

    // เวลาของ "ตอนนี้" ตามฝั่ง server เอง (ไม่พึ่งนาฬิกาเครื่องผู้ใช้) — ไคลเอนต์
    // เก็บค่านี้ไว้เป็นจุดอ้างอิง sync ล่าสุดของเล่มนี้ แล้วส่งกลับมาเป็น :since
    // ในการ sync ครั้งถัดไป
    $serverTime = date('Y-m-d H:i:s');

    if ($since === '') {
        // Sync ครั้งแรกของเล่มนี้บนเครื่องนี้ — ดึงทั้งเล่มมาตั้งต้นใหม่ทั้งหมด
        // ครอบคลุมกรณี local DB เก่าที่ยังไม่มีการแยกหน้าย่อย (book_pages_sub)
        // ด้วย เพราะไคลเอนต์จะลบของเก่าทั้งเล่มแล้วแทนที่ด้วยชุดนี้
        // book_bold_ranges/book_bold_text/book_italic_ranges/book_italic_text:
        // ตำแหน่งตัวหนา/เอียงจริงจากต้นฉบับ Docx ทั้ง 91 เล่ม (ดู
        // ReaderParagraphs/_buildStyledSegments ฝั่งแอป) — ส่งเฉพาะรอบ full
        // sync นี้ เพราะอ่านตรงจากตารางหลักได้เลย
        $sql = "SELECT book_id, book_pages, book_pages_sub, book_line, book_lines, book_detail,
                       book_bold_ranges, book_bold_text, book_italic_ranges, book_italic_text
                FROM tripitaka91_91book_line
                WHERE book_id = :bookid
                ORDER BY book_line";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':bookid', $bookid, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'full' => true,
            'server_time' => $serverTime,
            'rows' => $rows,
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // Sync ครั้งถัดไป — ดึงเฉพาะบรรทัดที่ถูกแก้ไข/ย้อนกลับหลัง :since โดยอ่าน
        // จาก log_edit_history (audit trail ที่มีอยู่แล้วจากฟีเจอร์แยกหน้าย่อย
        // ดู LETTERED_SUBPAGE_MIGRATION.md) แทนการเพิ่มคอลัมน์ timestamp ใหม่
        // ลงตาราง tripitaka91_91book_line ที่มีกว่า 1 ล้านแถว
        //
        // สำหรับแต่ละบรรทัด เอาแค่ประวัติล่าสุด (NOT EXISTS กันรายการที่มีเหตุการณ์
        // ใหม่กว่า) แล้วดูว่าสถานะล่าสุดคือ "ถูกแก้ไข" (reverted_at ยังเป็น NULL
        // ใช้ book_detail_after) หรือ "ถูกย้อนกลับ" (ใช้ book_detail_before)
        //
        // ใช้ >= ไม่ใช่ > เพราะ applied_at/reverted_at ละเอียดระดับวินาที ถ้ามี
        // การแก้ไขเกิดในวินาทีเดียวกับ server_time ที่ส่งกลับไปเป็น :since รอบ
        // ก่อน จะพลาดรายการนั้นไปตลอดถ้าใช้ > เฉยๆ (ไม่งั้นแก้ไขรายการนั้นซ้ำ
        // ก็ไม่เป็นไร เพราะ UPDATE ที่ปลายทางค่าเดิมซ้ำกันไม่มีผลเสีย)
        //
        // ส่ง book_line (ลำดับแถวจริงในหน้า) กลับไปด้วย เพื่อให้ไคลเอนต์ INSERT
        // แถวที่ยังไม่มีในเครื่องได้ — กรณี "เพิ่มบรรทัดที่หายไปทั้งบรรทัด" (source
        // = 'line_insert') ซึ่งแถวนั้นไม่เคยอยู่ใน local DB มาก่อน ถ้าแค่ UPDATE
        // จะไม่มีผลอะไรเลย (ดู DatabaseHelper.syncBookCorrections)
        //
        // หมายเหตุ: รอบ incremental นี้ตั้งใจ "ไม่" ส่ง book_bold_ranges/
        // book_bold_text/book_italic_ranges/book_italic_text มาด้วย เพราะ
        // log_edit_history เก็บแค่ book_detail ก่อน/หลังแก้ ไม่มีตำแหน่งตัวหนา/
        // เอียงของบรรทัดนั้นที่คำนวณใหม่ให้ — ฝั่งแอปออกแบบไว้แล้วให้เก็บค่าตัว
        // หนา/เอียงเดิมไว้ต่อ (ไม่ลบทิ้งตอน sync) แล้วค้นหาข้อความเดิมใหม่ด้วย
        // indexOf ใน book_detail ที่แก้แล้วตอน render (ดู _buildStyledSegments
        // ใน pageviews_html.dart) ถ้าหาเจอก็ยังโชว์ตัวหนา/เอียงถูกตำแหน่งต่อได้
        // โดยไม่ต้องมีข้อมูลใหม่จากที่นี่เลย ถ้าหาไม่เจอ (แก้ตรงคำที่เคยหนา/เอียง
        // พอดี) ก็แค่ไม่โชว์สไตล์บรรทัดนั้นต่อ ไม่ใช่ตำแหน่งผิด
        $sql = "SELECT h.tripitaka91_page AS book_pages,
                       h.tripitaka91_page_sub AS book_pages_sub,
                       h.tripitaka91_line AS book_lines,
                       (SELECT MIN(t.book_line) FROM tripitaka91_91book_line t
                         WHERE t.book_id = h.tripitaka91_book
                           AND t.book_pages = h.tripitaka91_page
                           AND t.book_pages_sub = h.tripitaka91_page_sub
                           AND t.book_lines = h.tripitaka91_line) AS book_line,
                       IF(h.reverted_at IS NULL, h.book_detail_after, h.book_detail_before) AS book_detail
                FROM log_edit_history h
                WHERE h.tripitaka91_book = :bookid
                  AND COALESCE(h.reverted_at, h.applied_at) >= :since
                  AND NOT EXISTS (
                      SELECT 1 FROM log_edit_history h2
                      WHERE h2.tripitaka91_book = h.tripitaka91_book
                        AND h2.tripitaka91_page = h.tripitaka91_page
                        AND h2.tripitaka91_page_sub = h.tripitaka91_page_sub
                        AND h2.tripitaka91_line = h.tripitaka91_line
                        AND COALESCE(h2.reverted_at, h2.applied_at) > COALESCE(h.reverted_at, h.applied_at)
                  )";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':bookid', $bookid, PDO::PARAM_INT);
        $stmt->bindValue(':since', $since, PDO::PARAM_STR);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'success' => true,
            'full' => false,
            'server_time' => $serverTime,
            'rows' => $rows,
        ], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถดึงข้อมูลได้: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
