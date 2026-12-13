<?php
/**
 * log_edit_bulk_apply.php
 *
 * เครื่องมือแอดมินสำหรับ bulk-apply กลุ่ม "ปลอดภัย" ของ log_edit
 * (auto_apply, manual_fulltext ที่ matches_old=true) เข้า
 * tripitaka91_91book_line จริง — คู่กันกับ tools/log_edit_bulk_review/
 * bulk_apply_safe.py (สคริปต์ Python สำหรับรันครั้งเดียวตรงกับโปรดักชัน
 * ตอนย้ายโฮสต์) ทั้งสองใช้ตรรกะเดียวกันทุกจุด: เขียน log_edit_history
 * (source='bulk_auto_apply') ก่อนเขียนทับทุกครั้งเพื่อให้ย้อนกลับได้ผ่านหน้า
 * ตรวจสอบข้อโต้แย้งที่มีอยู่แล้ว, ตรวจสอบคุณสมบัติซ้ำสดจากข้อมูลจริงตอนเขียน
 * เสมอ (ไม่พึ่ง bucket ที่แคชไว้อย่างเดียว), และแยก SAVEPOINT ต่อตำแหน่งกัน
 * 1 ตำแหน่งที่มีปัญหา (เช่น ข้อความยาวเกิน 150 ตัวอักษรของคอลัมน์
 * book_detail/book_detail_after) ทำให้ทั้ง chunk ถูก rollback ไปด้วย
 */

require_once 'log_edit_classifier.php';

// tripitaka91_91book_line.book_detail และ log_edit_history.book_detail_before/
// book_detail_after เป็น VARCHAR(150) ทั้งคู่ — คำแก้ที่ยาวกว่าคำผิดอาจทำให้
// ข้อความผลลัพธ์ยาวเกิน 150 ตัวอักษรได้ (พบจริงตอนทดสอบกับข้อมูลชุดทดสอบ
// ขนาดเท่าโปรดักชัน 7 จาก 35,042 ตำแหน่ง) ข้ามตำแหน่งนั้นแล้วรายงาน ไม่ตัด
// ข้อความทิ้งหรือปล่อยให้ error ของ DB ทำให้ทั้ง chunk เสียไปด้วย
const LE_BULK_APPLY_MAX_LEN = 150;

/**
 * ตรวจคุณสมบัติ "ปลอดภัยให้ bulk-apply" ของตำแหน่งเดียว จาก log_edit rows +
 * current_text สดเสมอ (ไม่พึ่ง bucket ที่แคชไว้) คืน null ถ้าไม่ปลอดภัย
 * มิฉะนั้นคืน ['bucket'=>, 'old_text'=>, 'new_text'=>] ซึ่งเป็นค่าที่จะเขียน
 * จริงถ้า apply — ดูเหตุผลเรื่อง book_detail_old ของ auto_apply ใน
 * tools/log_edit_bulk_review/bulk_apply_safe.py / แผนที่อนุมัติแล้ว: ใช้
 * current_text เป็น old_text เสมอ (snapshot ของเนื้อหาเดิมก่อนเขียนทับ)
 */
function le_bulk_apply_eligibility(array $rows, ?string $currentText): ?array
{
    $result = le_classify_group($rows, $currentText);
    if ($result['bucket'] === 'auto_apply') {
        return [
            'bucket' => 'auto_apply',
            'old_text' => $result['detail']['current_text'],
            'new_text' => $result['detail']['new_text'],
        ];
    }
    if ($result['bucket'] === 'manual_fulltext') {
        return [
            'bucket' => 'manual_fulltext',
            'old_text' => $result['detail']['reported_old'],
            'new_text' => $result['detail']['book_detail_new'],
        ];
    }
    return null;
}

/**
 * รายชื่อตำแหน่งที่น่าจะปลอดภัย ดึงจากคอลัมน์ bucket ที่แคชไว้ (ต้องรัน
 * review_recompute_all มาก่อนหน้านี้แล้ว) — เป็นแค่ "candidate list" ราคาถูก
 * เท่านั้น ของจริงต้องตรวจซ้ำสดเสมอก่อนเขียน (le_bulk_apply_eligibility)
 */
