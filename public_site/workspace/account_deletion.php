<?php
/**
 * account_deletion.php
 *
 * ลบบัญชีผู้ใช้งานแบบ "ลบจริง" (ตรงตาม Apple App Store Review Guideline
 * 5.1.1(v) — "only offering to temporarily deactivate or disable an account
 * is insufficient") แต่ยังเก็บเนื้อหาที่เคยแจ้งไว้ (คำผิด-คำถูก, คำอ่านผิด)
 * ซึ่งเป็นเนื้อหาสาธารณะที่คนอื่นเห็น/อ้างอิงต่อได้ โดยเปลี่ยนชื่อผู้แจ้งเป็น
 * ข้อความกลางที่ไม่ระบุตัวตนแทน ส่วนข้อมูลส่วนตัวล้วนๆ (ตำแหน่งอ่านล่าสุด,
 * ประวัติกิจกรรม) ลบทิ้งจริง ใช้ร่วมกันโดย workspace/delete_user.php
 * (แอป Flutter, auth ด้วย token กลาง) และ workspace/member_api.php
 * (เว็บ, auth ด้วย session)
 */

require_once 'google_auth.php';

// แฮชปลอม (ไม่ผูกกับบัญชีจริงใดๆ) ใช้ตอนไม่พบ user เพื่อให้ password_verify()
// ยังถูกเรียกเสมอ เวลาที่ใช้จะไม่ต่างจากกรณีพบ user แต่รหัสผ่านผิด — กันเดา
// username/email ที่มีอยู่จริงจากความต่างของเวลาตอบสนอง (แยกตัวจาก login.php
// ของเว็บโดยตั้งใจ เพื่อไม่ต้องพึ่งพาไฟล์ที่มี HTML output ปนอยู่)
const DUMMY_PASSWORD_HASH_FOR_DELETE = '$2y$10$m47kjdweD51q7WrRLShN3uRzn2i8/thJtTwSGoXJFmC5wVfUkfXFG';

/**
 * ตรวจสอบว่าผู้ขอลบเป็นเจ้าของบัญชี $username จริง คืนแถว users ถ้าผ่าน, null
 * ถ้าไม่ผ่าน ผ่านได้สองทาง:
 *   1) รหัสผ่านถูกต้อง (ใช้ได้กับทุกบัญชีที่มีรหัสผ่านจริง)
 *   2) Google ID token สดที่ sub ตรงกับ google_sub ที่ผูกไว้ในบัญชีนั้น —
 *      จำเป็นสำหรับบัญชีที่สมัครผ่าน "เข้าสู่ระบบด้วย Google" ตั้งแต่แรก
 *      เพราะบัญชีแบบนี้ถูกสร้างด้วยรหัสผ่านสุ่มที่ไม่เคยเปิดเผยให้เจ้าของเห็น
 *      เลย (ดู find_or_create_google_user ใน google_auth.php) — ถ้าบังคับ
 *      ให้กรอกรหัสผ่านอย่างเดียว บัญชีกลุ่มนี้จะลบตัวเองไม่ได้เลยตลอดไป
 */
function verify_account_owner(PDO $conn, string $username, string $password, ?string $googleIdToken = null): ?array
{
    $stmt = $conn->prepare('SELECT password, email, google_sub FROM users WHERE username = :username LIMIT 1');
    $stmt->bindValue(':username', $username, PDO::PARAM_STR);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    // เรียก password_verify() เสมอไม่ว่าจะเจอ user หรือไม่ (ไม่ short-circuit)
    // เพื่อให้เวลาตอบสนองไม่ต่างกันระหว่าง "ไม่มี user นี้" กับ "รหัสผ่านผิด"
    $passwordOk = password_verify($password, $row['password'] ?? DUMMY_PASSWORD_HASH_FOR_DELETE);

    if (!$row) {
        return null;
    }
    if ($passwordOk) {
        return $row;
    }
    if ($googleIdToken !== null && verify_google_sub_claim($googleIdToken, $row['google_sub'] ?? null)) {
        return $row;
    }
    return null;
}

/**
 * สุ่มข้อความกลางใหม่ทุกครั้งที่ลบบัญชี 1 ครั้ง (ไม่ใช้ค่าคงที่ตัวเดียวทั้งระบบ)
 * เพราะ log_edit/log_edit_confirm มี tripitaka91_user เป็นส่วนหนึ่งของ
 * PRIMARY KEY (book,page,line,user) และ log_speak_confirm เป็น (words,user) —
 * ถ้าผู้ใช้สองคนที่เคยแจ้ง/ยืนยันรายการเดียวกันถูกเปลี่ยนชื่อเป็นข้อความกลาง
 * เดียวกันทุกคน จะชนกับ PRIMARY KEY ทันทีตอน UPDATE แถวที่สอง
 *
 * ความยาวต้องไม่เกิน 25 ตัวอักษร — คอลัมน์ที่แคบที่สุดที่ใช้ค่านี้คือ
 * log_speak.username ซึ่งเป็น VARCHAR(25) (ยืนยันจากสคีมาจริงบนเซิร์ฟเวอร์)
 * "ลบแล้ว_" (7 ตัว) + hex 14 ตัว (7 ไบต์ = 2^56 ความเป็นไปได้) = 21 ตัวอักษร
 * เหลือระยะห่างจากลิมิต 25 ไว้พอสมควร
 */
