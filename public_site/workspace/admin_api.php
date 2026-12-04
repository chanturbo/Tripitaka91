<?php
/**
 * admin_api.php
 *
 * Backend AJAX เดียวสำหรับหน้าเครื่องมือผู้ดูแลระบบฝั่งเว็บ (admin.php) —
 * auth ด้วย PHP session + ตรวจสิทธิ์ level_access==1 จาก session จริงทุกครั้ง
 * (ไม่ใช่แค่ token กลางของแอปแบบ endpoint เดิมใน workspace/ เช่น
 * user_confirm_admin.php/user_reset_pass.php ซึ่งใครก็ตามที่มี token กลาง
 * เรียกได้โดยไม่ต้องเป็นแอดมินจริงเลย — หน้าเว็บเข้าถึงได้ด้วย URL ตรงๆ
 * จึงอันตรายกว่าแอปที่คอมไพล์แล้วมาก ถ้าใช้ตรรกะแบบเดิม)
 *
 * ตรรกะ/คิวรีเลียนแบบ endpoint เดิมของแอปทุกตัว (user_show.php,
 * user_confirm_admin.php, user_confirm_voice.php, user_confirm_regis.php,
 * user_reset_pass.php, show_speakedit_withall.php, update_speak_confirm.php,
 * confirm_speak.php, show_logedit_dispute_withall.php,
 * resolve_logedit_dispute.php, get_user_activity_log.php) แต่ใช้ username
 * ของผู้ดำเนินการจาก session เสมอ (ไม่รับจาก client) กันการปลอมตัว
 */

require_once 'member_session.php';
require_once 'db_connect.php';
require_once 'create_folder.php';

header('Content-Type: application/json; charset=utf-8');

// endpoint นี้เป็น AJAX ล้วนๆ ที่ถูกเรียกด้วย fetch() เสมอ — ต้องตอบ JSON เสมอ
// แม้ตอน auth ล้มเหลว (ไม่ใช่ header('Location: ...') แบบ member_require_login()
// ซึ่งออกแบบไว้สำหรับหน้า HTML ที่โหลดตรงๆ ในเบราว์เซอร์ ไม่ใช่ fetch())
if (!member_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'กรุณาเข้าสู่ระบบก่อน'], JSON_UNESCAPED_UNICODE);
    exit;
}

$db = new Database();
$conn = $db->getConnection();

if (!member_is_admin($conn)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'ต้องเป็นผู้ดูแลระบบเท่านั้น'], JSON_UNESCAPED_UNICODE);
    exit;
}

$me = member_current();
$adminUsername = $me['username'];
$adminEmail = $me['email'] ?? $adminUsername;
$action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
$limit = 50;

function admin_log_activity(PDO $conn, string $actorEmail, string $activity): void
{
    $stmt = $conn->prepare('INSERT INTO user_activity_log (user_email, activity) VALUES (:email, :activity)');
    $stmt->bindValue(':email', $actorEmail, PDO::PARAM_STR);
    $stmt->bindValue(':activity', $activity, PDO::PARAM_STR);
    $stmt->execute();
}

