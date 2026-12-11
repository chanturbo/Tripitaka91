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
require_once __DIR__ . '/tri91_legacy/include_file/topic_entry.php';

$database = new Database();
$conn = $database->getConnection();

$perPage = 20;

$categories = require __DIR__ . '/tri91_legacy/include_file/search_categories.php';
$allCatIds = array_keys($categories);

$pageParamByCat = [1 => 'p1', 2 => 'p2', 3 => 'p3', 4 => 'p4', 5 => 'p5', 6 => 'p6'];
$bookParamByCat = [2 => 'b2', 3 => 'b3', 4 => 'b4'];
$semanticSearchUrl = 'https://search.tripitaka91.com/search';

function searchLikePattern(string $value): string
{
    return '%' . str_replace(' ', '%', addcslashes($value, '_\\')) . '%';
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
$keyword = trim(preg_replace('/[%\s]+/u', ' ', $keyword) ?? '');
// 'submitted' แยกไว้เพื่อแยกแยะ "เพิ่งเปิดหน้านี้ครั้งแรก (ไม่มี cat มาเลย ให้
// ใช้ค่า default)" ออกจาก "ส่งฟอร์มมาแล้วแต่ไม่ได้ติ๊กหมวดไว้เลย (ไม่มี cat
// เหมือนกัน แต่ต้องถือเป็นค่าว่างจริง ๆ ไม่ใช่ default)" เพราะฟอร์ม HTML จะไม่ส่ง
// checkbox ที่ไม่ได้ติ๊กมาด้วยเลย ทำให้ $_GET['cat'] ไม่มีค่าทั้งสองกรณี
$hasCatParam = isset($_GET['submitted']) || isset($_GET['cat']);
$selectedCats = $hasCatParam
    ? array_values(array_intersect($allCatIds, array_map('intval', (array) ($_GET['cat'] ?? []))))
    : $allCatIds;

$semanticTopK = max(10, min(100, (int) ($_GET['topk'] ?? 30)));

$results = [];
$detailCat = (int) ($_GET['detail'] ?? 0);
if (!in_array($detailCat, $selectedCats, true)) $detailCat = 0;
$grandTotal = 0;
$searchSeconds = 0.0;

if ($keyword !== '' && !empty($selectedCats)) {
    $searchStart = microtime(true);
    $likeParam = searchLikePattern($keyword);
    $likeParamThai = searchLikePattern(arabicToThaiNumbers($keyword));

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
        $pageTotal = null;
        $bookFilters = [];

        if ($catId === 1) {
            $stmtCount = $conn->prepare(
                'SELECT COUNT(*) FROM tripitaka91_91title WHERE tripitaka91_title LIKE :kw'
            );
            $stmtCount->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetchColumn();
            if ($catId !== $detailCat) {
                $results[$catId] = ['total' => $total];
                $grandTotal += $total;
                continue;
            }

            $stmt = $conn->prepare(
                'SELECT tripitaka91_title, tripitaka91_book, tripitaka91_page, tripitaka91_line, tripitaka91_code,
                        tripitaka91_mark, tripitaka91_book_blue, tripitaka91_book_red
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
        } elseif (isset($categories[$catId]['groups'])) {
            $groups = $categories[$catId]['groups'];
            $firstBook = array_key_first($groups);
            $lastBook = $groups[array_key_last($groups)][1];
            $showDetails = $catId === $detailCat;
            $countColumns = $showDetails ? 'book_id, COUNT(*)' : 'COUNT(*)';
            $groupByBook = $showDetails ? 'GROUP BY book_id ORDER BY book_id' : '';
            $stmtCount = $conn->prepare(
                "SELECT $countColumns FROM tripitaka91_91book_line
                 WHERE book_id BETWEEN :minId AND :maxId
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)
                 $groupByBook"
            );
            $stmtCount->bindValue(':minId', $firstBook, PDO::PARAM_INT);
            $stmtCount->bindValue(':maxId', $lastBook, PDO::PARAM_INT);
            $stmtCount->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtCount->bindValue(':kwThai', $likeParamThai, PDO::PARAM_STR);
            $stmtCount->execute();
            if (!$showDetails) {
                $total = (int) $stmtCount->fetchColumn();
                $results[$catId] = ['total' => $total];
                $grandTotal += $total;
                continue;
            }

            $bookCounts = array_map('intval', $stmtCount->fetchAll(PDO::FETCH_KEY_PAIR));
            $total = array_sum($bookCounts);
            $groupCounts = [];
            foreach ($groups as $start => [, $end]) {
                $groupCounts[$start] = 0;
                for ($book = $start; $book <= $end; $book++) {
                    $groupCounts[$start] += $bookCounts[$book] ?? 0;
                }
            }

            $selectedGroup = (int) ($_GET['group'] ?? 0);
            if (isset($groups[$selectedGroup])) {
                $firstBook = $selectedGroup;
                $lastBook = $groups[$selectedGroup][1];
            } else {
                $selectedGroup = 0;
            }
            $selectedBook = (int) ($_GET[$bookParamByCat[$catId]] ?? 0);
            if ($selectedBook < $firstBook || $selectedBook > $lastBook) {
                $selectedBook = 0;
            }

            $bookList = array_values(array_intersect(array_keys($bookCounts), range($firstBook, $lastBook)));
            $bookFilters = compact('groupCounts', 'selectedGroup', 'selectedBook', 'bookList');
            $pageTotal = $selectedBook > 0
                ? ($bookCounts[$selectedBook] ?? 0)
                : ($groupCounts[$selectedGroup] ?? $total);
            $page = min($page, max(1, (int) ceil($pageTotal / $perPage)));
            $offset = ($page - 1) * $perPage;
            $stmt = $conn->prepare(
                'SELECT book_id, book_pages, book_pages_sub, book_lines, book_detail
                 FROM tripitaka91_91book_line
                 WHERE book_id BETWEEN :minId AND :maxId
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)
                 ORDER BY book_id, book_pages, book_lines
                 LIMIT :offset, :limit'
            );
            $stmt->bindValue(':minId', $selectedBook ?: $firstBook, PDO::PARAM_INT);
            $stmt->bindValue(':maxId', $selectedBook ?: $lastBook, PDO::PARAM_INT);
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
            if ($catId !== $detailCat) {
                $results[$catId] = ['total' => $total];
                $grandTotal += $total;
                continue;
            }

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
            'totalPages' => max(1, (int) ceil(($pageTotal ?? $total) / $perPage)),
        ] + $bookFilters;
        $grandTotal += $total;
    }

    $searchSeconds = round(microtime(true) - $searchStart, 4);
}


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
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/icons/Icon-192.png">
    <title><?php if ($keyword !== '') echo 'ค้นหา “' . htmlspecialchars($keyword, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '” | '; ?>สืบค้นข้อมูล | Tripitaka91</title>

    <link href="/tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="/tri91_legacy/css/tri-font.css" rel="stylesheet">
    <link href="/tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">

    <!-- ฟอนต์ Sarabun (ให้เหมือนหน้า /web ซึ่งใช้ฟอนต์นี้ทั้งหน้า) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">

    <link href="/web_assets/css/web-theme.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-theme.css') ?>" rel="stylesheet">
    <link href="/web_assets/css/web-catalog.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-catalog.css') ?>" rel="stylesheet">
    <link href="/web_assets/css/web-search.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-search.css') ?>" rel="stylesheet">
</head>

<body id="page-top" class="search-page">
    <div class="search-progress" role="status" aria-live="polite">
        <div class="search-progress-label"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i><span></span></div>
    </div>
    <?php
    $showDharmaWheel = true;
    $showAppAndWebNav = true;
    require __DIR__ . '/tri91_legacy/include_file/site_nav.php';
    ?>

    <main id="main-content" tabindex="-1">
    <header class="catalog-header search-header">
        <div class="container">
            <h1>สืบค้นข้อมูล</h1>
            <?php require __DIR__ . '/tri91_legacy/include_file/search_form.php'; ?>
        </div>
    </header>

    <section class="show_search" id="showSearch">
        <div class="container">
                    <div class="panel search-results">
                        <div class="panel-heading">
                            <?php if ($keyword === ''): ?>
                                <p class="result-status">พิมพ์คำค้นและเลือกหมวดเพื่อเริ่มค้นหา</p>
                            <?php elseif (empty($selectedCats)): ?>
                                <p class="result-status">เลือกหมวดค้นหาอย่างน้อย 1 หมวด</p>
                            <?php else: ?>
                                <h2 class="result-title">ผลการค้นหา “<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>”</h2>
                                <p class="result-status">พบ <?php echo number_format($detailCat ? $results[$detailCat]['total'] : $grandTotal); ?> รายการ · ใช้เวลา <?php echo $searchSeconds; ?> วินาที</p>
                            <?php endif; ?>
                        </div>

                        <?php if ($keyword !== '' && !empty($selectedCats)): ?>
                        <div class="panel-body">
                            <ul class="nav nav-tabs">
                                <?php foreach ($selectedCats as $catId):
                                    $count = $results[$catId]['total'];
                                    $enabled = $count || !empty($results[$catId]['error']);
                                    $categoryParams = ['detail' => $catId, 'group' => null];
                                    if (isset($bookParamByCat[$catId])) {
                                        $categoryParams[$bookParamByCat[$catId]] = null;
                                        $categoryParams[$pageParamByCat[$catId]] = null;
                                    }
                                ?>
                                <li class="<?= $catId === $detailCat ? 'active' : ($enabled ? '' : 'disabled') ?>">
                                    <a class="<?= $enabled ? 'search-category-link' : '' ?>" <?php if ($enabled): ?>href="<?= htmlspecialchars(buildUrl($categoryParams), ENT_QUOTES, 'UTF-8') ?>#showSearch"<?php else: ?>aria-disabled="true"<?php endif; ?>>
                                        <i class="fa <?= $categories[$catId]['icon'] ?>" aria-hidden="true"></i>
                                        <?= htmlspecialchars($categories[$catId]['label'], ENT_QUOTES, 'UTF-8') ?>
                                        <span class="badge"><?= number_format($count) ?></span>
                                    </a>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($detailCat): ?>
                            <a class="search-category-link" href="<?= htmlspecialchars(buildUrl(['detail' => null, 'group' => null] + array_fill_keys(array_values($bookParamByCat), null)), ENT_QUOTES, 'UTF-8') ?>#showSearch">← กลับไปดูทุกหมวด</a>
                            <h3><?= htmlspecialchars($categories[$detailCat]['label'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <div class="tab-content">
                                <?php $catId = $detailCat;
                                    $anchor = $categories[$catId]['anchor'];
                                    $data = $results[$catId];
                                ?>
                                <div class="tab-pane active" id="<?php echo $anchor; ?>">
                                    <?php if (isset($categories[$catId]['groups'])): ?>
                                        <nav class="search-book-groups" aria-label="หมวดย่อย">
                                            <ul class="nav nav-tabs">
                                                <?php foreach ([0 => ['ทุกหมวดย่อย', 0]] + $categories[$catId]['groups'] as $start => [$label, $end]):
                                                    $count = $data['groupCounts'][$start] ?? $data['total'];
                                                    $active = $start === $data['selectedGroup'];
                                                    $groupParams = [
                                                        'group' => $start ?: null,
                                                        $bookParamByCat[$catId] => null,
                                                        $pageParamByCat[$catId] => null,
                                                    ];
                                                    $bookRange = $start === $end ? (string) $start : "$start-$end";
                                                ?>
                                                <li class="<?= trim(($active ? 'active' : '') . ($count ? '' : ' disabled')) ?>">
                                                    <a <?php if ($active): ?>aria-current="true"<?php endif; ?>
                                                        <?php if ($count): ?>class="search-category-link" href="<?= htmlspecialchars(buildUrl($groupParams), ENT_QUOTES, 'UTF-8') ?>#<?= $anchor ?>"<?php else: ?>aria-disabled="true"<?php endif; ?>>
                                                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                                                        <?php if ($start): ?><span class="search-book-range">(เล่ม <?= $bookRange ?>)</span><?php endif; ?>
                                                        <span class="badge"><?= number_format($count) ?></span>
                                                    </a>
                                                </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </nav>
                                    <?php endif; ?>
                                    <?php if (!empty($data['bookList'])): ?>
                                        <div class="search-book-filter">
                                                <span>เลือกเล่มที่ต้องการแสดง</span>
                                                <div class="dropdown">
                                                    <button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-expanded="false">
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
                                    <?php endif; ?>
                                    <?php if ($catId === 7 && !empty($data['error'])): ?>
                                        <div class="alert alert-warning tri-font-16"><?php echo htmlspecialchars($data['error'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php elseif (empty($data['rows'])): ?>
                                        <div class="alert alert-warning tri-font-16">ไม่พบข้อมูลในหมวดนี้</div>
                                    <?php else: ?>

                                        <?php if ($catId === 1): ?>
                                            <?php $hitNo = ($data['page'] - 1) * $perPage + 1; ?>
                                            <ol class="catalog-list search-topic-list" role="list" start="<?= $hitNo ?>">
                                                <?php foreach ($data['rows'] as $row):
                                                    $link = bookLink((int) $row['tripitaka91_code'], (int) $row['tripitaka91_page'], '', (int) $row['tripitaka91_line']);
                                                    $titleText = cleanText($row['tripitaka91_title']);
                                                ?>
                                                    <li>
                                                        <div class="catalog-item search-topic-entry">
                                                            <span class="catalog-item-number" aria-hidden="true"><?= number_format($hitNo++) ?></span>
                                                            <span class="catalog-item-body">
                                                                <a class="catalog-item-title<?= $row['tripitaka91_mark'] === 'TRUE' ? ' catalog-item-marked' : '' ?>" href="<?= htmlspecialchars($link, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" target="_blank" rel="noopener"><?= highlightText(topicEntryTitle($row), $keyword) ?> <i class="fa fa-chevron-right catalog-item-arrow" aria-hidden="true"></i></a>
                                                                <span class="search-hit-meta search-topic-actions">
                                                                    <span class="search-topic-buttons">
                                                                        <button type="button" class="search-action-btn search-share-btn" title="แชร์" data-text="<?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?>" data-url="<?= htmlspecialchars($siteOrigin . '/' . $link, ENT_QUOTES, 'UTF-8') ?>"><i class="fa fa-share-alt"></i></button>
                                                                        <button type="button" class="search-action-btn search-copy-btn" title="คัดลอก" data-text="<?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?>"><i class="fa fa-copy"></i></button>
                                                                    </span>
                                                                    <?php if (trim((string) $row['tripitaka91_book_blue']) === ''): ?>
                                                                        <span>
                                                                            เล่ม <?= (int) $row['tripitaka91_book'] ?>
                                                                            — หน้า <?= (int) $row['tripitaka91_page'] ?>
                                                                            บรรทัด <?= (int) $row['tripitaka91_line'] ?>
                                                                        </span>
                                                                    <?php endif; ?>
                                                                    <?php renderTopicReferences($row); ?>
                                                                </span>
                                                            </span>
                                                        </div>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ol>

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
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
        </div>
    </section>
    </main>

    <footer class="text-right">
        <div class="footer-below">
            <div class="container" id="showHitStats"></div>
        </div>
    </footer>

    <div class="scroll-top page-scroll visible-xs visible-sm">
        <a class="btn btn-primary" href="#page-top" aria-label="กลับขึ้นด้านบน">
            <i class="fa fa-chevron-up" aria-hidden="true"></i>
        </a>
    </div>

    <script src="/tri91_legacy/js/jquery.js"></script>
    <script src="/tri91_legacy/js/bootstrap.min.js"></script>
    <script src="/web_assets/js/web-search.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-search.js') ?>"></script>
    <script>
        $(function () {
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
