<?php
/**
 * log_edit_classifier.php
 *
 * จัดกลุ่มรายการ log_edit ที่ยังไม่ได้แก้ไข (book_suscess = 0) ของแต่ละ
 * ตำแหน่ง (book, page, page_sub, line) ออกเป็น 7 กลุ่ม โดยพอร์ตตรรกะมาจาก
 * tools/log_edit_bulk_review/analyze_log_edit.py ทุกขั้นตอน — ต่างกันแค่
 * จุดเดียวที่ตั้งใจแก้ไข: สคริปต์ Python เกิดก่อนการแยกหน้าที่มีอักษรตามท้าย
 * เลขหน้า (ก ข ค ...) จึงจัดกลุ่มด้วย (book, page, line) เท่านั้น ที่นี่ใช้
 * (book, page, page_sub, line) เพื่อไม่ให้สองหน้าย่อยที่เลขหน้าเดียวกันถูก
 * ปนกัน — อีกจุดที่ต่างจากสคริปต์ Python คือแยก manual_fulltext ออกเป็นสอง
 * ชื่อ bucket ตามค่า matches_old (ดูเหตุผลที่ le_classify_group()) เพื่อให้
 * คอลัมน์ bucket ที่แคชไว้กรอง/นับรายการที่ต้องให้คนช่วยตรวจได้ตรงจริง
 *
 * กลุ่ม: auto_apply, manual_fulltext (เนื้อหายังตรงกับที่รายงาน - ปลอดภัย),
 * manual_fulltext_changed (เนื้อหาเปลี่ยนไปแล้ว - ต้องมีคนตรวจ), conflict,
 * ambiguous_occurrence, no_match, noop_or_empty, line_not_found
 */

const LE_PUA_FOR_THO = ["\u{E001}", "\u{E002}", "\u{E003}"]; // โค้ด PUA ที่พบแทนตัว "ฐ" (ตรงกับ analyze_log_edit.py)

/**
 * หาคำ $word แบบ substring ตรงๆ ใน $text ก่อน ถ้าไม่พบและ $word มี "ฐ"
 * ลองแทนด้วยตัวแปร PUA ทั้ง 3 ตัวไล่ไปทีละตัว
 * คืนค่า [คำที่จับคู่ได้ (หรือ null), จำนวนครั้งที่พบ]
 */
function le_try_match(string $text, string $word): array
{
    if ($word !== '' && strpos($text, $word) !== false) {
        return [$word, substr_count($text, $word)];
    }
    if (strpos($word, 'ฐ') !== false) {
        foreach (LE_PUA_FOR_THO as $pua) {
            $variant = str_replace('ฐ', $pua, $word);
            if ($variant !== '' && strpos($text, $variant) !== false) {
                return [$variant, substr_count($text, $variant)];
            }
        }
    }
    return [null, 0];
}

/**
 * จัดกลุ่มแถว log_edit ทั้งหมดของตำแหน่งเดียว ($rows ต้องเป็น book_suscess=0
 * ทุกแถว และเป็นตำแหน่งเดียวกันทั้งหมด) เทียบกับเนื้อหาปัจจุบันของบรรทัดนั้น
 * ($currentText เป็น null ถ้าไม่พบบรรทัดนี้ใน tripitaka91_91book_line เลย)
 *
 * คืนค่า ['bucket' => string, 'detail' => array] โดย detail มีรูปร่างต่าง
 * กันไปตาม bucket (ดูแต่ละ return ด้านล่าง)
 */
