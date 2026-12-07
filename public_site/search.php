<?php
/**
 * สืบค้นข้อมูล (หัวข้อธรรม / พระไตรปิฎก / พจนานุกรม)
 *
 * เขียนใหม่จาก D:\WebTripitaka91\old_tri\www\search.php (เว็บฉบับเดิม ที่ใช้
 * mysqli + DataTables server-side + bootstrap-multiselect ซึ่งพึ่งไฟล์ปลายทาง
 * อย่าง search_title.php / search_tri_1-10.php ฯลฯ ที่ไม่มีอยู่ในโค้ดชุดนี้
 * แล้ว) ให้ใช้ชุดตาราง/การเชื่อมต่อฐานข้อมูลเดียวกับหน้าอื่น ๆ ใน public_site/
 * (PDO ผ่าน workspace/db_connect.php, prepared statements) และแสดงผลทั้งหมด
 * ฝั่งเซิร์ฟเวอร์ในคำขอเดียว (ไม่ต้องพึ่ง AJAX/endpoint แยกต่อหมวด) จึงรองรับ
 * PHP เวอร์ชันปัจจุบันและไม่มีไฟล์ที่ขาดหายไป
 */

require_once 'workspace/db_connect.php';
include('tri91_legacy/include_file/webconfig.php');

$database = new Database();
$conn = $database->getConnection();

$perPage = 20;

$categories = [
    1 => ['label' => 'หัวข้อธรรม', 'anchor' => 'home', 'icon' => 'fa-bookmark'],
    2 => ['label' => 'พระวินัยปิฎก (เล่ม 1-10)', 'anchor' => 'vinai_1_10', 'icon' => 'fa-book'],
    3 => ['label' => 'พระสุตตันตปิฎก (เล่ม 11-74)', 'anchor' => 'vinai_11_74', 'icon' => 'fa-book'],
    4 => ['label' => 'พระอภิธรรมปิฎก (เล่ม 75-91)', 'anchor' => 'vinai_75_91', 'icon' => 'fa-book'],
    5 => ['label' => 'พจนานุกรม ฉบับประมวลศัพท์', 'anchor' => 'dict', 'icon' => 'fa-language'],
    6 => ['label' => 'พจนานุกรม ไทย-บาลี', 'anchor' => 'dict_bl', 'icon' => 'fa-language'],
    7 => ['label' => 'ค้นหาจากคำใกล้เคียง', 'anchor' => 'semantic', 'icon' => 'fa-magic'],
];
$allCatIds = array_keys($categories);
$defaultSelectedCats = [1, 2, 3, 4, 5, 6, 7];

$pageParamByCat = [1 => 'p1', 2 => 'p2', 3 => 'p3', 4 => 'p4', 5 => 'p5', 6 => 'p6'];
$bookParamByCat = [2 => 'b2', 3 => 'b3', 4 => 'b4'];
$semanticSearchUrl = 'https://search.tripitaka91.com/search';

function likeEscape(string $value): string
{
    return addcslashes($value, '%_\\');
}

function cleanText(?string $str): string
{
    $str = (string) ($str ?? '');
    $converted = @mb_convert_encoding($str, 'UTF-8', 'UTF-8');
    if ($converted !== false) {
        $str = $converted;
    }
    $str = strip_tags($str);
    $str = str_replace('LineNull', '', $str);
    $str = preg_replace('/\s+/u', ' ', $str) ?? $str;
    return trim($str);
}

function highlightText(string $text, string $keyword): string
{
    $escaped = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $needle = trim($keyword);
    if ($needle === '') {
        return $escaped;
    }
    $pattern = '/' . preg_quote(htmlspecialchars($needle, ENT_QUOTES, 'UTF-8'), '/') . '/ui';
    $highlighted = @preg_replace($pattern, '<mark>$0</mark>', $escaped);
    return $highlighted ?? $escaped;
}

function arabicToThaiNumbers(string $string): string
{
    $arabic = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $thai = ['๐', '๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙'];
    return str_replace($arabic, $thai, $string);
}

function buildUrl(array $overrides): string
{
    $params = $_GET;
    foreach ($overrides as $key => $value) {
        $params[$key] = $value;
    }
    return '/search?' . http_build_query($params);
}

