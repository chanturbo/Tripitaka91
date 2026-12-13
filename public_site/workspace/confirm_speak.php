<?php
require_once 'member_session.php';
require_once 'db_connect.php';
require_once 'speech_bulk_apply.php';

header('Content-Type: application/json; charset=utf-8');
$csrf = $_POST['csrf_token'] ?? null;
if (!member_logged_in() || $_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($csrf) || !member_csrf_check($csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'กรุณาอนุมัติจากหน้าผู้ดูแลบนเว็บ'], JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    $conn = (new Database())->getConnection();
    if (!member_is_admin($conn)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'ต้องเป็นผู้ดูแลระบบเท่านั้น'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $actor = member_current()['username'];
    $conn->prepare('SET @tri91_editor = ?')->execute([$actor]);
    $outcome = sp_apply_one($conn, (string) ($_POST['wordsearch'] ?? ''), (string) ($_POST['book_speak'] ?? ''));
    $result = ['success' => $outcome['ok'], 'message' => $outcome['message']];
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'อนุมัติรายการไม่สำเร็จ'], JSON_UNESCAPED_UNICODE);
}
