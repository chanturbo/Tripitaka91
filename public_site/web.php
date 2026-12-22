<?php
/**
 * หน้าแรกของเว็บไซต์ (เปิดใช้งานผ่าน /web)
 *
 * เนื้อหาและลิงก์อ้างอิงจากหน้าแรกของแอป Flutter
 * ใช้ Bootstrap สำหรับโครงหน้าและเมนูยุบได้ ส่วนรูปแบบเฉพาะหน้าอยู่ใน web_assets/css/web-home.css
 * - "สุ่มหัวข้อธรรม" ใช้คิวรีเดียวกับ workspace/random.php (SELECT ... ORDER BY
 *   RAND() LIMIT 1 จากตาราง tripitaka91_91title) แสดงผลใน panel
 *   พร้อมป้ายเล่มสีน้ำเงิน/แดง
 * - กลุ่มสารบัญ 3 ปิฎก (เล่ม 1-10 / 11-74 / 75-91) และ 9 หมวดหัวข้อธรรม
 *   ใช้รายชื่อและรูปภาพเดียวกับ ShowBookSlide ของแอป
 *   (lib/features/book/show_book.dart, lib/widget/menu/data_menu.dart)
 * - ลิงก์ร้านแอป, ช่อง YouTube ใช้ URL จริงชุดเดียวกับที่แอปแสดงอยู่ตอนนี้
 *
 */

require_once 'workspace/db_connect.php';
include('tri91_legacy/include_file/pretty_url.php');

$database = new Database();
$conn = $database->getConnection();


$randTitle = null;
try {
    $stmt = $conn->prepare('SELECT * FROM tripitaka91_91title ORDER BY RAND() LIMIT 1');
    $stmt->execute();
    $randTitle = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $randTitle = null;
}

// ข้อความสำหรับปุ่ม อ่านออกเสียง/แชร์/คัดลอก ของการ์ดสุ่มหัวข้อธรรม — เลียน
// ตรรกะเดียวกับ TitleCard ของแอป (lib/widget/card/title_card.dart) ที่ใช้
// TextTitleReplace.replaceText() ตัดรหัสเล่มสีน้ำเงินที่อาจแปะอยู่ในข้อความ
// ชื่อเรื่องออก แล้วแทน "(อ." ด้วย "(อรรถกถา" และ "." ด้วยช่องว่าง
$randomTopic = null;
if ($randTitle) {
    $cleanTitle = str_replace((string) $randTitle['tripitaka91_book_blue'], '', (string) $randTitle['tripitaka91_title']);
    $cleanTitle = str_replace('(อ.', '(อรรถกถา', $cleanTitle);
    $cleanTitle = trim(str_replace('.', ' ', $cleanTitle));

    $readUrl = bookLink(
        (int) $randTitle['tripitaka91_book'],
        (int) $randTitle['tripitaka91_page'],
        '',
        (int) $randTitle['tripitaka91_line']
    );
    $shareUrl = 'https://www.tripitaka91.com/' . $readUrl;
    $shareText = $cleanTitle . ' สรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม '
        . (int) $randTitle['tripitaka91_book'] . ' หน้า ' . (int) $randTitle['tripitaka91_page']
        . ' บรรทัด ' . (int) $randTitle['tripitaka91_line'];
    $randomTopic = [
        'title' => (string) $randTitle['tripitaka91_title'],
        'readUrl' => $readUrl,
        'speakText' => $cleanTitle,
        'shareUrl' => $shareUrl,
        'shareText' => $shareText,
        'copyText' => $shareText . ' อ่านรายละเอียด -> ' . $shareUrl,
        'bookBlue' => (string) $randTitle['tripitaka91_book_blue'],
        'bookRed' => (string) $randTitle['tripitaka91_book_red'],
    ];
}

