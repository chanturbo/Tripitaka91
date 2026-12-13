<?php
/**
 * speech_bulk_apply.php
 *
 * ตรรกะ "ใช้งานจริง" ของคำอ่าน (log_speak) ที่ใช้ร่วมกันทั้งแบบทีละคำ
 * (admin_api.php เคส speech_apply) และแบบหลายคำพร้อมกัน (speech_apply_bulk) —
 * แยกออกมาเป็นฟังก์ชันเดียวเพื่อไม่ให้ตรรกะ 2 จุดเพี้ยนออกจากกัน
 *
 * ทุกฟังก์ชันที่นี่ "เขียน" ข้อมูลจริง (ต่างจาก speech.php/speech_m.php ที่
 * อ่านอย่างเดียวตอนสร้างเสียง) — เป็นขั้นตอน apply ที่ต้องมาจาก admin
 * (level_access==1) ที่ยืนยันแล้วเท่านั้น ไม่ใช่ตรรกะที่ควรเรียกจากที่อื่น
 */

require_once __DIR__ . '/create_folder.php';

// เพดานความยาวคอลัมน์ book_speak ทั้งสองตาราง (VARCHAR(255), นับเป็นอักขระ
// ไม่ใช่ไบต์) — ถ้าต่อ ", {คำ:คำอ่าน}" แล้วเกิน ข้ามจุดนั้นแทนที่จะปล่อยให้
// DB โยน error "Data too long" ซึ่งจะทำให้ transaction ของคำทั้งคำ (ที่อาจมี
// หลายสิบจุด) ถูก rollback ไปด้วยทั้งหมด — บทเรียนเดียวกับที่เจอตอนทำ
// log_edit bulk apply (ดู LOG_EDIT_BULK_REVIEW.md)
const SPEECH_BOOK_SPEAK_MAX_LEN = 255;

/**
 * ใช้คำอ่านคำเดียวจริงกับทุกตำแหน่งที่มีคำนี้ (พจนานุกรม/หัวข้อธรรม/
 * บรรทัดพระไตรปิฎก) แล้วลบไฟล์เสียงแคชที่เกี่ยวข้องให้สร้างใหม่
 *
 * คืนค่า ['ok' => bool, 'message' => string, 'skipped_too_long' => int]
 * skipped_too_long = จำนวนตำแหน่ง (หัวข้อธรรม/บรรทัด) ที่ข้ามเพราะต่อ
 * book_speak แล้วจะเกิน 255 ตัวอักษร (ตำแหน่งนั้นจะไม่ได้รับคำอ่านนี้ แต่
 * ไม่กระทบตำแหน่งอื่นของคำเดียวกัน)
 */
