<?php
require_once 'db_connect.php';
require_once 'member_session.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

$conn = null;

try {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!member_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($csrf) || !member_csrf_check($csrf)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'กรุณาตรวจข้อโต้แย้งจากหน้าผู้ดูแลบนเว็บ'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $username = member_current()['username'];
    $bookid = isset($_POST["bookid"]) ? $_POST["bookid"] : '';
    $bookpage = isset($_POST["bookpage"]) ? $_POST["bookpage"] : '';
    $bookline = isset($_POST["bookline"]) ? $_POST["bookline"] : '';
    $pagesub = isset($_POST["pagesub"]) ? $_POST["pagesub"] : '';
    $action = isset($_POST["action"]) ? $_POST["action"] : '';

    if (empty($bookid) || empty($bookpage) || empty($bookline) || ($action != 'revert' && $action != 'reject')) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลที่ส่งมา หรือ action ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    $db = new Database();
    $conn = $db->getConnection();
    if (!member_is_admin($conn)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'ต้องเป็นผู้ดูแลระบบเท่านั้น'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $conn->beginTransaction();

    if ($action == 'reject') {
        $sql_reject = "UPDATE log_edit_dispute
            SET status = 2, resolved_by = :username, resolved_at = NOW()
            WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline
            AND status = 0";
        $stmt_reject = $conn->prepare($sql_reject);
        $stmt_reject->bindParam(':username', $username, PDO::PARAM_STR);
        $stmt_reject->bindParam(':bookid', $bookid, PDO::PARAM_INT);
        $stmt_reject->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
        $stmt_reject->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
        $stmt_reject->bindParam(':bookline', $bookline, PDO::PARAM_INT);
        $stmt_reject->execute();

        // ไม่มีแถวที่ status=0 ตรงกับ book/page/pagesub/line นี้ (เช่น ส่ง
        // pagesub ผิดหน้าย่อย หรือมีคนอื่นดำเนินการไปก่อนแล้ว) — ไม่ควรรายงาน
        // สำเร็จทั้งที่ไม่ได้แก้อะไรจริง
        if ($stmt_reject->rowCount() === 0) {
            $conn->rollBack();
            echo json_encode([
                'success' => false,
                'message' => 'ไม่พบข้อโต้แย้งที่รอดำเนินการสำหรับรายการนี้ (อาจมีผู้อื่นดำเนินการไปแล้ว)'
            ], JSON_UNESCAPED_UNICODE);
            die();
        }

        $conn->commit();
        echo json_encode([
            'success' => true,
            'message' => 'ปฏิเสธข้อโต้แย้งเรียบร้อยแล้ว'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    // action == 'revert'
    $sql_history = "SELECT id, book_detail_before, book_detail_old_before, book_detail_after
        FROM log_edit_history
        WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline
        AND reverted_at IS NULL
        ORDER BY applied_at DESC, id DESC
        LIMIT 1 FOR UPDATE";
    $stmt_history = $conn->prepare($sql_history);
    $stmt_history->bindParam(':bookid', $bookid, PDO::PARAM_INT);
    $stmt_history->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
    $stmt_history->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_history->bindParam(':bookline', $bookline, PDO::PARAM_INT);
    $stmt_history->execute();
    $historyRow = $stmt_history->fetch(PDO::FETCH_ASSOC);

    if (!$historyRow) {
        $conn->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบข้อมูลย้อนกลับสำหรับบรรทัดนี้ (อาจถูกแก้ไขก่อนมีระบบบันทึกย้อนหลัง) กรุณาตรวจสอบและแก้ไขด้วยตนเอง'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    $historyId = $historyRow['id'];
    $detailBefore = $historyRow['book_detail_before'];
    $detailOldBefore = $historyRow['book_detail_old_before'];

    $sql_restore = "UPDATE tripitaka91_91book_line
        SET book_detail = :detail_before, book_detail_old = :detail_old_before
        WHERE book_id = :bookid AND book_pages = :bookpage AND book_pages_sub = :pagesub AND book_lines = :bookline
        AND BINARY book_detail = BINARY :expected";
    $stmt_restore = $conn->prepare($sql_restore);
    $stmt_restore->bindParam(':detail_before', $detailBefore, PDO::PARAM_STR);
    $stmt_restore->bindParam(':detail_old_before', $detailOldBefore, PDO::PARAM_STR);
    $stmt_restore->bindValue(':expected', $historyRow['book_detail_after'], PDO::PARAM_STR);
    $stmt_restore->bindParam(':bookid', $bookid, PDO::PARAM_INT);
    $stmt_restore->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
    $stmt_restore->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_restore->bindParam(':bookline', $bookline, PDO::PARAM_INT);
    $stmt_restore->execute();

    // ไม่มีแถวใน tripitaka91_91book_line ตรงกับ pagesub นี้จริง (เช่น pagesub
    // ที่ส่งมาไม่ตรงกับหน้าย่อยจริงของบรรทัดนี้) — history row เจอ แต่ไม่ได้
    // คืนค่าข้อความอะไรเลย ไม่ควรรายงานสำเร็จ
    if ($stmt_restore->rowCount() !== 1) {
        $conn->rollBack();
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบบรรทัดที่ตรงกันใน tripitaka91_91book_line (ตรวจสอบ book/page/pagesub/line อีกครั้ง) ยังไม่ได้ย้อนกลับข้อมูล'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    $sql_consume = "UPDATE log_edit_history
        SET reverted_at = NOW(), reverted_by = :username
        WHERE id = :history_id";
    $stmt_consume = $conn->prepare($sql_consume);
    $stmt_consume->bindParam(':username', $username, PDO::PARAM_STR);
    $stmt_consume->bindParam(':history_id', $historyId, PDO::PARAM_INT);
    $stmt_consume->execute();

    // รีเซ็ตให้บรรทัดนี้กลับไปอยู่ในสถานะ "ยังไม่ยืนยัน" เพื่อรอเสนอ/ยืนยันใหม่
    $sql_reset = "UPDATE log_edit
        SET book_suscess = 0, book_confirm = 0
        WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline";
    $stmt_reset = $conn->prepare($sql_reset);
    $stmt_reset->bindParam(':bookid', $bookid, PDO::PARAM_INT);
    $stmt_reset->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
    $stmt_reset->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_reset->bindParam(':bookline', $bookline, PDO::PARAM_INT);
    $stmt_reset->execute();

    $sql_clear_confirm = "DELETE FROM log_edit_confirm
        WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline";
    $stmt_clear_confirm = $conn->prepare($sql_clear_confirm);
    $stmt_clear_confirm->bindParam(':bookid', $bookid, PDO::PARAM_INT);
    $stmt_clear_confirm->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
    $stmt_clear_confirm->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_clear_confirm->bindParam(':bookline', $bookline, PDO::PARAM_INT);
    $stmt_clear_confirm->execute();

    $sql_resolve = "UPDATE log_edit_dispute
        SET status = 1, resolved_by = :username, resolved_at = NOW(), history_id = :history_id
        WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline
        AND status = 0";
    $stmt_resolve = $conn->prepare($sql_resolve);
    $stmt_resolve->bindParam(':username', $username, PDO::PARAM_STR);
    $stmt_resolve->bindParam(':history_id', $historyId, PDO::PARAM_INT);
    $stmt_resolve->bindParam(':bookid', $bookid, PDO::PARAM_INT);
    $stmt_resolve->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
    $stmt_resolve->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_resolve->bindParam(':bookline', $bookline, PDO::PARAM_INT);
    $stmt_resolve->execute();

    // เนื้อหาถูกย้อนกลับไปแล้วจริง (เช็คข้างบนแล้ว) แต่ไม่มีแถว log_edit_dispute
    // ที่ status=0 ตรงกับ pagesub นี้ให้ปิดสถานะ — ถือว่าผิดปกติ (ไม่ควรเกิดถ้า
    // ผู้เรียกส่ง pagesub ตรงกับที่ใช้เปิดหน้านี้) ยังคง commit การย้อนกลับไว้
    // (เนื้อหาคืนค่าจริงแล้ว ไม่ต้อง rollback) แต่แจ้งเตือนให้ตรวจสอบรายการ
    // ข้อโต้แย้งด้วยตนเอง
    if ($stmt_resolve->rowCount() === 0) {
        $conn->commit();
        echo json_encode([
            'success' => true,
            'message' => 'ย้อนกลับข้อมูลเรียบร้อยแล้ว แต่ไม่พบรายการข้อโต้แย้งที่รอดำเนินการตรงกัน กรุณาตรวจสอบรายการข้อโต้แย้งอีกครั้ง'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'ย้อนกลับข้อมูลเรียบร้อยแล้ว'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if ($conn && $conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถดำเนินการได้: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