function le_classify_group(array $rows, ?string $currentText): array
{
    // A reviewer must submit a new proposal before this group can be classified again.
    if (in_array('returned_for_revision', array_column($rows, 'bucket'), true)) {
        return ['bucket' => 'returned_for_revision', 'detail' => []];
    }
    if ($currentText === null) {
        return ['bucket' => 'line_not_found', 'detail' => []];
    }

    // reviewer พิมพ์ข้อความที่ถูกเต็มบรรทัดไว้แล้ว (book_detail_new) — ใช้สิ่งนี้
    // ก่อนตรรกะจับคู่คำผิด-คำถูกเสมอ ไม่ว่าแถวอื่นในกลุ่มจะมีคู่คำอะไรก็ตาม
    $manualRows = array_values(array_filter($rows, function ($r) {
        return isset($r['book_detail_new']) && (string) $r['book_detail_new'] !== '';
    }));

    if (!empty($manualRows)) {
        usort($manualRows, function ($a, $b) {
            $confirmCmp = (int) ($b['book_confirm'] ?? 0) <=> (int) ($a['book_confirm'] ?? 0);
            if ($confirmCmp !== 0) {
                return $confirmCmp;
            }
            return strcmp((string) ($b['tripitaka91_dateedit'] ?? ''), (string) ($a['tripitaka91_dateedit'] ?? ''));
        });
        $chosen = $manualRows[0];
        $matchesOld = trim((string) ($chosen['book_detail_old'] ?? '')) === trim($currentText);
        // แยกชื่อ bucket เป็นสองค่าตาม matches_old (ไม่ใช่ flag เดียวใน detail)
        // เพื่อให้คอลัมน์ bucket ที่แคชไว้กรอง/นับได้ตรงจริง — เคสที่เนื้อหายัง
        // ตรงกับที่รายงานไว้ (matches_old=true) ถือว่าปลอดภัย ไม่ต้องให้คนช่วย
        // ตรวจ ส่วนเคสที่เนื้อหาเปลี่ยนไปแล้ว (matches_old=false) ต้องให้คนดู
        return [
            'bucket' => $matchesOld ? 'manual_fulltext' : 'manual_fulltext_changed',
            'detail' => [
                'book_detail_new' => $chosen['book_detail_new'],
                'reported_old' => $chosen['book_detail_old'],
                'current_text' => $currentText,
                'matches_old' => $matchesOld,
            ],
        ];
    }

    // คู่ (คำผิด, คำถูก) ที่แตกต่างกันจริง ตัดคู่ที่ว่างหรือเหมือนกันทิ้ง และ
    // ตัดคู่ซ้ำออก (หลายคนแจ้งคู่เดียวกันถือเป็นคู่เดียว)
    $pairs = [];
    $seen = [];
    foreach ($rows as $r) {
        $w = (string) ($r['tripitaka91_wordincorrect'] ?? '');
        $c = (string) ($r['tripitaka91_wordcorrect'] ?? '');
        if ($w === '' || $c === '' || $w === $c) {
            continue;
        }
        $key = $w . "\x00" . $c;
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $pairs[] = [$w, $c];
    }

    if (empty($pairs)) {
        return ['bucket' => 'noop_or_empty', 'detail' => []];
    }

    $results = []; // new_text => [[matched, correct], ...] — คู่ต่างกันที่ได้ข้อความผลลัพธ์เดียวกันจะถูกรวมไว้ที่ key เดียวกัน
    $ambiguous = []; // [matched, correct, count] — พบมากกว่า 1 ครั้ง เลยไม่คำนวณการแทนที่ให้
    $unmatched = []; // [wrong, correct] — หาไม่พบในเนื้อหาปัจจุบันเลย แม้ลอง PUA แล้ว

    foreach ($pairs as [$w, $c]) {
        [$matched, $count] = le_try_match($currentText, $w);
        if ($matched === null) {
            $unmatched[] = [$w, $c];
        } elseif ($count > 1) {
            $ambiguous[] = [$matched, $c, $count];
        } else {
            $newText = str_replace($matched, $c, $currentText);
            if (!isset($results[$newText])) {
                $results[$newText] = [];
            }
            $results[$newText][] = [$matched, $c];
        }
    }

    if (count($results) === 1) {
        $newText = array_key_first($results);
        return [
            'bucket' => 'auto_apply',
            'detail' => ['current_text' => $currentText, 'new_text' => $newText, 'variants' => $results[$newText]],
        ];
    }
    if (count($results) > 1) {
        return [
            'bucket' => 'conflict',
            'detail' => ['current_text' => $currentText, 'variants' => $results],
        ];
    }
    if (!empty($ambiguous)) {
        return [
            'bucket' => 'ambiguous_occurrence',
            'detail' => ['current_text' => $currentText, 'ambiguous' => $ambiguous, 'unmatched' => $unmatched],
        ];
    }
    return ['bucket' => 'no_match', 'detail' => ['current_text' => $currentText, 'unmatched' => $unmatched]];
}