function sp_apply_one(PDO $conn, string $wordsearch, string $bookSpeak, ?string $expected = null, ?string $replacement = null): array
{
    if ($wordsearch === '') {
        return ['ok' => false, 'message' => 'คุณยังไม่ป้อนคำที่ต้องการยืนยัน', 'skipped_too_long' => 0];
    }

    $skippedTooLong = 0;

    try {
        $ownsTransaction = !$conn->inTransaction();
        if ($ownsTransaction) $conn->beginTransaction();
        $conn->query('SELECT id FROM log_speak_history LIMIT 0');

        if ($replacement === null) {
            $stmtUpdateLog = $conn->prepare("UPDATE log_speak SET speak_suscess = 1 WHERE words = :wordsearch
                AND speak_suscess = 0 AND BINARY CONCAT('{', words, ':', words_speak, '}') = BINARY :mapping");
            $stmtUpdateLog->bindValue(':mapping', $bookSpeak, PDO::PARAM_STR);
        } else {
            $stmtUpdateLog = $conn->prepare('UPDATE log_speak SET words_speak = :replacement, speak_suscess = 1
                WHERE words = :wordsearch AND speak_suscess = 0 AND BINARY words_speak = BINARY :expected');
            $stmtUpdateLog->bindValue(':replacement', $replacement, PDO::PARAM_STR);
            $stmtUpdateLog->bindValue(':expected', $expected, PDO::PARAM_STR);
        }
        $stmtUpdateLog->bindParam(':wordsearch', $wordsearch, PDO::PARAM_STR);
        $stmtUpdateLog->execute();
        if ($stmtUpdateLog->rowCount() !== 1) {
            if ($ownsTransaction) $conn->rollBack();
            return ['ok' => false, 'message' => 'คำอ่านเปลี่ยนแล้วหรือนำไปใช้แล้ว กรุณาโหลดใหม่', 'skipped_too_long' => 0];
        }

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

            if (mb_strlen($newBookSpeak, 'UTF-8') > SPEECH_BOOK_SPEAK_MAX_LEN) {
                $skippedTooLong++;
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
                } else {
                    continue;
                }
            } else {
                $newBookSpeak = $bookSpeak;
            }

            if (mb_strlen($newBookSpeak, 'UTF-8') > SPEECH_BOOK_SPEAK_MAX_LEN) {
                $skippedTooLong++;
                continue;
            }

            if ($existing) {
                $stmtUpd = $conn->prepare(
                    'UPDATE log_speak_result SET book_speak = :new WHERE book_id = :b AND book_pages = :p AND book_lines = :l'
                );
                $stmtUpd->bindParam(':new', $newBookSpeak, PDO::PARAM_STR);
                $stmtUpd->bindParam(':b', $row['book_id'], PDO::PARAM_INT);
                $stmtUpd->bindParam(':p', $row['book_pages'], PDO::PARAM_INT);
                $stmtUpd->bindParam(':l', $row['book_lines'], PDO::PARAM_INT);
                $stmtUpd->execute();
            } else {
                $stmtIns = $conn->prepare(
                    'INSERT INTO log_speak_result (book_id, book_pages, book_lines, book_speak) VALUES (:b, :p, :l, :s)'
                );
                $stmtIns->bindParam(':b', $row['book_id'], PDO::PARAM_INT);
                $stmtIns->bindParam(':p', $row['book_pages'], PDO::PARAM_INT);
                $stmtIns->bindParam(':l', $row['book_lines'], PDO::PARAM_INT);
                $stmtIns->bindParam(':s', $newBookSpeak, PDO::PARAM_STR);
                $stmtIns->execute();
            }

            foreach (['sounds/books_', 'sounds/search_'] as $prefix) {
                $folder = $prefix . $row['book_id'] . '/pages_' . $row['book_pages'];
                if (file_exists($folder) && is_dir($folder)) {
                    $folderCreator->deleteMp3Files($folder);
                }
            }
        }

        if ($ownsTransaction) $conn->commit();
        return ['ok' => true, 'message' => 'บันทึกข้อมูลสำเร็จ', 'skipped_too_long' => $skippedTooLong];
    } catch (Throwable $e) {
        if (($ownsTransaction ?? false) && $conn->inTransaction()) {
            $conn->rollBack();
        }
        return ['ok' => false, 'message' => $e->getMessage(), 'skipped_too_long' => $skippedTooLong];
    }
}

/**
 * ใช้งานจริงหลายคำพร้อมกัน — แต่ละคำอยู่ใน transaction ของตัวเอง (เรียก
 * sp_apply_one ทีละคำ) คำใดคำหนึ่งล้มเหลวไม่ทำให้คำอื่นใน batch เสียหายไปด้วย
 *
 * $words: array ของคำต้นฉบับ (ไม่รับ book_speak จาก client ต่อคำ — ดึง
 * words_speak ของคำนั้นจาก log_speak เองเสมอ กันข้อมูลไม่ตรงกับที่แอดมิน
 * เห็นตอนเลือกในหน้าเว็บ และกันพารามิเตอร์ขนาดใหญ่ผิดปกติจาก client)
 */
function sp_apply_bulk(PDO $conn, array $words): array
{
    $results = [
        'applied' => 0,
        'not_found' => 0,
        'failed' => 0,
        'skipped_too_long_total' => 0,
        'details' => [],
    ];

    foreach ($words as $word) {
        $word = (string) $word;
        if ($word === '') {
            continue;
        }

        $stmt = $conn->prepare('SELECT words_speak FROM log_speak WHERE words = :w');
        $stmt->bindValue(':w', $word, PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $results['not_found']++;
            $results['details'][] = ['words' => $word, 'ok' => false, 'message' => 'ไม่พบคำนี้ใน log_speak'];
            continue;
        }

        $bookSpeak = '{' . $word . ':' . $row['words_speak'] . '}';
        $outcome = sp_apply_one($conn, $word, $bookSpeak);

        if ($outcome['ok']) {
            $results['applied']++;
        } else {
            $results['failed']++;
        }
        $results['skipped_too_long_total'] += $outcome['skipped_too_long'];
        $results['details'][] = [
            'words' => $word,
            'ok' => $outcome['ok'],
            'message' => $outcome['message'],
            'skipped_too_long' => $outcome['skipped_too_long'],
        ];
    }

    return $results;
}
