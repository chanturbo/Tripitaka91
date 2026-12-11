<?php
require_once __DIR__ . '/workspace/db_connect.php';
require_once __DIR__ . '/tri91_legacy/include_file/topic_entry.php';

function catalogEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function catalogUrl(array $params): string
{
    return '/tripitaka91_1.php?' . http_build_query($params);
}

function catalogReadUrl(array $topic): string
{
    $title = (string) $topic['tripitaka91_title'];
    if (strpos($title, 'ประกาศวิธีปฏิบัติของผู้นำเงินและทองมาบำรุงวัด') !== false) {
        return '/pdf/showpdf.php?filename=1592.pdf';
    }
    if (strpos($title, 'ประกาศวัดสามแยก ไม่รับเงินทองจากภิกษุ สามเณร ชี รวมทั้งเงินสงฆ์ของวัดอื่นๆ') !== false) {
        return '/pdf/showpdf.php?filename=1383.pdf';
    }
    return '/' . $topic['tripitaka91_book'] . '-' . $topic['tripitaka91_page'] . '-' . $topic['tripitaka91_line'] . '.html';
}

$rawBookCode = $_REQUEST['book_code'] ?? '1';
$bookCode = is_string($rawBookCode) && preg_match('/^\d+(\.\d+)?$/D', $rawBookCode) ? $rawBookCode : '1';
$isBook = ctype_digit($bookCode);
$bookNumber = $isBook ? (int) $bookCode : 0;
$isReadingOnly = $bookNumber >= 87 && $bookNumber <= 91;
$openReadingInSameTab = ($_GET['from'] ?? '') === 'reader';

$rawSub = $_REQUEST['sub'] ?? '';
$sub = is_string($rawSub) && ctype_digit($rawSub) && $rawSub !== '0' ? $rawSub : '';
$rawSub1 = $_REQUEST['sub1'] ?? '';
$sub1 = $sub !== '' && is_string($rawSub1) ? $rawSub1 : '';
$rawQuery = $_GET['q'] ?? '';
$query = is_string($rawQuery) ? trim($rawQuery) : '';

$scope = ['book_code' => $bookCode];
if ($openReadingInSameTab) {
    $scope['from'] = 'reader';
}
$where = ' WHERE tripitaka91_code = ?';
$params = [$bookCode];
if ($sub !== '') {
    $scope['sub'] = $sub;
    $where .= ' AND tripitaka91_detail LIKE ?';
    $params[] = 'หมวด ' . $sub . '.%' . urldecode($sub1);
}
if ($sub1 !== '') {
    $scope['sub1'] = $sub1;
}

$database = new Database();
$conn = $database->getConnection();
// Keep the catalogue heading tied to the book or category, including when the search has no matches.
$titleStatement = $conn->prepare(
    'SELECT tripitaka91_group, tripitaka91_detail FROM tripitaka91_91title'
    . $where . ' ORDER BY tripitaka91_no DESC LIMIT 1'
);
$titleStatement->execute($params);
$titleRow = $titleStatement->fetch(PDO::FETCH_ASSOC);
$catalogTitle = trim(strip_tags((string) ($titleRow['tripitaka91_group'] ?? '')));
if ($catalogTitle === '') {
    $catalogTitle = $isBook ? 'พระไตรปิฎก เล่ม ' . $bookNumber : 'หมวดหัวข้อธรรม ' . $bookCode;
}
$catalogSubtitle = $sub !== '' ? strip_tags((string) ($titleRow['tripitaka91_detail'] ?? 'หมวด ' . $sub)) : '';

