<?php
    include __DIR__ . '/workspace/db_connect.php';

    $database = new Database();
    // Get the database connection
    $conn = $database->getConnection();

    // รับค่าจาก $_REQUEST และตรวจสอบการมีอยู่ของข้อมูล
	$book_id = isset($_REQUEST['book']) && is_numeric($_REQUEST['book']) ? intval($_REQUEST['book']) : 1;
	// หน้าบางหน้า (เช่น เล่ม 82 หน้า 18) ในต้นฉบับพิมพ์มีหน้าย่อยแทรกต่อท้าย
	// ด้วยตัวอักษรไทย (18ก, 18ข, ...) โดยไม่เปลี่ยนเลขหน้าหลัก แยกตัวอักษร
	// ต่อท้ายนี้ออกมาเป็น $book_pages_sub แทนการ reset เป็นหน้า 1 แบบเดิม
	// (ซึ่งทำให้ลิงก์อ้างอิงบรรทัดบนหน้าย่อยเหล่านี้ใช้งานไม่ได้เลย)
	$book_pages_sub = '';
	if (isset($_REQUEST['page']) && preg_match('/^(\d+)([ก-ฮ]?)$/u', trim($_REQUEST['page']), $page_match)) {
		$book_pages = max(1, intval($page_match[1]));
		$book_pages_sub = $page_match[2];
	} else {
		$book_pages = 1;
	}
	$book_line = isset($_REQUEST['line']) ? trim($_REQUEST['line']) : 0;
	$keyword = isset($_REQUEST['keyword']) ? $_REQUEST['keyword'] : '';
	$keyword = urldecode($keyword);

	// ตรวจสอบค่าที่ส่งมาว่าอยู่ในรูปแบบที่เหมาะสม
	$book_id = max(1, $book_id); // อย่างน้อย book_id ต้องเป็น 1
	$book_line = is_numeric($book_line) ? intval($book_line) : 0; // บรรทัดต้องเป็นตัวเลข

	// จำนวนบรรทัดแรก
	$row_count_first = 3;

    $sql = "SELECT book_pages_total, book_title_tri FROM tripitaka91_91title_1 WHERE book_ids = :book_id";
    $stmt = $conn->prepare($sql);
    $stmt->bindParam(':book_id', $book_id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $book_pageMax = (int) ($row["book_pages_total"] ?? 0);
    if ($book_pageMax > 0 && $book_pages > $book_pageMax) {
        $book_pages = $book_pageMax;
        $book_pages_sub = '';
        $book_line = 0;
    }
    $readerPageLabel = $book_pages . $book_pages_sub;
    $readerCatalogHref = '/tripitaka91_1.php?book_code=' . $book_id . '&amp;from=reader';
    $readerAppUrl = '/?' . http_build_query([
        'book' => $book_id,
        'page' => $readerPageLabel,
        'line' => $book_line,
    ]);

    // เรนเดอร์หน้าแรก (หน้าเดียวกับที่ JavaScript จะโหลด) ไว้ใน HTML ตั้งแต่ฝั่งเซิร์ฟเวอร์
    // ตัวดึงเว็บของ AI และเครื่องมือค้นหาที่ไม่รัน JavaScript จะได้เห็นเนื้อความด้วย
    // ใช้ layout จอกว้าง (screen=0, กว้าง 768px ขึ้นไป) — web-reader.js จะโหลดใหม่เฉพาะจอแคบกว่านั้น
    $book_title = '';
    $initialPagesHtml = '';
    $initialPageCount = 0;
    if ($book_pageMax > 0) {
        $book_title = (string) ($row['book_title_tri'] ?? '');
        define('TRI91_PROCESS_AS_LIBRARY', true);
        require_once __DIR__ . '/tri91_process.php';
        $initialPageCount = min($row_count_first, $book_pageMax - $book_pages + 1);
        ob_start();
        tri91RenderReaderPages($conn, [
            'book_id' => $book_id,
            'book_page' => $book_pages,
            'book_page_sub' => $book_pages_sub,
            'book_line' => $book_line,
            'book_pageMax' => $book_pageMax,
            'row_count' => $initialPageCount,
            'keyword' => $keyword,
            'screen' => 0,
            'screen_width' => 768,
            'include_reports' => false, // ชื่อผู้แจ้งคำผิดไม่ลง HTML ที่ bot เก็บ (JS เติมผ่าน AJAX)
        ]);
        $initialPagesHtml = trim((string) ob_get_clean());
        if ($initialPagesHtml === '') {
            $initialPageCount = 0;
        }
    }

    $pageTitle = $book_title !== ''
        ? 'เล่ม ' . $book_id . ' ' . $book_title . ' หน้าที่ ' . $readerPageLabel . ' | พระไตรปิฎกและอรรถกถาแปล 91 เล่ม | Tripitaka91'
        : 'อ่านพระไตรปิฎกและอรรถกถาแปล | Tripitaka91';
    $pageDescription = 'พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับมหามกุฏราชวิทยาลัย';
    if ($initialPagesHtml !== '') {
        // ข้อความหน้าแรกโดยตัดหัวกล่อง "ชื่อเล่ม - หน้าที่ N" เลขบรรทัด และเลขเชิงอรรถออก
        // เว้นวรรคตรงที่ขึ้นบรรทัด/ย่อหน้าใหม่ ไม่ให้คำท้ายบรรทัดติดกับต้นบรรทัดถัดไป (เช่น "ที่ ๑"+"๔.")
        $firstPageHtml = preg_split('/<div class=\'well well-sm/u', $initialPagesHtml)[1] ?? '';
        $firstPageText = html_entity_decode(strip_tags(preg_replace(['/<span class="hide-line[^"]*">.*?<\/span>/su', '/<sup>.*?<\/sup>/su'], '', preg_replace('/<br\s*\/?>|<span class="reading-block/u', ' $0', preg_replace('/^.*?<\/div>/su', '', $firstPageHtml, 1)))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $firstPageText = trim((string) preg_replace('/\s+/u', ' ', $firstPageText));
        // คำที่ตัดยัติภังค์ข้ามบรรทัด ("อุตตร-" + "กุรุทวีป") ต่อกลับไม่ให้มีช่องว่างคั่น
        $firstPageText = (string) preg_replace('/(?<=\S)- (?=\S)/u', '-', $firstPageText);
        if ($firstPageText !== '') {
            $pageDescription = 'เล่ม ' . $book_id . ' ' . $book_title . ' หน้าที่ ' . $readerPageLabel . ': '
                . (mb_strlen($firstPageText, 'UTF-8') > 160 ? mb_substr($firstPageText, 0, 160, 'UTF-8') . '…' : $firstPageText);
        }
    }
    // canonical: โดเมนตายตัว (ไม่เชื่อ Host header/โปรโตคอลจาก proxy), บรรทัด 0 = ไม่ไฮไลต์
    // ลิงก์ทุกบรรทัดของหน้าเดียวกันชี้มาที่นี่ และไม่ใส่ตัวอักษรหน้าย่อย (18ก, 18ข) เพราะทุกตัว
    // แสดงเนื้อหาหน้า 18 ชุดเดียวกัน — เล่มที่ไม่มีอยู่ไม่มี canonical และตอบ 404 + noindex
    $canonicalUrl = $book_pageMax > 0 ? 'https://www.tripitaka91.com/' . $book_id . '-' . $book_pages . '-0.htm' : '';
    if ($book_pageMax === 0) {
        http_response_code(404);
    }
    // ลิงก์จริงไปหน้าก่อน/ถัดไป (ปุ่ม "อ่านต่อ" เป็น <button> ที่ bot ตามไม่ได้) — ถัดไป = หน้าแรก
    // ที่ยังไม่ได้แสดง (เหมือนปุ่ม "อ่านต่อ") web-reader.js ซ่อน nav นี้เมื่อปุ่มพร้อมใช้งาน
    $prevPageUrl = $initialPageCount > 0 && $book_pages > 1 ? '/' . $book_id . '-' . ($book_pages - 1) . '-0.htm' : '';
    $nextPageNo = $book_pages + $initialPageCount;
    $nextPageUrl = $initialPageCount > 0 && $nextPageNo <= $book_pageMax ? '/' . $book_id . '-' . $nextPageNo . '-0.htm' : '';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?php echo htmlspecialchars($pageDescription, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
<?php if ($canonicalUrl !== ''): ?>
    <link rel="canonical" href="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
<?php else: ?>
    <meta name="robots" content="noindex">
<?php endif; ?>
<?php if ($prevPageUrl !== ''): ?>
    <link rel="prev" href="<?php echo $prevPageUrl; ?>">
<?php endif; ?>
<?php if ($nextPageUrl !== ''): ?>
    <link rel="next" href="<?php echo $nextPageUrl; ?>">
<?php endif; ?>
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/icons/Icon-192.png">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></title>

    <!-- Bootstrap Core CSS - Uses Bootswatch Flatly Theme: http://bootswatch.com/flatly/ -->
    <link href="tri91_legacy/css/bootstrap.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <link href="tri91_legacy/css/freelancer.css" rel="stylesheet">
    <link href="tri91_legacy/css/tri-font.css" rel="stylesheet">

    <!-- เริ่มต้นโหลดหน้าให้ซ่อนเลขบรรทัดไว้ก่อน (ผู้ใช้กดปุ่ม "ซ่อน/แสดง หมายเลขบรรทัด" เพื่อแสดงเอง) -->
    <style>
        .hide-line{
            display: none;
        }

        @media (max-width: 767px) {
            #response div.tri-font-detail {
                overflow-wrap: anywhere;
            }

            #response .badge-warning1 {
                max-width: 100%;
                white-space: normal;
                text-align: center;
            }
        }
    </style>

    <!-- Custom CSS -->
    <link href="tri91_legacy/css/sb-admin-2.css" rel="stylesheet">

    <link href="tri91_legacy/js/jquery-ui.min.css" rel="stylesheet">
    <link href="tri91_legacy/jBox-master/Source/jBox.css" rel="stylesheet">
    <script src="tri91_legacy/js/ie-emulation-modes-warning.js"></script>

    <link rel="stylesheet" href="tri91_legacy/multiselect/css/bootstrap-multiselect.css" type="text/css">

    <!-- Custom Fonts -->
    <link href="tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">
    <link href="tri91_legacy/css/Montserrat.css" rel="stylesheet" type="text/css">
    <link href="tri91_legacy/css/Lato.css" rel="stylesheet" type="text/css">
    <link rel="stylesheet" type="text/css" href="tri91_legacy/css/component-2.css" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="/web_assets/css/web-theme.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-theme.css') ?>" rel="stylesheet">
    <link href="/web_assets/css/web-reader.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-reader.css') ?>" rel="stylesheet">
    <link href="/web_assets/css/reader-reports.css?v=<?= filemtime(__DIR__ . '/web_assets/css/reader-reports.css') ?>" rel="stylesheet">

    <!-- HTML5 Shim and Respond.js IE8 support of HTML5 elements and media queries -->
    <!-- WARNING: Respond.js doesn't work if you view the page via file:// -->
    <!--[if lt IE 9]>
        <script src="https://oss.maxcdn.com/libs/html5shiv/3.7.0/html5shiv.js"></script>
        <script src="https://oss.maxcdn.com/libs/respond.js/1.4.2/respond.min.js"></script>
    <![endif]-->

</head>

<body id="page-top" class="reader-page">

    <?php
    $showDharmaWheel = true;
    $showAppAndWebNav = true;
    $siteNavTitle = $book_pageMax > 0
        ? 'เล่ม ' . $book_id . ' มีทั้งหมด ' . number_format($book_pageMax) . ' หน้า'
        : '';
    require __DIR__ . '/tri91_legacy/include_file/site_nav.php';
    ?>

    <main id="main-content" tabindex="-1" class="reader-main"
        data-book="<?php echo $book_id; ?>"
        data-page="<?php echo $book_pages; ?>"
        data-page-sub="<?php echo htmlspecialchars($book_pages_sub, ENT_QUOTES, 'UTF-8'); ?>"
        data-line="<?php echo $book_line; ?>"
        data-last-page="<?php echo $book_pageMax; ?>"
        data-page-count="<?php echo $row_count_first; ?>"
        data-initial-pages="<?php echo $initialPageCount; ?>"
        data-keyword="<?php echo htmlspecialchars($keyword, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
        <h1 class="sr-only"><?php echo $book_title !== '' ? htmlspecialchars('เล่ม ' . $book_id . ' ' . $book_title . ' หน้าที่ ' . $readerPageLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : 'อ่านพระไตรปิฎก'; ?></h1>

        <section class="show_search reader-content" aria-label="เนื้อหาพระไตรปิฎก">
            <div class="container">
                <div class="col-lg-12">
                    <div class="panel panel-info reader-panel">
                        <div class="panel-body" id="showSearch">
                            <div class="reader-before">
                                <a class="btn reader-secondary-btn reader-page-nav reader-back" href="<?php echo $readerCatalogHref; ?>">
                                    <i class="fa fa-arrow-left" aria-hidden="true"></i>
                                    <span>สารบัญ เล่มที่ <?php echo $book_id; ?></span>
                                </a>
                                <button type="button" class="btn reader-secondary-btn reader-page-nav" id="more-data-back" aria-controls="response" hidden>แสดงเพิ่มเติม หน้าที่</button>
                                <?php if ($book_pageMax > 0): ?>
                                    <div class="reader-tools">
                                        <span id="reader-mode-label">รูปแบบการอ่าน</span>
                                        <div class="reader-modes" role="radiogroup" aria-labelledby="reader-mode-label">
                                            <label>
                                                <input type="radio" name="reading-mode" value="flow" aria-controls="response">
                                                <span>
                                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18M3 11h14a4 4 0 0 1 0 8h-5m3-3-3 3 3 3M3 17h4"/></svg>
                                                    อ่านสบาย
                                                </span>
                                            </label>
                                            <label>
                                                <input type="radio" name="reading-mode" value="original" aria-controls="response">
                                                <span>
                                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6Q8 3 2 5v14q6-2 10 1 4-3 10-1V5q-6-2-10 1v14"/></svg>
                                                    ต้นฉบับ
                                                </span>
                                            </label>
                                        </div>
                                        <button type="button" class="btn reader-secondary-btn reader-line-toggle" id="hide_line" aria-controls="response" aria-pressed="false" aria-label="แสดงเลขบรรทัด" title="แสดงเลขบรรทัด">
                                            <i class="fa fa-list-ol" aria-hidden="true"></i><span>เลขบรรทัด</span>
                                        </button>
                                    </div>
                                    <script defer src="/web_assets/js/reading-mode.js?v=<?= filemtime(__DIR__ . '/web_assets/js/reading-mode.js') ?>"></script>
                                <?php endif; ?>
                                <span class="reader-status" id="reader-top-status" role="status"><?php echo $book_pageMax > 0 ? '' : 'ไม่พบข้อมูลเล่มนี้'; ?></span>
                                <button type="button" class="btn reader-secondary-btn" id="reader-retry" hidden>ลองใหม่</button>
                            </div>
                            <div id="response"><?php echo $initialPagesHtml; ?></div>
                            <?php if ($prevPageUrl !== '' || $nextPageUrl !== ''): ?>
                                <nav class="reader-page-links" aria-label="หน้าอื่นในเล่มนี้">
                                    <?php if ($prevPageUrl !== ''): ?><a href="<?php echo $prevPageUrl; ?>" rel="prev">หน้าที่ <?php echo $book_pages - 1; ?></a><?php endif; ?>
                                    <?php if ($nextPageUrl !== ''): ?><a href="<?php echo $nextPageUrl; ?>" rel="next">หน้าที่ <?php echo $nextPageNo; ?></a><?php endif; ?>
                                </nav>
                            <?php endif; ?>

                            <div class="reader-after" id="reader-after" hidden>
                                <a class="reader-app-link" id="more-data-all" href="<?php echo htmlspecialchars($readerAppUrl, ENT_QUOTES, 'UTF-8'); ?>">เปิดในเว็บแอป</a>
                                <button type="button" class="btn reader-next-btn" id="more-data-next" aria-controls="response">อ่านต่อ</button>
                            </div>
                            <p class="reader-status" id="reader-bottom-status" role="status"></p>
                        </div>
                    </div>
                </div>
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

    <div id="report-options" hidden>
        <button type="button" data-report="text"><i class="fa fa-pencil" aria-hidden="true"></i>แจ้งคำผิดคำถูก</button>
        <button type="button" data-report="speech"><i class="fa fa-volume-up" aria-hidden="true"></i>แจ้งการอ่านออกเสียง</button>
    </div>
    <dialog id="reader-report" aria-labelledby="report-title" lang="th">
        <form id="report-form">
            <header>
                <i class="fa fa-pencil" aria-hidden="true"></i>
                <div><h2 id="report-title">แจ้งคำผิดคำถูก</h2><div id="report-position"></div></div>
                <button type="button" class="report-close" aria-label="ปิด"><i class="fa fa-times" aria-hidden="true"></i></button>
            </header>
            <div class="report-scroll">
                <p id="report-hint"></p>
                <div id="report-fields"></div>
            </div>
            <div id="report-feedback" role="status"></div>
            <footer>
                <span id="report-count" aria-live="polite"></span>
                <button type="button" class="report-close">ปิด</button>
                <button type="submit"><i class="fa fa-paper-plane-o" aria-hidden="true"></i> ส่งคำแจ้ง</button>
            </footer>
        </form>
    </dialog>
    <div id="report-toast" role="status" hidden></div>
    <script defer src="/web_assets/js/reader-reports.js?v=<?= filemtime(__DIR__ . '/web_assets/js/reader-reports.js') ?>"></script>
    <script src="/tri91_legacy/js/jquery.js"></script>
    <script src="/tri91_legacy/js/jquery-ui.min.js"></script>
    <script src="/tri91_legacy/jBox-master/Source/jBox.min.js"></script>
    <script src="/tri91_legacy/js/bootstrap.min.js"></script>
    <script src="/web_assets/js/web-reader.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-reader.js') ?>"></script>

    <script>
    $(function () {
        const canHover = window.matchMedia('(hover: hover) and (min-width: 651px)');
        let hoverBox = null;
        let hoverTarget = null;
        let closeTimer;
        let modalTrigger = null;
        const correctionModal = new jBox('Modal', {
            addClass: 'reader-correction-box',
            title: 'รายงานคำที่น่าจะผิด',
            closeOnEsc: true,
            closeButton: 'title',
            animation: false,
            onCreated: function () {
                this.wrapper.attr({ role: 'dialog', 'aria-label': 'รายงานคำที่น่าจะผิด', 'aria-modal': 'true' });
                this.content.attr('tabindex', 0);
                this.closeButton.attr({ role: 'button', tabindex: 0, 'aria-label': 'ปิดรายงาน' });
                this.closeButton.on('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        this.close();
                    }
                });
            },
            onOpen: function () {
                this.content.scrollTop(0);
            },
            onOpenComplete: function () {
                this.closeButton.trigger('focus');
            },
            onCloseComplete: function () {
                if (modalTrigger) {
                    modalTrigger.focus({ preventScroll: true });
                    modalTrigger = null;
                }
            }
        });

        function cancelHoverClose() {
            clearTimeout(closeTimer);
        }

        function closeHover() {
            cancelHoverClose();
            if (hoverBox) {
                hoverBox.destroy();
                hoverBox = null;
                hoverTarget = null;
            }
        }

        function scheduleHoverClose() {
            cancelHoverClose();
            closeTimer = setTimeout(closeHover, 120);
        }

        $('#response').on('mouseenter', '.showCorrect', function () {
            if (!canHover.matches || modalTrigger) {
                return;
            }
            cancelHoverClose();
            if (hoverTarget === this) {
                return;
            }
            closeHover();
            hoverTarget = this;
            hoverBox = new jBox('Tooltip', {
                addClass: 'reader-correction-box',
                title: 'รายงานคำที่น่าจะผิด',
                content: this.dataset.correction,
                target: $(this),
                position: { x: 'right', y: 'center' },
                outside: 'x',
                boundary: 'window',
                pointer: true,
                animation: false,
                onCreated: function () {
                    this.wrapper.on('mouseenter', cancelHoverClose).on('mouseleave', scheduleHoverClose);
                }
            });
            hoverBox.open();
        }).on('mouseleave', '.showCorrect', scheduleHoverClose);

        $('#response').on('click keydown', '.showCorrect', function (event) {
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') {
                return;
            }
            event.preventDefault();
            closeHover();
            modalTrigger = this;
            correctionModal.setContent(this.dataset.correction).open();
        });
    });
    </script>

</body>
</html>
