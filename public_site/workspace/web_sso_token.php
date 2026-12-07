<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'google_auth.php';
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

// ออก token ใช้ครั้งเดียว อายุสั้น (60 วินาที) ให้แอป Flutter เรียกตอนผู้ใช้
// กด "เปิดหน้าสมาชิกแบบเว็บ" แล้วส่งต่อไปเปิด sso_login.php บนเว็บ เพื่อให้คน
// ที่ล็อกอินในแอปอยู่แล้วไม่ต้องกรอกรหัสผ่านซ้ำฝั่งเว็บ — อายุสั้น + ใช้ได้
// ครั้งเดียวเพื่อจำกัดความเสี่ยงจาก token หลุดไปอยู่ใน URL (browser history ฯลฯ)
const SSO_TOKEN_TTL_SECONDS = 60;

// แฮชปลอม (ไม่ผูกกับบัญชีจริงใดๆ ค่าเดียวกับที่ login.php/account_deletion.php
// ใช้) ให้ hash_equals() ถูกเรียกด้วยความยาวงาน/เวลาเท่ากันเสมอ ไม่ว่า
// username ที่ส่งมาจะมีอยู่จริงในระบบหรือไม่ — ถ้าปล่อยให้ early-return ก่อน
// ถึง hash_equals ตอนไม่พบ user เวลาตอบสนองจะต่างจากกรณี "พบ user แต่หลักฐาน
// ผิด" มากพอให้เดา username ที่มีอยู่จริงได้จากการจับเวลา (ช่องโหว่ประเภท
// เดียวกับที่ login.php ป้องกันไว้แล้ว แต่พลาดไม่ได้ทำจุดนี้ตอนแรก)
const DUMMY_PASSWORD_HASH_FOR_SSO = '$2y$10$m47kjdweD51q7WrRLShN3uRzn2i8/thJtTwSGoXJFmC5wVfUkfXFG';

// token กลางของแอป (tSecretAPIKey) อย่างเดียวไม่พอให้ออก session ล็อกอินเต็ม
// รูปแบบของบัญชีใดก็ได้ตามชื่อที่ส่งมา เพราะ token นี้ฝังอยู่ในตัวแอปที่ถอดได้
// (หลักการเดียวกับที่ delete_user.php ใช้มาก่อนแล้ว — ดู account_deletion.php)
// จึงต้องมีหลักฐานเฉพาะบัญชีนั้นๆ เพิ่มอีกชั้นหนึ่งเสมอ อย่างใดอย่างหนึ่ง:
//   1) password_hash: bcrypt hash ของรหัสผ่านที่แอปแคชไว้ในเครื่องจากตอน
//      ล็อกอินครั้งล่าสุด (user_chk.php เป็นผู้คืนค่านี้ให้แอป) เทียบตรงกับค่า
//      ในฐานข้อมูลด้วย hash_equals — พิสูจน์ว่าเครื่องนี้เคยล็อกอินด้วย
//      รหัสผ่านที่ถูกต้องของบัญชีนี้มาก่อนจริง ไม่ใช่แค่มี token กลาง
//   2) id_token: Google ID token สดที่ sub ตรงกับ google_sub ของบัญชี —
//      สำหรับบัญชีที่สมัคร/ล็อกอินด้วย Google ล้วนๆ ซึ่งไม่มี hash รหัสผ่าน
//      จริงให้แคชไว้เลย (ใช้ verify_google_sub_claim ร่วมกับ account_deletion.php)
// รับ $storedPasswordHash/$expectedGoogleSub แยกจากแถว user ตรงๆ (แทนที่จะรับ
// $user ทั้งแถว) เพื่อให้ผู้เรียกส่งค่า dummy เข้ามาแทนได้ตอนไม่พบ user จริง —
// ทำให้ปริมาณงานที่ทำในฟังก์ชันนี้เท่ากันเสมอไม่ว่า user จะมีอยู่จริงหรือไม่
function verify_sso_requester(
    string $storedPasswordHash,
    ?string $expectedGoogleSub,
    string $suppliedPasswordHash,
    string $suppliedIdToken
): bool {
    $passwordOk = $suppliedPasswordHash !== '' && hash_equals($storedPasswordHash, $suppliedPasswordHash);
    $googleOk = verify_google_sub_claim($suppliedIdToken, $expectedGoogleSub);
    return $passwordOk || $googleOk;
}

try {
    $webconfig = new WebsiteConfig();
    $db = new Database();
    $conn = $db->getConnection();

    $token = isset($_POST['token']) ? $_POST['token'] : '';
    $username = trim((string) ($_POST['username'] ?? ''));

    if ($token !== $webconfig->getToken()) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($username === '') {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่พบชื่อผู้ใช้งาน',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $conn->prepare('SELECT username, active, password, google_sub FROM users WHERE username = :username LIMIT 1');
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $passwordHash = (string) ($_POST['password_hash'] ?? '');
    $idToken = (string) ($_POST['id_token'] ?? '');

    // เรียก verify_sso_requester() เสมอไม่ว่าจะเจอ user หรือไม่ (ใช้ค่า dummy
    // แทนตอนไม่เจอ) เพื่อให้เวลาตอบสนองไม่ต่างกันระหว่าง "ไม่มี user นี้" กับ
    // "มี user แต่หลักฐานผิด" — ป้องกันการเดา username ที่มีอยู่จริงจากความต่าง
    // ของเวลาตอบสนอง (เหมือนหลักการเดียวกับ login.php/account_deletion.php)
    $verified = verify_sso_requester(
        $user['password'] ?? DUMMY_PASSWORD_HASH_FOR_SSO,
        ($user && !empty($user['google_sub'])) ? $user['google_sub'] : null,
        $passwordHash,
        $idToken
    );

    if (!$user || (int) $user['active'] !== 1 || !$verified) {
        echo json_encode([
            'success' => false,
            'message' => 'ไม่สามารถยืนยันตัวตนหรือออก token ได้',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // ลบ token เก่าที่หมดอายุไปนานแล้วแบบขี้เกียจ ไม่ต้องตั้ง cron แยก
    $conn->exec('DELETE FROM web_sso_tokens WHERE expires_at < (NOW() - INTERVAL 1 DAY)');

    $ssoToken = bin2hex(random_bytes(32));
    $insert = $conn->prepare(
        'INSERT INTO web_sso_tokens (token, username, created_at, expires_at)
         VALUES (:token, :username, NOW(), DATE_ADD(NOW(), INTERVAL :ttl SECOND))'
    );
    $insert->bindValue(':token', $ssoToken, PDO::PARAM_STR);
    $insert->bindValue(':username', $user['username'], PDO::PARAM_STR);
    $insert->bindValue(':ttl', SSO_TOKEN_TTL_SECONDS, PDO::PARAM_INT);
    $insert->execute();

    echo json_encode([
        'success' => true,
        'sso_token' => $ssoToken,
        'expires_in' => SSO_TOKEN_TTL_SECONDS,
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถติดต่อฐานข้อมูลได้: ' . $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE);
}
