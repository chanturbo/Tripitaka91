<?php
/**
 * title_edit.php
 *
 * แก้ชื่อหัวข้อธรรม (tripitaka91_91title.tripitaka91_title) ผู้เรียกต้องตรวจว่าเป็น
 * ผู้ดูแลก่อนเสมอ ใช้แทน showtitleedit.php เดิมที่เชื่อแค่ token กลางของแอป
 *
 * เขียนตารางเหมือนเดิมทุกอย่าง: log_edit91title เก็บผู้แก้ล่าสุดของหัวข้อนั้น
 * (แถวเดียวต่อหัวข้อ) และบันทึก user_activity_log เพิ่ม พร้อมข้อความเดิม
 * เผื่อต้องย้อนกลับด้วยมือ
 */

function tri91_edit_title(PDO $conn, string $no, string $code, string $title, string $actorEmail, string $actorUsername): array
{
    $title = trim($title);
    if ($no === '' || !ctype_digit($no) || trim($code) === '') {
        return ['success' => false, 'message' => 'ข้อมูลหัวข้อไม่ครบ'];
    }
    if ($title === '') {
        return ['success' => false, 'message' => 'กรุณาป้อนข้อมูลให้ครบถ้วน'];
    }
    if (mb_strlen($title, 'UTF-8') > 2000) {
        return ['success' => false, 'message' => 'ข้อความยาวเกินไป'];
    }

    $conn->beginTransaction();
    try {
        $find = $conn->prepare(
            'SELECT tripitaka91_title FROM tripitaka91_91title
             WHERE tripitaka91_no = :no AND tripitaka91_code = :code LIMIT 1 FOR UPDATE'
        );
        $find->bindValue(':no', (int) $no, PDO::PARAM_INT);
        $find->bindValue(':code', $code, PDO::PARAM_STR);
        $find->execute();
        $before = $find->fetchColumn();
        if ($before === false) {
            $conn->rollBack();
            return ['success' => false, 'message' => 'ไม่พบหัวข้อนี้'];
        }
        if ($before === $title) {
            $conn->rollBack();
            return ['success' => false, 'message' => 'ข้อความเหมือนเดิม ไม่มีอะไรเปลี่ยน'];
        }

        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        $exists = $conn->prepare('SELECT 1 FROM log_edit91title WHERE tripitaka91_no = :no AND tripitaka91_code = :code');
        $exists->execute(['no' => (int) $no, 'code' => $code]);
        $log = $exists->fetchColumn()
            ? $conn->prepare('UPDATE log_edit91title SET tripitaka91_user = :user, tripitaka91_ip = :ip
                              WHERE tripitaka91_no = :no AND tripitaka91_code = :code')
            : $conn->prepare('INSERT INTO log_edit91title (tripitaka91_no, tripitaka91_code, tripitaka91_user, tripitaka91_ip)
                              VALUES (:no, :code, :user, :ip)');
        $log->execute(['no' => (int) $no, 'code' => $code, 'user' => $actorUsername, 'ip' => $ip]);

        $update = $conn->prepare(
            'UPDATE tripitaka91_91title SET tripitaka91_title = :title
             WHERE tripitaka91_no = :no AND tripitaka91_code = :code'
        );
        $update->execute(['title' => $title, 'no' => (int) $no, 'code' => $code]);

        $activity = $conn->prepare('INSERT INTO user_activity_log (user_email, activity) VALUES (:email, :activity)');
        $activity->execute([
            'email' => $actorEmail,
            'activity' => "title $no/$code edited by $actorUsername (before: " . mb_substr((string) $before, 0, 250, 'UTF-8') . ')',
        ]);
        $conn->commit();
        return ['success' => true, 'message' => 'บันทึกข้อมูลเรียบร้อยแล้ว'];
    } catch (Throwable $error) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $error;
    }
}