function le_bulk_apply_candidate_keys(PDO $conn): array
{
    $stmt = $conn->query(
        "SELECT DISTINCT tripitaka91_book AS book, tripitaka91_page AS page,
                tripitaka91_page_sub AS page_sub, tripitaka91_line AS line
         FROM log_edit
         WHERE book_suscess = 0 AND bucket IN ('auto_apply', 'manual_fulltext')"
    );
    $keys = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $keys[] = [(int) $row['book'], (int) $row['page'], (string) $row['page_sub'], (int) $row['line']];
    }
    return $keys;
}

/**
 * ดึง (ก) แถว log_edit ที่ book_suscess=0 และ (ข) เนื้อหาปัจจุบัน
 * (book_detail, book_detail_old) ของ tripitaka91_91book_line สำหรับชุด
 * ตำแหน่งที่กำหนด ผ่าน TEMPORARY TABLE + JOIN (ไม่ใช้ OR-chain — ดูเหตุผล
 * เรื่องนี้ใน le_recompute_all() ของ log_edit_classifier.php)
 * คืนค่า [$rowsByKey, $currentByKey] โดย $currentByKey[key] = [book_detail, book_detail_old]
 */
function le_bulk_apply_fetch_chunk(PDO $conn, array $keys, bool $lock = false): array
{
    $rowsByKey = [];
    $currentByKey = [];
    if (empty($keys)) {
        return [$rowsByKey, $currentByKey];
    }

    $conn->exec('DROP TEMPORARY TABLE IF EXISTS le_bulk_apply_keys');
    $conn->exec(
        "CREATE TEMPORARY TABLE le_bulk_apply_keys (
            book_id INT NOT NULL,
            book_pages INT NOT NULL,
            book_pages_sub VARCHAR(5) NOT NULL DEFAULT '',
            book_lines INT NOT NULL,
            PRIMARY KEY (book_id, book_pages, book_pages_sub, book_lines)
        ) ENGINE=InnoDB"
    );

    $batchSize = 2000;
    for ($i = 0; $i < count($keys); $i += $batchSize) {
        $chunk = array_slice($keys, $i, $batchSize);
        $sql = 'INSERT INTO le_bulk_apply_keys (book_id, book_pages, book_pages_sub, book_lines) VALUES '
            . implode(',', array_fill(0, count($chunk), '(?,?,?,?)'));
        $stmt = $conn->prepare($sql);
        $paramIndex = 1;
        foreach ($chunk as $tuple) {
            $stmt->bindValue($paramIndex++, $tuple[0], PDO::PARAM_INT);
            $stmt->bindValue($paramIndex++, $tuple[1], PDO::PARAM_INT);
            $stmt->bindValue($paramIndex++, $tuple[2], PDO::PARAM_STR);
            $stmt->bindValue($paramIndex++, $tuple[3], PDO::PARAM_INT);
        }
        $stmt->execute();
    }

    $stmtCur = $conn->query(
        'SELECT l.book_id, l.book_pages, l.book_pages_sub, l.book_lines, l.book_detail, l.book_detail_old
         FROM le_bulk_apply_keys t
         JOIN tripitaka91_91book_line l
           ON l.book_id = t.book_id AND l.book_pages = t.book_pages
              AND l.book_pages_sub = t.book_pages_sub AND l.book_lines = t.book_lines' . ($lock ? ' FOR UPDATE' : '')
    );
    foreach ($stmtCur->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = $row['book_id'] . '|' . $row['book_pages'] . '|' . $row['book_pages_sub'] . '|' . $row['book_lines'];
        $currentByKey[$key] = [$row['book_detail'], $row['book_detail_old']];
    }

    $stmtRows = $conn->query(
        'SELECT le.tripitaka91_book AS book, le.tripitaka91_page AS page,
                le.tripitaka91_page_sub AS page_sub, le.tripitaka91_line AS line,
                le.tripitaka91_user AS user, le.book_detail_old, le.book_detail_new,
                le.tripitaka91_wordincorrect, le.tripitaka91_wordcorrect,
                le.book_confirm, le.tripitaka91_dateedit, le.bucket
         FROM le_bulk_apply_keys t
         JOIN log_edit le
           ON le.tripitaka91_book = t.book_id AND le.tripitaka91_page = t.book_pages
              AND le.tripitaka91_page_sub = t.book_pages_sub AND le.tripitaka91_line = t.book_lines
         WHERE le.book_suscess = 0' . ($lock ? ' FOR UPDATE' : '')
    );
    foreach ($stmtRows->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = $row['book'] . '|' . $row['page'] . '|' . $row['page_sub'] . '|' . $row['line'];
        $rowsByKey[$key][] = $row;
    }

    $conn->exec('DROP TEMPORARY TABLE le_bulk_apply_keys');

    return [$rowsByKey, $currentByKey];
}

