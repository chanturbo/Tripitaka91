<?php
/**
 * delete_user.php
 *
 * ลบบัญชีผู้ใช้งานจากแอป Tripitaka91 (Flutter) แบบถาวร — ดู account_deletion.php
 * สำหรับรายละเอียดว่าตารางไหนถูกลบจริง/anonymize
 *
 * รับ POST:
 *   - token      : secret API key กลาง (tSecretAPIKey ในแอป)
 *   - username   : บัญชีที่จะลบ
 *   - password   : รหัสผ่านปัจจุบันของบัญชีนั้น (อย่างน้อยต้องมีอันใดอันหนึ่ง
 *   - id_token   : หรือ Google ID token สดที่เพิ่งขอมา (สำหรับบัญชีที่สมัคร
 *                  ผ่าน Google ตั้งแต่แรก ไม่เคยมีรหัสผ่านจริงให้กรอก)
 *   ต้องยืนยันด้วยอันใดอันหนึ่งเสมอ — token กลางอย่างเดียวไม่พอ เพราะฝังอยู่
 *   ในตัวแอปที่ถอดได้ ใครก็ตามที่รู้แค่ username ของคนอื่นจะลบบัญชีคนอื่น
 *   ไม่ได้ถ้าไม่มีอันใดอันหนึ่งข้างต้นของบัญชีนั้นจริง
 */

require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'account_deletion.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

try {
    $webconfig = new WebsiteConfig();
    $db = new Database();
    $conn = $db->getConnection();

    $token = isset($_POST['token']) ? $_POST['token'] : '';
    $username = isset($_POST['username']) ? $_POST['username'] : '';
    $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
    $idToken = isset($_POST['id_token']) ? (string) $_POST['id_token'] : '';

    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (empty($username) || ($password === '' && $idToken === '')) {
        echo json_encode([
            'success' => false,
            'message' => 'กรุณาระบุชื่อผู้ใช้ และรหัสผ่านหรือยืนยันตัวตนด้วย Google',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $row = verify_account_owner($conn, $username, $password, $idToken);

    if (!$row) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่สามารถยืนยันตัวตนได้ กรุณาตรวจสอบรหัสผ่านหรือลองเข้าสู่ระบบด้วย Google ใหม่',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    delete_user_account($conn, $username, $row['email']);

    echo json_encode([
        'success' => true,
        'message' => 'ลบบัญชีผู้ใช้งานเรียบร้อยแล้ว',
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
