<?php
/**
 * ปิดใช้งานแล้ว (2026-12-15): endpoint เดิมนี้แก้ชื่อหัวข้อธรรม (tripitaka91_91title)
 * โดยเชื่อแค่ token กลางของแอป ซึ่งถอดออกจากตัวแอปได้ ใครก็แก้หัวข้อของทุกเล่มได้
 *
 * ทางใหม่: แอป → app_member_api.php action admin_edit_title
 * (ยืนยันตัวตนรายบัญชี + ตรวจว่าเป็นผู้ดูแลจริง) ตรรกะอยู่ใน title_edit.php
 *
 * ตอบ 200 + success:false เพื่อให้แอปรุ่นเดิมแสดงข้อความนี้ในหน้าต่างแก้ไข
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => false,
    'message' => 'กรุณาอัปเดตแอปเป็นรุ่นล่าสุดเพื่อแก้ไขหัวข้อธรรม',
], JSON_UNESCAPED_UNICODE);
