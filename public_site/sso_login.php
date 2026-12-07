<?php
require_once 'workspace/member_session.php';
require_once 'workspace/db_connect.php';

// สะพานล็อกอิน (SSO bridge) จากแอป Flutter: แอปเรียก workspace/web_sso_token.php
// เพื่อขอ token ใช้ครั้งเดียวอายุสั้นมาก่อน แล้วค่อยเปิดหน้านี้พร้อม token
// เพื่อสร้าง session ฝั่งเว็บให้อัตโนมัติโดยไม่ต้องกรอกรหัสผ่านซ้ำ
$token = isset($_GET['token']) ? (string) $_GET['token'] : '';
$loginOk = false;

if ($token !== '') {
    try {
        $db = new Database();
        $conn = $db->getConnection();

        // ล็อกแถวระหว่างตรวจสอบ+มาร์กว่าใช้แล้วในธุรกรรมเดียว กันกรณี token
        // เดียวกันถูกใช้พร้อมกันสองคำขอ (เช่น browser prefetch ลิงก์ หรือเปิด
        // ซ้ำสองแท็บ) จะได้ใช้ซ้ำไม่ได้จริงตามที่ออกแบบไว้ (ใช้ได้ครั้งเดียว)
        $conn->beginTransaction();
        $stmt = $conn->prepare(
            'SELECT username FROM web_sso_tokens
             WHERE token = :token AND used_at IS NULL AND expires_at > NOW()
             FOR UPDATE'
        );
        $stmt->bindValue(':token', $token, PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $mark = $conn->prepare('UPDATE web_sso_tokens SET used_at = NOW() WHERE token = :token');
            $mark->bindValue(':token', $token, PDO::PARAM_STR);
            $mark->execute();
        }
        $conn->commit();

        if ($row) {
            $userStmt = $conn->prepare(
                'SELECT username, firstName, lastName, email, active, level_access, google_sub
                 FROM users WHERE username = :username LIMIT 1'
            );
            $userStmt->bindValue(':username', $row['username'], PDO::PARAM_STR);
            $userStmt->execute();
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            if ($user && (int) $user['active'] === 1) {
                session_regenerate_id(true);
                $displayName = trim(($user['firstName'] ?? '') . ' ' . ($user['lastName'] ?? ''));
                $_SESSION['member'] = [
                    'username' => $user['username'],
                    'name' => $displayName !== '' ? $displayName : $user['username'],
                    'email' => $user['email'],
                    'level_access' => $user['level_access'],
                    'google_sub' => $user['google_sub'],
                ];
                $loginOk = true;
            }
        }
    } catch (Exception $e) {
        $loginOk = false;
    }
}

header('Location: ' . ($loginOk ? 'member.php' : 'login.php?sso=expired'));
exit;
