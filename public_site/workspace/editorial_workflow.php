<?php

require_once __DIR__ . '/log_edit_proposal.php';

function editorial_result(bool $ok, string $message): array
{
    return ['success' => $ok, 'message' => $message];
}

function editorial_set_actor(PDO $conn, string $username): void
{
    $conn->prepare('SET @tri91_editor = ?')->execute([$username]);
}

function editorial_readings(PDO $conn): array
{
    return $conn->query("SELECT words, words_speak FROM log_speak WHERE speak_suscess = 1 AND words <> ''")
        ->fetchAll(PDO::FETCH_KEY_PAIR);
}

function editorial_audio_impact(string $before, string $after, array $readings, array $reported = []): array
{
    $lost = $added = $unknown = [];
    foreach ($readings as $word => $reading) {
        $word = (string) $word;
        if ($word === '') continue;
        $oldCount = substr_count($before, $word);
        $newCount = substr_count($after, $word);
        if ($oldCount > $newCount) $lost[$word] = $reading;
        if ($newCount > $oldCount) $added[$word] = $reading;
    }
    foreach ($reported as $words) {
        foreach (explode(',', (string) $words) as $word) {
            $word = trim($word);
            if ($word !== '' && !isset($readings[$word]) && substr_count($after, $word) > substr_count($before, $word)) {
                $unknown[$word] = $word;
            }
        }
    }
    return ['lost' => (object) $lost, 'added' => (object) $added, 'unknown' => array_values($unknown)];
}

