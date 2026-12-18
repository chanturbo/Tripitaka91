<?php
// Sitemap ของหน้าอ่าน (/{เล่ม}-{หน้า}-0.htm) ให้เครื่องมือค้นหาและตัวดึงเว็บของ AI
// ค้นเจอทุกหน้า URL ตรงกับ canonical ใน tripitaka91.php (บรรทัด 0, ไม่มีตัวอักษรหน้าย่อย)
//   /sitemap.xml       → sitemap index ชี้ไปที่ sitemap ของแต่ละเล่ม
//   /sitemap-7.xml     → ทุกหน้าของเล่ม 7
// (.htaccess rewrite มาที่ไฟล์นี้ด้วย ?book=N)
include __DIR__ . '/workspace/db_connect.php';

const TRI91_SITE = 'https://www.tripitaka91.com';

$database = new Database();
$conn = $database->getConnection();

// เฉพาะเล่มหลัก 1-91 (book_ids เป็นจำนวนเต็ม) — แถวอย่าง 9.3 เป็นหัวข้อย่อยในสารบัญ
// ไม่ใช่เล่มที่หน้าอ่านเปิดได้
$stmt = $conn->query(
    "SELECT CAST(book_ids AS UNSIGNED) AS book, book_pages_total
     FROM tripitaka91_91title_1
     WHERE book_ids = FLOOR(book_ids) AND book_ids BETWEEN 1 AND 91 AND book_pages_total > 0
     ORDER BY book_ids"
);
$books = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $books[(int) $row['book']] = (int) $row['book_pages_total'];
}

$book = isset($_GET['book']) && is_string($_GET['book']) && ctype_digit($_GET['book']) ? (int) $_GET['book'] : 0;
if (isset($_GET['book']) && !isset($books[$book])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Not found\n";
    exit;
}

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";

if ($book === 0) {
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
    foreach (array_keys($books) as $id) {
        echo '  <sitemap><loc>', TRI91_SITE, '/sitemap-', $id, '.xml</loc></sitemap>', "\n";
    }
    echo '</sitemapindex>', "\n";
    exit;
}

echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
for ($page = 1; $page <= $books[$book]; $page++) {
    echo '  <url><loc>', TRI91_SITE, '/', $book, '-', $page, '-0.htm</loc></url>', "\n";
}
echo '</urlset>', "\n";
