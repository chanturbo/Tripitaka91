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
    7 => ['label' => 'ค้นหาจากคำใกล้เคียง (AI)', 'anchor' => 'semantic', 'icon' => 'fa-magic'],
];
$allCatIds = array_keys($categories);
// หมวด 7 (ค้นหาคำใกล้เคียงด้วย AI) ยิง HTTP ไปยังบริการภายนอกทุกครั้งที่ค้นหา
// จึงไม่เลือกให้โดยอัตโนมัติเหมือนหมวดอื่น ๆ (ที่คิวรีฐานข้อมูลของตัวเองล้วน ๆ)
// ผู้ใช้ต้องกาเลือกเองถ้าต้องการ เพื่อเลี่ยงภาระ/เวลาแฝงที่ไม่จำเป็นในการค้นหาทั่วไป
$defaultSelectedCats = [1, 2, 3, 4, 5, 6];

$pageParamByCat = [1 => 'p1', 2 => 'p2', 3 => 'p3', 4 => 'p4', 5 => 'p5', 6 => 'p6'];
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
    return 'search?' . http_build_query($params);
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
        . htmlspecialchars(buildUrl([$pageParam => max(1, $page - 1)])) . '#' . $anchor . '">&laquo; ก่อนหน้า</a></li>';
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<li class="' . ($i === $page ? 'active' : '') . '"><a href="'
            . htmlspecialchars(buildUrl([$pageParam => $i])) . '#' . $anchor . '">' . $i . '</a></li>';
    }
    $html .= '<li class="' . ($page >= $totalPages ? 'disabled' : '') . '"><a href="'
        . htmlspecialchars(buildUrl([$pageParam => min($totalPages, $page + 1)])) . '#' . $anchor . '">ถัดไป &raquo;</a></li>';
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

            $stmtCount = $conn->prepare(
                'SELECT COUNT(*) FROM tripitaka91_91book_line
                 WHERE book_id BETWEEN :minId AND :maxId
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)'
            );
            $stmtCount->bindValue(':minId', $range[0], PDO::PARAM_INT);
            $stmtCount->bindValue(':maxId', $range[1], PDO::PARAM_INT);
            $stmtCount->bindValue(':kw', $likeParam, PDO::PARAM_STR);
            $stmtCount->bindValue(':kwThai', $likeParamThai, PDO::PARAM_STR);
            $stmtCount->execute();
            $total = (int) $stmtCount->fetchColumn();

            $stmt = $conn->prepare(
                'SELECT book_id, book_pages, book_pages_sub, book_lines, book_detail
                 FROM tripitaka91_91book_line
                 WHERE book_id BETWEEN :minId AND :maxId
                 AND (book_detail LIKE :kw OR book_detail LIKE :kwThai)
                 ORDER BY book_id, book_pages, book_lines
                 LIMIT :offset, :limit'
            );
            $stmt->bindValue(':minId', $range[0], PDO::PARAM_INT);
            $stmt->bindValue(':maxId', $range[1], PDO::PARAM_INT);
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
        ];
        $grandTotal += $total;
    }

    $searchSeconds = round(microtime(true) - $searchStart, 4);
}