$pageParams = $scope;
if ($query !== '') {
    $pageParams['q'] = $query;
    $where .= " AND tripitaka91_title LIKE ? ESCAPE '!'";
    $params[] = '%' . strtr($query, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}

$totalRows = 0;
$totalPages = 1;
$page = 1;
$offset = 0;
$topics = [];
if (!$isReadingOnly) {
    $perPage = 50;
    $countStatement = $conn->prepare('SELECT COUNT(*) FROM tripitaka91_91title' . $where);
    $countStatement->execute($params);
    $totalRows = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $requestedPage = $_REQUEST['p'] ?? '1';
    $page = min($totalPages, max(1, is_scalar($requestedPage) ? (int) $requestedPage : 1));
    $offset = ($page - 1) * $perPage;

    if ($totalRows > 0) {
        $topicStatement = $conn->prepare(
            'SELECT tripitaka91_title, tripitaka91_book, tripitaka91_page, tripitaka91_line, '
            . 'tripitaka91_mark, tripitaka91_book_blue, tripitaka91_book_red '
            . 'FROM tripitaka91_91title' . $where
            . " ORDER BY tripitaka91_no LIMIT $perPage OFFSET $offset"
        );
        $topicStatement->execute($params);
        $topics = $topicStatement->fetchAll(PDO::FETCH_ASSOC);
    }
}
$visiblePages = array_unique(array_merge([1], range(max(1, $page - 2), min($totalPages, $page + 2)), [$totalPages]));
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="สารบัญหัวข้อธรรมจากพระไตรปิฎก ชุด 91 เล่ม">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/icons/Icon-192.png">
    <title><?php echo catalogEscape($catalogTitle); ?> | สารบัญหัวข้อธรรม Tripitaka91</title>
    <link href="/tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="/tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="/web_assets/css/web-theme.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-theme.css') ?>" rel="stylesheet">
    <link href="/web_assets/css/web-catalog.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-catalog.css') ?>" rel="stylesheet">
</head>
<body id="page-top" class="catalog-page">
    <?php
    $showDharmaWheel = true;
    $showAppAndWebNav = true;
    require __DIR__ . '/tri91_legacy/include_file/site_nav.php';
    ?>

    <main id="main-content" tabindex="-1">
        <header class="catalog-header">
            <div class="container">
                <?php if (!$isBook): ?>
                    <a class="catalog-back" href="/web#project">
                        <i class="fa fa-arrow-left" aria-hidden="true"></i> กลับไปยังหมวดหัวข้อธรรม
                    </a>
                <?php endif; ?>
                <h1><?php echo catalogEscape($catalogTitle); ?></h1>
                <?php if ($catalogSubtitle !== ''): ?>
                    <p class="catalog-subtitle"><?php echo catalogEscape($catalogSubtitle); ?></p>
                <?php endif; ?>
            </div>
        </header>

        <section class="catalog-content" aria-label="รายการหัวข้อธรรม">
            <div class="container">
                <div class="catalog-toolbar">
                    <?php if (!$isReadingOnly): ?>
                        <form class="catalog-filter" role="search" method="get" action="/tripitaka91_1.php">
                            <?php foreach ($scope as $name => $value): ?>
                                <input type="hidden" name="<?php echo catalogEscape($name); ?>" value="<?php echo catalogEscape($value); ?>">
                            <?php endforeach; ?>
                            <label for="catalog-query"<?php if ($isBook) echo ' class="catalog-book-query-label"'; ?>><?php echo $isBook ? 'ค้นหาหัวข้อในเล่มนี้' : 'ค้นหาหัวข้อในหมวดนี้'; ?></label>
                            <div class="catalog-filter-fields">
                                <input type="search" class="form-control" id="catalog-query" name="q" value="<?php echo catalogEscape($query); ?>" placeholder="พิมพ์คำในชื่อหัวข้อ">
                                <button type="submit" class="btn catalog-search-btn"><i class="fa fa-search" aria-hidden="true"></i> ค้นหา</button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <?php if ($isBook): ?>
                        <form class="catalog-filter catalog-book-picker" method="get" action="/tripitaka91_1.php">
                            <?php if ($openReadingInSameTab): ?>
                                <input type="hidden" name="from" value="reader">
                            <?php endif; ?>
                            <label for="catalog-book">เปลี่ยนเล่ม</label>
                            <div class="catalog-filter-fields">
                                <select class="form-control" id="catalog-book" name="book_code" required>
                                    <?php if ($bookNumber < 1 || $bookNumber > 91): ?>
                                        <option value="" selected disabled>เลือกเล่ม</option>
                                    <?php endif; ?>
                                    <?php for ($book = 1; $book <= 91; $book++): ?>
                                        <option value="<?php echo $book; ?>"<?php echo $book === $bookNumber ? ' selected' : ''; ?>>เล่ม <?php echo $book; ?></option>
                                    <?php endfor; ?>
                                </select>
                                <button type="submit" class="btn catalog-secondary-btn">เปิดเล่ม</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if ($isReadingOnly): ?>
                    <div class="catalog-empty">
                        <p>เล่มนี้ไม่มีรายการหัวข้อธรรมในสารบัญ</p>
                        <a class="btn catalog-search-btn" href="/<?php echo $bookNumber; ?>-1-1.html"<?php if (!$openReadingInSameTab) echo ' target="_blank" rel="noopener"'; ?>>
                            <i class="fa fa-book" aria-hidden="true"></i> เปิดอ่านพระไตรปิฎก เล่ม <?php echo $bookNumber; ?>
                        </a>
                    </div>
                <?php else: ?>
                    <div class="catalog-results-heading">
                        <h2>สารบัญหัวข้อธรรม</h2>
                        <p class="catalog-count">
                            <?php if ($query !== ''): ?>
                                พบ <?php echo number_format($totalRows); ?> รายการสำหรับ “<?php echo catalogEscape($query); ?>”
                                <a href="<?php echo catalogEscape(catalogUrl($scope)); ?>">ล้างคำค้น</a>
                            <?php else: ?>
                                <?php echo number_format($totalRows); ?> รายการ
                            <?php endif; ?>
                        </p>
                    </div>

                    <?php if (!$topics): ?>
                        <p class="catalog-empty"><?php echo $query !== '' ? 'ไม่พบหัวข้อที่ตรงกับคำค้น' : 'ไม่พบหัวข้อธรรมในสารบัญนี้'; ?></p>
                    <?php else: ?>
                        <ol class="catalog-list" role="list" start="<?php echo $offset + 1; ?>">
                            <?php foreach ($topics as $index => $topic): ?>
                                <li>
                                    <?php renderTopicEntry($topic, catalogReadUrl($topic), $offset + $index + 1, !$openReadingInSameTab); ?>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <p class="catalog-share-status" id="catalog-share-status" role="status"></p>

                        <?php if ($totalPages > 1): ?>
                            <nav class="catalog-pagination" aria-label="หน้าสารบัญ">
                                <div class="catalog-page-controls">
                                    <?php if ($page > 1): ?>
                                        <a class="catalog-page-action" rel="prev" href="<?php echo catalogEscape(catalogUrl($pageParams + ['p' => $page - 1])); ?>"><i class="fa fa-chevron-left" aria-hidden="true"></i> ก่อนหน้า</a>
                                    <?php else: ?>
                                        <span class="catalog-page-action" aria-disabled="true">ก่อนหน้า</span>
                                    <?php endif; ?>
                                    <span class="catalog-page-position">หน้า <?php echo number_format($page); ?> จาก <?php echo number_format($totalPages); ?></span>
                                    <?php if ($page < $totalPages): ?>
                                        <a class="catalog-page-action" rel="next" href="<?php echo catalogEscape(catalogUrl($pageParams + ['p' => $page + 1])); ?>">ถัดไป <i class="fa fa-chevron-right" aria-hidden="true"></i></a>
                                    <?php else: ?>
                                        <span class="catalog-page-action" aria-disabled="true">ถัดไป</span>
                                    <?php endif; ?>
                                </div>
                                <ul class="catalog-page-numbers">
                                    <?php $previousPage = 0; ?>
                                    <?php foreach ($visiblePages as $pageNumber): ?>
                                        <?php if ($pageNumber > $previousPage + 1): ?>
                                            <li aria-hidden="true"><span class="catalog-page-gap">…</span></li>
                                        <?php endif; ?>
                                        <li>
                                            <?php if ($pageNumber === $page): ?>
                                                <span aria-current="page"><span class="sr-only">หน้า </span><?php echo $pageNumber; ?></span>
                                            <?php else: ?>
                                                <a href="<?php echo catalogEscape(catalogUrl($pageParams + ['p' => $pageNumber])); ?>"><span class="sr-only">หน้า </span><?php echo $pageNumber; ?></a>
                                            <?php endif; ?>
                                        </li>
                                        <?php $previousPage = $pageNumber; ?>
                                    <?php endforeach; ?>
                                </ul>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <footer class="text-right">
        <div class="footer-below">
            <div class="container" id="showHitStats"></div>
        </div>
    </footer>

    <div class="scroll-top visible-xs visible-sm">
        <a class="btn btn-primary" href="#page-top" aria-label="กลับขึ้นด้านบน"><i class="fa fa-chevron-up" aria-hidden="true"></i></a>
    </div>

    <script src="/tri91_legacy/js/jquery.js"></script>
    <script src="/tri91_legacy/js/bootstrap.min.js"></script>
    <script src="/web_assets/js/web-catalog.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-catalog.js') ?>" defer></script>
    <script>
        $(function () {
            $.post('/hitstats.php', function (result) {
                $('#showHitStats').html(result);
            });
        });
    </script>
</body>
</html>
