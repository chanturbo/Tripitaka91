<?php
/**
 * member_api.php
 *
 * Backend AJAX เดียวสำหรับหน้าสมาชิก (member.php) — auth ด้วย PHP session
 * (member_session.php) ไม่ใช่ token กลางของแอป ดังนั้น "username" ที่ใช้กรองข้อมูล
 * ทุก query มาจาก session เท่านั้น ไม่รับจาก client เพื่อไม่ให้สมาชิกคนหนึ่ง
 * ดึงข้อมูลของอีกคนได้โดยแก้ parameter เอง
 */

require_once 'member_session.php';
require_once 'db_connect.php';
require_once 'account_deletion.php';
require_once 'log_edit_classifier.php';

header('Content-Type: application/json; charset=utf-8');

if (!member_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อน'], JSON_UNESCAPED_UNICODE);
    exit;
}

$me = member_current();
$username = $me['username'];
$action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
$limit = 50;

function member_total_pages(int $total, int $limit): int
{
    return $total > 0 ? (int) ceil($total / $limit) : 1;
}

try {
    $db = new Database();
    $conn = $db->getConnection();

    switch ($action) {

        case 'my_summary': {
            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN book_suscess = 1 THEN 1 ELSE 0 END) AS confirmed,
                        SUM(CASE WHEN book_suscess = 0 THEN 1 ELSE 0 END) AS pending
                 FROM log_edit WHERE tripitaka91_user = :username"
            );
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmtD = $conn->prepare(
                "SELECT COUNT(*) AS pending_disputes FROM log_edit_dispute
                 WHERE tripitaka91_user = :username AND status = 0"
            );
            $stmtD->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtD->execute();
            $rowD = $stmtD->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => [
                    'total' => (int) $row['total'],
                    'confirmed' => (int) $row['confirmed'],
                    'pending' => (int) $row['pending'],
                    'pending_disputes' => (int) $rowD['pending_disputes'],
                ],
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'system_summary': {
            $stmt = $conn->query(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN book_suscess = 1 THEN 1 ELSE 0 END) AS confirmed,
                        SUM(CASE WHEN book_suscess = 0 THEN 1 ELSE 0 END) AS pending
                 FROM log_edit"
            );
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmtD = $conn->query("SELECT COUNT(*) AS pending_disputes FROM log_edit_dispute WHERE status = 0");
            $rowD = $stmtD->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => [
                    'total' => (int) $row['total'],
                    'confirmed' => (int) $row['confirmed'],
                    'pending' => (int) $row['pending'],
                    'pending_disputes' => (int) $rowD['pending_disputes'],
                ],
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'my_list': {
            $status = isset($_GET['status']) ? (string) $_GET['status'] : 'all';
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $where = 'WHERE tripitaka91_user = :username';
            if ($status === 'pending') {
                $where .= ' AND book_suscess = 0';
            } elseif ($status === 'confirmed') {
                $where .= ' AND book_suscess = 1';
            }

            $stmtCount = $conn->prepare("SELECT COUNT(*) AS total FROM log_edit $where");
            $stmtCount->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            $stmt = $conn->prepare(
                "SELECT tripitaka91_book, tripitaka91_page, tripitaka91_line,
                        tripitaka91_wordincorrect, tripitaka91_wordcorrect, tripitaka91_wordcorrectcomment,
                        tripitaka91_dateadd, book_confirm, book_suscess
                 FROM log_edit
                 $where
                 ORDER BY tripitaka91_dateadd DESC
                 LIMIT :limit OFFSET :offset"
            );
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => $rows,
                'page' => $page,
                'total' => $total,
                'total_pages' => member_total_pages($total, $limit),
                'has_more' => $offset + count($rows) < $total,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'my_disputes': {
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $stmtCount = $conn->prepare("SELECT COUNT(*) AS total FROM log_edit_dispute WHERE tripitaka91_user = :username");
            $stmtCount->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            $stmt = $conn->prepare(
                "SELECT tripitaka91_book, tripitaka91_page, tripitaka91_line, tripitaka91_comment,
                        tripitaka91_dateadd, status, resolved_at
                 FROM log_edit_dispute
                 WHERE tripitaka91_user = :username
                 ORDER BY tripitaka91_dateadd DESC
                 LIMIT :limit OFFSET :offset"
            );
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => $rows,
                'page' => $page,
                'total' => $total,
                'total_pages' => member_total_pages($total, $limit),
                'has_more' => $offset + count($rows) < $total,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'submit_dispute': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $bookid = isset($_POST['book']) ? (int) $_POST['book'] : 0;
            $bookpage = isset($_POST['page']) ? (int) $_POST['page'] : 0;
            $bookline = isset($_POST['line']) ? (int) $_POST['line'] : 0;
            $pageSub = trim((string) ($_POST['page_sub'] ?? ''));
            $comment = trim((string) ($_POST['comment'] ?? ''));

            if ($bookid <= 0 || $bookpage <= 0 || $bookline <= 0 || $comment === '') {
                echo json_encode(['success' => false, 'message' => 'กรุณากรอกข้อมูลให้ครบถ้วน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();

            // ต้องเป็นรายการที่ถูกแก้ไขแล้วเท่านั้นจึงจะแจ้งข้อโต้แย้งได้
            $stmtCheck = $conn->prepare(
                "SELECT MAX(book_suscess) AS booksuscess FROM log_edit
                 WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline"
            );
            $stmtCheck->bindValue(':bookid', $bookid, PDO::PARAM_INT);
            $stmtCheck->bindValue(':bookpage', $bookpage, PDO::PARAM_INT);
            $stmtCheck->bindValue(':pagesub', $pageSub, PDO::PARAM_STR);
            $stmtCheck->bindValue(':bookline', $bookline, PDO::PARAM_INT);
            $stmtCheck->execute();
            $checkResult = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if (!$checkResult || (int) $checkResult['booksuscess'] !== 1) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'รายการนี้ยังไม่ได้ถูกแก้ไข ไม่สามารถแจ้งข้อโต้แย้งได้'], JSON_UNESCAPED_UNICODE);
                break;
            }

            // กันแจ้งซ้ำขณะที่ยังรอการตรวจสอบจากคนเดิม
            $stmtDup = $conn->prepare(
                "SELECT id FROM log_edit_dispute
                 WHERE tripitaka91_book = :bookid AND tripitaka91_page = :bookpage AND tripitaka91_page_sub = :pagesub AND tripitaka91_line = :bookline
                 AND tripitaka91_user = :username AND status = 0"
            );
            $stmtDup->bindValue(':bookid', $bookid, PDO::PARAM_INT);
            $stmtDup->bindValue(':bookpage', $bookpage, PDO::PARAM_INT);
            $stmtDup->bindValue(':pagesub', $pageSub, PDO::PARAM_STR);
            $stmtDup->bindValue(':bookline', $bookline, PDO::PARAM_INT);
            $stmtDup->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtDup->execute();

            if ($stmtDup->fetch(PDO::FETCH_ASSOC)) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'คุณได้แจ้งข้อโต้แย้งนี้ไว้แล้ว กำลังรอการตรวจสอบ'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';

            $stmtInsert = $conn->prepare(
                "INSERT INTO log_edit_dispute
                    (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, tripitaka91_comment, tripitaka91_ip)
                 VALUES (:bookid, :bookpage, :pagesub, :bookline, :username, :comment, :ip)"
            );
            $stmtInsert->bindValue(':bookid', $bookid, PDO::PARAM_INT);
            $stmtInsert->bindValue(':bookpage', $bookpage, PDO::PARAM_INT);
            $stmtInsert->bindValue(':pagesub', $pageSub, PDO::PARAM_STR);
            $stmtInsert->bindValue(':bookline', $bookline, PDO::PARAM_INT);
            $stmtInsert->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtInsert->bindValue(':comment', $comment, PDO::PARAM_STR);
            $stmtInsert->bindValue(':ip', $clientIp, PDO::PARAM_STR);
            $stmtInsert->execute();

            $conn->commit();

            echo json_encode(['success' => true, 'message' => 'แจ้งข้อโต้แย้งเรียบร้อยแล้ว รอการตรวจสอบจากผู้ดูแลระบบ'], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speech_my_summary': {
            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN speak_suscess = 1 THEN 1 ELSE 0 END) AS confirmed,
                        SUM(CASE WHEN speak_suscess = 0 THEN 1 ELSE 0 END) AS pending
                 FROM log_speak WHERE username = :username"
            );
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => [
                    'total' => (int) $row['total'],
                    'confirmed' => (int) $row['confirmed'],
                    'pending' => (int) $row['pending'],
                ],
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speech_system_summary': {
            $stmt = $conn->query(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN speak_suscess = 1 THEN 1 ELSE 0 END) AS confirmed,
                        SUM(CASE WHEN speak_suscess = 0 THEN 1 ELSE 0 END) AS pending
                 FROM log_speak"
            );
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => [
                    'total' => (int) $row['total'],
                    'confirmed' => (int) $row['confirmed'],
                    'pending' => (int) $row['pending'],
                ],
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speech_my_list': {
            $status = isset($_GET['status']) ? (string) $_GET['status'] : 'all';
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $where = 'WHERE username = :username';
            if ($status === 'pending') {
                $where .= ' AND speak_suscess = 0';
            } elseif ($status === 'confirmed') {
                $where .= ' AND speak_suscess = 1';
            }

            $stmtCount = $conn->prepare("SELECT COUNT(*) AS total FROM log_speak $where");
            $stmtCount->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            $stmt = $conn->prepare(
                "SELECT words, words_speak, words_comfirm, comments, words_dataaddedit, speak_suscess
                 FROM log_speak
                 $where
                 ORDER BY words_dataaddedit DESC
                 LIMIT :limit OFFSET :offset"
            );
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => $rows,
                'page' => $page,
                'total' => $total,
                'total_pages' => member_total_pages($total, $limit),
                'has_more' => $offset + count($rows) < $total,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'submit_speech': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $words = trim((string) ($_POST['words'] ?? ''));
            $wordsSpeak = trim((string) ($_POST['words_speak'] ?? ''));
            $comments = trim((string) ($_POST['comments'] ?? ''));
            if ($comments === '') {
                $comments = '-';
            }

            if ($words === '' || $wordsSpeak === '') {
                echo json_encode(['success' => false, 'message' => 'กรุณากรอกคำต้นฉบับและคำอ่านให้ครบถ้วน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $stmtCheck = $conn->prepare('SELECT username FROM log_speak WHERE words = :words');
            $stmtCheck->bindValue(':words', $words, PDO::PARAM_STR);
            $stmtCheck->execute();
            $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $existingUser = (string) $existing['username'];
                $message = $existingUser === $username
                    ? "คุณได้แจ้งคำว่า \"$words\" ไว้แล้ว กำลังรอดำเนินการ"
                    : "คำว่า \"$words\" มีผู้แจ้งการอ่านออกเสียงไว้แล้ว";
                echo json_encode(['success' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
                break;
            }

            $wordsLength = strlen($words);

            try {
                $stmtInsert = $conn->prepare(
                    'INSERT INTO log_speak (words, words_speak, words_length, words_comfirm, comments, username)
                     VALUES (:words, :words_speak, :words_length, 0, :comments, :username)'
                );
                $stmtInsert->bindValue(':words', $words, PDO::PARAM_STR);
                $stmtInsert->bindValue(':words_speak', $wordsSpeak, PDO::PARAM_STR);
                $stmtInsert->bindValue(':words_length', $wordsLength, PDO::PARAM_INT);
                $stmtInsert->bindValue(':comments', $comments, PDO::PARAM_STR);
                $stmtInsert->bindValue(':username', $username, PDO::PARAM_STR);
                $stmtInsert->execute();

                echo json_encode(['success' => true, 'message' => "บันทึกคำว่า \"$words\" เรียบร้อยแล้ว รอการตรวจสอบ"], JSON_UNESCAPED_UNICODE);
            } catch (PDOException $e) {
                // words เป็น PRIMARY KEY — ถ้ามีคนอื่นแจ้งคำเดียวกันแทรกเข้ามาระหว่าง
                // SELECT กับ INSERT นี้ (race) จะชนกันตรงนี้ แปลงเป็นข้อความที่เข้าใจง่าย
                // แทนที่จะโยน error ทั่วไปออกไป
                if ($e->getCode() === '23000') {
                    echo json_encode(['success' => false, 'message' => "คำว่า \"$words\" มีผู้แจ้งการอ่านออกเสียงไว้แล้ว"], JSON_UNESCAPED_UNICODE);
                } else {
                    throw $e;
                }
            }
            break;
        }

        case 'delete_account': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            // บัญชีที่ผูก Google ไว้ (สมัครผ่าน "เข้าสู่ระบบด้วย Google" ตั้งแต่
            // แรก) ไม่เคยมีรหัสผ่านจริงให้กรอกเลย (ดู google_auth.php) — ข้าม
            // การขอรหัสผ่านสำหรับบัญชีกลุ่มนี้ เพราะ session ที่ล็อกอินอยู่แล้ว
            // ถือเป็นหลักฐานตัวตนเพียงพอ (ยังต้องกดยืนยันผ่าน modal ก่อนเสมอ)
            // ดึง password hash มาด้วยในคิวรีเดียวกันนี้เลย (ไม่เรียก
            // verify_account_owner() ซ้ำ ซึ่งจะ query แถวเดียวกันนี้อีกรอบ)
            $stmtInfo = $conn->prepare('SELECT password, email, google_sub FROM users WHERE username = :username LIMIT 1');
            $stmtInfo->bindValue(':username', $username, PDO::PARAM_STR);
            $stmtInfo->execute();
            $info = $stmtInfo->fetch(PDO::FETCH_ASSOC);

            if (!$info) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบบัญชีผู้ใช้งานนี้'], JSON_UNESCAPED_UNICODE);
                break;
            }

            if (empty($info['google_sub'])) {
                $password = isset($_POST['password']) ? (string) $_POST['password'] : '';
                if ($password === '' || !password_verify($password, $info['password'] ?? '')) {
                    echo json_encode(['success' => false, 'message' => 'รหัสผ่านไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
                    break;
                }
            }

            delete_user_account($conn, $username, $info['email']);

            $_SESSION = [];
            session_destroy();
            echo json_encode(['success' => true, 'message' => 'ลบบัญชีผู้ใช้งานเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== ช่วยตรวจสอบรายการที่ไม่ชัดเจน (log_edit bucket review) =====================

        case 'review_list': {
            // ใช้ page size ของตัวเอง แยกจาก $limit ที่ใช้ร่วมกับ my_list/
            // my_disputes/speech_my_list (ปรับเป็น 50 ตามที่ขอ) — action นี้
            // คิวรีสดต่อแถวเพิ่มอีก 2-3 ครั้ง (le_fetch_group_rows,
            // le_fetch_current_text, และคิวรี log_edit_invalid_flag สำหรับ
            // บาง bucket) ถ้าใช้ $limit=50 ร่วมกับที่อื่นจะกลายเป็นมากถึง ~150
            // คิวรีเพิ่มต่อการโหลดหนึ่งหน้า จึงคงไว้ที่ 20 เหมือนเดิมตามที่
            // คอมเมนต์ด้านล่างระบุไว้แต่แรก
            $reviewLimit = 20;

            $unsafeBuckets = ['conflict', 'ambiguous_occurrence', 'manual_fulltext_changed', 'no_match', 'noop_or_empty', 'line_not_found'];
            $bucketParam = isset($_GET['bucket']) ? (string) $_GET['bucket'] : '';
            $buckets = $bucketParam !== ''
                ? array_values(array_filter(array_map('trim', explode(',', $bucketParam))))
                : $unsafeBuckets;
            // กรองซ้ำด้วย whitelist เสมอ ไม่ว่า client จะส่ง bucket อะไรมา —
            // เดิมเงื่อนไขนี้ใช้แค่ตอน $bucketParam ว่าง จึงเรียกดู bucket อื่น
            // ที่ UI ไม่เคยเปิดให้เห็นได้ (เช่น auto_apply) โดยตรงผ่าน URL
            $buckets = array_values(array_intersect(array_unique($buckets), $unsafeBuckets));
            if (empty($buckets)) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบ bucket ที่ต้องการ'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $reviewLimit;
            $placeholders = implode(',', array_fill(0, count($buckets), '?'));

            $stmtCount = $conn->prepare(
                "SELECT COUNT(DISTINCT CONCAT(tripitaka91_book,'|',tripitaka91_page,'|',tripitaka91_page_sub,'|',tripitaka91_line)) AS total
                 FROM log_edit WHERE book_suscess = 0 AND bucket IN ($placeholders)"
            );
            $stmtCount->execute($buckets);
            $total = (int) $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            // ORDER BY bucket ตรงๆ (ไม่ผ่าน aggregate) จะใช้ไม่ได้ถ้าเปิด
            // ONLY_FULL_GROUP_BY (ค่าเริ่มต้นของ MySQL 5.7+/บาง managed host)
            // เพราะ bucket ไม่อยู่ใน GROUP BY และไม่ได้ขึ้นกับคอลัมน์ที่อยู่ใน
            // GROUP BY แบบที่ MySQL พิสูจน์ได้ ใช้ MAX(bucket) แทนให้ถูกต้อง
            // ตามหลัก SQL เสมอ — ได้ค่า cached_bucket มาด้วยในตัว เพื่อเทียบกับ
            // bucket ที่คำนวณสดด้านล่างสำหรับ self-heal แคชที่ล้าหลัง
            $stmt = $conn->prepare(
                "SELECT tripitaka91_book AS book, tripitaka91_page AS page, tripitaka91_page_sub AS page_sub,
                        tripitaka91_line AS line, MAX(bucket) AS cached_bucket
                 FROM log_edit WHERE book_suscess = 0 AND bucket IN ($placeholders)
                 GROUP BY tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line
                 ORDER BY MAX(bucket), MAX(tripitaka91_dateadd) DESC
                 LIMIT $reviewLimit OFFSET $offset"
            );
            $stmt->execute($buckets);
            $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $noMatchFamily = ['no_match', 'noop_or_empty', 'line_not_found'];
            $data = [];
            foreach ($locations as $loc) {
                $book = (int) $loc['book'];
                $pageNum = (int) $loc['page'];
                $pageSub = (string) $loc['page_sub'];
                $line = (int) $loc['line'];

                // คำนวณสดอีกครั้งสำหรับ detail ที่จะแสดง (จำกัดแค่ 20 ตำแหน่ง/หน้า
                // จึงไม่แพง) เพื่อไม่ให้ UI เจอ detail ที่ล้าหลังเนื้อหาจริง แม้
                // คอลัมน์ bucket ที่ใช้กรอง/จัดเรียงด้านบนอาจ cache ไว้ก็ตาม
                $rows = le_fetch_group_rows($conn, $book, $pageNum, $pageSub, $line);
                $currentText = le_fetch_current_text($conn, $book, $pageNum, $pageSub, $line);
                $classified = le_classify_group($rows, $currentText);

                // self-heal: ถ้าค่าที่คำนวณสดไม่ตรงกับ bucket ที่ cache ไว้
                // (เช่น เนื้อหาบรรทัดถูกแก้ไขไปทางอื่นที่ไม่ใช่ review_propose/
                // review_confirm ซึ่งเป็นสองจุดเดียวที่เรียก le_recompute_group
                // อยู่แล้ว) เขียนค่าใหม่กลับไปทันที ไม่ต้องรอ job คำนวณใหม่ทั้งระบบ
                // — ทำให้ครั้งต่อไปที่คิวรี list/count (ซึ่งกรอง/เรียงด้วย
                // คอลัมน์ cache เพื่อความเร็ว) เห็นค่าที่ตรงกับความจริงแล้ว
                if ($classified['bucket'] !== (string) $loc['cached_bucket']) {
                    $stmtHeal = $conn->prepare(
                        'UPDATE log_edit SET bucket = :bucket, bucket_computed_at = NOW()
                         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                               AND tripitaka91_line = :l AND book_suscess = 0'
                    );
                    $stmtHeal->bindValue(':bucket', $classified['bucket'], PDO::PARAM_STR);
                    $stmtHeal->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtHeal->bindValue(':p', $pageNum, PDO::PARAM_INT);
                    $stmtHeal->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtHeal->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtHeal->execute();
                }

                $flagCount = 0;
                $alreadyFlagged = false;
                if (in_array($classified['bucket'], $noMatchFamily, true)) {
                    // ดึงทุกสถานะ ไม่ใช่แค่ status=0 — unique key
                    // uniq_flag_per_user_line ไม่มี status ร่วมด้วย ผู้ใช้คนหนึ่ง
                    // แจ้งตำแหน่งเดียวกันได้แค่ครั้งเดียวตลอดไป ไม่ว่าผลจะเป็น
                    // รออยู่/ถูกปฏิเสธ/ถูกนำไปใช้แล้วก็ตาม ถ้าเช็คแค่ status=0
                    // ตอนที่ถูกปฏิเสธไปแล้ว UI จะเข้าใจผิดว่ายังแจ้งซ้ำได้ ทั้งที่
                    // กดไปก็จะชน unique key แล้วเจอข้อความ "แจ้งไว้แล้ว" อยู่ดี
                    $stmtFlags = $conn->prepare(
                        'SELECT tripitaka91_user, status FROM log_edit_invalid_flag
                         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                               AND tripitaka91_line = :l'
                    );
                    $stmtFlags->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtFlags->bindValue(':p', $pageNum, PDO::PARAM_INT);
                    $stmtFlags->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtFlags->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtFlags->execute();
                    foreach ($stmtFlags->fetchAll(PDO::FETCH_ASSOC) as $flagRow) {
                        if ((int) $flagRow['status'] === 0) {
                            $flagCount++;
                        }
                        if ($flagRow['tripitaka91_user'] === $username) {
                            $alreadyFlagged = true;
                        }
                    }
                }

                $data[] = [
                    'book' => $book,
                    'page' => $pageNum,
                    'page_sub' => $pageSub,
                    'line' => $line,
                    'bucket' => $classified['bucket'],
                    'detail' => $classified['detail'],
                    'reporters' => array_values(array_unique(array_column($rows, 'user'))),
                    'flag_count' => $flagCount,
                    'already_flagged' => $alreadyFlagged,
                ];
            }

            echo json_encode([
                'success' => true,
                'data' => $data,
                'page' => $page,
                'total' => $total,
                'total_pages' => member_total_pages($total, $reviewLimit),
                'has_more' => $offset + count($data) < $total,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'review_propose': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $book = (int) ($_POST['book'] ?? 0);
            $page = (int) ($_POST['page'] ?? 0);
            $pageSub = trim((string) ($_POST['page_sub'] ?? ''));
            $line = (int) ($_POST['line'] ?? 0);
            $bookDetailNew = trim((string) ($_POST['book_detail_new'] ?? ''));

            if ($book <= 0 || $page <= 0 || $line <= 0 || $bookDetailNew === '') {
                echo json_encode(['success' => false, 'message' => 'กรุณากรอกข้อความที่ถูกต้องให้ครบถ้วน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();

            // ไม่ตั้ง book_confirm = 1 เสมอแบบ update_logedit.php (endpoint เดิมของ
            // แอป) ซึ่งจะรีเซ็ตคะแนนยืนยันที่สูงกว่าอยู่แล้วให้เหลือ 1 — ตั้งเป็น 1
            // แค่ตอนที่ยังเป็น 0 เท่านั้น ไม่ทับคะแนนที่มีอยู่
            $stmtUpdate = $conn->prepare(
                "UPDATE log_edit
                 SET book_detail_new = :detail,
                     book_confirm = CASE WHEN book_confirm = 0 THEN 1 ELSE book_confirm END
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                       AND tripitaka91_line = :l AND book_suscess = 0"
            );
            $stmtUpdate->bindValue(':detail', $bookDetailNew, PDO::PARAM_STR);
            $stmtUpdate->bindValue(':b', $book, PDO::PARAM_INT);
            $stmtUpdate->bindValue(':p', $page, PDO::PARAM_INT);
            $stmtUpdate->bindValue(':ps', $pageSub, PDO::PARAM_STR);
            $stmtUpdate->bindValue(':l', $line, PDO::PARAM_INT);
            $stmtUpdate->execute();

            if ($stmtUpdate->rowCount() <= 0) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'ไม่พบรายการที่ต้องการอัปเดต'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $stmtInsert = $conn->prepare(
                'INSERT INTO log_edit_confirm (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, tripitaka91_ip)
                 VALUES (:b, :p, :ps, :l, :u, :ip)'
            );
            $stmtInsert->bindValue(':b', $book, PDO::PARAM_INT);
            $stmtInsert->bindValue(':p', $page, PDO::PARAM_INT);
            $stmtInsert->bindValue(':ps', $pageSub, PDO::PARAM_STR);
            $stmtInsert->bindValue(':l', $line, PDO::PARAM_INT);
            $stmtInsert->bindValue(':u', $username, PDO::PARAM_STR);
            $stmtInsert->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? '', PDO::PARAM_STR);
            try {
                $stmtInsert->execute();
            } catch (PDOException $e) {
                // สมาชิกคนนี้เคยยืนยันตำแหน่งนี้ไว้แล้วก่อนหน้า (ชนกับ unique key) —
                // ข้อความที่เสนอยังถูกบันทึกแล้วตามปกติ จึงปล่อยผ่านไม่ต้อง rollback
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
            }

            $newBucket = le_recompute_group($conn, $book, $page, $pageSub, $line);

            $conn->commit();

            echo json_encode(['success' => true, 'message' => 'บันทึกข้อความที่เสนอเรียบร้อยแล้ว', 'new_bucket' => $newBucket], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'review_confirm': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $book = (int) ($_POST['book'] ?? 0);
            $page = (int) ($_POST['page'] ?? 0);
            $pageSub = trim((string) ($_POST['page_sub'] ?? ''));
            $line = (int) ($_POST['line'] ?? 0);

            if ($book <= 0 || $page <= 0 || $line <= 0) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลที่ส่งมา'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();
            try {
                $stmtUpdate = $conn->prepare(
                    "UPDATE log_edit SET book_confirm = book_confirm + 1
                     WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                           AND tripitaka91_line = :l AND book_suscess = 0"
                );
                $stmtUpdate->bindValue(':b', $book, PDO::PARAM_INT);
                $stmtUpdate->bindValue(':p', $page, PDO::PARAM_INT);
                $stmtUpdate->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                $stmtUpdate->bindValue(':l', $line, PDO::PARAM_INT);
                $stmtUpdate->execute();

                if ($stmtUpdate->rowCount() <= 0) {
                    $conn->rollBack();
                    echo json_encode(['success' => false, 'message' => 'ไม่พบรายการที่ต้องการยืนยัน'], JSON_UNESCAPED_UNICODE);
                    break;
                }

                $stmtInsert = $conn->prepare(
                    'INSERT INTO log_edit_confirm (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, tripitaka91_ip)
                     VALUES (:b, :p, :ps, :l, :u, :ip)'
                );
                $stmtInsert->bindValue(':b', $book, PDO::PARAM_INT);
                $stmtInsert->bindValue(':p', $page, PDO::PARAM_INT);
                $stmtInsert->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                $stmtInsert->bindValue(':l', $line, PDO::PARAM_INT);
                $stmtInsert->bindValue(':u', $username, PDO::PARAM_STR);
                $stmtInsert->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? '', PDO::PARAM_STR);
                $stmtInsert->execute();

                $conn->commit();
                echo json_encode(['success' => true, 'message' => 'ยืนยันรายการนี้เรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                if ($e->getCode() === '23000') {
                    echo json_encode(['success' => false, 'message' => 'คุณยืนยันรายการนี้ไปแล้ว'], JSON_UNESCAPED_UNICODE);
                } else {
                    throw $e;
                }
            }
            break;
        }

        case 'review_flag_invalid': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $book = (int) ($_POST['book'] ?? 0);
            $page = (int) ($_POST['page'] ?? 0);
            $pageSub = trim((string) ($_POST['page_sub'] ?? ''));
            $line = (int) ($_POST['line'] ?? 0);
            $reason = trim((string) ($_POST['reason'] ?? ''));

            if ($book <= 0 || $page <= 0 || $line <= 0) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลที่ส่งมา'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $stmtBucket = $conn->prepare(
                'SELECT bucket FROM log_edit
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                       AND tripitaka91_line = :l AND book_suscess = 0 LIMIT 1'
            );
            $stmtBucket->bindValue(':b', $book, PDO::PARAM_INT);
            $stmtBucket->bindValue(':p', $page, PDO::PARAM_INT);
            $stmtBucket->bindValue(':ps', $pageSub, PDO::PARAM_STR);
            $stmtBucket->bindValue(':l', $line, PDO::PARAM_INT);
            $stmtBucket->execute();
            $bucketRow = $stmtBucket->fetch(PDO::FETCH_ASSOC);
            $bucketAtFlagTime = $bucketRow ? (string) $bucketRow['bucket'] : 'line_not_found';

            try {
                $stmtInsert = $conn->prepare(
                    'INSERT INTO log_edit_invalid_flag
                        (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, bucket_at_flag_time, reason, tripitaka91_ip)
                     VALUES (:b, :p, :ps, :l, :u, :bucket, :reason, :ip)'
                );
                $stmtInsert->bindValue(':b', $book, PDO::PARAM_INT);
                $stmtInsert->bindValue(':p', $page, PDO::PARAM_INT);
                $stmtInsert->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                $stmtInsert->bindValue(':l', $line, PDO::PARAM_INT);
                $stmtInsert->bindValue(':u', $username, PDO::PARAM_STR);
                $stmtInsert->bindValue(':bucket', $bucketAtFlagTime, PDO::PARAM_STR);
                $stmtInsert->bindValue(':reason', $reason !== '' ? $reason : null, PDO::PARAM_STR);
                $stmtInsert->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? '', PDO::PARAM_STR);
                $stmtInsert->execute();
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    echo json_encode(['success' => false, 'message' => 'คุณได้แจ้งว่าไม่ตรงไว้แล้ว'], JSON_UNESCAPED_UNICODE);
                    break;
                }
                throw $e;
            }

            $stmtCount = $conn->prepare(
                'SELECT COUNT(*) AS n FROM log_edit_invalid_flag
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                       AND tripitaka91_line = :l AND status = 0'
            );
            $stmtCount->bindValue(':b', $book, PDO::PARAM_INT);
            $stmtCount->bindValue(':p', $page, PDO::PARAM_INT);
            $stmtCount->bindValue(':ps', $pageSub, PDO::PARAM_STR);
            $stmtCount->bindValue(':l', $line, PDO::PARAM_INT);
            $stmtCount->execute();
            $flagCount = (int) $stmtCount->fetch(PDO::FETCH_ASSOC)['n'];

            echo json_encode(['success' => true, 'message' => 'แจ้งเรียบร้อยแล้ว รอการตรวจสอบจากผู้ดูแลระบบ', 'flag_count' => $flagCount], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== ยืนยันคำผิด-คำถูกที่ปลอดภัย (auto_apply/manual_fulltext) =====================
        // แยกจาก "ช่วยตรวจสอบรายการที่ไม่ชัดเจน" ด้านบน — ที่นั่นต้องให้คนตัดสิน
        // (เลือกตัวเลือก/พิมพ์ใหม่/แจ้งไม่ตรง) ส่วนที่นี่คือรายการที่ระบบจับคู่
        // คำผิด-คำถูกกับเนื้อหาปัจจุบันได้ชัดเจนไม่กำกวมอยู่แล้ว แค่รอให้สมาชิก
        // คนอื่นช่วยยืนยันว่าแก้ถูกต้องจริง (เพิ่ม book_confirm) ก่อนแอดมินจะ
        // กดใช้งานจริงได้ — คนละขั้นตอนกับการ "เสนอ" ข้อความใหม่

        case 'pending_confirm_list': {
            $safeBuckets = ['auto_apply', 'manual_fulltext'];
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $pendingConfirmLimit = 20; // คำนวณสดต่อแถวเหมือน review_list จึงใช้ page size เดียวกัน ไม่ใช้ร่วมกับ $limit
            $offset = ($page - 1) * $pendingConfirmLimit;
            $placeholders = implode(',', array_fill(0, count($safeBuckets), '?'));

            $stmtCount = $conn->prepare(
                "SELECT COUNT(DISTINCT CONCAT(tripitaka91_book,'|',tripitaka91_page,'|',tripitaka91_page_sub,'|',tripitaka91_line)) AS total
                 FROM log_edit WHERE book_suscess = 0 AND bucket IN ($placeholders)"
            );
            $stmtCount->execute($safeBuckets);
            $total = (int) $stmtCount->fetch(PDO::FETCH_ASSOC)['total'];

            // เรียงเอาที่ยืนยันน้อยที่สุด/เก่าสุดขึ้นก่อน เพื่อชวนให้สมาชิกช่วย
            // เคลียร์รายการที่ยังไม่มีใครยืนยันเลยก่อน ไม่ใช่รายการที่ใกล้จะพอ
            // อยู่แล้ว (ตรงข้ามกับมุมมองแอดมินใน show_logedit_withall.php ที่
            // เรียง DESC เพื่อดูรายการที่ใกล้เกณฑ์ที่สุดก่อน)
            $stmt = $conn->prepare(
                "SELECT tripitaka91_book AS book, tripitaka91_page AS page, tripitaka91_page_sub AS page_sub,
                        tripitaka91_line AS line, MAX(bucket) AS cached_bucket, MAX(book_confirm) AS confirm_count
                 FROM log_edit WHERE book_suscess = 0 AND bucket IN ($placeholders)
                 GROUP BY tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line
                 ORDER BY MAX(book_confirm) ASC, MIN(tripitaka91_dateadd) ASC
                 LIMIT $pendingConfirmLimit OFFSET $offset"
            );
            $stmt->execute($safeBuckets);
            $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $data = [];
            foreach ($locations as $loc) {
                $book = (int) $loc['book'];
                $pageNum = (int) $loc['page'];
                $pageSub = (string) $loc['page_sub'];
                $line = (int) $loc['line'];

                $rows = le_fetch_group_rows($conn, $book, $pageNum, $pageSub, $line);
                $currentText = le_fetch_current_text($conn, $book, $pageNum, $pageSub, $line);
                $classified = le_classify_group($rows, $currentText);

                // self-heal แคชที่ล้าหลัง เหมือนที่ review_list ทำ (ดูเหตุผลที่นั่น)
                if ($classified['bucket'] !== (string) $loc['cached_bucket']) {
                    $stmtHeal = $conn->prepare(
                        'UPDATE log_edit SET bucket = :bucket, bucket_computed_at = NOW()
                         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                               AND tripitaka91_line = :l AND book_suscess = 0'
                    );
                    $stmtHeal->bindValue(':bucket', $classified['bucket'], PDO::PARAM_STR);
                    $stmtHeal->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtHeal->bindValue(':p', $pageNum, PDO::PARAM_INT);
                    $stmtHeal->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtHeal->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtHeal->execute();
                }

                // bucket เปลี่ยนไปไม่ใช่กลุ่มปลอดภัยอีกแล้ว (เนื้อหาเปลี่ยนไประหว่างนี้) — ข้ามแถวนี้ไป ไม่แสดงเป็นรายการให้ยืนยัน
                if (!in_array($classified['bucket'], $safeBuckets, true)) {
                    continue;
                }

                $reporters = array_values(array_unique(array_column($rows, 'user')));
                $isSelfReported = in_array($username, $reporters, true);

                $stmtConfirmed = $conn->prepare(
                    'SELECT 1 FROM log_edit_confirm
                     WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                           AND tripitaka91_line = :l AND tripitaka91_user = :u'
                );
                $stmtConfirmed->bindValue(':b', $book, PDO::PARAM_INT);
                $stmtConfirmed->bindValue(':p', $pageNum, PDO::PARAM_INT);
                $stmtConfirmed->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                $stmtConfirmed->bindValue(':l', $line, PDO::PARAM_INT);
                $stmtConfirmed->bindValue(':u', $username, PDO::PARAM_STR);
                $stmtConfirmed->execute();
                $alreadyConfirmed = (bool) $stmtConfirmed->fetchColumn();

                $d = $classified['detail'];
                $proposedText = $classified['bucket'] === 'auto_apply'
                    ? ($d['new_text'] ?? '')
                    : ($d['book_detail_new'] ?? '');

                $data[] = [
                    'book' => $book,
                    'page' => $pageNum,
                    'page_sub' => $pageSub,
                    'line' => $line,
                    'bucket' => $classified['bucket'],
                    'current_text' => $d['current_text'] ?? $currentText,
                    'proposed_text' => $proposedText,
                    'confirm_count' => (int) ($loc['confirm_count'] ?? 0),
                    'reporters' => $reporters,
                    'is_self_reported' => $isSelfReported,
                    'already_confirmed' => $alreadyConfirmed,
                ];
            }

            echo json_encode([
                'success' => true,
                'data' => $data,
                'page' => $page,
                'total' => $total,
                'total_pages' => member_total_pages($total, $pendingConfirmLimit),
                'has_more' => $offset + count($locations) < $total,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'pending_confirm_submit': {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!member_csrf_check($_POST['csrf_token'] ?? null)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            // รับเป็น JSON array ของตำแหน่งที่เลือกไว้ (รองรับทั้งยืนยันทีละ
            // รายการและแบบเลือกหลายรายการพร้อมกันด้วยโครงสร้างเดียวกัน)
            $positionsRaw = isset($_POST['positions']) ? (string) $_POST['positions'] : '';
            $positions = json_decode($positionsRaw, true);
            if (!is_array($positions) || empty($positions)) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบรายการที่เลือก'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (count($positions) > 100) {
                echo json_encode(['success' => false, 'message' => 'เลือกได้ไม่เกิน 100 รายการต่อครั้ง'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
            $results = [];
            $confirmedCount = 0;

            foreach ($positions as $pos) {
                $book = (int) ($pos['book'] ?? 0);
                $pageNum = (int) ($pos['page'] ?? 0);
                $pageSub = (string) ($pos['page_sub'] ?? '');
                $line = (int) ($pos['line'] ?? 0);

                if ($book <= 0 || $pageNum <= 0 || $line <= 0) {
                    $results[] = ['book' => $book, 'page' => $pageNum, 'page_sub' => $pageSub, 'line' => $line, 'success' => false, 'message' => 'ข้อมูลตำแหน่งไม่ถูกต้อง'];
                    continue;
                }

                // ทำทีละตำแหน่งในธุรกรรมของตัวเอง ไม่ให้รายการหนึ่งที่พลาด
                // (เช่น ยืนยันซ้ำ) กระทบรายการอื่นที่เลือกมาพร้อมกัน
                $conn->beginTransaction();
                try {
                    // กันยืนยันรายงานของตัวเอง (ผู้แจ้งคนใดคนหนึ่งของตำแหน่งนี้
                    // คือผู้ใช้ปัจจุบัน) — ไม่งั้นคนแจ้งจะยืนยันให้ตัวเองผ่าน
                    // เกณฑ์ได้คนเดียวโดยไม่ต้องรอใครช่วยตรวจสอบจริง (ยิ่งสำคัญ
                    // เพราะ tCorrectNum ปัจจุบันตั้งไว้แค่ 1)
                    $stmtSelf = $conn->prepare(
                        'SELECT 1 FROM log_edit
                         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                               AND tripitaka91_line = :l AND tripitaka91_user = :u AND book_suscess = 0'
                    );
                    $stmtSelf->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtSelf->bindValue(':p', $pageNum, PDO::PARAM_INT);
                    $stmtSelf->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtSelf->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtSelf->bindValue(':u', $username, PDO::PARAM_STR);
                    $stmtSelf->execute();
                    if ($stmtSelf->fetchColumn()) {
                        $conn->rollBack();
                        $results[] = ['book' => $book, 'page' => $pageNum, 'page_sub' => $pageSub, 'line' => $line, 'success' => false, 'message' => 'ไม่สามารถยืนยันรายการที่คุณแจ้งเองได้'];
                        continue;
                    }

                    $stmtUpdate = $conn->prepare(
                        'UPDATE log_edit SET book_confirm = book_confirm + 1
                         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                               AND tripitaka91_line = :l AND book_suscess = 0'
                    );
                    $stmtUpdate->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtUpdate->bindValue(':p', $pageNum, PDO::PARAM_INT);
                    $stmtUpdate->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtUpdate->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtUpdate->execute();

                    if ($stmtUpdate->rowCount() <= 0) {
                        $conn->rollBack();
                        $results[] = ['book' => $book, 'page' => $pageNum, 'page_sub' => $pageSub, 'line' => $line, 'success' => false, 'message' => 'ไม่พบรายการนี้ (อาจถูกแก้ไขไปแล้ว)'];
                        continue;
                    }

                    $stmtInsert = $conn->prepare(
                        'INSERT INTO log_edit_confirm (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, tripitaka91_ip)
                         VALUES (:b, :p, :ps, :l, :u, :ip)'
                    );
                    $stmtInsert->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtInsert->bindValue(':p', $pageNum, PDO::PARAM_INT);
                    $stmtInsert->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtInsert->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtInsert->bindValue(':u', $username, PDO::PARAM_STR);
                    $stmtInsert->bindValue(':ip', $clientIp, PDO::PARAM_STR);
                    $stmtInsert->execute();

                    $conn->commit();
                    $confirmedCount++;
                    $results[] = ['book' => $book, 'page' => $pageNum, 'page_sub' => $pageSub, 'line' => $line, 'success' => true, 'message' => 'ยืนยันแล้ว'];
                } catch (PDOException $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    if ($e->getCode() === '23000') {
                        $results[] = ['book' => $book, 'page' => $pageNum, 'page_sub' => $pageSub, 'line' => $line, 'success' => false, 'message' => 'คุณยืนยันรายการนี้ไปแล้ว'];
                    } else {
                        $results[] = ['book' => $book, 'page' => $pageNum, 'page_sub' => $pageSub, 'line' => $line, 'success' => false, 'message' => 'เกิดข้อผิดพลาด'];
                    }
                }
            }

            echo json_encode([
                'success' => true,
                'confirmed_count' => $confirmedCount,
                'total_requested' => count($positions),
                'results' => $results,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ไม่รู้จักคำสั่งนี้'], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาด: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