function editorial_apply_text(PDO $conn, array $input, string $actor): array
{
    $position = le_proposal_position($input);
    $proposal = $input['proposal'] ?? null;
    $revision = $input['revision'] ?? null;
    if (!$position || !is_string($proposal) || !is_string($revision)) return editorial_result(false, 'ข้อมูลอนุมัติไม่ครบ');
    $conn->beginTransaction();
    try {
        $detail = le_proposal_detail($conn, $position, true);
        if (!$detail || !hash_equals($detail['revision'], $revision)) {
            $conn->rollBack();
            return editorial_result(false, 'ข้อมูลเปลี่ยนแล้ว กรุณาโหลดรายการล่าสุด');
        }
        if ($detail['returned_for_revision']) {
            $conn->rollBack();
            return editorial_result(false, 'รายการนี้ถูกส่งกลับแก้ไขแล้ว');
        }
        $confirmed = false;
        foreach ($detail['reports'] as $report) {
            if ($report['book_detail_new'] === $proposal && (int) $report['book_confirm'] >= 1) $confirmed = true;
        }
        if (!$confirmed || trim($proposal) === '' || mb_strlen($proposal, 'UTF-8') > 150 || trim($proposal) === trim($detail['current_text'])) {
            $conn->rollBack();
            return editorial_result(false, 'เลือกข้อเสนอที่มีสมาชิกยืนยันและต่างจากตัวบทปัจจุบัน');
        }

        $lineWhere = 'book_id = :book AND book_pages = :page AND book_pages_sub = :page_sub AND book_lines = :line';
        $old = $conn->prepare("SELECT book_detail_old FROM tripitaka91_91book_line WHERE $lineWhere");
        $old->execute($position);
        $snapshot = $old->fetch(PDO::FETCH_ASSOC);
        $reason = trim((string)($input['reason'] ?? ''));
        if (mb_strlen($reason,'UTF-8')>2000) {
            $conn->rollBack();
            return editorial_result(false,'กรุณาระบุเหตุผลไม่เกิน 2,000 ตัวอักษร');
        }
        $conn->prepare('SET @tri91_reason = ?')->execute([$reason]);
        $conn->prepare('INSERT INTO log_edit_history (tripitaka91_book, tripitaka91_page, tripitaka91_page_sub,
            tripitaka91_line, book_detail_before, book_detail_old_before, book_detail_after, applied_by, source)
            VALUES (:book, :page, :page_sub, :line, :before, :old, :after, :actor, \'admin_confirm\')')
            ->execute($position + ['before' => $detail['current_text'], 'old' => $snapshot['book_detail_old'], 'after' => $proposal, 'actor' => $actor]);
        $historyId = (int) $conn->lastInsertId();
        // The history trigger also covers other writers such as the batch tool.
        $conn->prepare('INSERT IGNORE INTO log_edit_audio_review (history_id) VALUES (?)')->execute([$historyId]);
        $conn->prepare("UPDATE tripitaka91_91book_line SET book_detail_old = :before, book_detail = :after WHERE $lineWhere")
            ->execute($position + ['before' => $detail['current_text'], 'after' => $proposal]);
        $conn->prepare('UPDATE log_edit SET book_suscess = 1 WHERE tripitaka91_book = :book
            AND tripitaka91_page = :page AND tripitaka91_page_sub = :page_sub AND tripitaka91_line = :line AND book_suscess = 0')
            ->execute($position);
        $impact = editorial_audio_impact($detail['current_text'], $proposal, editorial_readings($conn),
            array_column($detail['reports'], 'tripitaka91_wordcorrect'));
        $conn->commit();
        return editorial_result(true, 'อนุมัติตัวบทแล้ว และส่งเข้าคิวตรวจเสียงอ่าน') + ['impact' => $impact, 'history_id' => $historyId];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function editorial_speech_dispute(PDO $conn, string $word, string $reading, string $reason, string $username): array
{
    if ($word === '' || trim($reason) === '' || mb_strlen($reason, 'UTF-8') > 2000) {
        return editorial_result(false, 'ระบุคำและเหตุผลไม่เกิน 2,000 อักขระ');
    }
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare('SELECT words_speak FROM log_speak WHERE words = ? AND speak_suscess = 1 FOR UPDATE');
        $stmt->execute([$word]);
        if ($stmt->fetchColumn() !== $reading) {
            $conn->rollBack();
            return editorial_result(false, 'คำอ่านที่ใช้งานเปลี่ยนแล้ว กรุณาโหลดใหม่');
        }
        $pending = $conn->prepare('SELECT id FROM log_speak_dispute WHERE words = ? AND username = ? AND resolved_at IS NULL');
        $pending->execute([$word, $username]);
        if ($pending->fetchColumn()) {
            $conn->rollBack();
            return editorial_result(false, 'คุณมีข้อโต้แย้งของคำนี้ที่รอตรวจอยู่');
        }
        $history = $conn->prepare('SELECT id FROM log_speak_history WHERE words = ? ORDER BY id DESC LIMIT 1');
        $history->execute([$word]);
        $conn->prepare('INSERT INTO log_speak_dispute (words, username, reading, history_id, reason) VALUES (?, ?, ?, ?, ?)')
            ->execute([$word, $username, $reading, $history->fetchColumn() ?: null, trim($reason)]);
        $conn->commit();
        return editorial_result(true, 'ส่งข้อโต้แย้งแล้ว รอผู้ดูแลตรวจสอบ');
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function editorial_confirm_speech(PDO $conn, string $word, string $expected, string $username): array
{
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare('SELECT words_speak FROM log_speak WHERE words = ? AND speak_suscess = 0 FOR UPDATE');
        $stmt->execute([$word]);
        if ($expected === '' || $stmt->fetchColumn() !== $expected) {
            $conn->rollBack();
            return editorial_result(false, 'คำอ่านเปลี่ยนแล้ว กรุณาโหลดใหม่');
        }
        $existing = $conn->prepare('SELECT 1 FROM log_speak_confirm WHERE words = ? AND tripitaka91_user = ?');
        $existing->execute([$word, $username]);
        if ($existing->fetchColumn()) {
            $conn->rollBack();
            return editorial_result(false, 'คุณยืนยันคำอ่านนี้แล้ว');
        }
        $conn->prepare('INSERT INTO log_speak_confirm (words, tripitaka91_user, tripitaka91_ip) VALUES (?, ?, ?)')
            ->execute([$word, $username, $_SERVER['REMOTE_ADDR'] ?? '']);
        $conn->prepare('UPDATE log_speak SET words_comfirm=COALESCE(words_comfirm, 0)+1 WHERE words=?')->execute([$word]);
        $conn->commit();
        return editorial_result(true, 'บันทึกการยืนยันแล้ว รอผู้ดูแลนำคำอ่านไปใช้');
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function editorial_resolve_speech(PDO $conn, int $id, string $decision, string $actor): array
{
    if ($id < 1 || !in_array($decision, ['revert', 'reject'], true)) return editorial_result(false, 'ข้อมูลไม่ถูกต้อง');
    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare('SELECT * FROM log_speak_dispute WHERE id = ? AND resolved_at IS NULL FOR UPDATE');
        $stmt->execute([$id]);
        $dispute = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$dispute) {
            $conn->rollBack();
            return editorial_result(false, 'ไม่พบข้อโต้แย้งที่รอตรวจ');
        }
        if ($decision === 'revert') {
            $word = $dispute['words'];
            $reading = $conn->prepare('SELECT words_speak, speak_suscess FROM log_speak WHERE words = ? FOR UPDATE');
            $reading->execute([$word]);
            $current = $reading->fetch(PDO::FETCH_ASSOC);
            $history = $conn->prepare('SELECT * FROM log_speak_history WHERE words = ? ORDER BY id DESC LIMIT 1');
            $history->execute([$word]);
            $before = $history->fetch(PDO::FETCH_ASSOC);
            if (!$current || (int) $current['speak_suscess'] !== 1 || $current['words_speak'] !== $dispute['reading']
                || !$before || (string) $before['id'] !== (string) $dispute['history_id']
                || $before['reading_after'] !== $current['words_speak'] || (int) $before['applied_after'] !== 1) {
                $conn->rollBack();
                return editorial_result(false, 'ไม่มีประวัติที่ตรงกับคำอ่านฉบับนี้ หรือคำอ่านถูกเปลี่ยนไปแล้ว');
            }
            editorial_set_actor($conn, $actor);
            $conn->prepare('UPDATE log_speak SET words_speak = ?, speak_suscess = ?, words_comfirm = 0 WHERE words = ?')
                ->execute([$before['reading_before'] ?? $current['words_speak'], $before['applied_before'], $word]);
            $conn->prepare('DELETE FROM log_speak_confirm WHERE words = ?')->execute([$word]);
        }
        $conn->prepare('UPDATE log_speak_dispute SET resolved_at = NOW(), resolved_by = ?, decision = ? WHERE id = ?')
            ->execute([$actor, $decision, $id]);
        $conn->commit();
        return editorial_result(true, $decision === 'revert' ? 'คืนคำอ่านก่อนแก้แล้ว' : 'ปิดข้อโต้แย้งแล้ว');
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}