if (($_GET['random_topic'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    if ($randomTopic === null) {
        http_response_code(503);
    }
    echo json_encode($randomTopic, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

include('tri91_legacy/include_file/webconfig.php');

$categories = require __DIR__ . '/tri91_legacy/include_file/search_categories.php';
$selectedCats = array_keys($categories);
$keyword = '';

// 3 กลุ่มปิฎก (ตรงกับ ShowBookSlide ในแอป: พระวินัยปิฎก/พระสุตตันตปิฎก/พระอภิธรรมปิฎก)
$pitakaGroups = [
    // accent = สีประจำหมวดเดียวกับเมนูในแอป (lib/widget/menu/list_menu.dart)
    ['label' => 'พระวินัยปิฎก', 'start' => 1, 'end' => 10, 'accent' => '#1F3A5F'],
    ['label' => 'พระสุตตันตปิฎก', 'start' => 11, 'end' => 74, 'accent' => '#1E6F5C'],
    ['label' => 'พระอภิธรรมปิฎก', 'start' => 75, 'end' => 91, 'accent' => '#6B2E5C'],
];

// 9 กลุ่มหัวข้อธรรม ตรงกับ dataList ใน lib/features/book/show_book.dart —
// 'code' คือค่า tripitaka91_code ของกลุ่ม (เช่น "9.1") ใช้เปิดสารบัญหัวข้อธรรม
// ของกลุ่มนั้นที่ tripitaka91_1.php?book_code=9.N เหมือนกับที่แอปเปิดผ่าน
// SubShowTitle (เทียบ URL จริง tripitaka91_1.php?book_code=9.3&sub=1 ที่ผู้ใช้แจ้งมา)
$topicGroups = [
    ['title' => '1.รวมชุดข้อมูลและหัวข้อพระไตรปิฎก', 'image' => 'title_01.png', 'code' => '9.1'],
    ['title' => '2.หลักสูตรอินเตอร์เน็ต', 'image' => 'title_02.png', 'code' => '9.2'],
    ['title' => '3.แก้ข้อกล่าวหาของสังคมด้วยคำสอนของพระพุทธเจ้า', 'image' => 'title_03.png', 'code' => '9.3'],
    ['title' => '4.หัวข้อวัตถุในพระพุทธศาสนาที่ถูกต้อง', 'image' => 'title_04.png', 'code' => '9.4'],
    ['title' => '5.หนังสือความประพฤติของพระ', 'image' => 'title_05.png', 'code' => '9.5'],
    ['title' => '6.หัวข้อพระวินัยปิฎก และอรรถกถาแปล-พุทธทำนาย', 'image' => 'title_06.png', 'code' => '9.6'],
    ['title' => '7.การประกาศ และระเบียบวัด', 'image' => 'title_07.png', 'code' => '9.7'],
    ['title' => '8.ข้อมูลประกอบเพิ่มเติม แก้ข้อกล่าวหาสังคม', 'image' => 'title_08.png', 'code' => '9.8'],
    ['title' => '9.ข้อมูลพระไตรปิฎก กับเหตุการณ์ปัจจุบัน', 'image' => 'title_09.png', 'code' => '9.9'],
];

/**
 * แยกเลขหมวด (sub) และข้อความในวงเล็บ (sub1) ออกจากข้อความหัวข้อย่อยแบบ
 * "หมวด {เลข}. {ชื่อ} ({ส่วนที่ซ้ำกับหมวดอื่น})" ตรรกะเดียวกับที่ปุ่ม
 * "เปิดในโหมดเว็บ"/copy/share ของ ShowTitlePages ในแอปใช้ (ดู
 * lib/features/book/show_title_sub.dart) เพื่อแยกแยะหัวข้อย่อยที่ใช้เลขหมวด
 * ซ้ำกันแต่เป็นคนละเรื่อง เช่น "หมวด 12. ภิกษุต้องศึกษา (ทั่วไป)" กับ
 * "หมวด 12. ภิกษุต้องศึกษา (กังวล)"
 */
function extractSubAndParen(string $detail): array
{
    $sub = '';
    if (preg_match('/^หมวด\s*(\d+)\./u', $detail, $m)) {
        $sub = $m[1];
    }
    $paren = '';
    if (preg_match('/\(([^)]*)\)/u', $detail, $m2)) {
        $paren = '(' . $m2[1] . ')';
    }
    return [$sub, $paren];
}

// เมนูย่อย "หมวด {เลข}. ..." ของแต่ละหมวดหัวข้อธรรม ดึงตรงจาก
// tripitaka91_detail ในฐานข้อมูล (ตรวจสอบแล้วว่าตรงกับ menu_9_1..menu_9_9
// ใน data_menu.dart ของแอปทุกตัวอักษร) แทนที่จะคัดลอกรายการจาก Dart มาไว้ใน
// PHP ซ้ำอีกชุด เพื่อไม่ให้ข้อมูลสองฝั่งเพี้ยนออกจากกันได้ในอนาคต — ตรงกับ
// เมนูแบบ ExpansionTile (SubMenuNoIconExpansionTile) ที่แอปใช้ในเมนูหลัก
$topicSubmenus = [];
foreach ($topicGroups as $topic) {
    try {
        $stmtSub = $conn->prepare(
            'SELECT DISTINCT tripitaka91_detail FROM tripitaka91_91title WHERE tripitaka91_code = ? ORDER BY tripitaka91_no'
        );
        $stmtSub->execute([$topic['code']]);
        $topicSubmenus[$topic['code']] = $stmtSub->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        $topicSubmenus[$topic['code']] = [];
    }
}

// E-book 4 รายการ ตรงกับ ShowBookSlide ในแอป (index 2 ใช้ไฟล์ปลายทาง ebook-3-1.pdf)
$ebooks = [
    ['cover' => 'ebook-1.png', 'pdf' => 'ebook-1.pdf'],
    ['cover' => 'ebook-2.png', 'pdf' => 'ebook-2.pdf'],
    ['cover' => 'ebook-3.png', 'pdf' => 'ebook-3-1.pdf'],
    ['cover' => 'ebook-4.png', 'pdf' => 'ebook-4.pdf'],
];

// ช่อง YouTube ตรงกับรายการจริงใน ShowBookSlide ของแอป
$youtubeChannels = [
    ['title' => 'ช่อง SamyaekMedia', 'url' => 'https://www.youtube.com/channel/UC2D_YsjJOr_Iuf3jd9xkZhA'],
    ['title' => 'ช่อง SamyaekTV', 'url' => 'https://www.youtube.com/channel/UCQwFnDCExBLIzYAItp8PE8Q'],
    ['title' => 'ช่อง Amarin Karnsri', 'url' => 'https://www.youtube.com/channel/UCzlSiuxxnZzSz0uP2nuPq4w'],
    ['title' => 'ช่อง เจษฎา อังศุโชติ', 'url' => 'https://www.youtube.com/channel/UC3EF2G7ECDg6Jihf3o_VdkA'],
];
if ($showYoutubeTimestamp) {
    $youtubeChannels[] = ['title' => 'เว็บไซต์ Dhamma Youtube Timstamp (Thailand)', 'url' => 'https://dhamma-youtube-timestamp.blogspot.com/'];
}
$youtubeChannels[] = ['title' => 'เสียงอ่านพระไตรปิฎก', 'url' => 'https://www.youtube.com/user/puttomsong/videos'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับ มมร. พร้อมหัวข้อธรรมและพจนานุกรม">
    <meta name="author" content="">
    <link rel="icon" type="image/png" href="/favicon.png">
    <link rel="apple-touch-icon" href="/icons/Icon-192.png">
    <title><?php echo htmlspecialchars($title ?? 'Tripitaka91.com', ENT_QUOTES, 'UTF-8'); ?></title>

    <link href="/tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="/tri91_legacy/css/tri-font.css" rel="stylesheet">
    <link href="/tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">

    <link href="/web_assets/css/web-theme.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-theme.css') ?>" rel="stylesheet">
    <link href="/web_assets/css/web-home.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-home.css') ?>" rel="stylesheet">
</head>

<body id="page-top">

    <?php
    $isHomePage = true;
    require __DIR__ . '/tri91_legacy/include_file/site_nav.php';
    ?>

    <main id="main-content" tabindex="-1">
    <header class="home-hero">
        <div class="container hero-layout">
            <div class="hero-content">
                <h1>พระไตรปิฎก<br>และอรรถกถาแปล</h1>
                <p class="hero-edition">ฉบับมหามกุฏราชวิทยาลัย · ชุด 91 เล่ม</p>
                <p class="hero-description">อ่านพระไตรปิฎก สืบค้นหัวข้อธรรม และค้นคำในพจนานุกรม</p>
                <?php require __DIR__ . '/tri91_legacy/include_file/search_form.php'; ?>
                <?php require __DIR__ . '/tri91_legacy/include_file/reading_mode.php'; ?>

            </div>
            <div class="hero-books" aria-label="เลือกเล่มพระไตรปิฎก">
                <div class="book-wheel-stage">
                    <?php for ($volume = 1; $volume <= 91; $volume++): ?>
                        <a class="hero-cover" href="/tripitaka91_1.php?book_code=<?php echo $volume; ?>"<?php echo $volume === 1 ? '' : ' hidden'; ?>>
                            <img <?php echo $volume === 1 ? 'src' : 'data-src'; ?>="/img/bookcover/tripitaka91_book<?php echo $volume; ?>.png" alt="เปิดสารบัญเล่ม <?php echo $volume; ?>" draggable="false">
                        </a>
                    <?php endfor; ?>
                </div>
                <div class="book-wheel-controls" hidden>
                    <button type="button" class="book-wheel-prev" aria-label="เล่มก่อนหน้า"><i class="fa fa-chevron-left" aria-hidden="true"></i></button>
                    <select aria-label="เลือกเล่ม">
                        <?php for ($volume = 1; $volume <= 91; $volume++): ?>
                            <option value="<?php echo $volume; ?>">เล่ม <?php echo $volume; ?> / 91</option>
                        <?php endfor; ?>
                    </select>
                    <button type="button" class="book-wheel-next" aria-label="เล่มถัดไป"><i class="fa fa-chevron-right" aria-hidden="true"></i></button>
                    <button type="button" class="book-wheel-play">หยุดหมุน</button>
                    <span class="book-wheel-status sr-only" role="status"></span>
                </div>
            </div>
            <script src="/web_assets/js/web-book-wheel.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-book-wheel.js') ?>" async></script>
        </div>
    </header>
    <section class="random-topic-section" aria-labelledby="random-topic-heading">
        <div class="container">
            <div class="panel rand-card">
                <div class="panel-heading rand-heading">
                    <h2 class="rand-heading-title" id="random-topic-heading"><i class="fa fa-random" aria-hidden="true"></i> หัวข้อธรรมสุ่มวันนี้</h2>
                    <a class="btn btn-default btn-sm rand-new-btn" href="/web#random-topic-heading" data-random-url="/web?random_topic=1"><i class="fa fa-refresh" aria-hidden="true"></i> สุ่มใหม่</a>
                </div>
                <div class="panel-body">
                    <div id="randomTopicContent"<?php echo $randomTopic === null ? ' hidden' : ''; ?>>
                        <a class="rand-title-text" href="<?php echo htmlspecialchars($randomTopic['readUrl'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">
                            <span class="rand-title-label"><?php echo htmlspecialchars($randomTopic['title'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                            <i class="fa fa-chevron-right rand-title-arrow" aria-hidden="true"></i>
                        </a>

                        <!-- ปุ่ม อ่านออกเสียง/แชร์/คัดลอก เหมือนกับ TitleCard ของแอป
                             (lib/widget/card/title_card.dart) แต่ใช้ Web Speech API /
                             Web Share API / Clipboard API ของเบราว์เซอร์แทน — ป้ายเล่ม
                             สีน้ำเงิน/แดง อยู่บรรทัดเดียวกับแถวไอคอนนี้ -->
                        <div class="rand-actions">
                            <button type="button" class="rand-action-btn" id="randSpeakBtn" title="อ่านออกเสียง" data-text="<?php echo htmlspecialchars($randomTopic['speakText'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" style="display:none;"><i class="fa fa-volume-up"></i></button>
                            <button type="button" class="rand-action-btn" id="randShareBtn" title="แชร์" data-text="<?php echo htmlspecialchars($randomTopic['shareText'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" data-url="<?php echo htmlspecialchars($randomTopic['shareUrl'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-share-alt"></i></button>
                            <button type="button" class="rand-action-btn" id="randCopyBtn" title="คัดลอก" data-text="<?php echo htmlspecialchars($randomTopic['copyText'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i></button>
                            <span class="rand-actions-spacer"></span>
                            <span class="rand-badges">
                                <span class="badge-blue">เล่มสีน้ำเงิน <span id="randBookBlue"><?php echo htmlspecialchars($randomTopic['bookBlue'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span></span>
                                <span class="badge-red">เล่มสีแดง <span id="randBookRed"><?php echo htmlspecialchars($randomTopic['bookRed'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span></span>
                            </span>
                        </div>
                    </div>
                    <p class="rand-empty" id="randomTopicEmpty"<?php echo $randomTopic !== null ? ' hidden' : ''; ?>>ไม่สามารถโหลดหัวข้อธรรมได้ในขณะนี้</p>
                    <p class="rand-status" id="randomTopicStatus" role="status"></p>
                </div>
            </div>
        </div>
    </section>

    <!-- พระไตรปิฎก 91 เล่ม -->
    <section class="book_intro" id="portfolio" aria-labelledby="portfolio-heading">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2 id="portfolio-heading">สารบัญพระไตรปิฎก</h2>
                    <p class="section-subtitle">เลือกปิฎกเพื่อเปิดดูรายชื่อเล่ม</p>
                </div>
            </div>

            <!-- เมนู 3 หมวดปิฎก คลิกแล้วเปิดแผงการ์ดปกทุกเล่มของหมวดนั้นด้านล่าง
                 (เลื่อนดูได้) แบบเดียวกับ section หัวข้อธรรมที่น่าสนใจ -->
            <div class="pitaka-menu" id="pitakaMenu">
                <?php foreach ($pitakaGroups as $gIdx => $group): ?>
                <button type="button" class="pitaka-menu-item" data-target="pitakaPanel<?php echo $gIdx; ?>" aria-controls="pitakaPanel<?php echo $gIdx; ?>" aria-expanded="false" style="--pitaka-accent:<?php echo $group['accent']; ?>;">
                    <img src="/img/bookcover/tripitaka91_book<?php echo $group['start']; ?>.png" alt="">
                    <span class="pitaka-menu-text">
                        <strong><?php echo htmlspecialchars($group['label'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <small>เล่ม <?php echo $group['start']; ?>-<?php echo $group['end']; ?> · <?php echo $group['end'] - $group['start'] + 1; ?> เล่ม</small>
                    </span>
                    <i class="fa fa-chevron-down pitaka-menu-caret"></i>
                </button>
                <?php endforeach; ?>
            </div>

            <div class="topic-menu-wrap pitaka-panel-wrap" id="pitakaPanelWrap" style="display:none;">
                <div class="topic-menu-header">
                    <span id="pitakaPanelTitle"></span>
                    <button type="button" class="topic-menu-close" id="pitakaPanelClose" title="ปิด"><i class="fa fa-times"></i></button>
                </div>
                <?php foreach ($pitakaGroups as $gIdx => $group): ?>
                <div class="pitaka-panel" id="pitakaPanel<?php echo $gIdx; ?>" data-title="<?php echo htmlspecialchars($group['label'], ENT_QUOTES, 'UTF-8'); ?> เล่ม <?php echo $group['start']; ?>-<?php echo $group['end']; ?>" style="display:none;">
                    <div class="book-strip">
                        <?php for ($bookId = $group['start']; $bookId <= $group['end']; $bookId++): ?>
                        <a href="/tripitaka91_1.php?book_code=<?php echo $bookId; ?>" class="book-cover-item" title="เล่ม <?php echo $bookId; ?>" target="_blank" rel="noopener">
                            <img src="/img/bookcover/tripitaka91_book<?php echo $bookId; ?>.png" alt="เล่ม <?php echo $bookId; ?>" loading="lazy">
                        </a>
                        <?php endfor; ?>
                    </div>
                    <p class="scroll-hint"><i class="fa fa-chevron-down"></i>เลื่อนลงเพื่อดูเล่มเพิ่มเติม</p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- หัวข้อธรรม / E-book / YouTube -->
    <!-- หัวข้อธรรมที่น่าสนใจ -->
    <section class="project_intro" id="project">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2>หัวข้อธรรมที่น่าสนใจ</h2>
                    <p class="section-subtitle">เลือกหมวดเพื่อดูหัวข้อย่อย</p>
                </div>
            </div>
            <div class="book-strip topic-strip" id="topicStrip">
                <?php foreach ($topicGroups as $tIdx => $topic): ?>
                <div class="topic-category">
                <button type="button" class="topic-cover-item" data-target="topicPanel<?php echo $tIdx; ?>" aria-controls="topicPanel<?php echo $tIdx; ?>" aria-expanded="false">
                    <img src="/img/title/<?php echo htmlspecialchars($topic['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="" loading="lazy">
                    <span><?php echo htmlspecialchars(substr($topic['title'], 2), ENT_QUOTES, 'UTF-8'); ?></span>
                    <i class="fa fa-chevron-down" aria-hidden="true"></i>
                </button>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="row">
                <div class="col-lg-8 col-lg-offset-2 col-md-10 col-md-offset-1">
                    <div class="topic-menu-wrap" id="topicMenuWrap" style="display: none;">
                        <div class="topic-menu-header">
                            <span id="topicMenuTitle"></span>
                            <button type="button" class="topic-menu-close" id="topicMenuClose" title="ปิด"><i class="fa fa-times"></i></button>
                        </div>
                        <?php foreach ($topicGroups as $tIdx => $topic): ?>
                        <div class="topic-menu-list" id="topicPanel<?php echo $tIdx; ?>" data-title="<?php echo htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8'); ?>" style="display:none;">
                            <?php if (empty($topicSubmenus[$topic['code']])): ?>
                            <p class="small">ไม่มีหัวข้อย่อยสำหรับหมวดนี้</p>
                            <?php else: ?>
                            <ul class="topic-sub-list">
                                <?php foreach ($topicSubmenus[$topic['code']] as $detail):
                                    [$subNo, $paren] = extractSubAndParen($detail);
                                    if ($subNo === '') {
                                        continue;
                                    }
                                    $subHref = '/tripitaka91_1.php?book_code=' . urlencode($topic['code']) . '&sub=' . urlencode($subNo);
                                    if ($topic['code'] !== '9.3' && $paren !== '') {
                                        $subHref .= '&sub1=' . urlencode($paren);
                                    }
                                ?>
                                <li><a href="<?php echo htmlspecialchars($subHref, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><i class="fa fa-angle-right"></i> <?php echo htmlspecialchars($detail, ENT_QUOTES, 'UTF-8'); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- หนังสือแนะนำ (E-book) -->
    <section class="book_intro" id="ebook">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2>หนังสือแนะนำ (E-book)</h2>
                    <p class="section-subtitle">เลือกอ่านหนังสือธรรมะฉบับ PDF</p>
                </div>
            </div>
            <div class="book-strip">
                <?php foreach ($ebooks as $ebookIndex => $ebook): ?>
                <a href="https://www.tripitaka91.com/pdf/showpdf.php?filename=<?php echo htmlspecialchars($ebook['pdf'], ENT_QUOTES, 'UTF-8'); ?>" class="book-cover-item" target="_blank" rel="noopener">
                    <img src="/img/ebook/<?php echo htmlspecialchars($ebook['cover'], ENT_QUOTES, 'UTF-8'); ?>" alt="หนังสือแนะนำ เล่ม <?php echo $ebookIndex + 1; ?>" loading="lazy">
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- YouTube -->
    <section class="project_intro" id="youtube">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2>สื่อการศึกษาจาก YouTube</h2>
                    <p class="section-subtitle">วิดีโอและเสียงอ่านจากวัดสามแยกและช่องอื่น ๆ</p>
                    <!-- เมนู "สรุปหัวข้อธรรมจาก YouTube" เหมือนกับในแอป
                         (lib/widget/menu/list_menu.dart / list_menu_mobile.dart
                         หมวดสื่อเสริมจาก YouTube) ลิงก์ไปเว็บย่อย
                         youtube.tripitaka91.com -->
                    <?php if ($showYoutubeSummary): ?>
                        <a class="yt-summary-card" href="https://youtube.tripitaka91.com" target="_blank" rel="noopener">
                            <i class="fa fa-play-circle"></i>
                            <span>
                                <strong>สรุปหัวข้อธรรมจาก YouTube</strong>
                                <small>ค้นหาและสรุปหัวข้อธรรมที่เคยบรรยายใน YouTube พร้อมลิงก์กระโดดไปยังช่วงเวลาที่กล่าวถึงโดยตรง</small>
                            </span>
                        </a>
                    <?php endif; ?>
                    <ul class="yt-list">
                        <?php foreach ($youtubeChannels as $channel): ?>
                        <li><i class="fa fa-play-circle"></i> <a href="<?php echo htmlspecialchars($channel['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($channel['title'], ENT_QUOTES, 'UTF-8'); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- App download -->
    <section class="app_intro" id="app_info">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2>ดาวน์โหลดแอป Tripitaka91</h2>
                </div>
            </div>
            <div class="app-downloads">
                <a href="https://apps.apple.com/us/app/tripitaka-91-v3-0/id1087390266" target="_blank" rel="noopener"><img class="img-responsive" src="/img/web/appstore.png" alt="App Store"></a>
                <a href="https://play.google.com/store/apps/details?id=com.tripitaka91.tripitaka91&amp;hl=th" target="_blank" rel="noopener"><img class="img-responsive" src="/img/web/playstore.png" alt="Google Play"></a>
            </div>
        </div>
    </section>

    <!-- About -->
    <section id="about">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2>เกี่ยวกับเว็บไซต์ Tripitaka91.com</h2>
                </div>
            </div>
            <p class="about-intro">เมื่อประมาณ ปี พ.ศ. 2555 ทีมงาน tripitaka91.com ได้ดำเนินการขออนุญาตกับทางวัดสามแยก เพื่อนำหัวข้อธรรม ที่สรุปและรวบรวมโดยคณะวัดสามแยก นำโดยอดีตพระอาจารย์เกษม อาจิณฺณสีโล ที่เล็งเห็นถึงความสำคัญของการศึกษาพระไตรปิฎก โดยให้คณะลูกศิษย์ (พระสงฆ์และฆราวาสขณะนั้น) อ่านพระไตรปิฎก พร้อมทั้งย่อสาระสำคัญในแต่ละเล่ม เพื่อสรุปเป็นหัวข้อธรรมให้ง่ายต่อการศึกษา และตกลงกันว่าจะใช้พระไตรปิฎก ฉบับ มหามกุฏราชวิทยาลัย ชุด 91 เล่ม พร้อมอรรถกถาแปล เป็นฉบับอ้างอิงสำหรับการดำเนินการ ในช่วงแรกของการจัดทำหัวข้อธรรม ได้จัดทำในรูปแบบหนังสือเป็นเล่มเพื่อแจกจ่ายให้กับผู้ที่ต้องการศึกษา โดยมีการจัดเรียงหัวข้อธรรมเป็นหมวดหมู่ไว้อย่างชัดเจน และต่อมาทางทีมงาน tripitaka91.com จึงนำหัวข้อธรรมดังกล่าวมาจัดทำเพื่อแสดงผลในรูปแบบของ Application ต่าง ๆ ไม่ว่าจะเป็น App บน iOS, Android, Windows และเว็บไซต์</p>
            <p class="about-reference-title"><strong><u>ข้อมูลอ้างอิงเว็บไซต์</u></strong></p>
            <p class="about-reference">
                <strong>พระไตรปิฎก -></strong> อ้างอิงจาก พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับ มหามกุฏราชวิทยาลัย (เล่มสีน้ำเงิน)
                สำหรับฐานข้อมูลพระไตรปิฎกได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ <a href="http://etipitaka.com/" target="_blank" rel="noopener">http://etipitaka.com/</a> ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0
            </p>
            <div class="row">
                <div class="about-copy">
                    <strong>หัวข้อธรรม -></strong> เป็นหัวข้อธรรมที่รวบรวมโดยคณะวัดสามแยก <a href="http://www.samyaek.com" target="_blank" rel="noopener">http://www.samyaek.com</a>
                </div>
            </div>
            <p class="about-reference">
                <strong>พจนานุกรม ฉบับประมวลศัพท์ -></strong> รวบรวมโดย พระพรหมคุณาภรณ์ (ป.อ. ปยุตฺโต) ฐานข้อมูลได้มาจาก เว็บไซต์ <a href="http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995" target="_blank" rel="noopener">http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995</a>
            </p>
            <p class="about-reference">
                <strong>พจนานุกรม ไทย-บาลี -></strong> ฐานข้อมูลได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ <a href="http://etipitaka.com/" target="_blank" rel="noopener">http://etipitaka.com/</a> ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0
            </p>
            <p class="about-reference">
                <strong>คำที่น่าจะพิมพ์ผิด (พิมพ์ตก, พิมพ์หล่น) -></strong> ดำเนินการตรวจสอบและแจ้งโดยกลุ่ม ตรวจสอบคำที่น่าจะผิด (พิมพ์ตก, พิมพ์หล่น) และแจ้งคำที่ถูก เฉพาะคำที่เป็นภาษาไทย <i class="fa fa-facebook" aria-hidden="true"></i><a href="https://www.facebook.com/groups/719264214834970/" target="_blank" rel="noopener"> Facebook Tripitaka91</a> และขณะนี้อยู่ระหว่างดำเนินการแก้ไขข้อมูล
            </p>
            <p class="about-reference">
                <strong><u>หมายเหตุ</u> :</strong> เว็บไซต์แห่งนี้จัดทำขึ้นมีวัตถุประสงค์เพื่อเปิดเผยพระธรรมวินัย ไม่ได้มุ่งหมายทำการค้าแต่อย่างใด โดยนำหัวข้อธรรมที่ทางคณะวัดสามแยกได้จัดทำขึ้นมาดำเนินการ และหากมีรูปภาพหรือข้อความส่วนใดที่ละเมิดลิขสิทธิ์ กรุณาแจ้งที่ อีเมล์ chanturbo@hotmail.com เพื่อจะดำเนินการลบข้อมูลออกจากเว็บไซต์ต่อไป
            </p>
        </div>
    </section>

    </main>

    <!-- Footer -->
    <footer class="text-center" id="footer-link">
        <div class="footer-above">
            <div class="container">
                <div class="row">
                    <div class="footer-col col-md-4">
                        <h3>สถิติเว็บไซต์</h3>
                        <div id="showHitStats"></div>
                    </div>
                    <div class="footer-col col-md-4">
                        <h3>ช่องทางติดต่อทาง Social</h3>
                        <ul class="list-inline">
                            <li><a href="https://www.facebook.com/groups/719264214834970/" class="btn-social btn-outline" aria-label="กลุ่ม Facebook Tripitaka91" target="_blank" rel="noopener"><i class="fa fa-fw fa-facebook" aria-hidden="true"></i></a></li>
                        </ul>
                    </div>
                    <div class="footer-col col-md-4">
                        <h3>เกี่ยวกับเว็บไซต์</h3>
                        สามารถแสดงผลได้ดีบน Google Chrome, Mozilla Firefox, Microsoft Edge
                        <br>เว็บไซต์นี้พัฒนาด้วยภาษา PHP, HTML5, JavaScript / ฐานข้อมูล MySQL
                        <br>จัดรูปแบบเว็บไซต์โดย <a href="http://getbootstrap.com/" target="_blank" rel="noopener">BOOTSTRAP</a>
                        <br>แทมแพลตที่ใช้ในเว็บไซต์ ชื่อ Freelancer จากเว็บไซต์ <a href="http://startbootstrap.com/template-overviews/freelancer/" target="_blank" rel="noopener">startbootstrap.com</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="footer-below">
            <div class="container">
                <div class="row">
                    <div class="col-lg-12"><?php echo $copyright; ?></div>
                </div>
            </div>
        </div>
    </footer>

    <!-- Scroll to Top Button -->
    <div class="scroll-top page-scroll visible-xs visible-sm">
        <a class="btn btn-primary" href="#page-top" aria-label="กลับขึ้นด้านบน"><i class="fa fa-chevron-up" aria-hidden="true"></i></a>
    </div>

    <!-- jQuery -->
    <script src="/tri91_legacy/js/jquery.js"></script>

    <script>
        $(function () {
            $.get('/hitstats.php', function (result) {
                $('#showHitStats').html(result);
            });
            function revealPanel($wrap) {
                var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                $wrap.stop(true, true).slideDown(reduceMotion ? 0 : 150, function () {
                    this.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'nearest' });
                });
            }

            var $randomButton = $('.rand-new-btn');
            var $randomIcon = $randomButton.find('.fa-refresh');
            var $randomContent = $('#randomTopicContent');
            var $randomStatus = $('#randomTopicStatus');

            $randomButton.on('click', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                    return;
                }
                event.preventDefault();
                if ($randomButton.attr('aria-disabled') === 'true') {
                    return;
                }

                $randomButton.attr('aria-disabled', 'true');
                $randomIcon.addClass('rand-loading-icon');
                $randomContent.attr('aria-busy', 'true');
                $randomStatus.addClass('sr-only').removeClass('rand-status-error').text('กำลังสุ่มหัวข้อธรรม…');

                $.ajax({
                    url: $randomButton.attr('data-random-url'),
                    dataType: 'json',
                    timeout: 10000
                }).done(function (topic) {
                    $randomContent.find('.rand-title-text').attr('href', topic.readUrl);
                    $randomContent.find('.rand-title-label').text(topic.title);
                    $('#randSpeakBtn').attr('data-text', topic.speakText);
                    $('#randShareBtn').attr({ 'data-text': topic.shareText, 'data-url': topic.shareUrl });
                    $('#randCopyBtn').attr('data-text', topic.copyText);
                    $('#randBookBlue').text(topic.bookBlue);
                    $('#randBookRed').text(topic.bookRed);
                    $('#randomTopicEmpty').prop('hidden', true);
                    $randomContent.prop('hidden', false);
                    $randomStatus.addClass('sr-only').text('สุ่มหัวข้อธรรมแล้ว ' + topic.title);
                }).fail(function () {
                    $randomStatus.removeClass('sr-only').addClass('rand-status-error').text('สุ่มหัวข้อธรรมไม่สำเร็จ กรุณาลองใหม่');
                }).always(function () {
                    $randomButton.removeAttr('aria-disabled');
                    $randomIcon.removeClass('rand-loading-icon');
                    $randomContent.removeAttr('aria-busy');
                });
            });

            // ปุ่ม อ่านออกเสียง/แชร์/คัดลอก ของการ์ดสุ่มหัวข้อธรรม — ทำงานแบบ
            // เดียวกับ TitleCard ของแอป (lib/widget/card/title_card.dart) แต่
            // ใช้ความสามารถของเบราว์เซอร์แทน audio_manager/Share/Clipboard ของแอป
            // ซ่อนปุ่มอ่านออกเสียงไปเลยถ้าเบราว์เซอร์/ระบบไม่มีเสียงพูดภาษาไทย
            // ให้ใช้ (แทนที่จะโชว์ปุ่มไว้แล้วกดแล้วไม่มีเสียงออกมาแบบเงียบ ๆ)
            // รายชื่อเสียง (getVoices()) บางเบราว์เซอร์ (เช่น Chrome) โหลดแบบ
            // asynchronous จึงต้องเช็กซ้ำตอนอีเวนต์ voiceschanged ด้วย
            var speakBtn = document.getElementById('randSpeakBtn');
            if (speakBtn && 'speechSynthesis' in window) {
                var checkThaiVoice = function () {
                    var hasThai = window.speechSynthesis.getVoices().some(function (v) {
                        return v.lang && v.lang.toLowerCase().indexOf('th') === 0;
                    });
                    speakBtn.style.display = hasThai ? '' : 'none';
                };
                checkThaiVoice();
                if ('onvoiceschanged' in window.speechSynthesis) {
                    window.speechSynthesis.addEventListener('voiceschanged', checkThaiVoice);
                }
                speakBtn.addEventListener('click', function () {
                    window.speechSynthesis.cancel();
                    var utter = new SpeechSynthesisUtterance(speakBtn.getAttribute('data-text'));
                    utter.lang = 'th-TH';
                    window.speechSynthesis.speak(utter);
                });
            }

            var shareBtn = document.getElementById('randShareBtn');
            if (shareBtn) {
                shareBtn.addEventListener('click', function () {
                    var text = shareBtn.getAttribute('data-text');
                    var url = shareBtn.getAttribute('data-url');
                    if (navigator.share) {
                        navigator.share({ title: 'สรุปหัวข้อธรรมจากพระไตรปิฎก', text: text, url: url }).catch(function () {});
                    } else if (navigator.clipboard) {
                        navigator.clipboard.writeText(text + ' อ่านรายละเอียด -> ' + url).then(function () {
                            alert('คัดลอกลิงก์สำหรับแชร์เรียบร้อยแล้ว');
                        });
                    } else {
                        window.open(url, '_blank');
                    }
                });
            }

            var copyBtn = document.getElementById('randCopyBtn');
            if (copyBtn) {
                copyBtn.addEventListener('click', function () {
                    var text = copyBtn.getAttribute('data-text');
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
            }

            // คลิกปกหนังสือหมวดหัวข้อธรรม (topic-cover-item) แล้วเปิดกล่องเมนู
            // หัวข้อย่อยของหมวดนั้นด้านล่าง (topic-menu-wrap) คลิกปกเดิมซ้ำ
            // หรือกดปุ่มปิดเพื่อย่อกลับ
            var $topicStrip = $('#topicStrip');
            var $topicMenuWrap = $('#topicMenuWrap');
            var $topicMenuTitle = $('#topicMenuTitle');

            function closeTopicMenu() {
                $topicMenuWrap.stop(true, true).slideUp(150);
                $topicStrip.find('.topic-cover-item.active').removeClass('active').attr('aria-expanded', 'false');
            }

            $topicStrip.on('click', '.topic-cover-item', function () {
                var $btn = $(this);
                var wasActive = $btn.hasClass('active');
                $topicStrip.find('.topic-cover-item.active').removeClass('active').attr('aria-expanded', 'false');
                $topicMenuWrap.find('.topic-menu-list').hide();

                if (wasActive) {
                    closeTopicMenu();
                    return;
                }

                $btn.addClass('active').attr('aria-expanded', 'true');
                var $panel = $('#' + $btn.data('target'));
                $panel.show();
                $topicMenuTitle.text($panel.data('title') || '');
                $topicMenuWrap.stop(true, true).insertAfter($btn).show();
            });

            $('#topicMenuClose').on('click', function () {
                $topicStrip.find('.topic-cover-item.active').trigger('focus');
                closeTopicMenu();
            });

            // เมนูหมวดปิฎก: คลิกแล้วเปิดแผงการ์ดปกของหมวดนั้น คลิกซ้ำหรือกดปิดเพื่อย่อ
            var $pitakaMenu = $('#pitakaMenu');
            var $pitakaPanelWrap = $('#pitakaPanelWrap');

            function closePitakaPanel() {
                $pitakaPanelWrap.stop(true, true).slideUp(150);
                $pitakaMenu.find('.pitaka-menu-item.active').removeClass('active').attr('aria-expanded', 'false');
            }

            $pitakaMenu.on('click', '.pitaka-menu-item', function () {
                var $btn = $(this);
                var wasActive = $btn.hasClass('active');
                $pitakaMenu.find('.pitaka-menu-item.active').removeClass('active').attr('aria-expanded', 'false');
                $pitakaPanelWrap.find('.pitaka-panel').hide();

                if (wasActive) {
                    closePitakaPanel();
                    return;
                }

                $btn.addClass('active').attr('aria-expanded', 'true');
                var $panel = $('#' + $btn.data('target'));
                $panel.show();
                $panel.find('.book-strip').scrollTop(0);
                $('#pitakaPanelTitle').text($panel.data('title') || '');
                revealPanel($pitakaPanelWrap);
            });

            $('#pitakaPanelClose').on('click', function () {
                $pitakaMenu.find('.pitaka-menu-item.active').trigger('focus');
                closePitakaPanel();
            });
        });
    </script>

    <!-- Bootstrap Core JavaScript -->
    <script src="/tri91_legacy/js/bootstrap.min.js"></script>
    <script src="/web_assets/js/web-search.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-search.js') ?>"></script>

</body>
</html>
