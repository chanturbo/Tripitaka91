<?php
/**
 * user_permissions.php
 *
 * สิทธิ์ "ลงคะแนนยืนยัน" (ขั้นที่ 1) ของสมาชิก แยกจากสิทธิ์อนุมัติใช้จริง
 * (ขั้นที่ 2) ซึ่งยังเป็นของผู้ดูแลระบบเท่านั้น
 *
 *   voice   → users.permission_voice   ยืนยันคำอ่าน (log_speak)
 *   logedit → users.permission_logedit ยืนยันคำผิด-คำถูก (log_edit)
 *
 * ผู้ดูแลระบบ (level_access = 1) มีทั้งสองสิทธิ์โดยอัตโนมัติ
 * อ่านจากฐานข้อมูลสดทุกครั้ง ไม่เชื่อค่าที่แอปหรือ session แคชไว้
 * เพื่อให้การถอนสิทธิ์มีผลทันที
 */

const TRI91_PERMISSION_COLUMNS = [
    'voice' => 'permission_voice',
    'logedit' => 'permission_logedit',
];

const TRI91_PERMISSION_DENIED = [
    'voice' => 'คุณยังไม่ได้รับสิทธิ์ยืนยันคำอ่าน กรุณาติดต่อผู้ดูแลระบบ',
    'logedit' => 'คุณยังไม่ได้รับสิทธิ์ยืนยันคำผิด-คำถูก กรุณาติดต่อผู้ดูแลระบบ',
];

/** คืนสิทธิ์ทั้งหมดของบัญชีนี้ เช่น ['voice' => true, 'logedit' => false] */
function tri91_user_permissions(PDO $conn, string $username): array
{
    $none = array_fill_keys(array_keys(TRI91_PERMISSION_COLUMNS), false);
    if (trim($username) === '') {
        return $none;
    }
    $stmt = $conn->prepare(
        'SELECT active, level_access, permission_voice, permission_logedit
         FROM users WHERE username = :username LIMIT 1'
    );
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row === false || (int) $row['active'] !== 1) {
        return $none;
    }
    $isAdmin = (int) $row['level_access'] === 1;
    $result = [];
    foreach (TRI91_PERMISSION_COLUMNS as $kind => $column) {
        $result[$kind] = $isAdmin || (int) $row[$column] === 1;
    }
    return $result;
}

function tri91_user_can(PDO $conn, string $username, string $kind): bool
{
    return tri91_user_permissions($conn, $username)[$kind] ?? false;
}

function tri91_permission_denied_message(string $kind): string
{
    return TRI91_PERMISSION_DENIED[$kind] ?? 'คุณยังไม่ได้รับสิทธิ์นี้';
}

/**
 * มอบหรือถอนสิทธิ์ลงคะแนนยืนยัน ผู้เรียกต้องตรวจว่าเป็นผู้ดูแลก่อนเสมอ
 * บันทึกลง user_activity_log ด้วยรูปแบบเดียวกับการมอบสิทธิ์เสียงเดิม
 */
function tri91_set_permission(PDO $conn, string $target, string $kind, bool $grant, string $actorEmail, string $actorUsername): array
{
    $column = TRI91_PERMISSION_COLUMNS[$kind] ?? null;
    if ($column === null) {
        return ['success' => false, 'message' => 'ไม่รู้จักสิทธิ์นี้'];
    }
    $find = $conn->prepare('SELECT username FROM users WHERE username = :username LIMIT 1');
    $find->bindValue(':username', $target, PDO::PARAM_STR);
    $find->execute();
    $username = $find->fetchColumn();
    if ($username === false) {
        return ['success' => false, 'message' => 'ไม่พบผู้ใช้'];
    }
    $level = $grant ? 1 : 0;
    $stmt = $conn->prepare("UPDATE users SET $column = :level WHERE username = :username");
    $stmt->bindValue(':level', $level, PDO::PARAM_INT);
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    $log = $conn->prepare('INSERT INTO user_activity_log (user_email, activity) VALUES (:email, :activity)');
    $log->bindValue(':email', $actorEmail, PDO::PARAM_STR);
    $log->bindValue(':activity', "$username $column updated to $level by $actorUsername", PDO::PARAM_STR);
    $log->execute();
    $label = $kind === 'voice' ? 'สิทธิ์ยืนยันเสียงอ่าน' : 'สิทธิ์ยืนยันคำผิด-คำถูก';
    return ['success' => true, 'message' => ($grant ? 'กำหนด' : 'ยกเลิก') . $label . 'สำเร็จ'];
}

function tri91_admin_log(PDO $conn, string $actorEmail, string $activity): void
{
    $log = $conn->prepare('INSERT INTO user_activity_log (user_email, activity) VALUES (:email, :activity)');
    $log->bindValue(':email', $actorEmail, PDO::PARAM_STR);
    $log->bindValue(':activity', $activity, PDO::PARAM_STR);
    $log->execute();
}