$firstActiveCat = !empty($selectedCats) ? $selectedCats[0] : null;
$shareUrl = (!empty($_SERVER['HTTPS']) ? 'https://' : 'http://')
    . ($_SERVER['HTTP_HOST'] ?? 'www.tripitaka91.com')
    . ($_SERVER['REQUEST_URI'] ?? '/search');
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="ระบบสืบค้นข้อมูลหัวข้อธรรม พระไตรปิฎก และพจนานุกรม">
    <meta name="author" content="">
    <link rel="shortcut icon" href="favicon.png">
    <title><?php echo $keyword !== '' ? 'ค้นหา "' . htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') . '" - สืบค้นข้อมูล' : 'สืบค้นข้อมูล'; ?></title>

    <link href="tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="tri91_legacy/css/freelancer.css" rel="stylesheet">
    <link href="tri91_legacy/css/tri-font.css" rel="stylesheet">
    <link href="tri91_legacy/css/sb-admin-2.css" rel="stylesheet">
    <link href="tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">
    <link href="tri91_legacy/css/Montserrat.css" rel="stylesheet" type="text/css">
    <link href="tri91_legacy/css/Lato.css" rel="stylesheet" type="text/css">

    <style>
        mark{ background-color:#ffe28a; padding:0 2px; }
        .search-cat-list{ list-style:none; padding:0; margin:10px 0 0; text-align:left; }
        .search-cat-list li{ display:inline-block; margin:2px 10px 2px 0; }
        .search-hit-row{ padding:10px 0; border-bottom:1px solid #eee; }
        .search-hit-meta{ color:#777; font-size:0.9em; }
        .share-link-box{ word-break:break-all; }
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
                <a class="navbar-brand" href="./"> Tripitaka91.com</a>
            </div>
            <div class="collapse navbar-collapse" id="bs-example-navbar-collapse-1">
                <ul class="nav navbar-nav navbar-right">
                    <li class="page-scroll">
                        <a href="./"><i class="fa fa-home"></i> หน้าหลัก</a>
                    </li>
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
                                <form role="search" method="get" action="search">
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
                                    <?php if ($catId === 7 && !empty($data['error'])): ?>
                                        <div class="alert alert-warning tri-font-16"><?php echo htmlspecialchars($data['error'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <?php elseif (empty($data['rows'])): ?>
                                        <div class="alert alert-warning tri-font-16">ไม่พบข้อมูลในหมวดนี้</div>
                                    <?php else: ?>

                                        <?php if ($catId === 1): ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php
                                                $link = bookLink((int) $row['tripitaka91_code'], (int) $row['tripitaka91_page'], '', (int) $row['tripitaka91_line']);
                                                $titleText = cleanText($row['tripitaka91_title']);
                                                ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php echo highlightText($titleText, $keyword); ?>
                                                        </a>
                                                    </div>
                                                    <div class="search-hit-meta">
                                                        เล่ม <?php echo (int) $row['tripitaka91_book']; ?>
                                                        — หน้า <?php echo (int) $row['tripitaka91_page']; ?>
                                                        บรรทัด <?php echo (int) $row['tripitaka91_line']; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php elseif (in_array($catId, [2, 3, 4], true)): ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php
                                                $pageSub = (string) ($row['book_pages_sub'] ?? '');
                                                $link = bookLink((int) $row['book_id'], (int) $row['book_pages'], $pageSub, (int) $row['book_lines']);
                                                $detailText = cleanText($row['book_detail']);
                                                ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php echo highlightText($detailText, $keyword); ?>
                                                        </a>
                                                    </div>
                                                    <div class="search-hit-meta">
                                                        เล่ม <?php echo (int) $row['book_id']; ?>
                                                        หน้า <?php echo (int) $row['book_pages']; ?><?php echo htmlspecialchars($pageSub, ENT_QUOTES, 'UTF-8'); ?>
                                                        บรรทัด <?php echo (int) $row['book_lines']; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php elseif (in_array($catId, [5, 6], true)): ?>
                                            <?php foreach ($data['rows'] as $row): ?>
                                                <?php $detailText = cleanText($row['detail']); ?>
                                                <div class="search-hit-row">
                                                    <div class="tri-font-16">
                                                        <strong><?php echo highlightText(cleanText($row['word']), $keyword); ?></strong>
                                                        &nbsp;:&nbsp;
                                                        <?php echo highlightText($detailText, $keyword); ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>

                                        <?php else: /* catId === 7: ค้นหาคำใกล้เคียงด้วย AI */ ?>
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
                                                        <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>">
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

    <script src="tri91_legacy/js/jquery.js"></script>
    <script src="tri91_legacy/js/sb-admin-2.js"></script>
    <script src="tri91_legacy/js/bootstrap.min.js"></script>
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
                url: 'hitstats.php',
                type: 'GET',
                dataType: 'html',
                cache: false,
                success: function (result) {
                    $('#showHitStats').html(result);
                }
            });
        });
    </script>
</body>
</html>