/**
 * ดึงแถว log_edit ที่ book_suscess=0 ทั้งหมดของตำแหน่งเดียว
 */
function le_fetch_group_rows(PDO $conn, int $book, int $page, string $pageSub, int $line): array
{
    $stmt = $conn->prepare(
        'SELECT tripitaka91_user AS user, book_detail_old, book_detail_new,
                tripitaka91_wordincorrect, tripitaka91_wordcorrect, book_confirm, tripitaka91_dateedit, bucket
         FROM log_edit
         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
               AND tripitaka91_line = :l AND book_suscess = 0
         ORDER BY tripitaka91_user'
    );
    $stmt->bindValue(':b', $book, PDO::PARAM_INT);
    $stmt->bindValue(':p', $page, PDO::PARAM_INT);
    $stmt->bindValue(':ps', $pageSub, PDO::PARAM_STR);
    $stmt->bindValue(':l', $line, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function le_fetch_current_text(PDO $conn, int $book, int $page, string $pageSub, int $line): ?string
{
    $stmt = $conn->prepare(
        'SELECT book_detail FROM tripitaka91_91book_line
         WHERE book_id = :b AND book_pages = :p AND book_pages_sub = :ps AND book_lines = :l'
    );
    $stmt->bindValue(':b', $book, PDO::PARAM_INT);
    $stmt->bindValue(':p', $page, PDO::PARAM_INT);
    $stmt->bindValue(':ps', $pageSub, PDO::PARAM_STR);
    $stmt->bindValue(':l', $line, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? $row['book_detail'] : null;
}

/**
 * คำนวณ bucket ใหม่สำหรับตำแหน่งเดียว แล้วเขียนลงคอลัมน์ bucket/
 * bucket_computed_at ของทุกแถว log_edit ที่ตำแหน่งนั้น (book_suscess=0) —
 * เรียกทันทีหลังการกระทำของสมาชิกที่เปลี่ยนแถวของตำแหน่งนี้ เพื่อไม่ให้
 * bucket ที่แคชไว้ล้าหลังเนื้อหาจริง คืนชื่อ bucket ใหม่
 */
function le_recompute_group(PDO $conn, int $book, int $page, string $pageSub, int $line): string
{
    $rows = le_fetch_group_rows($conn, $book, $page, $pageSub, $line);
    $currentText = le_fetch_current_text($conn, $book, $page, $pageSub, $line);
    $result = le_classify_group($rows, $currentText);
    if ($result['bucket'] === 'returned_for_revision') return $result['bucket'];

    $stmt = $conn->prepare(
        'UPDATE log_edit SET bucket = :bucket, bucket_computed_at = NOW()
         WHERE tripitaka91_book = :b AND tripitaka91_page = :p AND tripitaka91_page_sub = :ps
               AND tripitaka91_line = :l AND book_suscess = 0
               AND (bucket IS NULL OR bucket <> \'returned_for_revision\')'
    );
    $stmt->bindValue(':bucket', $result['bucket'], PDO::PARAM_STR);
    $stmt->bindValue(':b', $book, PDO::PARAM_INT);
    $stmt->bindValue(':p', $page, PDO::PARAM_INT);
    $stmt->bindValue(':ps', $pageSub, PDO::PARAM_STR);
    $stmt->bindValue(':l', $line, PDO::PARAM_INT);
    $stmt->execute();

    return $result['bucket'];
}

/**
 * คำนวณ bucket ใหม่ทั้งหมดในระบบ (ทุกตำแหน่งที่ book_suscess=0) เป็นงาน
 * ชุดใหญ่ครั้งเดียว ไล่เป็นชุดๆ ตามรูปแบบเดียวกับ analyze_log_edit.py
 * (2000 ตำแหน่ง/คิวรี) คืนค่าจำนวนที่นับได้ของแต่ละ bucket
 */
function le_recompute_all(PDO $conn): array
{
    // งานชุดใหญ่ครั้งเดียว (~86,000 แถว ~53,000 ตำแหน่งในโปรดักชัน) ใช้
    // หน่วยความจำเกิน PHP memory_limit เริ่มต้น 128M ของ php.ini ทั่วไปได้ง่าย
    // (ยืนยันจากการทดสอบกับข้อมูลจริงจำนวนใกล้เคียงกันแล้ว) — งานนี้รันเป็น
    // ครั้งๆ ผ่านปุ่มแอดมินเท่านั้น ไม่ใช่ path ที่ถูกเรียกทุก request จึงปรับ
    // ขึ้นเฉพาะจุดนี้ได้โดยไม่กระทบ request อื่น
    ini_set('memory_limit', '768M');
    set_time_limit(0);

    return le_recompute_all_inner($conn);
}

function le_recompute_all_inner(PDO $conn): array
{
    $stmt = $conn->query(
        "SELECT tripitaka91_book AS book, tripitaka91_page AS page, tripitaka91_page_sub AS page_sub,
                tripitaka91_line AS line, tripitaka91_user AS user,
                book_detail_old, book_detail_new, tripitaka91_wordincorrect, tripitaka91_wordcorrect,
                book_confirm, tripitaka91_dateedit, bucket
         FROM log_edit WHERE book_suscess = 0"
    );

    $groups = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = $row['book'] . '|' . $row['page'] . '|' . $row['page_sub'] . '|' . $row['line'];
        $groups[$key][] = $row;
    }

    $keys = array_keys($groups);
    $batchSize = 2000;

    // ทดลองแล้วพบว่าเงื่อนไข OR ของเงื่อนไข AND 4 คอลัมน์ 2000 ชุดในคำสั่ง
    // เดียว (วิธีเดิม) ทำให้ MySQL optimizer ต้องวิเคราะห์ range ของ OR
    // จำนวนมากใหม่ทุกครั้งที่ prepare คำสั่ง ซึ่งช้ามากและเวลาไม่แน่นอน
    // (วัดได้ 9-63 วินาทีต่อชุดของข้อมูลจริง รวม 22 ชุดกินเวลาไปกว่า 340
    // วินาที จากทั้งหมดไม่ถึง 370 วินาที) จึงเปลี่ยนมาใส่ค่าที่ต้องการค้นลง
    // ตาราง TEMPORARY แล้ว JOIN กับ tripitaka91_91book_line ครั้งเดียว ให้
    // MySQL ใช้ nested-loop join ผ่าน idx_book_pages_sub_lines ต่อแถว ซึ่งวัด
    // ได้เร็วกว่าหลายสิบเท่า (รวมทุกขั้นตอนไม่ถึง 3 วินาทีสำหรับข้อมูลชุด
    // เดียวกัน)
    $conn->exec('DROP TEMPORARY TABLE IF EXISTS le_recompute_keys');
    $conn->exec(
        'CREATE TEMPORARY TABLE le_recompute_keys (
            book_id INT NOT NULL,
            book_pages INT NOT NULL,
            book_pages_sub VARCHAR(5) NOT NULL DEFAULT \'\',
            book_lines INT NOT NULL,
            PRIMARY KEY (book_id, book_pages, book_pages_sub, book_lines)
        ) ENGINE=InnoDB'
    );

    for ($i = 0; $i < count($keys); $i += $batchSize) {
        $chunk = array_slice($keys, $i, $batchSize);
        $sql = 'INSERT INTO le_recompute_keys (book_id, book_pages, book_pages_sub, book_lines) VALUES '
            . implode(',', array_fill(0, count($chunk), '(?,?,?,?)'));
        $stmtIns = $conn->prepare($sql);
        $paramIndex = 1;
        foreach ($chunk as $key) {
            [$b, $p, $ps, $l] = explode('|', $key, 4);
            $stmtIns->bindValue($paramIndex++, (int) $b, PDO::PARAM_INT);
            $stmtIns->bindValue($paramIndex++, (int) $p, PDO::PARAM_INT);
            $stmtIns->bindValue($paramIndex++, $ps, PDO::PARAM_STR);
            $stmtIns->bindValue($paramIndex++, (int) $l, PDO::PARAM_INT);
        }
        $stmtIns->execute();
    }

    $currentTexts = [];
    $stmtCur = $conn->query(
        'SELECT l.book_id, l.book_pages, l.book_pages_sub, l.book_lines, l.book_detail
         FROM le_recompute_keys t
         JOIN tripitaka91_91book_line l
           ON l.book_id = t.book_id AND l.book_pages = t.book_pages
              AND l.book_pages_sub = t.book_pages_sub AND l.book_lines = t.book_lines'
    );
    foreach ($stmtCur->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $key = $row['book_id'] . '|' . $row['book_pages'] . '|' . $row['book_pages_sub'] . '|' . $row['book_lines'];
        $currentTexts[$key] = $row['book_detail'];
    }

    $conn->exec('DROP TEMPORARY TABLE le_recompute_keys');

    // คำนวณ bucket ของทุกตำแหน่งก่อน แล้วค่อยเขียนกลับเป็นชุดๆ ตาม bucket
    // (ไม่ยิง UPDATE ทีละตำแหน่งทันทีหลังคำนวณ) — ทดสอบกับข้อมูลจริงขนาด
    // ใกล้เคียงโปรดักชันแล้วพบว่า UPDATE ทีละแถว (~42,000 ครั้ง) ใช้เวลา
    // ไปกว่า 10 นาที เพราะแต่ละครั้งคือ round-trip ไปเซิร์ฟเวอร์ฐานข้อมูล 1
    // ครั้ง ซึ่งนานเกินกว่าที่ควรให้ค้างอยู่ใน request เดียวของปุ่มแอดมิน
    $counts = [];
    $tuplesByBucket = [];
    foreach ($groups as $key => $rows) {
        [$b, $p, $ps, $l] = explode('|', $key, 4);
        $currentText = $currentTexts[$key] ?? null;
        $result = le_classify_group($rows, $currentText);
        $bucket = $result['bucket'];
        $counts[$bucket] = ($counts[$bucket] ?? 0) + 1;
        if ($bucket === 'returned_for_revision') continue;
        $tuplesByBucket[$bucket][] = [(int) $b, (int) $p, $ps, (int) $l];
    }

    // รวมตำแหน่งที่ได้ bucket เดียวกันเป็น UPDATE เดียวต่อชุด (เหมือนลักษณะ
    // การ chunk ตอนดึงเนื้อหาปัจจุบันด้านบน) ทำให้ยิงคำสั่งไปฐานข้อมูลแค่
    // ไม่กี่สิบครั้งทั้งหมด ไม่ใช่หลักหมื่น
    foreach ($tuplesByBucket as $bucket => $tuples) {
        for ($i = 0; $i < count($tuples); $i += $batchSize) {
            $chunk = array_slice($tuples, $i, $batchSize);
            $conditions = [];
            foreach ($chunk as $tuple) {
                $conditions[] = '(tripitaka91_book=? AND tripitaka91_page=? AND tripitaka91_page_sub=? AND tripitaka91_line=?)';
            }
            $sql = 'UPDATE log_edit SET bucket = ?, bucket_computed_at = NOW()
                    WHERE book_suscess = 0 AND (bucket IS NULL OR bucket <> \'returned_for_revision\')
                      AND (' . implode(' OR ', $conditions) . ')';
            $stmtUpd = $conn->prepare($sql);
            // bindValue() ทีละตัวพร้อมระบุชนิด เหตุผลเดียวกับด้านบน
            $stmtUpd->bindValue(1, $bucket, PDO::PARAM_STR);
            $paramIndex = 2;
            foreach ($chunk as $tuple) {
                $stmtUpd->bindValue($paramIndex++, $tuple[0], PDO::PARAM_INT);
                $stmtUpd->bindValue($paramIndex++, $tuple[1], PDO::PARAM_INT);
                $stmtUpd->bindValue($paramIndex++, $tuple[2], PDO::PARAM_STR);
                $stmtUpd->bindValue($paramIndex++, $tuple[3], PDO::PARAM_INT);
            }
            $stmtUpd->execute();
        }
    }

    return $counts;
}