function tri91_find_username(PDO $conn, string $target): ?string
{
    $find = $conn->prepare('SELECT username FROM users WHERE username = :username LIMIT 1');
    $find->bindValue(':username', $target, PDO::PARAM_STR);
    $find->execute();
    $username = $find->fetchColumn();
    return $username === false ? null : (string) $username;
}

/** ยืนยันการสมัคร (active = 1) ผู้เรียกต้องตรวจว่าเป็นผู้ดูแลก่อนเสมอ */
function tri91_confirm_registration(PDO $conn, string $target, string $actorEmail, string $actorUsername): array
{
    $username = tri91_find_username($conn, $target);
    if ($username === null) {
        return ['success' => false, 'message' => 'ไม่พบผู้ใช้'];
    }
    $stmt = $conn->prepare('UPDATE users SET active = 1 WHERE username = :username');
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    tri91_admin_log($conn, $actorEmail, "$username registration confirmed by $actorUsername");
    return ['success' => true, 'message' => "ยืนยันการสมัครสมาชิก $username สำเร็จ"];
}

/** รหัสผ่านชั่วคราวแบบสุ่ม ตัดตัวที่สับสนง่าย (0/O, 1/l/I) ออก */
function tri91_temporary_password(int $length = 10): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $password = '';
    for ($i = 0; $i < $length; $i++) {
        $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $password;
}

/**
 * รีเซ็ตรหัสผ่าน ผู้เรียกต้องตรวจว่าเป็นผู้ดูแลก่อนเสมอ
 * $newPassword เป็น null = สุ่มรหัสชั่วคราวให้ และส่งกลับใน temporary_password
 * ให้ผู้ดูแลแจ้งเจ้าของบัญชีเอง (ไม่ตั้งเป็นค่าคงที่ที่เดาได้แบบ endpoint เดิม)
 */
function tri91_reset_password(PDO $conn, string $target, ?string $newPassword, string $actorEmail, string $actorUsername): array
{
    $username = tri91_find_username($conn, $target);
    if ($username === null) {
        return ['success' => false, 'message' => 'ไม่พบผู้ใช้'];
    }
    $generated = $newPassword === null;
    if ($generated) {
        $newPassword = tri91_temporary_password();
    } elseif (strlen($newPassword) < 6) {
        return ['success' => false, 'message' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร'];
    }
    $stmt = $conn->prepare('UPDATE users SET password = :password WHERE username = :username');
    $stmt->bindValue(':password', password_hash($newPassword, PASSWORD_DEFAULT), PDO::PARAM_STR);
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    tri91_admin_log($conn, $actorEmail, "$username password reset by $actorUsername");
    $result = ['success' => true, 'message' => "รีเซ็ตรหัสผ่านของ $username สำเร็จ"];
    if ($generated) {
        $result['temporary_password'] = $newPassword;
    }
    return $result;
}

/**
 * ตั้งหรือถอนสิทธิ์ Admin (level_access 1/2) ผู้เรียกต้องตรวจว่าเป็นผู้ดูแลก่อนเสมอ
 * ถอนสิทธิ์ Admin ของตัวเองไม่ได้ กันระบบไม่เหลือผู้ดูแล
 */
function tri91_set_admin(PDO $conn, string $target, bool $grant, string $actorEmail, string $actorUsername): array
{
    $find = $conn->prepare('SELECT username FROM users WHERE username = :username LIMIT 1');
    $find->bindValue(':username', $target, PDO::PARAM_STR);
    $find->execute();
    $username = $find->fetchColumn();
    if ($username === false) {
        return ['success' => false, 'message' => 'ไม่พบผู้ใช้'];
    }
    // เทียบแบบไม่สนตัวพิมพ์ ให้ตรงกับ collation ของ MySQL ที่ UPDATE ใช้จับคู่แถว
    if (!$grant && strcasecmp($username, $actorUsername) === 0) {
        return ['success' => false, 'message' => 'ไม่สามารถยกเลิกสิทธิ์ Admin ของตัวเองได้'];
    }
    $level = $grant ? 1 : 2;
    $stmt = $conn->prepare('UPDATE users SET level_access = :level WHERE username = :username');
    $stmt->bindValue(':level', $level, PDO::PARAM_INT);
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    $log = $conn->prepare('INSERT INTO user_activity_log (user_email, activity) VALUES (:email, :activity)');
    $log->bindValue(':email', $actorEmail, PDO::PARAM_STR);
    $log->bindValue(':activity', "$username level_access updated to $level by $actorUsername", PDO::PARAM_STR);
    $log->execute();
    return ['success' => true, 'message' => $grant ? 'กำหนดสิทธิ์ Admin สำเร็จ' : 'ยกเลิกสิทธิ์ Admin สำเร็จ'];
}