function renderPagination(int $page, int $totalPages, string $pageParam, string $anchor): string
{
    if ($totalPages <= 1) {
        return '';
    }
    $start = max(1, $page - 3);
    $end = min($totalPages, $page + 3);

    $html = '<nav><ul class="pagination">';
    $html .= '<li class="' . ($page <= 1 ? 'disabled' : '') . '"><a href="'
        . htmlspecialchars(buildUrl([$pageParam => 1])) . '#' . $anchor . '">หน้าแรก</a></li>';
    $html .= '<li class="' . ($page <= 1 ? 'disabled' : '') . '"><a href="'
        . htmlspecialchars(buildUrl([$pageParam => max(1, $page - 1)])) . '#' . $anchor . '">&laquo; ก่อนหน้า</a></li>';
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<li class="' . ($i === $page ? 'active' : '') . '"><a href="'
            . htmlspecialchars(buildUrl([$pageParam => $i])) . '#' . $anchor . '">' . $i . '</a></li>';
    }
    $html .= '<li class="' . ($page >= $totalPages ? 'disabled' : '') . '"><a href="'
        . htmlspecialchars(buildUrl([$pageParam => min($totalPages, $page + 1)])) . '#' . $anchor . '">ถัดไป &raquo;</a></li>';
    $html .= '<li class="' . ($page >= $totalPages ? 'disabled' : '') . '"><a href="'
        . htmlspecialchars(buildUrl([$pageParam => $totalPages])) . '#' . $anchor . '">หน้าสุดท้าย</a></li>';
    $html .= '</ul></nav>';
    return $html;
}

/** ลิงก์เข้าหน้าอ่านพระไตรปิฎก (เล่ม/หน้า/บรรทัด) ของเว็บ ตามรูปแบบที่ tripitaka91.php ใช้ */
/**
 * ลิงก์สวย (pretty URL) รูปแบบ {เล่ม}-{หน้า}-{บรรทัด}.htm ตามกฎ RewriteRule
 * ใน .htaccess ที่แปลงเป็น tripitaka91.php?book=&page=&line= ให้อยู่แล้ว
 * ($pageSub คือตัวอักษรไทยต่อท้ายเลขหน้าของหน้าย่อย เช่น "18ก" ต่อเข้ากับเลข
 * หน้าตรง ๆ โดยไม่ใส่ขีดคั่น ให้ตรงกับรูปแบบที่ tripitaka91.php อ่านค่ากลับ)
 */
function bookLink(int $bookId, int $page, string $pageSub, int $line): string
{
    return $bookId . '-' . $page . $pageSub . '-' . $line . '.htm';
}

/**
 * ค้นหาคำใกล้เคียงด้วย AI (semantic search) ผ่านบริการภายนอกเดียวกับที่แอป
 * Flutter เรียกใช้ (ดู lib/widget/search/search_show_titlerandom.dart และ
 * workspace/showtitlesearchrandom.php) คือ POST ไปที่ https://search.tripitaka91.com/search
 * ด้วย {query, top_k} แล้วได้ {results: [{score, tripitaka91_book, tripitaka91_page,
 * tripitaka91_line, content, ...}]} กลับมา
 *
 * สำคัญ: ต้องเข้ารหัส JSON ด้วย JSON_UNESCAPED_UNICODE เพราะบริการนี้ตอบ 400
 * "There was an error parsing the body" ถ้าส่งคำไทยเป็น \uXXXX แบบที่
 * json_encode() เริ่มต้นทำ (ยืนยันจากการทดสอบจริงกับบริการนี้) —
 * showtitlesearchrandom.php ของเว็บจริงไม่ได้ใส่ flag นี้ จึงน่าจะมีปัญหาเดียวกัน
 */
function fetchSemanticSearch(string $semanticSearchUrl, string $query, int $topK): array
{
    $payload = json_encode(['query' => $query, 'top_k' => $topK], JSON_UNESCAPED_UNICODE);

    $ch = curl_init($semanticSearchUrl);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST');
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json; charset=utf-8',
        'Content-Length: ' . strlen($payload),
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlError !== '') {
        return ['rows' => [], 'error' => 'เชื่อมต่อบริการค้นหาคำใกล้เคียงไม่สำเร็จ: ' . $curlError];
    }
    if ($httpCode !== 200) {
        return ['rows' => [], 'error' => 'บริการค้นหาคำใกล้เคียงตอบกลับผิดพลาด (HTTP ' . $httpCode . ')'];
    }

    $decoded = json_decode((string) $response, true);
    if (!is_array($decoded) || empty($decoded['results']) || !is_array($decoded['results'])) {
        return ['rows' => [], 'error' => null];
    }

    return ['rows' => $decoded['results'], 'error' => null];
}

