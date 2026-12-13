<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'speech_report_edit.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');

try {
    $token = $_POST['token'] ?? '';
    if (!is_string($token) || !hash_equals((string) (new WebsiteConfig())->getToken(), $token)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Token ไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $username = $_POST['username'] ?? '';
    if (!is_string($username) || trim($username) === '') {
        echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนแก้ไข'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $conn = (new Database())->getConnection();
    $member = $conn->prepare('SELECT username FROM users WHERE username = ? AND active = 1');
    $member->execute([$username]);
    $owner = $member->fetchColumn();
    $result = $owner
        ? speech_report_edit($conn, $owner, $_POST)
        : ['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อนแก้ไข'];
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'บันทึกคำอ่านไม่สำเร็จ'], JSON_UNESCAPED_UNICODE);
}
