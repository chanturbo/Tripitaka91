<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'speech_report_list.php';

header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

try {
    $token = $_POST['token'] ?? '';
    $tokenKey = (new WebsiteConfig())->getToken();
    if (!is_string($token) || $tokenKey === '' || !hash_equals($tokenKey, $token)) {
        echo json_encode(['success' => false, 'message' => 'Token ไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $username = (string) ($_POST['username'] ?? '');
    $page = max(1, min(100000, (int) ($_POST['page'] ?? 1)));
    $opt = $_POST['opt'] ?? '0';
    $status = match ($opt) {
        '0', '1' => 'pending',
        '3' => 'applied',
        default => 'all',
    };
    $voted = $opt === '3' ? null : $opt !== '0';
    $conn = (new Database())->getConnection();
    $result = speech_report_page($conn, $page, 50, $_POST, $status, $voted, $username);
    $response = $result['data'] === [] && ($_POST['paged'] ?? '') !== '1'
        ? ['success' => false, 'message' => 'ไม่พบข้อมูล']
        : ['success' => true, 'message' => $result['data'], 'has_more' => $result['has_more']];
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    $response = ['success' => false, 'error' => 'invalid_filters', 'message' => $e->getMessage()];
} catch (Exception $e) {
    error_log('Speech report list: ' . $e->getMessage());
    http_response_code(500);
    $response = ['success' => false, 'message' => 'ไม่สามารถดึงข้อมูลได้'];
}

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
