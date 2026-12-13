<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'log_edit_proposal.php';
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
    $bookdetail = isset($_POST["bookdetail"]) ? $_POST["bookdetail"] : '';
    
    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า Token ไม่ถูกต้อง
    }

    // เพิ่มเงื่อนไขเพื่อตรวจสอบว่า username ไม่เป็นค่าว่าง
    if (empty($username)) {
        echo json_encode([
            'success' => false,
            'message' => 'กรุณากรอกชื่อผู้ใช้'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า username เป็นค่าว่าง
    }
        
    $db = new Database(); // สร้างอ็อบเจกต์ Database
    $conn = $db->getConnection(); // รับการเชื่อมต่อ PDO

    $action = $_POST['action'] ?? '';
    if ($action === 'proposal_detail' || $action === 'proposal_submit') {
        $member = $conn->prepare('SELECT username FROM users WHERE username = ? AND active = 1');
        $member->execute([$username]);
        $memberName = $member->fetchColumn();
        $response = $memberName
            ? le_handle_proposal($conn, $_POST, $memberName, $action === 'proposal_submit')
            : ['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนเสนอคำแก้'];
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    $position = le_proposal_position(['book' => $bookid, 'page' => $bookpage, 'page_sub' => $pagesub, 'line' => $bookline]);
    $detail = $position ? le_proposal_detail($conn, $position) : null;
    $result = $detail
        ? le_submit_proposal($conn, $position, $username, $detail['revision'], (string) $bookdetail)
        : ['success' => false, 'message' => 'ไม่พบรายการที่รอตรวจ'];
    echo json_encode($result, JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    // Rollback Transaction ในกรณีที่เกิดข้อผิดพลาด
    if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
    // จัดการข้อผิดพลาดที่เกิดขึ้นจากการเชื่อมต่อหรือการประมวลผล SQL
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถดำเนินการได้: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>
