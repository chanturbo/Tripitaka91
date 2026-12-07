<?php
// แก้ไขข้อมูลโปรไฟล์ของสมาชิกจากแอป: คำนำหน้า, ชื่อ, นามสกุล, วันเกิด
// ชื่อผู้ใช้งานและอีเมลแก้ไขไม่ได้ (ไม่รับค่าจาก POST เลย)
// เสียงอ่านแก้ผ่าน user_confirm_voice_choice.php ตามเดิม
//
// การยืนยันตัวตน (นอกเหนือจาก token กลางที่ทุกแอปใช้ร่วมกัน) ต้องมีอย่างใดอย่างหนึ่ง:
//   1) password_hash: ค่า password (bcrypt hash) ที่แอปได้จาก user_chk.php ตอนล็อกอิน
//      ด้วยรหัสผ่าน และเก็บไว้ในเครื่อง — ต้องตรงกับในฐานข้อมูล
//      (ใช้ได้เพราะ endpoint อื่นที่ส่งข้อมูลสมาชิกถูกแก้ให้ไม่ส่ง hash ออกไปแล้ว)
//   2) id_token: Google ID token สดที่ sub ตรงกับ google_sub ของบัญชี — สำหรับสมาชิก
//      ที่ล็อกอินด้วย Google (google_login.php ไม่ส่ง hash ให้แอป)
require_once 'db_connect.php';
require_once 'websiteconfig.php';
require_once 'google_auth.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

function respond($success, $message, $extra = [])
{
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message,
    ], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

// รับค่า POST แบบ string เท่านั้น (กันคนส่ง field[]=... มาทำให้ trim() พัง)
function post_str($key)
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

try {
    $webconfig = new WebsiteConfig();
    $db = new Database();
    $conn = $db->getConnection();

    if (post_str('token') !== $webconfig->getToken()) {
        respond(false, 'Token ไม่ถูกต้อง');
    }

    $username = post_str('username');
    $passwordHash = post_str('password_hash');
    $idToken = post_str('id_token');
    $firstNameId = post_str('first_nameid');
    $firstName = post_str('first_name');
    $lastName = post_str('last_name');
    $birthDate = post_str('birth_date');

    if ($username === '' || ($passwordHash === '' && $idToken === '')) {
        respond(false, 'ข้อมูลยืนยันตัวตนไม่ครบถ้วน กรุณาออกจากระบบแล้วเข้าสู่ระบบใหม่');
    }
    if ($firstName === '') {
        respond(false, 'กรุณากรอกชื่อ');
    }
    if (mb_strlen($firstNameId) > 50 || mb_strlen($firstName) > 100 || mb_strlen($lastName) > 100) {
        respond(false, 'ข้อมูลยาวเกินกำหนด (คำนำหน้าไม่เกิน 50 ตัวอักษร ชื่อ/นามสกุลไม่เกิน 100 ตัวอักษร)');
    }

    $dob = DateTime::createFromFormat('!Y-m-d', $birthDate);
    // เผื่อเวลาเครื่องผู้ใช้เร็วกว่าเซิร์ฟเวอร์ (โซนเวลาอื่น) 1 วัน
    $maxDate = new DateTime('tomorrow');
    if (!$dob || $dob->format('Y-m-d') !== $birthDate || $dob > $maxDate || (int) $dob->format('Y') < 1900) {
        respond(false, 'วันเกิดไม่ถูกต้อง');
    }

    $stmt = $conn->prepare('SELECT password, google_sub FROM users WHERE username = :username LIMIT 1');
    $stmt->bindValue(':username', $username);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $verified = false;
    if ($row) {
        if ($passwordHash !== '' && hash_equals((string) $row['password'], $passwordHash)) {
            $verified = true;
        } elseif ($idToken !== '' && verify_google_sub_claim($idToken, $row['google_sub'] ?? null)) {
            $verified = true;
        }
    }
    if (!$verified) {
        respond(false, 'ไม่สามารถยืนยันตัวตนได้ (อาจมีการเปลี่ยนรหัสผ่าน) กรุณาออกจากระบบแล้วเข้าสู่ระบบใหม่');
    }

    $update = $conn->prepare(
        'UPDATE users
            SET first_nameid = :first_nameid,
                firstName = :firstName,
                lastName = :lastName,
                birthDate = :birthDate
          WHERE username = :username'
    );
    $update->bindValue(':first_nameid', $firstNameId);
    $update->bindValue(':firstName', $firstName);
    $update->bindValue(':lastName', $lastName);
    $update->bindValue(':birthDate', $birthDate);
    $update->bindValue(':username', $username);
    $update->execute();

    respond(true, 'บันทึกข้อมูลโปรไฟล์เรียบร้อยแล้ว', [
        'user' => [
            'first_nameid' => $firstNameId,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'birthDate' => $birthDate,
        ],
    ]);
} catch (Throwable $e) {
    // ไม่ส่งรายละเอียด error (path/SQL) กลับไปให้ไคลเอนต์ — เก็บไว้ใน log ของเซิร์ฟเวอร์แทน
    error_log('user_update_profile.php: ' . $e->getMessage());
    respond(false, 'เกิดข้อผิดพลาดที่เซิร์ฟเวอร์ กรุณาลองใหม่อีกครั้ง');
}
