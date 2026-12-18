<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'user_permissions.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

try {    
    $webconfig = new WebsiteConfig();
    $token = isset($_POST["token"]) ? $_POST["token"] : '';
    $username = isset($_POST["username"]) ? $_POST["username"] : '';
    $words = isset($_POST["words"]) ? $_POST["words"] : '';    
    $expectedReading = $_POST['expected_reading'] ?? null;
    
    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า Token ไม่ถูกต้อง
    }

    // เพิ่มเงื่อนไขเพื่อตรวจสอบว่า username ไม่เป็นค่าว่าง
    if (empty($username) || ($expectedReading !== null && !is_string($expectedReading))) {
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
    if (!tri91_user_can($conn, $username, 'voice')) {
        echo json_encode(['success' => false, 'message' => tri91_permission_denied_message('voice')], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // เริ่ม Transaction
    $conn->beginTransaction();

    // กำหนดค่า SQL UPDATE สำหรับตาราง log_edit
    $sql_update = "UPDATE log_speak 
                   SET words_comfirm = words_comfirm + 1 
                   WHERE words = :words AND speak_suscess = 0";
    if ($expectedReading !== null) {
        $sql_update .= ' AND BINARY words_speak = BINARY :reading';
    }

    $stmt_update = $conn->prepare($sql_update);
    $stmt_update->bindParam(':words', $words, PDO::PARAM_STR);
    if ($expectedReading !== null) {
        $stmt_update->bindValue(':reading', $expectedReading, PDO::PARAM_STR);
    }
    $stmt_update->execute();

    // ตรวจสอบว่ามีการอัปเดตเรียบร้อย
    $rowsAffected = $stmt_update->rowCount();
    if ($rowsAffected <= 0) {
        $conn->rollBack(); // ถ้าไม่มีการอัปเดตให้ยกเลิก Transaction และส่งข้อความว่าไม่สามารถอัปเดตข้อมูลได้
        echo json_encode([
            'success' => false,
            'message' => 'รายการหรือคำอ่านเปลี่ยนแล้ว กรุณาโหลดข้อมูลล่าสุดก่อนยืนยัน'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    // กำหนดค่า SQL INSERT สำหรับตาราง log_edit_confirm
    $sql_insert = "INSERT INTO log_speak_confirm (words, tripitaka91_user, tripitaka91_ip)
                   VALUES (:words, :username, :ip)";

    $stmt_insert = $conn->prepare($sql_insert);
    $stmt_insert->bindParam(':words', $words, PDO::PARAM_STR);
    $stmt_insert->bindParam(':username', $username, PDO::PARAM_STR);
    // รับค่า IP address จากผู้ใช้
    $client_ip = $_SERVER['REMOTE_ADDR'];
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
