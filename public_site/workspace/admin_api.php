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
require_once 'log_edit_classifier.php';
require_once 'log_edit_bulk_apply.php';
require_once 'log_edit_llm_review.php';
require_once 'speech_bulk_apply.php';
require_once 'log_speak_llm_review.php';
require_once 'editorial_workflow.php';
require_once 'speech_report_list.php';
require_once 'web_list_page.php';
require_once 'user_permissions.php';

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
editorial_set_actor($conn, $adminUsername);
$conn->exec("SET @tri91_origin='web_admin'");
$adminEmail = $me['email'] ?? $adminUsername;
$action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
$limit = WEB_LIST_PAGE_SIZE;
$listPage = max(1, (int) ($_GET['page'] ?? 1));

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
            $conditions = [];
            if ($filter === 'Admin') {
                $conditions[] = 'level_access = 1';
            } elseif ($filter === 'ผู้มีสิทธิ์ยืนยันเสียงอ่าน') {
                $conditions[] = 'permission_voice = 1';
            } elseif ($filter === 'ผู้มีสิทธิ์ยืนยันคำผิด-คำถูก') {
                $conditions[] = 'permission_logedit = 1';
            } elseif ($filter === 'รอการยืนยัน') {
                $conditions[] = 'active = 0';
            }
            if ($searchText !== '') {
                $conditions[] = '(username LIKE :searchUsername OR firstName LIKE :searchName)';
            }

            $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
            $sql = 'SELECT username, firstName, lastName, email, active, level_access, permission_voice, permission_logedit, reg_date FROM users' . $where;
            $params = $searchText === '' ? [] : ['searchUsername' => "%$searchText%", 'searchName' => "%$searchText%"];
            $order = web_list_order($_GET, [
                'username' => 'username', 'name' => ['firstName', 'lastName'], 'email' => 'email',
                'status' => 'active', 'permissions' => ['level_access', 'permission_voice', 'permission_logedit'],
            ], 'active, reg_date DESC, username');
            $result = web_list_page($conn, $sql, $order, $params, $listPage);
            echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE);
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
        case 'set_logedit_permission':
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
                echo json_encode(tri91_set_admin($conn, $target['username'], $grant, $adminEmail, $adminUsername), JSON_UNESCAPED_UNICODE);
            } elseif ($action === 'set_voice_permission' || $action === 'set_logedit_permission') {
                $kind = $action === 'set_voice_permission' ? 'voice' : 'logedit';
                $grant = ($_POST['grant'] ?? '1') === '1';
                echo json_encode(tri91_set_permission($conn, $target['username'], $kind, $grant, $adminEmail, $adminUsername), JSON_UNESCAPED_UNICODE);
            } elseif ($action === 'confirm_registration') {
                echo json_encode(tri91_confirm_registration($conn, $target['username'], $adminEmail, $adminUsername), JSON_UNESCAPED_UNICODE);
            } else { // reset_password
                $newPassword = (string) ($_POST['new_password'] ?? '');
                echo json_encode(tri91_reset_password($conn, $target['username'], $newPassword, $adminEmail, $adminUsername), JSON_UNESCAPED_UNICODE);
            }
            break;
        }

        // ===================== ยืนยัน/แก้ไขคำอ่านผิด (log_speak) =====================

        case 'speech_admin_list': {
            $opt = isset($_GET['opt']) ? (string) $_GET['opt'] : '0';
            $status = in_array($opt, ['0', '1'], true) ? 'pending' : 'all';
            $sort = array_intersect_key($_GET, ['sort' => true, 'direction' => true]);
            $result = speech_report_page($conn, $listPage, $limit, $sort, $status, $opt !== '0', $adminUsername, true);
            echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE);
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

        case 'review_expert_role': {
            require_once __DIR__.'/review_flag.php';
            if (!review_ready($conn)) {
                echo json_encode(editorial_result(false,'ระบบตรวจชำระยังติดตั้งไม่ครบ'));
                break;
            }
            $csrf = $_POST['csrf_token'] ?? null;
            $mode = $_POST['mode'] ?? '';
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($csrf) || !member_csrf_check($csrf)
                || !in_array($mode, ['list','grant','revoke'], true)) {
                http_response_code(403);
                echo json_encode(editorial_result(false, 'กรุณาเปิดหน้าใหม่'));
                break;
            }
            if ($mode !== 'list') {
                $lookup = $conn->prepare('SELECT username FROM users WHERE username=? AND (active=1 OR ?=1)');
                $lookup->execute([trim((string)($_POST['account'] ?? '')), (int)($mode==='revoke')]);
                $account = $lookup->fetchColumn();
                if (!$account) {
                    echo json_encode(editorial_result(false, 'ไม่พบบัญชีที่ระบุ'));
                    break;
                }
                $specialty=trim((string)($_POST['specialty']??''));
                $expiry=trim((string)($_POST['expiry']??''));
                $date=DateTimeImmutable::createFromFormat('!Y-m-d',$expiry);
                if ($mode==='grant' && (mb_strlen($specialty,'UTF-8')>150 ||
                    ($expiry!=='' && (!$date || $date->format('Y-m-d')!==$expiry || $date<new DateTimeImmutable('today'))))) {
                    echo json_encode(editorial_result(false,'ตรวจสอบสาขาและวันสิ้นสุดสิทธิ์'));
                    break;
                }
                $conn->beginTransaction();
                if ($mode==='grant') {
                    $conn->prepare('INSERT INTO review_expert(actor,specialty,appointed_by,expires_at) VALUES(?,?,?,?)
                        ON DUPLICATE KEY UPDATE specialty=VALUES(specialty),appointed_by=VALUES(appointed_by),
                        expires_at=VALUES(expires_at),active=1,appointed_at=NOW()')
                        ->execute([$account,$specialty,$adminUsername,$expiry===''?null:$expiry.' 23:59:59']);
                } else {
                    $conn->prepare('UPDATE review_expert SET active=0 WHERE actor=?')->execute([$account]);
                }
                admin_log_activity($conn, $adminEmail, "Review expert role $mode for $account");
                $conn->commit();
            }
            echo json_encode(['success'=>true,'accounts'=>$conn->query("SELECT CONCAT_WS(' · ',actor,NULLIF(specialty,''),DATE(expires_at)) FROM review_expert WHERE active=1 AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY actor")
                ->fetchAll(PDO::FETCH_COLUMN)], JSON_UNESCAPED_UNICODE);
            break;
        }
        case 'editorial_text_detail': {
            $position = le_proposal_position($_GET);
            $detail = $position ? le_proposal_detail($conn, $position) : null;
            if (!$detail) {
                echo json_encode(editorial_result(false, 'ไม่พบคำแก้ที่รอตรวจในตำแหน่งนี้'), JSON_UNESCAPED_UNICODE);
                break;
            }
            $readings = editorial_readings($conn);
            foreach ($detail['proposals'] as $proposal) {
                $detail['audio_impact'][] = editorial_audio_impact($detail['current_text'], $proposal,
                    $readings, array_column($detail['reports'], 'tripitaka91_wordcorrect'));
            }
            echo json_encode(['success' => true, 'data' => $detail], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            break;
        }

        case 'editorial_text_apply':
        case 'editorial_audio_review_done':
        case 'editorial_speech_resolve': {
            $csrf = $_POST['csrf_token'] ?? null;
            if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($csrf) || !member_csrf_check($csrf)) {
                http_response_code(403);
                echo json_encode(editorial_result(false, 'เซสชันหมดอายุ กรุณาโหลดหน้าใหม่'), JSON_UNESCAPED_UNICODE);
                break;
            }
            if ($action === 'editorial_text_apply') {
                $result = editorial_apply_text($conn, $_POST, $adminUsername);
            } elseif ($action === 'editorial_speech_resolve') {
                $result = editorial_resolve_speech($conn, (int) ($_POST['id'] ?? 0), (string) ($_POST['decision'] ?? ''), $adminUsername);
            } else {
                $note = trim((string) ($_POST['note'] ?? ''));
                if ($note === '' || mb_strlen($note, 'UTF-8') > 2000) {
                    echo json_encode(editorial_result(false, 'ระบุผลตรวจเสียงไม่เกิน 2,000 อักขระ'), JSON_UNESCAPED_UNICODE);
                    break;
                }
                $passed = ($_POST['result'] ?? '') === 'passed' ? 1 : 0;
                $stmt = $conn->prepare('UPDATE log_edit_audio_review q JOIN log_edit_history h ON h.id=q.history_id
                    SET q.reviewed_at=IF(?=1, NOW(), NULL), q.reviewed_by=?, q.review_note=?
                    WHERE q.history_id=? AND q.reviewed_at IS NULL AND h.reverted_at IS NULL');
                $stmt->execute([$passed, $adminUsername, $note, (int) ($_POST['id'] ?? 0)]);
                $result = editorial_result($stmt->rowCount() === 1, $stmt->rowCount() === 1 ? 'บันทึกผลตรวจเสียงแล้ว' : 'รายการนี้ผ่านการตรวจหรือถูกย้อนแล้ว');
            }
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'editorial_audio_review_list': {
            $sql = 'SELECT h.id, h.tripitaka91_book AS book, h.tripitaka91_page AS page,
                h.tripitaka91_page_sub AS page_sub, h.tripitaka91_line AS line,
                h.book_detail_before AS before_text, h.book_detail_after AS after_text, q.review_note, h.applied_at,
                (SELECT GROUP_CONCAT(DISTINCT l.tripitaka91_wordcorrect) FROM log_edit l
                 WHERE l.tripitaka91_book=h.tripitaka91_book AND l.tripitaka91_page=h.tripitaka91_page
                 AND l.tripitaka91_page_sub=h.tripitaka91_page_sub AND l.tripitaka91_line=h.tripitaka91_line) AS reported
                FROM log_edit_audio_review q JOIN log_edit_history h ON h.id=q.history_id
                WHERE q.reviewed_at IS NULL AND h.reverted_at IS NULL';
            $order = web_list_order($_GET, [
                'position' => web_line_order('h.tripitaka91_'),
                'date' => 'h.applied_at', 'status' => '(q.review_note IS NOT NULL)',
            ], '(q.review_note IS NOT NULL), h.applied_at DESC, h.id DESC');
            $result = web_list_page($conn, $sql, $order, [], $listPage);
            $readings = $result['data'] ? editorial_readings($conn) : [];
            foreach ($result['data'] as $i => $row) {
                $result['data'][$i]['impact'] = editorial_audio_impact($row['before_text'], $row['after_text'], $readings, [$row['reported']]);
            }
            echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            break;
        }

        case 'editorial_speech_disputes': {
            $sql = 'SELECT d.*, h.reading_before, h.applied_before FROM log_speak_dispute d
                LEFT JOIN log_speak_history h ON h.id=d.history_id WHERE d.resolved_at IS NULL';
            $order = web_list_order($_GET, [
                'word' => 'd.words', 'reading' => 'd.reading', 'reporter' => 'd.username', 'date' => 'd.created_at',
            ], 'd.id');
            $result = web_list_page($conn, $sql, $order, [], $listPage);
            echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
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

            $outcome = sp_apply_one($conn, $wordsearch, $bookSpeak);
            if (!$outcome['ok']) {
                echo json_encode(['success' => false, 'message' => $outcome['message']], JSON_UNESCAPED_UNICODE);
                break;
            }

            $message = 'บันทึกข้อมูลสำเร็จ';
            if ($outcome['skipped_too_long'] > 0) {
                $message .= " (ข้าม {$outcome['skipped_too_long']} ตำแหน่งเพราะคำอ่านสะสมยาวเกิน 255 ตัวอักษร)";
            }
            admin_log_activity($conn, $adminEmail, "speak word \"$wordsearch\" applied by $adminUsername");
            echo json_encode(['success' => true, 'message' => $message], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speech_confirm_bulk': {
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

            $words = isset($_POST['words']) && is_array($_POST['words']) ? $_POST['words'] : [];
            $words = array_slice(array_values(array_unique(array_map('strval', $words))), 0, 200);
            if (count($words) === 0) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบคำที่ต้องการยืนยัน'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $confirmed = 0;
            $alreadyConfirmed = 0;
            $notFound = 0;

            foreach ($words as $w) {
                if ($w === '') {
                    continue;
                }
                try {
                    $conn->beginTransaction();

                    $stmtUpdate = $conn->prepare('UPDATE log_speak SET words_comfirm = words_comfirm + 1 WHERE words = :words');
                    $stmtUpdate->bindValue(':words', $w, PDO::PARAM_STR);
                    $stmtUpdate->execute();

                    if ($stmtUpdate->rowCount() <= 0) {
                        $conn->rollBack();
                        $notFound++;
                        continue;
                    }

                    $stmtInsert = $conn->prepare(
                        'INSERT INTO log_speak_confirm (words, tripitaka91_user, tripitaka91_ip) VALUES (:words, :username, :ip)'
                    );
                    $stmtInsert->bindValue(':words', $w, PDO::PARAM_STR);
                    $stmtInsert->bindValue(':username', $adminUsername, PDO::PARAM_STR);
                    $stmtInsert->bindValue(':ip', $_SERVER['REMOTE_ADDR'] ?? '', PDO::PARAM_STR);
                    $stmtInsert->execute();

                    $conn->commit();
                    $confirmed++;
                } catch (PDOException $e) {
                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }
                    if ($e->getCode() === '23000') {
                        $alreadyConfirmed++;
                    } else {
                        throw $e;
                    }
                }
            }

            admin_log_activity($conn, $adminEmail, 'speak bulk confirm: ' . $confirmed . ' words by ' . $adminUsername);
            echo json_encode([
                'success' => true,
                'message' => "ยืนยันแล้ว {$confirmed} คำ (ยืนยันซ้ำ {$alreadyConfirmed}, ไม่พบ {$notFound})",
                'confirmed' => $confirmed,
                'already_confirmed' => $alreadyConfirmed,
                'not_found' => $notFound,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speech_apply_bulk': {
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

            $words = isset($_POST['words']) && is_array($_POST['words']) ? $_POST['words'] : [];
            $words = array_slice(array_values(array_unique(array_map('strval', $words))), 0, 100);
            if (count($words) === 0) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบคำที่ต้องการใช้งานจริง'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $results = sp_apply_bulk($conn, $words);

            $message = "ใช้งานจริงแล้ว {$results['applied']} คำ (ล้มเหลว {$results['failed']}, ไม่พบ {$results['not_found']})";
            if ($results['skipped_too_long_total'] > 0) {
                $message .= " — ข้าม {$results['skipped_too_long_total']} ตำแหน่งเพราะคำอ่านสะสมยาวเกิน 255 ตัวอักษร";
            }

            admin_log_activity(
                $conn,
                $adminEmail,
                "speak bulk apply: {$results['applied']} words by {$adminUsername}"
            );
            echo json_encode([
                'success' => true,
                'message' => $message,
                'results' => $results,
            ], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== ข้อโต้แย้งคำผิด-คำถูก (log_edit_dispute) =====================

        case 'dispute_list': {
            $opt = isset($_GET['opt']) ? (string) $_GET['opt'] : '0';

            $conn->exec('SET SESSION group_concat_max_len = 20000');

            $sql = "SELECT d.tripitaka91_book, d.tripitaka91_page, d.tripitaka91_page_sub, d.tripitaka91_line,
                        GROUP_CONCAT(DISTINCT d.tripitaka91_user ORDER BY d.tripitaka91_user) AS users,
                        GROUP_CONCAT(d.tripitaka91_comment ORDER BY d.tripitaka91_dateadd, d.tripitaka91_user SEPARATOR ' || ') AS comments,
                        COUNT(*) AS dispute_count,
                        MAX(d.tripitaka91_dateadd) AS dateadd,
                        MAX(bl.book_detail) AS current_book_detail
                    FROM log_edit_dispute d
                    LEFT JOIN tripitaka91_91book_line bl ON bl.book_id = d.tripitaka91_book
                        AND bl.book_pages = d.tripitaka91_page
                        AND bl.book_pages_sub = d.tripitaka91_page_sub
                        AND bl.book_lines = d.tripitaka91_line";
            $sql .= $opt === '0' ? ' WHERE d.status = 0' : ' WHERE d.status IN (1, 2)';
            $sql .= ' GROUP BY d.tripitaka91_book, d.tripitaka91_page, d.tripitaka91_page_sub, d.tripitaka91_line';
            $location = web_line_order('d.tripitaka91_');
            $order = web_list_order($_GET, [
                'position' => $location, 'reporter' => 'users', 'note' => 'comments',
                'text' => 'current_book_detail', 'date' => 'dateadd',
            ], 'dateadd DESC, ' . implode(', ', $location));
            echo json_encode(['success' => true] + web_list_page($conn, $sql, $order, [], $listPage), JSON_UNESCAPED_UNICODE);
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
                'SELECT id, book_detail_before, book_detail_old_before, book_detail_after FROM log_edit_history
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l
                 AND reverted_at IS NULL ORDER BY applied_at DESC, id DESC LIMIT 1 FOR UPDATE'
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
                 WHERE book_id = :b AND book_pages = :p AND book_pages_sub = :ps AND book_lines = :l
                 AND BINARY book_detail = BINARY :expected'
            );
            $stmt->bindValue(':detail', $historyRow['book_detail_before'], PDO::PARAM_STR);
            $stmt->bindValue(':detailOld', $historyRow['book_detail_old_before'], PDO::PARAM_STR);
            $stmt->bindValue(':expected', $historyRow['book_detail_after'], PDO::PARAM_STR);
            $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() !== 1) {
                $conn->rollBack();
                echo json_encode(editorial_result(false, 'ตัวบทปัจจุบันไม่ตรงกับประวัติที่เลือก กรุณาโหลดใหม่'), JSON_UNESCAPED_UNICODE);
                break;
            }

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

        // ===================== ตรวจสอบรายการที่สมาชิกปักหมุดว่าไม่ตรง (log_edit_invalid_flag) =====================

        case 'review_recompute_all': {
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

            $counts = le_recompute_all($conn);
            admin_log_activity($conn, $adminEmail, "log_edit bucket recompute run by $adminUsername (" . array_sum($counts) . ' locations)');
            echo json_encode(['success' => true, 'data' => $counts], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== bulk-apply กลุ่มปลอดภัย (auto_apply/manual_fulltext) =====================

        case 'bulk_apply_preview': {
            $descending = ($_GET['sort'] ?? '') === 'position' && ($_GET['direction'] ?? '') === 'desc';
            $result = le_bulk_apply_preview($conn, $listPage, $descending);
            echo json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'bulk_apply_execute': {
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

            $result = le_bulk_apply_execute($conn, $adminUsername);
            $summary = "bulk auto-apply run by $adminUsername: {$result['applied']['auto_apply']} auto_apply + "
                . "{$result['applied']['manual_fulltext']} manual_fulltext applied, {$result['skipped_count']} skipped";
            admin_log_activity($conn, $adminEmail, $summary);
            echo json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== ผลตรวจสอบ AI (log_edit_llm_verdict, อ่านอย่างเดียว) =====================

        case 'llm_review_summary': {
            $result = le_llm_review_summary($conn, $limit, $listPage, $_GET);
            echo json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ============== ผลตรวจสอบ AI คำอ่านออกเสียง (log_speak_llm_verdict) ==============
        // ต่างจาก llm_review_summary ด้านบน: หน้านี้ "เขียน" ได้ (apply ok +
        // เคลียร์คิว needs_fix/uncertain) เพราะ LLM เป็นคน "แต่ง" คำอ่านใหม่
        // เองด้วย ไม่ใช่แค่ตัดสินของที่คนแจ้งไว้แล้ว -- ดู LOG_SPEAK_LLM_REVIEW.md

        case 'speak_llm_review_summary': {
            $result = sl_llm_review_summary($conn, $limit, $listPage, $_GET);
            echo json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speak_llm_apply_ok': {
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

            $result = sl_apply_ok_verdicts($conn, $adminUsername, 300);
            admin_log_activity(
                $conn,
                $adminEmail,
                "speak LLM apply-ok batch: {$result['applied']} applied, {$result['skipped']} skipped, {$result['failed']} failed by {$adminUsername}"
            );
            echo json_encode(['success' => true, 'data' => $result], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'speak_llm_resolve': {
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
            $resolveAction = (string) ($_POST['resolve_action'] ?? '');
            $customWordsSpeak = isset($_POST['words_speak']) ? (string) $_POST['words_speak'] : null;

            $outcome = sl_resolve_verdict($conn, $words, $resolveAction, $customWordsSpeak, $adminUsername);
            if ($outcome['ok']) {
                admin_log_activity($conn, $adminEmail, "speak LLM resolve \"$words\" ($resolveAction) by $adminUsername");
            }
            echo json_encode(['success' => $outcome['ok'], 'message' => $outcome['message']], JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'review_flags_list': {
            $opt = isset($_GET['opt']) ? (string) $_GET['opt'] : '0';

            $conn->exec('SET SESSION group_concat_max_len = 20000');

            $sql = "SELECT f.tripitaka91_book, f.tripitaka91_page, f.tripitaka91_page_sub, f.tripitaka91_line,
                        GROUP_CONCAT(DISTINCT f.tripitaka91_user ORDER BY f.tripitaka91_user) AS users,
                        GROUP_CONCAT(f.reason ORDER BY f.tripitaka91_dateadd, f.tripitaka91_user SEPARATOR ' || ') AS reasons,
                        MAX(f.bucket_at_flag_time) AS bucket_at_flag_time,
                        COUNT(*) AS flag_count,
                        MAX(f.tripitaka91_dateadd) AS dateadd,
                        MAX(bl.book_detail) AS current_book_detail
                    FROM log_edit_invalid_flag f
                    LEFT JOIN tripitaka91_91book_line bl ON bl.book_id = f.tripitaka91_book
                        AND bl.book_pages = f.tripitaka91_page
                        AND bl.book_pages_sub = f.tripitaka91_page_sub
                        AND bl.book_lines = f.tripitaka91_line";
            $sql .= $opt === '0' ? ' WHERE f.status = 0' : ' WHERE f.status IN (1, 2)';
            $sql .= ' GROUP BY f.tripitaka91_book, f.tripitaka91_page, f.tripitaka91_page_sub, f.tripitaka91_line';
            $location = web_line_order('f.tripitaka91_');
            $order = web_list_order($_GET, [
                'position' => $location, 'reporter' => 'users', 'note' => 'reasons',
                'text' => 'current_book_detail', 'date' => 'dateadd',
            ], 'dateadd DESC, ' . implode(', ', $location));
            echo json_encode(['success' => true] + web_list_page($conn, $sql, $order, [], $listPage), JSON_UNESCAPED_UNICODE);
            break;
        }

        case 'review_flags_resolve': {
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

            if ($bookid <= 0 || $bookpage <= 0 || $bookline <= 0 || ($resolveAction !== 'approve_delete' && $resolveAction !== 'reject')) {
                echo json_encode(['success' => false, 'message' => 'ไม่พบข้อมูลที่ส่งมา หรือ action ไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->beginTransaction();

            if ($resolveAction === 'reject') {
                $stmt = $conn->prepare(
                    'UPDATE log_edit_invalid_flag SET status = 2, resolved_by = :username, resolved_at = NOW()
                     WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l AND status = 0'
                );
                $stmt->bindValue(':username', $adminUsername, PDO::PARAM_STR);
                $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
                $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
                $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
                $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
                $stmt->execute();

                if ($stmt->rowCount() <= 0) {
                    $conn->rollBack();
                    echo json_encode(['success' => false, 'message' => 'ไม่พบการปักหมุดที่รอดำเนินการสำหรับรายการนี้ (อาจมีผู้อื่นดำเนินการไปแล้ว)'], JSON_UNESCAPED_UNICODE);
                    break;
                }

                $conn->commit();
                admin_log_activity($conn, $adminEmail, "invalid flag book=$bookid page=$bookpage line=$bookline rejected by $adminUsername");
                echo json_encode(['success' => true, 'message' => 'ปฏิเสธการปักหมุดเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
                break;
            }

            // action === 'approve_delete' — ลบเฉพาะแถวที่ยังไม่ถูกแก้ไข (book_suscess=0)
            // เท่านั้น ถ้ามีแถวที่ book_suscess=1 อยู่ที่ตำแหน่งนี้ด้วยแสดงว่า bucket
            // ที่ใช้ตัดสินใจตอนปักหมุดล้าหลังไปแล้ว ควรแจ้งเป็น error ไม่ใช่เงียบๆ
            // ข้ามแถวนั้นไป
            $stmtCheckApplied = $conn->prepare(
                'SELECT COUNT(*) AS n FROM log_edit
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l AND book_suscess = 1'
            );
            $stmtCheckApplied->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmtCheckApplied->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmtCheckApplied->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmtCheckApplied->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmtCheckApplied->execute();
            if ((int) $stmtCheckApplied->fetch(PDO::FETCH_ASSOC)['n'] > 0) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'รายการนี้มีการแก้ไขที่ถูกยืนยันไปแล้ว ไม่สามารถลบได้ กรุณาตรวจสอบใหม่'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $stmtDelete = $conn->prepare(
                'DELETE FROM log_edit
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l AND book_suscess = 0'
            );
            $stmtDelete->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmtDelete->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmtDelete->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmtDelete->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmtDelete->execute();
            $deletedCount = $stmtDelete->rowCount();

            $stmt = $conn->prepare(
                'UPDATE log_edit_invalid_flag SET status = 1, resolved_by = :username, resolved_at = NOW()
                 WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps AND tripitaka91_line = :l AND status = 0'
            );
            $stmt->bindValue(':username', $adminUsername, PDO::PARAM_STR);
            $stmt->bindValue(':b', $bookid, PDO::PARAM_INT);
            $stmt->bindValue(':p', $bookpage, PDO::PARAM_INT);
            $stmt->bindValue(':ps', $pagesub, PDO::PARAM_STR);
            $stmt->bindValue(':l', $bookline, PDO::PARAM_INT);
            $stmt->execute();

            if ($stmt->rowCount() <= 0) {
                $conn->rollBack();
                echo json_encode(['success' => false, 'message' => 'ไม่พบการปักหมุดที่รอดำเนินการสำหรับรายการนี้ (อาจมีผู้อื่นดำเนินการไปแล้ว)'], JSON_UNESCAPED_UNICODE);
                break;
            }

            $conn->commit();
            admin_log_activity($conn, $adminEmail, "invalid flag book=$bookid page=$bookpage line=$bookline approved+deleted ($deletedCount log_edit rows) by $adminUsername");
            echo json_encode(['success' => true, 'message' => 'ลบรายการที่ไม่ตรงเรียบร้อยแล้ว'], JSON_UNESCAPED_UNICODE);
            break;
        }

        // ===================== Log กิจกรรมแอดมิน =====================

        case 'activity_log_list': {
            $sql = 'SELECT timestamp, user_email, activity FROM user_activity_log';
            $order = web_list_order($_GET, [
                'date' => 'timestamp', 'actor' => 'user_email', 'activity' => 'activity',
            ], 'timestamp DESC, user_email, activity');
            $result = web_list_page($conn, $sql, $order, [], $listPage);
            echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE);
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