/**
 * ดูตัวอย่างก่อนรันจริง (dry-run, ไม่เขียนอะไร) — ตรวจคุณสมบัติสดจากข้อมูล
 * จริงทุกตำแหน่งใน candidate list (ไม่ใช่เชื่อ bucket ที่แคชไว้เฉยๆ) คืนค่า
 * จำนวนต่อ bucket + ข้อความก่อน/หลังของหน้าที่เลือก +
 * จำนวนที่ cache ไม่ตรงกับความเป็นจริงสด (stale_mismatch)
 */
function le_bulk_apply_preview(PDO $conn, int $page = 1, bool $descending = false): array
{
    require_once __DIR__ . '/web_list_page.php';
    $keys = le_bulk_apply_candidate_keys($conn);
    if ($descending) {
        rsort($keys);
    } else {
        sort($keys);
    }
    [$rowsByKey, $currentByKey] = le_bulk_apply_fetch_chunk($conn, $keys);

    $counts = ['auto_apply' => 0, 'manual_fulltext' => 0];
    $pageRows = $lastPage = [];
    $total = 0;
    $staleMismatch = 0;

    foreach ($keys as $tuple) {
        $key = $tuple[0] . '|' . $tuple[1] . '|' . $tuple[2] . '|' . $tuple[3];
        $rows = $rowsByKey[$key] ?? [];
        if (empty($rows)) {
            continue; // ถูกจัดการไปแล้วตั้งแต่ดึง candidate list มา
        }
        $currentText = isset($currentByKey[$key]) ? $currentByKey[$key][0] : null;
        $eligible = le_bulk_apply_eligibility($rows, $currentText);
        if ($eligible === null) {
            $staleMismatch++;
            continue;
        }
        $counts[$eligible['bucket']]++;
        if ($total % WEB_LIST_PAGE_SIZE === 0) {
            $lastPage = [];
        }
        $row = [
            'book' => $tuple[0], 'page' => $tuple[1], 'page_sub' => $tuple[2], 'line' => $tuple[3],
            'bucket' => $eligible['bucket'], 'old_text' => $eligible['old_text'], 'new_text' => $eligible['new_text'],
        ];
        $lastPage[] = $row;
        if (intdiv($total, WEB_LIST_PAGE_SIZE) + 1 === $page) {
            $pageRows[] = $row;
        }
        $total++;
    }

    $info = web_page_info($total, $page);
    return [
        'counts' => $counts,
        'rows' => $page === $info['page'] ? $pageRows : $lastPage,
        'total_safe' => $total,
        'stale_mismatch' => $staleMismatch,
    ] + $info;
}

/**
 * รันจริง: chunk ละ 500 ตำแหน่ง (เล็กกว่า chunk การอ่าน 2000 เพราะ chunk นี้
 * ถือ row lock ของ tripitaka91_91book_line/log_edit จริงพร้อมกับ traffic
 * สมาชิกจริง) — ดึงข้อมูลสดต่อ chunk ก่อนเขียนเสมอ ไม่ใช้ snapshot จาก
 * le_bulk_apply_preview() เลย ภายใน 1 chunk ใช้ transaction เดียว แต่แยก
 * SAVEPOINT ต่อตำแหน่ง กัน 1 ตำแหน่งมีปัญหาทำทั้ง chunk เสียไปด้วย (บั๊กจริง
 * ที่พบตอนทดสอบกับ bulk_apply_safe.py — ข้อความยาวเกิน 150 ตัวอักษร)
 */
