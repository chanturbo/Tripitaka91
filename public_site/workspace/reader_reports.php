<?php
require_once __DIR__ . '/reader_text.php';

function reader_report_lines(PDO $conn, array $input): array
{
    $position = le_proposal_position(['book' => $input['book'] ?? null, 'page' => $input['page'] ?? null, 'line' => 1]);
    if (!$position) throw new InvalidArgumentException('เลขเล่มหรือหน้าไม่ถูกต้อง');
    $query = $conn->prepare("SELECT b.book_pages_sub AS sub, b.book_lines AS line, b.book_detail,
        r.tripitaka91_line AS reported, r.tripitaka91_wordincorrect AS incorrect,
        r.tripitaka91_wordcorrect AS correct, r.book_suscess AS fixed
        FROM tripitaka91_91book_line b LEFT JOIN log_edit r
        ON r.tripitaka91_book = b.book_id AND r.tripitaka91_page = b.book_pages
        AND r.tripitaka91_page_sub = b.book_pages_sub AND r.tripitaka91_line = b.book_lines
        WHERE b.book_id = ? AND b.book_pages = ? AND b.book_lines > 0 AND b.book_detail <> 'LineNull'
        ORDER BY b.book_line, r.book_suscess DESC");
    $query->execute([$position['book'], $position['page']]);
    $lines = [];
    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
        $key = $row['sub'] . ':' . $row['line'];
        if (!isset($lines[$key])) {
            $text = preg_replace('/sup([๐-๙0-9]+)sup/iu', '$1', tri91CleanLegacyTags($row['book_detail']));
            if (trim($text) === '') continue;
            $lines[$key] = ['sub' => (string) $row['sub'], 'line' => (int) $row['line'],
                'text' => $text, 'revision' => hash('sha256', $row['book_detail']),
                'fixed' => (bool) $row['fixed'], 'reports' => []];
        }
        if ($row['reported'] !== null) {
            $lines[$key]['reports'][] = [$row['incorrect'], $row['correct']];
        }
    }
    return array_values($lines);
}

function reader_submit_reports(PDO $conn, array $input, string $username): void
{
    $items = is_string($input['items'] ?? null) ? json_decode($input['items'], true) : null;
    if (!is_array($items) || !$items || count($items) > 100) {
        throw new InvalidArgumentException('กรุณาเลือกบรรทัดที่ต้องการแจ้ง');
    }
    $source = $conn->prepare('SELECT book_detail FROM tripitaka91_91book_line WHERE book_id = :book
        AND book_pages = :page AND book_pages_sub = :page_sub AND book_lines = :line FOR UPDATE');
    $existing = $conn->prepare('SELECT 1 FROM log_edit WHERE tripitaka91_book = :book AND tripitaka91_page = :page
        AND tripitaka91_page_sub = :page_sub AND tripitaka91_line = :line LIMIT 1 FOR UPDATE');
    $insert = $conn->prepare('INSERT INTO log_edit
        (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line, book_detail_old,
         tripitaka91_wordincorrect, tripitaka91_wordcorrect, tripitaka91_wordcorrectcomment, tripitaka91_wordsum,
         tripitaka91_user, tripitaka91_dateadd, tripitaka91_dateadd1, tripitaka91_dateedit, tripitaka91_dateedit1,
         tripitaka91_ip, book_confirm, book_suscess)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), CURDATE(), NOW(), CURDATE(), ?, 0, 0)');
    $conn->beginTransaction();
    try {
        foreach ($items as $item) {
            $position = le_proposal_position(['book' => $input['book'] ?? null, 'page' => $input['page'] ?? null,
                'page_sub' => $item['sub'] ?? '', 'line' => $item['line'] ?? null]);
            if (!$position) throw new InvalidArgumentException('ตำแหน่งบรรทัดไม่ถูกต้อง');
            foreach (['incorrect' => 100, 'correct' => 100, 'comment' => 250] as $field => $limit) {
                if (!is_string($item[$field] ?? null) || mb_strlen($item[$field]) > $limit) {
                    throw new InvalidArgumentException('กรุณาตรวจสอบความยาวข้อความ');
                }
                $item[$field] = trim($item[$field]);
            }
            $source->execute($position);
            $rows = $source->fetchAll(PDO::FETCH_COLUMN);
            $existing->execute($position);
            $reported = $existing->fetchColumn();
            $existing->closeCursor();
            if ($reported || count($rows) !== 1 || !is_string($rows[0]) || $rows[0] === 'LineNull'
                || hash('sha256', $rows[0]) !== ($item['revision'] ?? null)) {
                throw new InvalidArgumentException('ข้อมูลบรรทัดที่ ' . $position['line'] . ' เปลี่ยนแล้ว กรุณาเปิดแบบฟอร์มใหม่');
            }
            if ($item['incorrect'] === '' || $item['correct'] === '' || $item['incorrect'] === $item['correct']
                || !str_contains(tri91CleanLegacyTags($rows[0]), $item['incorrect'])) {
                throw new InvalidArgumentException('ตรวจสอบคำเดิมและคำที่เสนอในบรรทัดที่ ' . $position['line']);
            }
            $insert->execute([$position['book'], $position['page'], $position['page_sub'], $position['line'],
                $rows[0], $item['incorrect'], $item['correct'], $item['comment'], $username, $_SERVER['REMOTE_ADDR'] ?? '']);
        }
        $conn->commit();
    } catch (Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $e;
    }
}