try {
    switch ($action) {

        // ===================== สมาชิก/สิทธิ์ =====================

        case 'users_list': {
            $filter = isset($_GET['filter']) ? (string) $_GET['filter'] : 'ชื่อทั้งหมด';
            $searchText = isset($_GET['search']) ? (string) $_GET['search'] : '';
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $conditions = [];
            if ($filter === 'Admin') {
                $conditions[] = 'level_access = 1';
            } elseif ($filter === 'ผู้มีสิทธิ์ยืนยันเสียงอ่าน') {
                $conditions[] = 'permission_voice = 1';
            } elseif ($filter === 'รอการยืนยัน') {
                $conditions[] = 'active = 0';
            }
            if ($searchText !== '') {
                $conditions[] = '(username LIKE :searchText OR firstName LIKE :searchText)';
            }

            $sql = 'SELECT username, firstName, lastName, email, active, level_access, permission_voice, reg_date FROM users';
            if (!empty($conditions)) {
                $sql .= ' WHERE ' . implode(' AND ', $conditions);
            }
            $sql .= ' ORDER BY active, reg_date DESC LIMIT :limit OFFSET :offset';

            $stmt = $conn->prepare($sql);
            if ($searchText !== '') {
                $stmt->bindValue(':searchText', '%' . $searchText . '%', PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'users_summary': {
            $total = (int) $conn->query('SELECT COUNT(*) AS n FROM users')->fetch(PDO::FETCH_ASSOC)['n'];
            $pending = (int) $conn->query('SELECT COUNT(*) AS n FROM users WHERE active = 0')->fetch(PDO::FETCH_ASSOC)['n'];
            $admins = (int) $conn->query('SELECT COUNT(*) AS n FROM users WHERE level_access = 1')->fetch(PDO::FETCH_ASSOC)['n'];
            echo json_encode(['success' => true, 'data' => ['total' => $total, 'pending' => $pending, 'admins' => $admins]], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'set_admin':
        case 'set_voice_permission':
        case 'confirm_registration':
        case 'reset_password': {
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

            $targetUsername = trim((string) ($_POST['username'] ?? ''));
            if ($targetUsername === '') {
                echo json_encode(['success' => false, 'message' => 'กรุณาระบุผู้ใช้งาน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $stmtFind = $conn->prepare('SELECT username, email FROM users WHERE username = :username LIMIT 1');
            $stmtFind->bindValue(':username', $targetUsername, PDO::PARAM_STR);
            $stmtFind->execute();
            $target = $stmtFind->fetch(PDO::FETCH_ASSOC);
            if (!$target) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบผู้ใช้งานนี้'], JSON_UNESCAPED_UNICODE);
                break;
            }

            if ($action === 'set_admin') {
                $grant = ($_POST['grant'] ?? '1') === '1';
                // เทียบแบบไม่สนตัวพิมพ์เล็ก-ใหญ่ ให้ตรงกับ collation ของ MySQL
                // (utf8mb4_general_ci เทียบ username แบบไม่สนตัวพิมพ์) — เทียบ
                // แบบ === เฉยๆ จะหลีกเลี่ยงการ์ดนี้ได้ด้วยการส่ง username ที่สะกด
                // ต่างแค่ตัวพิมพ์ ทั้งที่ UPDATE จริงจะยังจับคู่แถวเดียวกัน
                if (!$grant && strcasecmp($target['username'], $adminUsername) === 0) {
                    echo json_encode(['success' => false, 'message' => 'ไม่สามารถยกเลิกสิทธิ์ Admin ของตัวเองได้'], JSON_UNESCAPED_UNICODE);
                    break;
                }
                $level = $grant ? 1 : 2;
                $stmt = $conn->prepare('UPDATE users SET level_access = :level WHERE username = :username');
                $stmt->bindValue(':level', $level, PDO::PARAM_INT);
                $stmt->bindValue(':username', $targetUsername, PDO::PARAM_STR);
                $stmt->execute();
                admin_log_activity($conn, $adminEmail, "$targetUsername level_access updated to $level by $adminUsername");
                echo json_encode(['success' => true, 'message' => $grant ? 'กำหนดสิทธิ์ Admin สำเร็จ' : 'ยกเลิกสิทธิ์ Admin สำเร็จ'], JSON_UNESCAPED_UNICODE);
            } elseif ($action === 'set_voice_permission') {
                $grant = ($_POST['grant'] ?? '1') === '1';
                $level = $grant ? 1 : 0;
                $stmt = $conn->prepare('UPDATE users SET permission_voice = :level WHERE username = :username');
                $stmt->bindValue(':level', $level, PDO::PARAM_INT);
                $stmt->bindValue(':username', $targetUsername, PDO::PARAM_STR);
                $stmt->execute();
                admin_log_activity($conn, $adminEmail, "$targetUsername permission_voice updated to $level by $adminUsername");
                echo json_encode(['success' => true, 'message' => $grant ? 'กำหนดสิทธิ์ยืนยันเสียงอ่านสำเร็จ' : 'ยกเลิกสิทธิ์ยืนยันเสียงอ่านสำเร็จ'], JSON_UNESCAPED_UNICODE);
            } elseif ($action === 'confirm_registration') {
                $stmt = $conn->prepare('UPDATE users SET active = 1 WHERE username = :username');
                $stmt->bindValue(':username', $targetUsername, PDO::PARAM_STR);
                $stmt->execute();
                admin_log_activity($conn, $adminEmail, "$targetUsername registration confirmed by $adminUsername");
                echo json_encode(['success' => true, 'message' => 'ยืนยันการสมัครสมาชิกสำเร็จ'], JSON_UNESCAPED_UNICODE);
            } else { // reset_password
                $newPassword = (string) ($_POST['new_password'] ?? '');
                if (strlen($newPassword) < 6) {
                    echo json_encode(['success' => false, 'message' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร'], JSON_UNESCAPED_UNICODE);
                    break;
                }
                $hashed = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $conn->prepare('UPDATE users SET password = :password WHERE username = :username');
                $stmt->bindValue(':password', $hashed, PDO::PARAM_STR);
                $stmt->bindValue(':username', $targetUsername, PDO::PARAM_STR);
                $stmt->execute();
                admin_log_activity($conn, $adminEmail, "$targetUsername password reset by $adminUsername");
                echo json_encode(['success' => true, 'message' => 'รีเซ็ตรหัสผ่านสำเร็จ'], JSON_UNESCAPED_UNICODE);
            }
            break;
        }

        // ===================== ยืนยัน/แก้ไขคำอ่านผิด (log_speak) =====================

        case 'speech_admin_list': {
            $opt = isset($_GET['opt']) ? (string) $_GET['opt'] : '0';
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $sql = "SELECT ls.*, CONVERT_TZ(ls.words_dataaddedit, '+00:00', 'Asia/Bangkok') AS words_dataaddedit_local
                    FROM log_speak ls
                    LEFT JOIN log_speak_confirm lsc ON ls.words = lsc.words AND lsc.tripitaka91_user = :admin";
            if ($opt === '0' || $opt === '1') {
                $sql .= ' WHERE ls.speak_suscess = 0 AND lsc.tripitaka91_user IS ' . ($opt === '0' ? 'NULL' : 'NOT NULL');
            } else {
                $sql .= ' WHERE lsc.tripitaka91_user IS ' . ($opt === '0' ? 'NULL' : 'NOT NULL');
                $sql .= ' ORDER BY speak_suscess';
            }
            $sql .= ' LIMIT :limit OFFSET :offset';

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':admin', $adminUsername, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speech_confirm': {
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

            $words = (string) ($_POST['words'] ?? '');
            if ($words === '') {
                echo json_encode(['success' => false, 'message' => 'ไม่พบคำที่ต้องการยืนยัน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();
            try {
                $stmtUpdate = $conn->prepare('UPDATE log_speak SET words_comfirm = words_comfirm + 1 WHERE words = :words');
                $stmtUpdate->bindValue(':words', $words, PDO::PARAM_STR);
                $stmtUpdate->execute();

                if ($stmtUpdate->rowCount() <= 0) {
                    $conn->rollBack();
                    echo json_encode(['success' => false, 'message' => 'ไม่พบคำนี้'], JSON_UNESCAPED_UNICODE);
                    break;
                }

                $stmtInsert = $conn->prepare(
                    'INSERT INTO log_speak_confirm (words, tripitaka91_user, tripitaka91_ip) VALUES (:words, :username, :ip)'
                );
                $stmtInsert->bindValue(':words', $words, PDO::PARAM_STR);
                $stmtInsert->bindValue(':username', $adminUsername, PDO::PARAM_STR);
                $stmtInsert->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? '', PDO::PARAM_STR);
                $stmtInsert->execute();

                $conn->commit();
                echo json_encode(['success' => true, 'message' => 'ยืนยันคำอ่านเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                if ($e->getCode() === '23000') {
                    echo json_encode(['success' => false, 'message' => 'คุณยืนยันคำนี้ไปแล้ว'], JSON_UNESCAPED_UNICODE);
                } else {
                    throw $e;
                }
            }
            break;
        }

        case 'speech_apply': {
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

            $wordsearch = (string) ($_POST['words'] ?? '');
            $bookSpeak = (string) ($_POST['book_speak'] ?? '');
            if ($wordsearch === '') {
                echo json_encode(['success' => false, 'message' => 'คุณยังไม่ป้อนคำที่ต้องการยืนยัน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();

            $stmtUpdateLog = $conn->prepare('UPDATE log_speak SET speak_suscess = 1 WHERE words = :wordsearch');
            $stmtUpdateLog->bindParam(':wordsearch', $wordsearch, PDO::PARAM_STR);
            $stmtUpdateLog->execute();

            $searchTerm = '%' . $wordsearch . '%';

            $stmtDict = $conn->prepare('SELECT * FROM tripitaka91_dict WHERE buddic_detail LIKE :w OR buddic_word LIKE :w');
            $stmtDict->bindParam(':w', $searchTerm, PDO::PARAM_STR);
            $stmtDict->execute();
            foreach ($stmtDict->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $name = preg_replace('/\s+/', '', $row['buddic_word']);
                $path = 'sounds/dict/dict_' . $name . '.mp3';
                if (file_exists($path) && is_file($path)) {
                    unlink($path);
                }
            }

            $stmtDictBt = $conn->prepare('SELECT * FROM tripitaka91_dictbt WHERE buddic_bt_detail LIKE :w OR buddic_bt_word LIKE :w');
            $stmtDictBt->bindParam(':w', $searchTerm, PDO::PARAM_STR);
            $stmtDictBt->execute();
            foreach ($stmtDictBt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $name = preg_replace('/\s+/', '', $row['buddic_bt_word']);
                $path = 'sounds/dict/dict_' . $name . '.mp3';
                if (file_exists($path) && is_file($path)) {
                    unlink($path);
                }
            }

            $stmtTitle = $conn->prepare('SELECT * FROM tripitaka91_91title WHERE tripitaka91_title LIKE :w');
            $stmtTitle->bindValue(':w', $searchTerm, PDO::PARAM_STR);
            $stmtTitle->execute();
            foreach ($stmtTitle->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if ($row['book_speak'] === null) {
                    $newBookSpeak = $bookSpeak;
                } elseif (strpos($row['book_speak'], $bookSpeak) === false) {
                    $newBookSpeak = $row['book_speak'] . ', ' . $bookSpeak;
                } else {
                    continue;
                }

                $stmtUpd = $conn->prepare('UPDATE tripitaka91_91title SET book_speak = :new WHERE tripitaka91_title = :title');
                $stmtUpd->bindParam(':new', $newBookSpeak, PDO::PARAM_STR);
                $stmtUpd->bindParam(':title', $row['tripitaka91_title'], PDO::PARAM_STR);
                $stmtUpd->execute();

                $folderPath = 'sounds/title_' . str_replace('.', '', $row['tripitaka91_code']);
                if (file_exists($folderPath) && is_dir($folderPath)) {
                    foreach (glob($folderPath . '/*.mp3') as $file) {
                        if (is_file($file)) {
                            unlink($file);
                        }
                    }
                }
            }

            $stmtTri = $conn->prepare('SELECT book_id, book_pages, book_lines FROM tripitaka91_91book_line WHERE book_detail LIKE :w');
            $stmtTri->bindValue(':w', $searchTerm, PDO::PARAM_STR);
            $stmtTri->execute();
            $folderCreator = new FolderCreator();
            foreach ($stmtTri->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $stmtCheck = $conn->prepare(
                    'SELECT book_speak FROM log_speak_result WHERE book_id = :b AND book_pages = :p AND book_lines = :l FOR UPDATE'
                );
                $stmtCheck->bindParam(':b', $row['book_id'], PDO::PARAM_INT);
                $stmtCheck->bindParam(':p', $row['book_pages'], PDO::PARAM_INT);
                $stmtCheck->bindParam(':l', $row['book_lines'], PDO::PARAM_INT);
                $stmtCheck->execute();
                $existing = $stmtCheck->fetch(PDO::FETCH_ASSOC);

                if ($existing) {
                    if (strpos($existing['book_speak'], $bookSpeak) === false) {
                        $newBookSpeak = $existing['book_speak'] . ', ' . $bookSpeak;
                        $stmtUpd = $conn->prepare(
                            'UPDATE log_speak_result SET book_speak = :new WHERE book_id = :b AND book_pages = :p AND book_lines = :l'
                        );
                        $stmtUpd->bindParam(':new', $newBookSpeak, PDO::PARAM_STR);
                        $stmtUpd->bindParam(':b', $row['book_id'], PDO::PARAM_INT);
                        $stmtUpd->bindParam(':p', $row['book_pages'], PDO::PARAM_INT);
                        $stmtUpd->bindParam(':l', $row['book_lines'], PDO::PARAM_INT);
                        $stmtUpd->execute();
                    } else {
                        continue;
                    }
                } else {
                    $stmtIns = $conn->prepare(
                        'INSERT INTO log_speak_result (book_id, book_pages, book_lines, book_speak) VALUES (:b, :p, :l, :s)'
                    );
                    $stmtIns->bindParam(':b', $row['book_id'], PDO::PARAM_INT);
                    $stmtIns->bindParam(':p', $row['book_pages'], PDO::PARAM_INT);
                    $stmtIns->bindParam(':l', $row['book_lines'], PDO::PARAM_INT);
                    $stmtIns->bindParam(':s', $bookSpeak, PDO::PARAM_STR);
                    $stmtIns->execute();
                }

                foreach (['sounds/books_', 'sounds/search_'] as $prefix) {
                    $folder = $prefix . $row['book_id'] . '/pages_' . $row['book_pages'];
                    if (file_exists($folder) && is_dir($folder)) {
                        $folderCreator->deleteMp3Files($folder);
                    }
                }
            }

            $conn->commit();
            admin_log_activity($conn, $adminEmail, "speak word \"$wordsearch\" applied by $adminUsername");
            echo json_encode(['success' => true, 'message' => 'บันทึกข้อมูลสำเร็จ'], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== ข้อโต้แย้งคำผิด-คำถูก (log_edit_dispute) =====================

        case 'dispute_list': {
            $opt = isset($_GET['opt']) ? (string) $_GET['opt'] : '0';
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $conn->exec('SET SESSION group_concat_max_len = 20000');

            $sql = "SELECT d.tripitaka91_book, d.tripitaka91_page, d.tripitaka91_page_sub, d.tripitaka91_line,
                        GROUP_CONCAT(DISTINCT d.tripitaka91_user) AS users,
                        GROUP_CONCAT(d.tripitaka91_comment SEPARATOR ' || ') AS comments,
                        COUNT(*) AS dispute_count,
                        MAX(d.tripitaka91_dateadd) AS dateadd,
                        bl.book_detail AS current_book_detail
                    FROM log_edit_dispute d
                    LEFT JOIN tripitaka91_91book_line bl ON bl.book_id = d.tripitaka91_book
                        AND bl.book_pages = d.tripitaka91_page
                        AND bl.book_pages_sub = d.tripitaka91_page_sub
                        AND bl.book_lines = d.tripitaka91_line";
            $sql .= $opt === '0' ? ' WHERE d.status = 0' : ' WHERE d.status IN (1, 2)';
            $sql .= ' GROUP BY d.tripitaka91_book, d.tripitaka91_page, d.tripitaka91_page_sub, d.tripitaka91_line
                      ORDER BY MAX(d.tripitaka91_dateadd) DESC
                      LIMIT :limit OFFSET :offset';

            $stmt = $conn->prepare($sql);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'dispute_resolve': {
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

            $bookid = (int) ($_POST['book'] ?? 0);
            $bookpage = (int) ($_POST['page'] ?? 0);
            $pagesub = (string) ($_POST['page_sub'] ?? '');
            $bookline = (int) ($_POST['line'] ?? 0);
            $resolveAction = (string) ($_POST['resolve_action'] ?? '');

            if ($bookid <= 0 || $bookpage <= 0 || $bookline <= 0 || ($resolveAction !== 'revert' && $resolveAction !== 'reject')) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลที่ส่งมา หรือ action ไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();

            if ($resolveAction === 'reject') {
                $stmt = $conn->prepare(
                    'UPDATE log_edit_dispute SET status = 2, resolved_by = :username, resolved_at = NOW()
                     WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l AND status = 0'
                );
                $stmt->bindValue(':username', $adminUsername, PDO::PARAM_STR);
                $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
                $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
                $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
                $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
                $stmt->execute();

                $conn->commit();
                admin_log_activity($conn, $adminEmail, "dispute book=$bookid page=$bookpage line=$bookline rejected by $adminUsername");
                echo json_encode(['success' => true, 'message' => 'ปฏิเสธข้อโต้แย้งเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
                break;
            }

            // action === 'revert'
            $stmtHistory = $conn->prepare(
                'SELECT id, book_detail_before, book_detail_old_before FROM log_edit_history
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l
                 AND reverted_at IS NULL ORDER BY applied_at DESC LIMIT 1'
            );
            $stmtHistory->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmtHistory->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmtHistory->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmtHistory->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmtHistory->execute();
            $historyRow = $stmtHistory->fetch(PDO::FETCH_ASSOC);

            if (!$historyRow) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลย้อนกลับสำหรับบรรทัดนี้ กรุณาตรวจสอบและแก้ไขด้วยตนเอง'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $historyId = $historyRow['id'];

            $stmt = $conn->prepare(
                'UPDATE tripitaka91_91book_line SET book_detail = :detail, book_detail_old = :detailOld
                 WHERE book_id = :b AND book_pages = :p AND book_pages_sub = :ps AND book_lines = :l'
            );
            $stmt->bindValue(':detail', $historyRow['book_detail_before'], PDO::PARAM_STR);
            $stmt->bindValue(':detailOld', $historyRow['book_detail_old_before'], PDO::PARAM_STR);
            $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $conn->prepare('UPDATE log_edit_history SET reverted_at = NOW(), reverted_by = :username WHERE id = :id');
            $stmt->bindValue(':username', $adminUsername, PDO::PARAM_STR);
            $stmt->bindValue(':id', $historyId, PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $conn->prepare(
                'UPDATE log_edit SET book_suscess = 0, book_confirm = 0
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l'
            );
            $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $conn->prepare(
                'DELETE FROM log_edit_confirm
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l'
            );
            $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmt->execute();

            $stmt = $conn->prepare(
                'UPDATE log_edit_dispute SET status = 1, resolved_by = :username, resolved_at = NOW(), history_id = :historyId
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l AND status = 0'
            );
            $stmt->bindValue(':username', $adminUsername, PDO::PARAM_STR);
            $stmt->bindValue(':historyId', $historyId, PDO::PARAM_INT);
            $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmt->execute();

            $conn->commit();
            admin_log_activity($conn, $adminEmail, "dispute book=$bookid page=$bookpage line=$bookline reverted by $adminUsername");
            echo json_encode(['success' => true, 'message' => 'ย้อนกลับข้อมูลเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== Log กิจกรรมแอดมิน =====================

        case 'activity_log_list': {
            $page = isset($_GET['page']) && (int) $_GET['page'] > 0 ? (int) $_GET['page'] : 1;
            $offset = ($page - 1) * $limit;

            $stmt = $conn->prepare('SELECT * FROM user_activity_log ORDER BY timestamp DESC LIMIT :limit OFFSET :offset');
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode(['success' => true, 'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)], JSON_UNESCAPED_UNICODE);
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
