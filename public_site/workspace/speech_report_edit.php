<?php

function speech_report_edit(PDO $conn, string $username, array $input): array
{
    $fail = static fn (string $message): array => ['success' => false, 'message' => $message];
    $words = is_string($input['words'] ?? null) ? $input['words'] : '';
    $reading = is_string($input['words_speak'] ?? null) ? trim($input['words_speak']) : '';
    $comments = is_string($input['comments'] ?? null) ? trim($input['comments']) : null;
    if (trim($words) === '' || $reading === '' || mb_strlen($words, 'UTF-8') > 255
        || mb_strlen($reading, 'UTF-8') > 255 || mb_strlen($comments ?? '', 'UTF-8') > 250) {
        return $fail('กรุณาระบุคำอ่านไม่เกิน 255 อักขระ และหมายเหตุไม่เกิน 250 อักขระ');
    }

    $conn->beginTransaction();
    try {
        $query = $conn->prepare('SELECT words, words_speak, comments, words_comfirm, speak_suscess FROM log_speak
            WHERE words = :words AND username = :username FOR UPDATE');
        $query->execute(['words' => $words, 'username' => $username]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['words'] !== $words || (int) $row['speak_suscess'] !== 0 || (int) $row['words_comfirm'] !== 0) {
            $conn->rollBack();
            return $fail('แก้ไขได้เฉพาะคำอ่านของตนเองที่ยังไม่มีการยืนยันและยังไม่ถูกนำไปใช้');
        }
        if ((array_key_exists('expected_reading', $input) && $input['expected_reading'] !== (string) $row['words_speak'])
            || (array_key_exists('expected_comments', $input) && $input['expected_comments'] !== (string) $row['comments'])) {
            $conn->rollBack();
            return $fail('มีการแก้ไขรายการนี้แล้ว กรุณาโหลดข้อมูลล่าสุดก่อนบันทึก');
        }

        $comment = $comments === null ? $row['comments'] : ($comments === '' ? '-' : $comments);
        if ($reading !== $row['words_speak'] && $conn->query("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'log_speak_llm_verdict'")->fetchColumn()) {
            $review = $conn->prepare('SELECT 1 FROM log_speak_llm_verdict WHERE words = ? AND resolved_at IS NULL');
            $review->execute([$row['words']]);
            if ($review->fetchColumn()) {
                $conn->rollBack();
                return $fail('คำอ่านนี้มีผลตรวจรอผู้ดูแลพิจารณา กรุณาให้ผู้ดูแลตรวจรายการก่อนแก้ไข');
            }
        }
        if ($reading !== $row['words_speak'] || $comment !== $row['comments']) {
            $conn->prepare('UPDATE log_speak SET words_speak = :reading, comments = :comments, words_dataaddedit = NOW()
                WHERE words = :words AND username = :username')->execute([
                'reading' => $reading, 'comments' => $comment, 'words' => $row['words'], 'username' => $username,
            ]);
        }
        $conn->commit();
        return ['success' => true, 'message' => 'บันทึกคำอ่านแล้ว รอสมาชิกตรวจและยืนยัน'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}