$keyword = isset($_GET['keyword']) ? trim((string) $_GET['keyword']) : '';
// 'submitted' แยกไว้เพื่อแยกแยะ "เพิ่งเปิดหน้านี้ครั้งแรก (ไม่มี cat มาเลย ให้
// ใช้ค่า default)" ออกจาก "ส่งฟอร์มมาแล้วแต่ไม่ได้ติ๊กหมวดไว้เลย (ไม่มี cat
// เหมือนกัน แต่ต้องถือเป็นค่าว่างจริง ๆ ไม่ใช่ default)" เพราะฟอร์ม HTML จะไม่ส่ง
// checkbox ที่ไม่ได้ติ๊กมาด้วยเลย ทำให้ $_GET['cat'] ไม่มีค่าทั้งสองกรณี
$hasCatParam = isset($_GET['submitted']) || isset($_GET['cat']);
$selectedCats = $hasCatParam
    ? array_values(array_intersect($allCatIds, array_map('intval', (array) ($_GET['cat'] ?? []))))
    : $defaultSelectedCats;

$semanticTopK = max(10, min(100, (int) ($_GET['topk'] ?? 30)));

$results = [];
$grandTotal = 0;
$searchSeconds = 0.0;

if ($keyword !== '' && !empty($selectedCats)) {
    $searchStart = microtime(true);
    $likeParam = '%' . likeEscape($keyword) . '%';
    $likeParamThai = '%' . likeEscape(arabicToThaiNumbers($keyword)) . '%';

    foreach ($selectedCats as $catId) {
        if ($catId === 7) {
            $semantic = fetchSemanticSearch($semanticSearchUrl, $keyword, $semanticTopK);
            $results[7] = [
                'rows' => $semantic['rows'],
                'error' => $semantic['error'],
                'total' => count($semantic['rows']),
            ];
            // ไม่รวมเข้า $grandTotal เพราะเป็นผลจากความใกล้เคียงทางความหมาย
            // (AI) คนละความหมายกับการจับคู่คำตรง ๆ ของหมวดอื่น ๆ
            continue;
        }

        $page = max(1, (int) ($_GET[$pageParamByCat[$catId]] ?? 1));
        $offset = ($page - 1) * $perPage;
        $selectedBook = 0; // เฉพาะหมวด 2/3/4: 0 = แสดงทุกเล่มในหมวด, >0 = กรองเหลือเล่มเดียว
        $bookList = [];

        if ($catId === 1) {
            $stmtCount = $conn->prepare(
                'SELECT COUNT(*) FROM tripitaka91_91title WHERE tripitaka91_title LIKE :kw'
            );
            $stmtCount->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetchColumn();

            $stmt = $conn->prepare(
                'SELECT tripitaka91_title, tripitaka91_book, tripitaka91_page, tripitaka91_line, tripitaka91_code
                 FROM tripitaka91_91title
                 WHERE tripitaka91_title LIKE :kw
                 ORDER BY tripitaka91_no
                 LIMIT :offset, :limit'
            );
            $stmt->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif (in_array($catId, [2, 3, 4], true)) {
            $range = [2 => [1, 10], 3 => [11, 74], 4 => [75, 91]][$catId];

            $selectedBook = (int) ($_GET[$bookParamByCat[$catId]] ?? 0);
            if ($selectedBook < $range[0] || $selectedBook > $range[1]) {
                $selectedBook = 0;
            }
            // เงื่อนไขกรองเล่ม: ไม่กรอง (ทั้งหมดในหมวด) เทียบกับกรองเหลือเล่มเดียว
            // ตามที่เลือกจาก dropdown "เลือกเล่มที่ต้องการแสดง" (พอร์ตมาจาก
            // old_tri/www/search.php ซึ่งมีฟีเจอร์นี้เฉพาะ 3 หมวดพระไตรปิฎก)
            $bookWhere = $selectedBook > 0 ? 'book_id = :bookId' : 'book_id BETWEEN :minId AND :maxId';

            $stmtBooks = $conn->prepare(
                'SELECT DISTINCT book_id FROM tripitaka91_91book_line
                 WHERE book_id BETWEEN :minId AND :maxId
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)
                 ORDER BY book_id'
            );
            $stmtBooks->bindValue(':minId', $range[0], PDO::PARAM_INT);
            $stmtBooks->bindValue(':maxId', $range[1], PDO::PARAM_INT);
            $stmtBooks->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtBooks->bindValue(':kwThai', $likeParamThai, PDO::PARAM_STR);
            $stmtBooks->execute();
            $bookList = array_map('intval', $stmtBooks->fetchAll(PDO::FETCH_COLUMN));

            $stmtCount = $conn->prepare(
                "SELECT COUNT(*) FROM tripitaka91_91book_line
                 WHERE $bookWhere
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)"
            );
            if ($selectedBook > 0) {
                $stmtCount->bindValue(':bookId', $selectedBook, PDO::PARAM_INT);
            } else {
                $stmtCount->bindValue(':minId', $range[0], PDO::PARAM_INT);
                $stmtCount->bindValue(':maxId', $range[1], PDO::PARAM_INT);
            }
            $stmtCount->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtCount->bindValue(':kwThai', $likeParamThai, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetchColumn();

            $stmt = $conn->prepare(
                "SELECT book_id, book_pages, book_pages_sub, book_lines, book_detail
                 FROM tripitaka91_91book_line
                 WHERE $bookWhere
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)
                 ORDER BY book_id, book_pages, book_lines
                 LIMIT :offset, :limit"
            );
            if ($selectedBook > 0) {
                $stmt->bindValue(':bookId', $selectedBook, PDO::PARAM_INT);
            } else {
                $stmt->bindValue(':minId', $range[0], PDO::PARAM_INT);
                $stmt->bindValue(':maxId', $range[1], PDO::PARAM_INT);
            }
            $stmt->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmt->bindValue(':kwThai', $likeParamThai, PDO::PARAM_STR);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $table = $catId === 5 ? 'tripitaka91_dict' : 'tripitaka91_dictbt';
            $wordCol = $catId === 5 ? 'buddic_word' : 'buddic_bt_word';
            $detailCol = $catId === 5 ? 'buddic_detail' : 'buddic_bt_detail';

            $stmtCount = $conn->prepare(
                "SELECT COUNT(*) FROM $table WHERE $wordCol LIKE :kw"
            );
            $stmtCount->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetchColumn();

            $stmt = $conn->prepare(
                "SELECT $wordCol AS word, $detailCol AS detail FROM $table
                 WHERE $wordCol LIKE :kw
                 ORDER BY $wordCol
                 LIMIT :offset, :limit"
            );
            $stmt->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $results[$catId] = [
            'total' => $total,
            'rows' => $rows,
            'page' => $page,
            'totalPages' => max(1, (int) ceil($total / $perPage)),
            'selectedBook' => $selectedBook,
            'bookList' => $bookList,
        ];
        $grandTotal += $total;
    }

    $searchSeconds = round(microtime(true) - $searchStart, 4);
}

