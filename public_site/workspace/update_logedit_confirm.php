<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'log_edit_proposal.php';
require_once 'user_permissions.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

try {    
    $webconfig = new WebsiteConfig();
    $token = isset($_POST["token"]) ? $_POST["token"] : '';
    $username = isset($_POST["username"]) ? $_POST["username"] : '';
    $bookid = isset($_POST["bookid"]) ? $_POST["bookid"] : '';
    $bookpage = isset($_POST["bookpage"]) ? $_POST["bookpage"] : '';
    $bookline = isset($_POST["bookline"]) ? $_POST["bookline"] : '';
    $pagesub = isset($_POST["pagesub"]) ? $_POST["pagesub"] : '';
    $proposal = $_POST['expected_proposal'] ?? null;

    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า Token ไม่ถูกต้อง
    }

    // เพิ่มเงื่อนไขเพื่อตรวจสอบว่า username ไม่เป็นค่าว่าง
    if (empty($username) || ($proposal !== null && !is_string($proposal))) {
        echo json_encode([
            'success' => false,
            'message' => 'กรุณากรอกชื่อผู้ใช้'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า username เป็นค่าว่าง
    }
        
    $db = new Database(); // สร้างอ็อบเจกต์ Database
    $conn = $db->getConnection(); // รับการเชื่อมต่อ PDO

    // ลงคะแนนยืนยันได้เฉพาะผู้ที่ผู้ดูแลมอบสิทธิ์ (หรือผู้ดูแลเอง) ตรวจฝั่งเซิร์ฟเวอร์เสมอ
    // ตอบ 200 เพราะแอปรุ่นที่ติดตั้งแล้วแสดงข้อความเฉพาะเมื่อได้ 200
    if (!tri91_user_can($conn, $username, 'logedit')) {
        echo json_encode(['success' => false, 'message' => tri91_permission_denied_message('logedit')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // เริ่ม Transaction
    $conn->beginTransaction();
    $position = le_proposal_position(['book' => $bookid, 'page' => $bookpage, 'page_sub' => $pagesub, 'line' => $bookline]);
    if ($position && (le_proposal_detail($conn, $position, true)['returned_for_revision'] ?? false)) {
        $conn->rollBack();
        echo json_encode(['success' => false, 'message' => 'รายการนี้ถูกส่งกลับแก้ไขแล้ว'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // กำหนดค่า SQL UPDATE สำหรับตาราง log_edit
    $sql_update = "UPDATE log_edit
                   SET book_confirm = book_confirm + 1
                   WHERE tripitaka91_book = :book
                   AND tripitaka91_page = :page
                   AND tripitaka91_page_sub = :pagesub
                   AND tripitaka91_line = :line AND book_suscess = 0";
    if ($proposal !== null) {
        $sql_update .= " AND book_detail_new <> '' AND BINARY book_detail_new = BINARY :proposal";
    }

    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bindParam(':book', $bookid, PDO::PARAM_INT);
    $stmt_update->bindParam(':page', $bookpage, PDO::PARAM_INT);
    $stmt_update->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_update->bindParam(':line', $bookline, PDO::PARAM_INT);
    if ($proposal !== null) {
        $stmt_update->bindValue(':proposal', $proposal, PDO::PARAM_STR);
    }
    $stmt_update->execute();

    // ตรวจสอบว่ามีการอัปเดตเรียบร้อย
    $rowsAffected = $stmt_update->rowCount();
    if ($rowsAffected <= 0) {
        $conn->rollBack(); // ถ้าไม่มีการอัปเดตให้ยกเลิก Transaction และส่งข้อความว่าไม่สามารถอัปเดตข้อมูลได้
        echo json_encode([
            'success' => false,
            'message' => 'คำเสนอเปลี่ยนแล้ว กรุณาโหลดข้อมูลล่าสุดก่อนยืนยัน'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    // กำหนดค่า SQL INSERT สำหรับตาราง log_edit_confirm
    $sql_insert = "INSERT INTO log_edit_confirm (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, tripitaka91_ip)
                   VALUES (:bookid, :bookpage, :pagesub, :bookline, :username, :ip)";

    $stmt_insert = $conn->prepare($sql_insert);
    $stmt_insert->bindParam(':bookid', $bookid, PDO::PARAM_INT);
    $stmt_insert->bindParam(':bookpage', $bookpage, PDO::PARAM_INT);
    $stmt_insert->bindParam(':pagesub', $pagesub, PDO::PARAM_STR);
    $stmt_insert->bindParam(':bookline', $bookline, PDO::PARAM_INT);
    $stmt_insert->bindParam(':username', $username, PDO::PARAM_STR);
    // รับค่า IP address จากผู้ใช้
    $client_ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    $stmt_insert->bindParam(':ip', $client_ip, PDO::PARAM_STR);
    $stmt_insert->execute();

    // Commit Transaction เมื่อไม่มีข้อผิดพลาดเกิดขึ้นในการประมวลผล
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'อัปเดตข้อมูลและบันทึกข้อมูลเข้าฐานข้อมูลเรียบร้อย'
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    // Rollback Transaction ในกรณีที่เกิดข้อผิดพลาด
    $conn->rollBack();
    // จัดการข้อผิดพลาดที่เกิดขึ้นจากการเชื่อมต่อหรือการประมวลผล SQL
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถดำเนินการได้: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
