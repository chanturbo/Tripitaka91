<?php

function change_tripitaka_password(PDO $conn, string $username, mixed $current, mixed $next, mixed $confirmation): array
{
    $failure = static fn (int $status, string $message): array => [
        'success' => false, 'message' => $message, 'status' => $status,
    ];
    if (!is_string($current) || $current === '' || str_contains($current, "\0")
        || !is_string($next) || !mb_check_encoding($next, 'UTF-8') || str_contains($next, "\0")
        || trim($next) === '' || mb_strlen($next, 'UTF-8') < 6 || strlen($next) > 72) {
        return $failure(422, 'กรุณากรอกรหัสผ่านเดิม และตั้งรหัสใหม่อย่างน้อย 6 ตัวอักษรและไม่เกิน 72 ไบต์');
    }
    if ($next !== $confirmation) {
        return $failure(422, 'รหัสผ่านใหม่และการยืนยันไม่ตรงกัน');
    }

    $account = $conn->prepare('SELECT password FROM users WHERE username = :username AND active = 1 LIMIT 1');
    $account->execute(['username' => $username]);
    $hash = $account->fetchColumn();
    if (!is_string($hash) || !password_verify($current, $hash)) {
        return $failure(403, 'รหัสผ่านเดิมไม่ถูกต้อง');
    }
    if (password_verify($next, $hash)) {
        return $failure(422, 'กรุณาตั้งรหัสผ่านใหม่ให้ต่างจากรหัสผ่านเดิม');
    }

    $newHash = password_hash($next, PASSWORD_DEFAULT);
    $update = $conn->prepare('UPDATE users SET password = :new_hash
        WHERE username = :username AND active = 1 AND BINARY password = BINARY :current_hash');
    $update->execute(['new_hash' => $newHash, 'username' => $username, 'current_hash' => $hash]);
    if ($update->rowCount() !== 1) {
        return $failure(409, 'ข้อมูลบัญชีเปลี่ยนแล้ว กรุณาเข้าสู่ระบบใหม่และลองอีกครั้ง');
    }

    return [
        'success' => true,
        'message' => 'เปลี่ยนรหัสผ่าน Tripitaka91 เรียบร้อยแล้ว',
        'status' => 200,
        'password_hash' => $newHash,
    ];
}