function le_bulk_apply_execute(PDO $conn, string $appliedBy): array
{
    ini_set('memory_limit', '768M');
    set_time_limit(0);

    $keys = le_bulk_apply_candidate_keys($conn);
    $chunkSize = 500;
    $applied = ['auto_apply' => 0, 'manual_fulltext' => 0];
    $skipped = [];

    foreach (array_chunk($keys, $chunkSize) as $chunk) {
        $conn->beginTransaction();
        try {
            [$rowsByKey, $currentByKey] = le_bulk_apply_fetch_chunk($conn, $chunk, true);
            $chunkApplied = ['auto_apply' => 0, 'manual_fulltext' => 0];
            foreach ($chunk as $tuple) {
                [$book, $page, $pageSub, $line] = $tuple;
                $key = "$book|$page|$pageSub|$line";
                $rows = $rowsByKey[$key] ?? [];
                if (empty($rows)) {
                    continue; // แก้ไปแล้ว/เปลี่ยนไปแล้วตั้งแต่ดึง candidate list มา
                }

                [$currentText, $currentOld] = $currentByKey[$key] ?? [null, null];
                $eligible = le_bulk_apply_eligibility($rows, $currentText);
                if ($eligible === null) {
                    $skipped[] = [$book, $page, $pageSub, $line, 'no longer safe at execute time'];
                    continue;
                }
                if (mb_strlen($eligible['new_text']) > LE_BULK_APPLY_MAX_LEN
                    || mb_strlen((string) $eligible['old_text']) > LE_BULK_APPLY_MAX_LEN) {
                    $skipped[] = [$book, $page, $pageSub, $line, 'text exceeds ' . LE_BULK_APPLY_MAX_LEN . '-char column limit, needs manual handling'];
                    continue;
                }

                $conn->exec('SAVEPOINT loc');
                try {
                    $stmtHist = $conn->prepare(
                        'INSERT INTO log_edit_history
                            (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line,
                             book_detail_before, book_detail_old_before, book_detail_after, applied_by, source)
                         VALUES (:b, :p, :ps, :l, :before, :old_before, :after, :by, \'bulk_auto_apply\')'
                    );
                    $stmtHist->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtHist->bindValue(':p', $page, PDO::PARAM_INT);
                    $stmtHist->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtHist->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtHist->bindValue(':before', $currentText, PDO::PARAM_STR);
                    $stmtHist->bindValue(':old_before', $currentOld, PDO::PARAM_STR);
                    $stmtHist->bindValue(':after', $eligible['new_text'], PDO::PARAM_STR);
                    $stmtHist->bindValue(':by', $appliedBy, PDO::PARAM_STR);
                    $stmtHist->execute();
                    $historyId = (int) $conn->lastInsertId();
                    if ($eligible['new_text'] !== $currentText) {
                        $conn->prepare('INSERT IGNORE INTO log_edit_audio_review (history_id) VALUES (?)')->execute([$historyId]);
                    }

                    $stmtLine = $conn->prepare(
                        'UPDATE tripitaka91_91book_line
                         SET book_detail = :new_text, book_detail_old = :old_text
                         WHERE book_id = :b AND book_pages = :p AND book_pages_sub = :ps AND book_lines = :l'
                    );
                    $stmtLine->bindValue(':new_text', $eligible['new_text'], PDO::PARAM_STR);
                    $stmtLine->bindValue(':old_text', $eligible['old_text'], PDO::PARAM_STR);
                    $stmtLine->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtLine->bindValue(':p', $page, PDO::PARAM_INT);
                    $stmtLine->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtLine->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtLine->execute();

                    $stmtLog = $conn->prepare(
                        'UPDATE log_edit SET book_suscess = 1
                         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
                               AND tripitaka91_line = :l AND book_suscess = 0'
                    );
                    $stmtLog->bindValue(':b', $book, PDO::PARAM_INT);
                    $stmtLog->bindValue(':p', $page, PDO::PARAM_INT);
                    $stmtLog->bindValue(':ps', $pageSub, PDO::PARAM_STR);
                    $stmtLog->bindValue(':l', $line, PDO::PARAM_INT);
                    $stmtLog->execute();

                    $conn->exec('RELEASE SAVEPOINT loc');
                    $chunkApplied[$eligible['bucket']]++;
                } catch (Throwable $e) {
                    $conn->exec('ROLLBACK TO SAVEPOINT loc');
                    $skipped[] = [$book, $page, $pageSub, $line, 'write error: ' . $e->getMessage()];
                }
            }
            $conn->commit();
            foreach ($chunkApplied as $bucket => $count) $applied[$bucket] += $count;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            foreach ($chunk as $tuple) {
                $skipped[] = [$tuple[0], $tuple[1], $tuple[2], $tuple[3], 'chunk error: ' . $e->getMessage()];
            }
        }
    }

    return [
        'applied' => $applied,
        'skipped_count' => count($skipped),
        'skipped_sample' => array_slice($skipped, 0, 50),
    ];
}
