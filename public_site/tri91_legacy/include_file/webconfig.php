<?php
$mtime = microtime();
$mtime = explode(" ",$mtime);
$mtime = $mtime[1] + $mtime[0];
$starttime = $mtime;
$title = 'พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับมหามกุฏราชวิทยาลัย (เล่มสีน้ำเงิน) พร้อมหัวข้อธรรมจากพระไตรปิฎก';
$title_nav ='Tripitaka91.com';
// เปิดเมนูสรุปหัวข้อธรรมจาก YouTube เมื่อได้รับอนุมัติแล้ว
$showYoutubeSummary = getenv('TRI91_SHOW_YOUTUBE_SUMMARY') === 'true';
// แสดงลิงก์เว็บไซต์ Dhamma Youtube Timestamp
$showYoutubeTimestamp = getenv('TRI91_SHOW_YOUTUBE_TIMESTAMP') === 'true';
$copyright = 'tripitaka91.com <script>document.write(new Date().getFullYear())</script>
<script src="https://beacon-v2.helpscout.help/static/js/vendor.06c7227b.js"></script>.';
?>
