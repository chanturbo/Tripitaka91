<?php

require_once __DIR__ . '/log_edit_classifier.php';
require_once __DIR__ . '/log_edit_applied.php';

function le_proposal_queue_page(PDO $conn, int $page, array $input): array
{
    $filters = log_edit_applied_filters($input);
    $where = ['r.book_suscess = 0'];
    $params = [];
    foreach (['book' => 'book', 'page_number' => 'page', 'page_sub' => 'page_sub', 'line' => 'line'] as $field => $column) {
        if ($filters[$field] !== '') {
            $where[] = "r.tripitaka91_$column = :$field";
            $params[$field] = $field === 'page_sub' ? $filters[$field] : (int) $filters[$field];
        }
    }
    $matches = [];
    if ($filters['reporter'] !== '') {
        $matches[] = 'MAX(LOCATE(LOWER(:reporter), LOWER(r.tripitaka91_user))) > 0';
        $params['reporter'] = $filters['reporter'];
    }
    if ($filters['query'] !== '') {
        $matches[] = 'MAX(LOCATE(:query, CONCAT_WS(CHAR(10), r.tripitaka91_wordincorrect,
            r.tripitaka91_wordcorrect, r.tripitaka91_wordcorrectcomment))) > 0';
        $params['query'] = $filters['query'];
    }
    $whereSql = implode(' AND ', $where);
    $having = $matches === [] ? '' : 'HAVING ' . implode(' AND ', $matches);
    $returnStatus = le_proposal_has_bucket($conn)
        ? "MAX(CASE WHEN r.bucket = 'returned_for_revision' THEN 1 ELSE 0 END)" : '0';
    $sql = "SELECT r.tripitaka91_book AS book, r.tripitaka91_page AS book_page,
                   r.tripitaka91_page_sub AS page_sub, r.tripitaka91_line AS line,
                   GROUP_CONCAT(DISTINCT r.tripitaka91_user ORDER BY r.tripitaka91_user SEPARATOR ', ') AS reporters,
                   GROUP_CONCAT(DISTINCT NULLIF(r.tripitaka91_wordincorrect, '') ORDER BY r.tripitaka91_wordincorrect SEPARATOR ', ') AS incorrect,
                   GROUP_CONCAT(DISTINCT NULLIF(r.tripitaka91_wordcorrect, '') ORDER BY r.tripitaka91_wordcorrect SEPARATOR ', ') AS correct,
                   MAX(COALESCE(NULLIF(TRIM(r.book_detail_new), ''), '') <> '') AS has_proposal,
                   $returnStatus AS returned_for_revision,
                   MAX(r.tripitaka91_dateadd) AS reported_at
            FROM log_edit r
            WHERE $whereSql
              AND EXISTS (
                  SELECT 1 FROM tripitaka91_91book_line b
                  WHERE b.book_id = r.tripitaka91_book AND b.book_pages = r.tripitaka91_page
                    AND b.book_pages_sub = r.tripitaka91_page_sub AND b.book_lines = r.tripitaka91_line
                    AND b.book_detail IS NOT NULL AND b.book_detail <> 'LineNull'
              )
              AND NOT EXISTS (
                  SELECT 1 FROM log_edit applied
                  WHERE applied.tripitaka91_book = r.tripitaka91_book AND applied.tripitaka91_page = r.tripitaka91_page
                    AND applied.tripitaka91_page_sub = r.tripitaka91_page_sub AND applied.tripitaka91_line = r.tripitaka91_line
                    AND applied.book_suscess = 1
              )
            GROUP BY r.tripitaka91_book, r.tripitaka91_page, r.tripitaka91_page_sub, r.tripitaka91_line
            $having";
    $sort = $input['sort'] ?? 'reported_at';
    $columns = match ($sort) {
        'position' => ['book', 'book_page', 'page_sub', 'line'],
        'incorrect' => ['incorrect'],
        'correct' => ['correct'],
        'reporters' => ['reporters'],
        'has_proposal' => ['has_proposal'],
        default => ['reported_at'],
    };
    $direction = match ($input['direction'] ?? '') {
        'asc' => 'ASC',
        'desc' => 'DESC',
        default => $columns === ['reported_at'] ? 'DESC' : 'ASC',
    };
    $order = implode(', ', array_map(static fn (string $column): string => "$column $direction", $columns));
    if ($sort !== 'position') {
        $order .= ', book, book_page, page_sub, line';
    }
    return web_list_page($conn, $sql, $order, $params, $page);
}