$firstActiveCat = !empty($selectedCats) ? $selectedCats[0] : null;
$siteOrigin = (!empty($_SERVER['HTTPS']) ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'www.tripitaka91.com');
$shareUrl = $siteOrigin . ($_SERVER['REQUEST_URI'] ?? '/search');
// REQUEST_URI เป็น percent-encoded เสมอ (คำค้นภาษาไทยจะกลายเป็น %E0%B8%98...)
// ทำให้ลิงก์ที่โชว์ให้ผู้ใช้ดู/คัดลอกไปแชร์อ่านไม่ออก จึง decode กลับเป็น
// ตัวอักษรไทยปกติก่อนแสดงผล — เบราว์เซอร์สมัยใหม่รับ URL ที่มี UTF-8 ดิบใน
// href ได้อยู่แล้ว (จะเข้ารหัสให้อัตโนมัติตอนคลิกจริง)
$shareUrl = rawurldecode($shareUrl);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="ระบบสืบค้นข้อมูลหัวข้อธรรม พระไตรปิฎก และพจนานุกรม">
    <meta name="author" content="">
    <link rel="shortcut icon" href="/favicon.png">
    <title><?php echo $keyword !== '' ? 'ค้นหา "' . htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') . '" - สืบค้นข้อมูล' : 'สืบค้นข้อมูล'; ?></title>

    <link href="/tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="/tri91_legacy/css/freelancer.css" rel="stylesheet">
    <link href="/tri91_legacy/css/tri-font.css" rel="stylesheet">
    <link href="/tri91_legacy/css/sb-admin-2.css" rel="stylesheet">
    <link href="/tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">
    <link href="/tri91_legacy/css/Montserrat.css" rel="stylesheet" type="text/css">
    <link href="/tri91_legacy/css/Lato.css" rel="stylesheet" type="text/css">

    <!-- ฟอนต์ Sarabun (ให้เหมือนหน้า /web ซึ่งใช้ฟอนต์นี้ทั้งหน้า) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        /* สี/ฟอนต์ให้ตรงกับหน้า /web (ดูที่มาของสีใน web.php) เพื่อให้ทั้งสอง
           หน้ารู้สึกเป็นเว็บเดียวกัน ไม่ override พื้น header เพื่อให้ section
           แรกของทั้งสองหน้ายังใช้สีเริ่มต้นของธีมเดียวกัน (#18bc9c) */
        :root{
            --brand-primary:#2c3e50;
            --brand-secondary:#4b68ff;
            --brand-accent:#b0c7ff;
        }
        body, p, li, label, input, textarea, select, button,
        .navbar, .navbar-brand, .navbar-nav>li>a,
        h1, h2, h3, h4, h5, h6,
        .btn, .panel-heading, .panel-title,
        .intro-text .name, .intro-text .skills{
            font-family:'Sarabun','THSarabunNew',sans-serif !important;
        }
        h1, h2, h3, h4, h5, h6, .navbar, .navbar-brand{ text-transform:none; }

        .navbar-default{ background-color:var(--brand-primary); }
        .navbar-default .navbar-brand{ color:#fff; }
        .navbar-default .navbar-nav>li>a{ color:#e8edf5; }
        .navbar-default .navbar-brand:hover,
        .navbar-default .navbar-nav>li>a:hover,
        .navbar-default .navbar-nav>li>a:focus{ color:var(--brand-accent); }
        .navbar-default .navbar-toggle .icon-bar{ background-color:#fff; }
        .navbar-default .navbar-toggle{ border-color:rgba(255,255,255,.4); }

        .btn-warning{ background-color:var(--brand-secondary); border-color:var(--brand-secondary); color:#fff; }
        .btn-warning:hover, .btn-warning:focus{ background-color:#3a54d6; border-color:#3a54d6; color:#fff; }
        .panel-info > .panel-heading{ background-color:var(--brand-primary); border-color:var(--brand-primary); color:#fff; }

        mark{ background-color:#ffe28a; padding:0 2px; }
        .search-cat-list{ list-style:none; padding:0; margin:10px 0 0; text-align:left; }
        .search-cat-list li{ display:inline-block; margin:2px 10px 2px 0; }
        .search-hit-row{ padding:10px 0; border-bottom:1px solid #eee; }
        .search-hit-meta{ color:#777; font-size:0.9em; }
        .search-hit-no{ color:var(--brand-primary); font-weight:700; margin-right:4px; }
        .share-link-box{ word-break:break-all; }
        /* ปุ่มแชร์/คัดลอกต่อรายการผลค้นหา สีเดียวกับปุ่มในการ์ดสุ่มหัวข้อธรรม
           (web.php, .rand-action-btn) เพื่อให้เป็นชุดเดียวกันทั้งเว็บ */
        .search-action-btn{
            background:none; border:0; padding:0; margin-left:10px;
            color:#64b5f6; font-size:15px; line-height:1; cursor:pointer; vertical-align:middle;
        }
        .search-action-btn:hover, .search-action-btn:focus{ color:var(--brand-primary); outline:0; }
    </style>
</head>

<body id="page-top" class="cbp-spmenu-push">

    <!-- Navigation -->
    <nav class="navbar navbar-default navbar-fixed-top">
        <div class="container">
            <div class="navbar-header page-scroll">
                <button type="button" class="navbar-toggle" data-toggle="collapse" data-target="#bs-example-navbar-collapse-1">
                    <span class="sr-only">Toggle navigation</span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                </button>
                <a class="navbar-brand" href="/web">Tripitaka91.com</a>
            </div>
            <div class="collapse navbar-collapse" id="bs-example-navbar-collapse-1">
                <ul class="nav navbar-nav navbar-right">
                    <li><a href="/web"><i class="fa fa-home"></i> หน้าหลัก</a></li>
                    <li><a href="/web#portfolio">พระไตรปิฎก 91 เล่ม</a></li>
                    <li><a href="/web#project">หัวข้อธรรม/E-book/YouTube</a></li>
                    <li><a href="/web#about">About</a></li>
                    <li class="page-scroll">
                        <a href="#page-top"><i class="fa fa-search"></i> สืบค้นข้อมูล</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Header -->
    <header>
        <div class="container">
            <div class="row">
                <div class="col-lg-12">
                    <div class="intro-text">
                        <span class="name"><span class="glyphicon glyphicon-search"></span> ระบบสืบค้นข้อมูล</span>
                        <hr class="star-light">
                        <div class="row">
                            <div class="col-lg-2 col-md-0 col-sm-0"></div>
                            <div class="col-lg-8 col-md-12 col-sm-12">
                                <form role="search" method="get" action="/search">
                                    <input type="hidden" name="submitted" value="1">
                                    <div class="col-lg-12">
                                        <div class="input-group custom-search-form">
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>"
                                                   placeholder="ป้อนคำที่ต้องการค้นหา หัวข้อธรรม/พระไตรปิฎก/พจนานุกรม..." name="keyword" id="keyword">
                                            <div class="input-group-btn">
                                                <button type="submit" id="searchsubmit" class="btn btn-warning"><span class="glyphicon glyphicon-search"></span> เริ่มค้นหา</button>
                                            </div>
                                        </div>
                                    </div>
                                    <ul class="search-cat-list">
                                        <?php foreach ($categories as $catId => $cat): ?>
                                        <li>
                                            <label class="tri-font-16">
                                                <input type="checkbox" name="cat[]" value="<?php echo $catId; ?>"
                                                       <?php echo in_array($catId, $selectedCats, true) ? 'checked' : ''; ?>>
                                                <?php echo htmlspecialchars($cat['label'], ENT_QUOTES, 'UTF-8'); ?>
                                            </label>
                                        </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </form>
                            </div>
                            <div class="col-lg-2 col-md-0 col-sm-0"></div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($keyword !== ''): ?>
            <div class="row">
                <div class="col-lg-12">
                    <div class="tri-font-16 share-link-box">
                        <i class="fa fa-share-square-o"></i> ลิงค์สำหรับนำไปแชร์
                        <a href="<?php echo htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="badge-info"><?php echo htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8'); ?></span>
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </header>

    <section class="show_search" id="showSearch">
        <div class="container">
            <div class="starter-template">
                <div class="col-lg-12">
                    <div class="panel panel-info">
                        <div class="panel-heading">
                            <?php if ($keyword === ''): ?>
                                <font class="tri-font-24-b"><i class="fa fa-exclamation"></i> กรุณาป้อนคำที่ต้องการค้นหาก่อน</font>
                            <?php elseif (empty($selectedCats)): ?>
                                <font class="tri-font-24-b"><i class="fa fa-exclamation"></i> กรุณาเลือกหมวดที่ต้องการค้นหาอย่างน้อย 1 หมวด</font>
                            <?php else: ?>
                                <font class="tri-font-24-b">
                                    ค้นหาคำว่า :
                                    <span class="badge tri-font-24-b"><?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?></span>
                                    พบทั้งหมด
                                    <span class="badge tri-font-24-b"><?php echo number_format($grandTotal); ?></span>
                                    รายการ ใช้เวลาในการค้นหา
                                    <span class="badge tri-font-24-b"><?php echo $searchSeconds; ?></span>
                                    วินาที
                                </font>
                            <?php endif; ?>
                        </div>

                        <?php if ($keyword !== '' && !empty($selectedCats)): ?>
                        <div class="panel-body">
                            <!-- Nav tabs -->
                            <ul class="nav nav-tabs">
                                <?php foreach ($selectedCats as $catId): ?>
                                <li class="<?php echo $catId === $firstActiveCat ? 'active' : ''; ?>">
                                    <a href="#<?php echo $categories[$catId]['anchor']; ?>" data-toggle="tab">
                                        <i class="fa <?php echo $categories[$catId]['icon']; ?>"></i>
                                        <?php echo htmlspecialchars($categories[$catId]['label'], ENT_QUOTES, 'UTF-8'); ?>
                                        <span class="badge"><?php echo number_format($results[$catId]['total']); ?></span>
                                    </a>
                                </li>
                                <?php endforeach; ?>
                            </ul>

                            <!-- Tab panes -->
                            <div class="tab-content">
                                <?php foreach ($selectedCats as $catId):
                                    $anchor = $categories[$catId]['anchor'];
                                    $data = $results[$catId];
                                ?>
                                <div class="tab-pane <?php echo $catId === $firstActiveCat ? 'fade in active' : 'fade'; ?>" id="<?php echo $anchor; ?>">
                                    <br>
                                    <?php if (in_array($catId, [2, 3, 4], true) && !empty($data['bookList'])): ?>
                                        <div class="row" style="margin-bottom:14px;">
                                            <div class="col-lg-4 col-md-2"></div>
                                            <div class="col-lg-4 col-md-8 text-center">
                                                <span class="tri-font-16">เลือกเล่มที่ต้องการแสดง&nbsp;</span>
                                                <div class="dropdown" style="display:inline-block;">
                                                    <button type="button" class="btn btn-warning dropdown-toggle" data-toggle="dropdown">
                                                        <?php echo $data['selectedBook'] > 0 ? 'เล่ม ' . $data['selectedBook'] : 'ทั้งหมด'; ?>
                                                        <span class="caret"></span>
                                                    </button>
                                                    <ul class="dropdown-menu">
                                                        <li>
                                                            <a href="<?php echo htmlspecialchars(buildUrl([$bookParamByCat[$catId] => 0, $pageParamByCat[$catId] => 1]), ENT_QUOTES, 'UTF-8'); ?>#<?php echo $anchor; ?>">ทั้งหมด</a>
                                                        </li>
                                                        <?php foreach ($data['bookList'] as $bookId): ?>
                                                        <li>
                                                            <a href="<?php echo htmlspecialchars(buildUrl([$bookParamByCat[$catId] => $bookId, $pageParamByCat[$catId] => 1]), ENT_QUOTES, 'UTF-8'); ?>#<?php echo $anchor; ?>">เล่ม <?php echo $bookId; ?></a>
                                                        </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                            <div class="col-lg-4 col-md-2"></div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($catId === 7 && !empty($data['error'])): ?>
                                        <div class="alert alert-warning tri-font-16"><?php echo htmlspecialchars($data['error'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php elseif (empty($data['rows'])): ?>
                                        <div class="alert alert-warning tri-font-16">ไม่พบข้อมูลในหมวดนี้</div>
                                    <?php else: ?>

                                        <?php if ($catId === 1): ?>
                                            <?php $hitNo = ($data['page'] - 1) * $perPage + 1; ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php
                                                $link = bookLink((int) $row['tripitaka91_code'], (int) $row['tripitaka91_page'], '', (int) $row['tripitaka91_line']);
                                                $titleText = cleanText($row['tripitaka91_title']);
                                                ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <span class="search-hit-no"><?php echo $hitNo++; ?>.</span>
                                                        <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                            <?php echo highlightText($titleText, $keyword); ?>
                                                        </a>
                                                    </div>
                                                    <div class="search-hit-meta">
                                                        เล่ม <?php echo (int) $row['tripitaka91_book']; ?>
                                                        — หน้า <?php echo (int) $row['tripitaka91_page']; ?>
                                                        บรรทัด <?php echo (int) $row['tripitaka91_line']; ?>
                                                        <button type="button" class="search-action-btn search-share-btn" title="แชร์" data-text="<?php echo htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8'); ?>" data-url="<?php echo htmlspecialchars($siteOrigin . '/' . $link, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-share-alt"></i></button>
                                                        <button type="button" class="search-action-btn search-copy-btn" title="คัดลอก" data-text="<?php echo htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i></button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php elseif (in_array($catId, [2, 3, 4], true)): ?>
                                            <?php $hitNo = ($data['page'] - 1) * $perPage + 1; ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php
                                                $pageSub = (string) ($row['book_pages_sub'] ?? '');
                                                $link = bookLink((int) $row['book_id'], (int) $row['book_pages'], $pageSub, (int) $row['book_lines']);
                                                $detailText = cleanText($row['book_detail']);
                                                ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <span class="search-hit-no"><?php echo $hitNo++; ?>.</span>
                                                        <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                            <?php echo highlightText($detailText, $keyword); ?>
                                                        </a>
                                                    </div>
                                                    <div class="search-hit-meta">
                                                        เล่ม <?php echo (int) $row['book_id']; ?>
                                                        หน้า <?php echo (int) $row['book_pages']; ?><?php echo htmlspecialchars($pageSub, ENT_QUOTES, 'UTF-8'); ?>
                                                        บรรทัด <?php echo (int) $row['book_lines']; ?>
                                                        <button type="button" class="search-action-btn search-share-btn" title="แชร์" data-text="<?php echo htmlspecialchars($detailText, ENT_QUOTES, 'UTF-8'); ?>" data-url="<?php echo htmlspecialchars($siteOrigin . '/' . $link, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-share-alt"></i></button>
                                                        <button type="button" class="search-action-btn search-copy-btn" title="คัดลอก" data-text="<?php echo htmlspecialchars($detailText, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i></button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php elseif (in_array($catId, [5, 6], true)): ?>
                                            <?php $hitNo = ($data['page'] - 1) * $perPage + 1; ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php $detailText = cleanText($row['detail']); ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <span class="search-hit-no"><?php echo $hitNo++; ?>.</span>
                                                        <strong><?php echo highlightText(cleanText($row['word']), $keyword); ?></strong>
                                                        &nbsp;:&nbsp;
                                                        <?php echo highlightText($detailText, $keyword); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php else: /* catId === 7: ค้นหาคำใกล้เคียงด้วย AI (ไม่แบ่งหน้า จึงเริ่มลำดับที่ 1 เสมอ) */ ?>
                                            <?php $hitNo = 1; ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php
                                                $book = (int) ($row['tripitaka91_book'] ?? 0);
                                                $pageNo = (int) ($row['tripitaka91_page'] ?? 0);
                                                $lineNo = (int) ($row['tripitaka91_line'] ?? 0);
                                                $link = bookLink($book, $pageNo, '', $lineNo);
                                                $contentText = cleanText((string) ($row['content'] ?? ''));
                                                $scorePct = isset($row['score']) ? round(((float) $row['score']) * 100) : null;
                                                ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <span class="search-hit-no"><?php echo $hitNo++; ?>.</span>
                                                        <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                                                            <?php echo highlightText($contentText, $keyword); ?>
                                                        </a>
                                                    </div>
                                                    <div class="search-hit-meta">
                                                        เล่ม <?php echo $book; ?>
                                                        หน้า <?php echo $pageNo; ?>
                                                        บรรทัด <?php echo $lineNo; ?>
                                                        <?php if ($scorePct !== null): ?>
                                                            &nbsp;·&nbsp;ความเกี่ยวข้อง <?php echo $scorePct; ?>%
                                                        <?php endif; ?>
                                                        <button type="button" class="search-action-btn search-share-btn" title="แชร์" data-text="<?php echo htmlspecialchars($contentText, ENT_QUOTES, 'UTF-8'); ?>" data-url="<?php echo htmlspecialchars($siteOrigin . '/' . $link, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-share-alt"></i></button>
                                                        <button type="button" class="search-action-btn search-copy-btn" title="คัดลอก" data-text="<?php echo htmlspecialchars($contentText, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i></button>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                            <?php if (count($data['rows']) >= $semanticTopK && $semanticTopK < 100): ?>
                                                <div class="tri-font-16">
                                                    <a href="<?php echo htmlspecialchars(buildUrl(['topk' => min(100, $semanticTopK + 30)]), ENT_QUOTES, 'UTF-8'); ?>#semantic" class="btn btn-sm btn-default">
                                                        แสดงเพิ่มเติม...
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($catId !== 7): ?>
                                            <?php echo renderPagination($data['page'], $data['totalPages'], $pageParamByCat[$catId], $anchor); ?>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <footer class="text-center">
        <div class="footer-below">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12">
                        <span class="pull-right">
                            <?php echo $copyright; ?>
                            <div id="showHitStats" class="tri-font-24"></div>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </footer>

    <div class="scroll-top page-scroll visible-xs visible-sm">
        <a class="btn btn-primary" href="#page-top">
            <i class="fa fa-chevron-up"></i>
        </a>
    </div>

    <script src="/tri91_legacy/js/jquery.js"></script>
    <script src="/tri91_legacy/js/sb-admin-2.js"></script>
    <script src="/tri91_legacy/js/bootstrap.min.js"></script>
    <script>
        $(function () {
            // เปิดแท็บตามตำแหน่ง #anchor ใน URL (ใช้เวลาเปลี่ยนหน้าตัวแบ่งหน้าในแท็บที่ไม่ใช่แท็บแรก)
            if (window.location.hash) {
                $('a[href="' + window.location.hash + '"]').tab('show');
            }
            $('a[data-toggle="tab"]').on('shown.bs.tab', function (e) {
                history.replaceState(null, '', e.target.getAttribute('href'));
            });

            $('form[role="search"]').on('submit', function () {
                if ($.trim($('#keyword').val()) === '') {
                    alert('ป้อนข้อความสำหรับค้นหาก่อน...');
                    $('#keyword').focus();
                    return false;
                }
            });

            $.ajax({
                url: '/hitstats.php',
                type: 'GET',
                dataType: 'html',
                cache: false,
                success: function (result) {
                    $('#showHitStats').html(result);
                }
            });

            // ปุ่มแชร์/คัดลอกต่อรายการผลค้นหา (เหมือนการ์ดสุ่มหัวข้อธรรมในหน้า
            // /web) ใช้ event delegation เพราะมีหลายรายการซ้ำกันในหน้าเดียว
            $(document).on('click', '.search-share-btn', function () {
                var text = this.getAttribute('data-text');
                var url = this.getAttribute('data-url') || '';
                if (navigator.share) {
                    navigator.share(url ? { title: 'สืบค้นข้อมูล Tripitaka91.com', text: text, url: url } : { title: 'สืบค้นข้อมูล Tripitaka91.com', text: text }).catch(function () {});
                } else if (navigator.clipboard) {
                    navigator.clipboard.writeText(url ? (text + ' อ่านรายละเอียด -> ' + url) : text).then(function () {
                        alert('คัดลอกลิงก์สำหรับแชร์เรียบร้อยแล้ว');
                    });
                } else if (url) {
                    window.open(url, '_blank');
                }
            });

            $(document).on('click', '.search-copy-btn', function () {
                var text = this.getAttribute('data-text');
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(function () {
                        alert('คัดลอกข้อมูลเรียบร้อยแล้ว');
                    });
                } else {
                    var ta = document.createElement('textarea');
                    ta.value = text;
                    document.body.appendChild(ta);
                    ta.select();
                    document.execCommand('copy');
                    document.body.removeChild(ta);
                    alert('คัดลอกข้อมูลเรียบร้อยแล้ว');
                }
            });
        });
    </script>
</body>
</html>
