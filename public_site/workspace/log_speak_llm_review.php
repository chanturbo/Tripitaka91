<?php
/**
 * log_speak_llm_review.php
 *
 * Surfaces + resolves tools/log_speak_review/llm_review.py's verdicts from
 * log_speak_llm_verdict (see tools/log_speak_review_migration/migration.sql
 * and LOG_SPEAK_LLM_REVIEW.md for the full design).
 *
 * Unlike log_edit_llm_review.php (pure read-only reporting -- applying a
 * correction stays bulk_apply_safe.py's job), this file DOES write:
 * verdict "ok" rows are safe to auto-apply (the LLM only reformatted an
 * already-correct reading with hyphens), but "needs_fix"/"uncertain" rows
 * were AUTHORED by the LLM, not just judged -- those go through an admin
 * review queue here (accept / edit-and-accept / reject) instead of being
 * written automatically. Both paths reuse sp_apply_one() (from
 * speech_bulk_apply.php) for the speak_suscess flip + mp3 cache-busting +
 * legacy book_speak/log_speak_result bookkeeping, exactly like the
 * existing single-word "ใช้งานจริง" admin action -- the only new part is
 * updating log_speak.words_speak itself first (sp_apply_one never touches
 * words_speak, since the existing single-word flow assumes the reporter's
 * own words_speak is already what should go live).
 */

/**
 * Verdict counts (ok/needs_fix/uncertain, split pending vs resolved/applied)
 * plus a sample of unresolved needs_fix/uncertain rows for the review queue.
 */
function sl_llm_review_summary(PDO $conn, int $limit = 50, int $page = 1, array $input = []): array
{
    require_once __DIR__ . '/web_list_page.php';
    $counts = [];
    $stmt = $conn->query(
        'SELECT verdict, (resolved_at IS NULL) AS pending, COUNT(*) AS n
         FROM log_speak_llm_verdict GROUP BY verdict, pending'
    );
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $v = $row['verdict'];
        if (!isset($counts[$v])) {
            $counts[$v] = ['total' => 0, 'pending' => 0, 'done' => 0];
        }
        $n = (int) $row['n'];
        $counts[$v]['total'] += $n;
        $counts[$v][((int) $row['pending'] === 1) ? 'pending' : 'done'] += $n;
    }

    $sql = "SELECT v.words, l.words_speak AS current_words_speak, v.suggested_words_speak,
                v.verdict, v.reason, v.reviewed_at
         FROM log_speak_llm_verdict v
         JOIN log_speak l ON l.words = v.words
         WHERE v.verdict IN ('needs_fix', 'uncertain') AND v.resolved_at IS NULL";
    $order = web_list_order($input, [
        'word' => 'v.words', 'reading' => 'l.words_speak', 'proposed' => 'v.suggested_words_speak',
        'verdict' => 'v.verdict', 'note' => 'v.reason',
    ], 'v.reviewed_at DESC, v.words');
    return ['counts' => $counts] + web_list_page($conn, $sql, $order, [], $page, $limit);
}

function sl_apply_ok_verdicts(PDO $conn, string $adminUsername, int $limit = 300): array
{
    $stmt = $conn->prepare("SELECT words FROM log_speak_llm_verdict
        WHERE verdict = 'ok' AND resolved_at IS NULL AND source_words_speak IS NOT NULL
          AND suggested_words_speak <> '' ORDER BY reviewed_at, words LIMIT :limit");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $words = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $counts = ['applied' => 0, 'skipped' => 0, 'failed' => 0];
    foreach ($words as $word) {
        $result = sl_resolve_verdict($conn, $word, 'accept', null, $adminUsername);
        $counts[$result['ok'] ? 'applied' : (!empty($result['stale']) ? 'skipped' : 'failed')]++;
    }
    return $counts + ['remaining' => count($words) === $limit && $counts['failed'] < count($words)];
}

function sl_resolve_verdict(PDO $conn, string $words, string $action, ?string $customWordsSpeak, string $adminUsername): array
{
    if (!in_array($action, ['reject', 'accept', 'edit_accept'], true)) {
        return ['ok' => false, 'message' => 'การกระทำไม่ถูกต้อง'];
    }
    $conn->beginTransaction();
    try {
        $speech = $conn->prepare('SELECT words_speak, speak_suscess FROM log_speak WHERE words = ? FOR UPDATE');
        $speech->execute([$words]);
        $current = $speech->fetch(PDO::FETCH_ASSOC);
        $stmt = $conn->prepare('SELECT suggested_words_speak, source_words_speak FROM log_speak_llm_verdict
            WHERE words = ? AND resolved_at IS NULL FOR UPDATE');
        $stmt->execute([$words]);
        $verdict = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$verdict) {
            $conn->rollBack();
            return ['ok' => false, 'stale' => true, 'message' => 'ไม่พบผลตรวจที่รอดำเนินการ'];
        }
        if ($action === 'reject') {
            sl_mark_resolved($conn, $words, $adminUsername);
            $conn->commit();
            return ['ok' => true, 'message' => 'ปิดข้อเสนอของ AI แล้ว'];
        }
        if ($verdict['source_words_speak'] === null) {
            $conn->rollBack();
            return ['ok' => false, 'message' => 'ผลตรวจนี้ไม่มีข้อความฉบับที่ตรวจ กรุณาตรวจใหม่'];
        }
        if (!$current || (int) $current['speak_suscess'] !== 0 || $current['words_speak'] !== $verdict['source_words_speak']) {
            sl_mark_resolved($conn, $words, $adminUsername);
            $conn->commit();
            return ['ok' => false, 'stale' => true, 'message' => 'คำอ่านเปลี่ยนหรือถูกนำไปใช้ไปแล้ว กรุณาตรวจฉบับล่าสุด'];
        }
        $replacement = trim((string) ($action === 'edit_accept' ? $customWordsSpeak : $verdict['suggested_words_speak']));
        if ($replacement === '' || mb_strlen($replacement, 'UTF-8') > 255) {
            $conn->rollBack();
            return ['ok' => false, 'message' => 'ระบุคำอ่านไม่เกิน 255 อักขระ'];
        }
        $conn->prepare('SET @tri91_editor = ?')->execute([$adminUsername]);
        $outcome = sp_apply_one($conn, $words, '{' . $words . ':' . $replacement . '}', $current['words_speak'], $replacement);
        if (!$outcome['ok']) {
            $conn->rollBack();
            return $outcome;
        }
        sl_mark_resolved($conn, $words, $adminUsername);
        $conn->commit();
        return ['ok' => true, 'message' => 'บันทึกคำอ่านและใช้งานจริงแล้ว'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) $conn->rollBack();
        throw $error;
    }
}

function sl_mark_resolved(PDO $conn, string $words, string $adminUsername): void
{
    $conn->prepare('UPDATE log_speak_llm_verdict SET resolved_at = NOW(), resolved_by = ? WHERE words = ? AND resolved_at IS NULL')
        ->execute([$adminUsername, $words]);
}
