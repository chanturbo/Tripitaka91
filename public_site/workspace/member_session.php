<?php
/**
 * member_session.php
 *
 * Session ของ "หน้าสมาชิก" ฝั่งเว็บ (login.php/member.php/member_api.php)
 * แยกจาก token กลางที่แอป Flutter ใช้ (websiteconfig.php->getToken()) โดยสิ้นเชิง —
 * หน้าเว็บกลุ่มนี้ auth ด้วย PHP session ของเบราว์เซอร์เอง ไม่ใช่ token ที่ฝังในแอป
 */

// app_member_api.php ยืนยันตัวตนของแอปเองแล้วเตรียม $_SESSION ไว้ในหน่วยความจำ
// สำหรับคำขอนั้นคำขอเดียว จึงต้องไม่เริ่ม session จริง (ไม่ออก cookie ให้แอป)
if (session_status() === PHP_SESSION_NONE && !defined('MEMBER_APP_REQUEST')) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function member_logged_in(): bool
{
    return isset($_SESSION['member']['username']) && $_SESSION['member']['username'] !== '';
}

function member_current(): array
{
    return $_SESSION['member'] ?? [];
}

function member_require_login(string $redirectTo = 'login'): void
{
    if (!member_logged_in()) {
        header('Location: ' . $redirectTo);
        exit;
    }
}

function member_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function member_csrf_check(?string $token): bool
{
    return isset($_SESSION['csrf_token']) && is_string($token) && $token !== '' && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * ตรวจสิทธิ์แอดมินจากฐานข้อมูลสดเสมอ ไม่เชื่อค่า level_access ที่ cache ไว้ใน
 * session ตอน login — ถ้าเชื่อแต่ session จะกลายเป็นว่าแอดมินที่เพิ่งถูกถอดสิทธิ์
 * (ผ่าน console.php เอง) ยังใช้สิทธิ์แอดมินต่อได้จนกว่าจะ login ใหม่ ซึ่งนานเกินไป
 * สำหรับหน้าที่มีผลกระทบเยอะขนาดนี้ (ตั้ง/ถอด Admin คนอื่น, รีเซ็ตรหัสผ่าน ฯลฯ)
 */
function member_is_admin(PDO $conn): bool
{
    $me = member_current();
    if (empty($me['username'])) {
        return false;
    }
    $stmt = $conn->prepare('SELECT level_access FROM users WHERE username = :username LIMIT 1');
    $stmt->bindValue(':username', $me['username'], PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row !== false && (int) $row['level_access'] === 1;
}

function member_require_admin(PDO $conn, string $redirectTo = 'member'): void
{
    member_require_login();
    if (!member_is_admin($conn)) {
        header('Location: ' . $redirectTo);
        exit;
    }
}
