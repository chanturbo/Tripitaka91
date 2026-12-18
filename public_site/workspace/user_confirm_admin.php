<?php
/**
 * ปิดใช้งานแล้ว (2026-12-15): endpoint เดิมนี้มอบสิทธิ์โดยเชื่อแค่ token กลางของแอป
 * ซึ่งถอดออกจากตัวแอปได้ ใครก็ตั้งตัวเองเป็น Admin หรือให้สิทธิ์เสียงตัวเองได้
 *
 * ทางใหม่: แอป → app_member_api.php action admin_set_permission
 * (ยืนยันตัวตนรายบัญชี + ตรวจว่าเป็นผู้ดูแลจริง), เว็บ → console.php / admin_api.php
 *
 * ตอบ 200 + success:false เพื่อให้แอปรุ่นเดิมแสดงข้อความนี้แทนการเงียบ
 */
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success' => false,
    'message' => 'กรุณาอัปเดตแอปเป็นรุ่นล่าสุด หรือจัดการสิทธิ์ที่หน้าผู้ดูแลบนเว็บไซต์',
], JSON_UNESCAPED_UNICODE);
