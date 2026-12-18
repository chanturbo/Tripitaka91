<?php
/**
 * ปิดใช้งานแล้ว (2026-12-15): endpoint เดิมนี้เชื่อแค่ token กลางของแอป ซึ่งถอดออกจาก
 * ตัวแอปได้ ใครก็รีเซ็ตรหัสผ่าน (เป็นคำว่า "password") หรือยืนยันการสมัครของบัญชีใดก็ได้
 *
 * ทางใหม่: แอป → app_member_api.php action admin_reset_password /
 * admin_confirm_registration (ยืนยันตัวตนรายบัญชี + ตรวจว่าเป็นผู้ดูแลจริง),
 * เว็บ → console.php / admin_api.php
 *
 * ตอบ 200 + success:false เพื่อให้แอปรุ่นเดิมแสดงข้อความนี้แทนการเงียบ
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => false,
    'message' => 'กรุณาอัปเดตแอปเป็นรุ่นล่าสุด หรือจัดการสมาชิกที่หน้าผู้ดูแลบนเว็บไซต์',
], JSON_UNESCAPED_UNICODE);
