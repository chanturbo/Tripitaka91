<?php
/**
 * app_member_api.php
 *
 * ทางเข้าของแอป Flutter สำหรับงานในหน้าสมาชิกที่ member_api.php ทำอยู่แล้วบนเว็บ
 * (ข้อโต้แย้งของฉัน, ช่วยตรวจสอบ, ส่งกลับแก้ไข) — ไม่เขียนตรรกะซ้ำ แต่ยืนยัน
 * ตัวตนของแอปที่นี่ แล้วส่งต่อให้ member_api.php ทำงานเหมือนคำขอจากเว็บทุกอย่าง
 *
 * การยืนยันตัวตน: token กลางของแอปอย่างเดียวไม่พอ เพราะถอดได้จากตัวแอป จึงต้องมี
 * หลักฐานเฉพาะบัญชีเพิ่มอีกชั้นเสมอ แบบเดียวกับ web_sso_token.php:
 *   - password_hash: bcrypt hash ที่แอปแคชไว้ตอนล็อกอินด้วยรหัสผ่าน หรือ
 *   - id_token: Google ID token สดที่ sub ตรงกับ google_sub ของบัญชี
 *
 * ทุกค่ารับทาง POST เท่านั้น (ไม่ให้หลักฐานยืนยันตัวตนไปอยู่ใน URL/log)
 */

define('MEMBER_APP_REQUEST', true);

require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/websiteconfig.php';
require_once __DIR__ . '/google_auth.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

// action ที่แอปเรียกผ่านทางนี้ได้ ที่เหลือแอปมี endpoint ของตัวเองอยู่แล้ว
const APP_MEMBER_ACTIONS = [
    'community',
    'my_disputes',
    'review_list',
    'review_confirm',
    'review_flag_invalid',
    'review_propose',
    'pending_confirm_return',
    'my_permissions',
    'admin_set_permission',
    'admin_confirm_registration',
    'admin_reset_password',
    'admin_edit_title',
];

// แฮชปลอม (ค่าเดียวกับ web_sso_token.php) ให้ hash_equals ทำงานเท่ากันเสมอ
// ไม่ว่าจะพบผู้ใช้หรือไม่ เพื่อไม่ให้เดา username ที่มีอยู่จริงจากเวลาตอบสนองได้
const DUMMY_PASSWORD_HASH_FOR_APP = '$2y$10$m47kjdweD51q7WrRLShN3uRzn2i8/thJtTwSGoXJFmC5wVfUkfXFG';

function app_member_fail(int $status, string $message): void
{
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    app_member_fail(405, 'Method not allowed');
}

try {
    $webconfig = new WebsiteConfig();
    if (!hash_equals((string) $webconfig->getToken(), (string) ($_POST['token'] ?? ''))) {
        app_member_fail(403, 'Token ไม่ถูกต้อง');
    }

    $action = (string) ($_POST['action'] ?? '');
    if (!in_array($action, APP_MEMBER_ACTIONS, true)) {
        app_member_fail(400, 'ไม่รองรับคำสั่งนี้');
    }

    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare(
        'SELECT username, email, level_access, active, password, google_sub
         FROM users WHERE username = :username LIMIT 1'
    );
    $stmt->bindValue(':username', trim((string) ($_POST['username'] ?? '')), PDO::PARAM_STR);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $passwordHash = (string) ($_POST['password_hash'] ?? '');
    $idToken = (string) ($_POST['id_token'] ?? '');
    $passwordOk = hash_equals((string) ($user['password'] ?? DUMMY_PASSWORD_HASH_FOR_APP), $passwordHash)
        && $passwordHash !== '';
    $googleOk = !$passwordOk && $idToken !== ''
        && verify_google_sub_claim($idToken, ($user && !empty($user['google_sub'])) ? $user['google_sub'] : null);

    if (!$user || (int) $user['active'] !== 1 || !($passwordOk || $googleOk)) {
        app_member_fail(401, 'ยืนยันตัวตนไม่สำเร็จ กรุณาออกจากระบบแล้วเข้าสู่ระบบใหม่');
    }

    // แอปส่งกลับแก้ไขจากแท็บ "รอยืนยัน" ของแอปเอง ซึ่งไม่มีค่า revision แบบที่
    // หน้าเว็บได้จาก pending_confirm_list จึงคำนวณจากสถานะปัจจุบันของบรรทัดให้
    // ถ้าบรรทัดไม่อยู่ในสถานะรอยืนยันแล้วจะไม่ส่งกลับ
    if ($action === 'pending_confirm_return' && !isset($_POST['revision'])) {
        require_once __DIR__ . '/log_edit_classifier.php';
        require_once __DIR__ . '/log_edit_proposal.php';
        $position = le_proposal_position($_POST);
        $detail = $position ? le_proposal_detail($conn, $position) : null;
        $candidate = $detail
            ? le_confirmation_candidate(le_classify_group($detail['reports'], $detail['current_text']))
            : null;
        if ($candidate === null) {
            echo json_encode([
                'success' => false,
                'message' => 'รายการนี้ไม่ได้อยู่ในสถานะรอยืนยันแล้ว กรุณาโหลดข้อมูลใหม่',
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $_POST['revision'] = le_confirmation_revision($detail['current_text'], $candidate);
    }
    $conn = null;
} catch (Throwable $e) {
    app_member_fail(500, 'ดำเนินการไม่สำเร็จ กรุณาลองอีกครั้ง');
}

// เตรียมสถานะให้เหมือนสมาชิกที่ล็อกอินบนเว็บ สำหรับคำขอนี้คำขอเดียว
// (member_session.php ไม่เริ่ม session จริงเมื่อมี MEMBER_APP_REQUEST)
$_SESSION = [
    'member' => [
        'username' => $user['username'],
        'name' => $user['username'],
        'email' => $user['email'],
        'level_access' => $user['level_access'],
        'google_sub' => $user['google_sub'],
    ],
    'csrf_token' => bin2hex(random_bytes(16)),
];
$_POST['csrf_token'] = $_SESSION['csrf_token'];
// member_api.php อ่านพารามิเตอร์ของรายการจาก $_GET และ action จาก $_REQUEST
$_GET = $_POST + $_GET;
$_REQUEST['action'] = $action;
unset($_POST['password_hash'], $_POST['id_token'], $_GET['password_hash'], $_GET['id_token']);

require __DIR__ . '/member_api.php';
