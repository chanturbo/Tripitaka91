<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'member_password.php';
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $token = $_POST['token'] ?? '';
    $tokenKey = (new WebsiteConfig())->getToken();
    if (!is_string($token) || $tokenKey === '' || !hash_equals($tokenKey, $token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Token ไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $conn = (new Database())->getConnection();
    $username = $_POST['username'] ?? '';
    if ($username === '') {
        // Older apps submit a username or email in the email field.
        $identifier = $_POST['email'] ?? '';
        if (is_string($identifier) && $identifier !== '') {
            $account = $conn->prepare('SELECT username FROM users
                WHERE active = 1 AND (username = :login_name OR email = :login_email) LIMIT 2');
            $account->execute(['login_name' => $identifier, 'login_email' => $identifier]);
            $matches = $account->fetchAll(PDO::FETCH_COLUMN);
            $username = count($matches) === 1 ? $matches[0] : '';
        }
    }
    if (!is_string($username) || $username === '') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'ชื่อผู้ใช้หรือรหัสผ่านเดิมไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $newPassword = $_POST['new_password'] ?? '';
    $result = change_tripitaka_password($conn, $username, $_POST['old_password'] ?? '',
        $newPassword, $_POST['confirm_password'] ?? $newPassword);
    http_response_code($result['status']);
    unset($result['status']);
    // Password-based app sessions refresh their cached hash after the change.
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log('Tripitaka91 app password change failed');
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'เปลี่ยนรหัสผ่านไม่สำเร็จ กรุณาลองอีกครั้ง'], JSON_UNESCAPED_UNICODE);
}
