<?php
/**
 * ลิงก์สวย (pretty URL) รูปแบบ {เล่ม}-{หน้า}-{บรรทัด}.htm ตามกฎ RewriteRule
 * ใน .htaccess ที่แปลงเป็น tripitaka91.php?book=&page=&line= ให้อยู่แล้ว
 * ($pageSub คือตัวอักษรไทยต่อท้ายเลขหน้าของหน้าย่อย เช่น "18ก" ต่อเข้ากับเลข
 * หน้าตรง ๆ โดยไม่ใส่ขีดคั่น ให้ตรงกับรูปแบบที่ tripitaka91.php อ่านค่ากลับ)
 *
 * ใช้ร่วมกันโดย search.php และ web.php เพื่อไม่ให้ตรรกะสร้างลิงก์ซ้ำกันสองที่
 * (ถ้าแก้รูปแบบลิงก์ในอนาคต แก้ที่นี่ที่เดียวพอ)
 */
function bookLink(int $bookId, int $page, string $pageSub, int $line): string
{
    return $bookId . '-' . $page . $pageSub . '-' . $line . '.htm';
}