function le_proposal_position(array $input): ?array
{
    $book = filter_var($input['book'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 91]]);
    $page = filter_var($input['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $line = filter_var($input['line'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $sub = $input['page_sub'] ?? '';
    return $book && $page && $line && is_string($sub) && preg_match('/^[ก-ฮ]?$/uD', $sub) === 1
        ? ['book' => $book, 'page' => $page, 'page_sub' => $sub, 'line' => $line] : null;
}

function le_proposal_detail(PDO $conn, array $position, bool $lock = false): ?array
{
    $suffix = $lock ? ' FOR UPDATE' : '';
    $text = $conn->prepare('SELECT book_detail FROM tripitaka91_91book_line
        WHERE book_id = :book AND book_pages = :page AND book_pages_sub = :page_sub AND book_lines = :line' . $suffix);
    $text->execute($position);
    $lines = $text->fetchAll(PDO::FETCH_COLUMN);
    if (count($lines) !== 1 || !is_string($lines[0]) || $lines[0] === 'LineNull') {
        return null;
    }
    $bucketColumn = le_proposal_has_bucket($conn) ? ', bucket' : '';
    $reports = $conn->prepare('SELECT tripitaka91_user, tripitaka91_wordincorrect, tripitaka91_wordcorrect,
        tripitaka91_wordcorrectcomment, book_detail_old, book_detail_new, book_suscess, book_confirm,
        tripitaka91_dateedit' . $bucketColumn . '
        FROM log_edit WHERE tripitaka91_book = :book AND tripitaka91_page = :page
        AND tripitaka91_page_sub = :page_sub AND tripitaka91_line = :line
        ORDER BY tripitaka91_user' . $suffix);
    $reports->execute($position);
    $rows = $reports->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return null;
    foreach ($rows as $row) {
        if ((int) $row['book_suscess'] === 1) return null;
    }

    $proposals = array_values(array_unique(array_filter(array_column($rows, 'book_detail_new'),
        static fn ($text) => is_string($text) && trim($text) !== '')));
    return [
        'current_text' => $lines[0],
        'proposals' => $proposals,
        'returned_for_revision' => in_array('returned_for_revision', array_column($rows, 'bucket'), true),
        'reports' => $rows,
        'revision' => hash('sha256', serialize([$lines[0], $rows])),
    ];
}

function le_proposal_has_bucket(PDO $conn): bool
{
    static $connections;
    $connections ??= new WeakMap();
    return $connections[$conn] ??= (bool) $conn->query("SHOW COLUMNS FROM log_edit LIKE 'bucket'")->fetchColumn();
}

function le_confirmation_candidate(array $classified): ?string
{
    return match ($classified['bucket']) {
        'auto_apply' => (string) $classified['detail']['new_text'],
        'manual_fulltext' => $classified['detail']['book_detail_new'],
        default => null,
    };
}

function le_confirmation_revision(string $currentText, string $candidate): string
{
    return hash('sha256', serialize([$currentText, $candidate]));
}

function le_confirmation_matches(?array $detail, string $revision): bool
{
    if (!$detail) return false;
    $candidate = le_confirmation_candidate(le_classify_group($detail['reports'], $detail['current_text']));
    return $candidate !== null && hash_equals(le_confirmation_revision($detail['current_text'], $candidate), $revision);
}

function le_return_proposal(PDO $conn, array $position, string $actorEmail, string $revision): array
{
    $conn->beginTransaction();
    try {
        if (!le_confirmation_matches(le_proposal_detail($conn, $position, true), $revision)) {
            $conn->rollBack();
            return ['success' => false, 'message' => 'รายการเปลี่ยนแล้ว กรุณาโหลดข้อมูลล่าสุด'];
        }

        $where = 'tripitaka91_book = :book AND tripitaka91_page = :page
            AND tripitaka91_page_sub = :page_sub AND tripitaka91_line = :line';
        $conn->prepare("UPDATE log_edit SET bucket = 'returned_for_revision', bucket_computed_at = NOW(), book_confirm = 0
            WHERE $where AND book_suscess = 0")->execute($position);
        $conn->prepare("DELETE FROM log_edit_confirm WHERE $where")->execute($position);
        $location = "book={$position['book']} page={$position['page']}{$position['page_sub']} line={$position['line']}";
        $conn->prepare('INSERT INTO user_activity_log (user_email, activity) VALUES (?, ?)')
            ->execute([$actorEmail, "Returned correction proposal for revision: $location"]);
        $conn->commit();
        return ['success' => true, 'message' => 'ส่งกลับไปที่คำแจ้งรอเสนอคำแก้แล้ว'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function le_submit_proposal(PDO $conn, array $position, string $username, string $revision, string $proposal): array
{
    $reject = static fn (string $message): array => ['success' => false, 'message' => $message];
    if (trim($proposal) === '' || preg_match('/[\r\n]/', $proposal) || mb_strlen($proposal, 'UTF-8') > 150) {
        return $reject('กรุณากรอกข้อความเต็มบรรทัด ความยาวไม่เกิน 150 อักขระ');
    }

    $conn->beginTransaction();
    try {
        $detail = le_proposal_detail($conn, $position, true);
        if (!$detail || !hash_equals($detail['revision'], $revision)) {
            $conn->rollBack();
            return $reject('รายการหรือข้อความเปลี่ยนแล้ว กรุณาโหลดข้อมูลล่าสุดก่อนส่ง');
        }
        if (trim($detail['current_text']) === trim($proposal) || $detail['proposals'] === [$proposal]) {
            $conn->rollBack();
            return $reject('กรุณาระบุข้อความที่ต่างจากตัวบทและคำเสนอปัจจุบัน');
        }

        $where = 'tripitaka91_book = :book AND tripitaka91_page = :page
            AND tripitaka91_page_sub = :page_sub AND tripitaka91_line = :line';
        $conn->prepare("DELETE FROM log_edit_confirm WHERE $where")->execute($position);
        $release = $detail['returned_for_revision'] ? ', bucket = NULL, book_detail_old = :current_text' : '';
        $params = $position + ['proposal' => $proposal];
        if ($detail['returned_for_revision']) $params['current_text'] = $detail['current_text'];
        $conn->prepare('SET @tri91_editor = ?')->execute([$username]);
        $conn->prepare("UPDATE log_edit SET book_detail_new = :proposal, book_confirm = 1,
            tripitaka91_dateedit = NOW(), tripitaka91_dateedit1 = CURDATE()$release WHERE $where AND book_suscess = 0")
            ->execute($params);
        $conn->prepare('INSERT INTO log_edit_confirm (tripitaka91_book, tripitaka91_page,
            tripitaka91_page_sub, tripitaka91_line, tripitaka91_user, tripitaka91_ip)
            VALUES (:book, :page, :page_sub, :line, :username, :ip)')
            ->execute($position + ['username' => $username, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '']);
        if (le_proposal_has_bucket($conn)) {
            le_recompute_group($conn, $position['book'], $position['page'], $position['page_sub'], $position['line']);
        }
        $conn->commit();
        return ['success' => true, 'message' => 'ส่งข้อเสนอแล้ว รอตรวจและยืนยัน'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function le_handle_proposal(PDO $conn, array $input, string $username, bool $submit): array
{
    $position = le_proposal_position($input);
    if (!$position) return ['success' => false, 'message' => 'ตำแหน่งบรรทัดไม่ถูกต้อง'];
    if ($submit) {
        return le_submit_proposal($conn, $position, $username,
            is_string($input['revision'] ?? null) ? $input['revision'] : '',
            is_string($input['proposal'] ?? null) ? $input['proposal'] : '');
    }
    $detail = le_proposal_detail($conn, $position);
    return $detail ? ['success' => true, 'data' => $detail]
        : ['success' => false, 'message' => 'บรรทัดนี้ถูกแก้แล้วหรือไม่มีรายการรอตรวจ'];
}