function generate_deleted_account_placeholder(): string
{
    return 'ลบแล้ว_' . bin2hex(random_bytes(7));
}

/**
 * ลบบัญชี $username แบบถาวร โยน Exception ถ้า DB ผิดพลาดระหว่างทาง (จะ
 * rollback ให้ก่อนโยนเสมอ)
 *
 * ผู้เรียกต้องยืนยันตัวตน/สิทธิ์ของผู้ขอลบเองก่อนเรียกฟังก์ชันนี้แล้ว (เช่นผ่าน
 * verify_account_owner()) และส่ง $email ที่ได้มาจากการตรวจสอบนั้นมาด้วยเลย
 * (ไม่ query ซ้ำ) — ฟังก์ชันนี้ไม่ตรวจรหัสผ่าน/สิทธิ์ใดๆ ลบตามชื่อที่ส่งมาทันที
 */
function delete_user_account(PDO $conn, string $username, ?string $email): void
{
    $placeholder = generate_deleted_account_placeholder();

    $conn->beginTransaction();
    try {
        // เนื้อหาสาธารณะ (คำผิด-คำถูก/คำอ่านผิดที่เคยแจ้งไว้) — เก็บเนื้อหาไว้
        // ทั้งหมด แค่เปลี่ยนชื่อผู้แจ้ง/ผู้ยืนยัน/ผู้ดำเนินการให้ไม่ระบุตัวตน
        $anonymize = [
            ['log_edit', 'tripitaka91_user'],
            ['log_edit_confirm', 'tripitaka91_user'],
            ['log_speak', 'username'],
            ['log_speak_confirm', 'tripitaka91_user'],
            ['log_edit_dispute', 'tripitaka91_user'],
            ['log_edit_dispute', 'resolved_by'],
            ['log_edit_history', 'applied_by'],
            ['log_edit_history', 'reverted_by'],
        ];
        if ($conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_event'")->fetchColumn()) {
            foreach (['review_watch', 'review_vote', 'review_expert', 'review_seen'] as $table) {
                $conn->prepare("DELETE FROM `$table` WHERE actor=?")->execute([$username]);
            }
            if ($conn->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_comment_history'")->fetchColumn()) {
                foreach (['review_event'=>'hidden_by','review_comment_history'=>'changed_by',
                    'review_reference'=>'verified_by','review_expert'=>'appointed_by'] as $table=>$column) {
                    $conn->prepare("UPDATE `$table` SET `$column`=NULL WHERE `$column`=?")->execute([$username]);
                }
            }
            $conn->prepare('UPDATE review_event SET actor=NULL WHERE actor=?')->execute([$username]);
        }
        foreach ($anonymize as [$table, $column]) {
            $stmt = $conn->prepare("UPDATE `$table` SET `$column` = :placeholder WHERE `$column` = :username");
            $stmt->bindValue(':placeholder', $placeholder, PDO::PARAM_STR);
            $stmt->bindValue(':username', $username, PDO::PARAM_STR);
            $stmt->execute();
        }

        // ข้อมูลส่วนตัวล้วนๆ ที่ไม่ใช่เนื้อหาสาธารณะ (ตำแหน่งอ่านล่าสุด,
        // ประวัติกิจกรรม) — ลบทิ้งจริง ไม่มีเหตุผลต้องเก็บไว้หลังลบบัญชี
        $stmtReads = $conn->prepare('DELETE FROM log_reads WHERE username = :username');
        $stmtReads->bindValue(':username', $username, PDO::PARAM_STR);
        $stmtReads->execute();

        if (!empty($email)) {
            // user_activity_log ผูกด้วย email ไม่ใช่ username
            $stmtActivity = $conn->prepare('DELETE FROM user_activity_log WHERE user_email = :email');
            $stmtActivity->bindValue(':email', $email, PDO::PARAM_STR);
            $stmtActivity->execute();
        }

        // สุดท้าย: ลบบัญชีจริง (ไม่ใช่แค่ active=0) — ตรงตาม Apple Guideline 5.1.1(v)
        $stmtDeleteUser = $conn->prepare('DELETE FROM users WHERE username = :username');
        $stmtDeleteUser->bindValue(':username', $username, PDO::PARAM_STR);
        $stmtDeleteUser->execute();

        $conn->commit();
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}
