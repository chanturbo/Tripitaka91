<?php
/**
 * หน้าแรกของเว็บไซต์ (เปิดใช้งานผ่าน /web)
 *
 * ต้นแบบมาจาก D:\WebTripitaka91\old_tri\www\index.php (เว็บฉบับเดิม ใช้ธีม
 * Bootstrap "Freelancer" จาก startbootstrap.com) นำโครงหน้า/คลาส CSS เดิมของ
 * ธีมนี้กลับมาใช้ตามที่ขอ (navbar-default navbar-fixed-top, header พร้อม
 * intro-text + panel-primary, section.book_intro, section.project_intro,
 * footer-above/footer-below, scroll-top ฯลฯ) แต่ปรับเนื้อหา/ลิงก์ให้ตรงกับ
 * หน้าแรกจริงของแอป Flutter ปัจจุบัน และบังคับฟอนต์ทั้งหน้าเป็น Sarabun
 * (แทน Montserrat/Lato/THSarabunNew เดิมของธีม) ด้วย override <style> ท้าย
 * <head> ด้านล่าง:
 * - "สุ่มหัวข้อธรรม" ใช้คิวรีเดียวกับ workspace/random.php (SELECT ... ORDER BY
 *   RAND() LIMIT 1 จากตาราง tripitaka91_91title) แสดงผลใน panel panel-primary
 *   พร้อมป้ายเล่มสีน้ำเงิน/แดง
 * - กลุ่มสารบัญ 3 ปิฎก (เล่ม 1-10 / 11-74 / 75-91) และ 9 หมวดหัวข้อธรรม
 *   ใช้รายชื่อและรูปภาพเดียวกับ ShowBookSlide ของแอป
 *   (lib/features/book/show_book.dart, lib/widget/menu/data_menu.dart)
 * - ลิงก์ร้านแอป, ช่อง YouTube ใช้ URL จริงชุดเดียวกับที่แอปแสดงอยู่ตอนนี้
 *
 * สีพื้นฐานอิงจาก TColors จริงของแอป (primary/secondary ใน
 * lib/utils/constants/colors.dart) ทับสีเดิมของธีม Freelancer (เช่น
 * navbar-default, header, panel-primary, btn-danger/btn-warning,
 * section.project_intro) ป้ายเล่มสีน้ำเงิน/แดงใช้สีเดียวกับ
 * DoubleTriangleRectangleClipper ของแอป (#2196F3 / #F44336)
 */

require_once 'workspace/db_connect.php';
include('tri91_legacy/include_file/webconfig.php');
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

// 3 กลุ่มปิฎก (ตรงกับ ShowBookSlide ในแอป: พระวินัยปิฎก/พระสุตตันตปิฎก/พระอภิธรรมปิฎก)
$pitakaGroups = [
    ['label' => 'พระวินัยปิฎก', 'start' => 1, 'end' => 10],
    ['label' => 'พระสุตตันตปิฎก', 'start' => 11, 'end' => 74],
    ['label' => 'พระอภิธรรมปิฎก', 'start' => 75, 'end' => 91],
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
    ['title' => 'เว็บไซต์ Dhamma Youtube Timstamp (Thailand)', 'url' => 'https://dhamma-youtube-timestamp.blogspot.com/'],
    ['title' => 'เสียงอ่านพระไตรปิฎก', 'url' => 'https://www.youtube.com/user/puttomsong/videos'],
];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับ มมร. พร้อมหัวข้อธรรมและพจนานุกรม">
    <meta name="author" content="">
    <link rel="shortcut icon" href="/favicon.png">
    <title><?php echo htmlspecialchars($title ?? 'Tripitaka91.com', ENT_QUOTES, 'UTF-8'); ?></title>

    <!-- ธีม Freelancer (startbootstrap.com) ตามต้นแบบเดิมของเว็บ -->
    <link href="/tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="/tri91_legacy/css/freelancer.css" rel="stylesheet">
    <link href="/tri91_legacy/css/tri-font.css" rel="stylesheet">
    <link href="/tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet" type="text/css">
    <link href="/tri91_legacy/css/Montserrat.css" rel="stylesheet" type="text/css">
    <link href="/tri91_legacy/css/Lato.css" rel="stylesheet" type="text/css">

    <!-- ฟอนต์ Sarabun (ไม่มีไฟล์ฟอนต์นี้อยู่ใน public_site/ จึงโหลดจาก Google
         Fonts) ใช้บังคับทับฟอนต์เดิมของธีม (Montserrat/Lato/THSarabunNew) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        /*
         * ส่วน override ทับธีม Freelancer เดิม:
         * 1) บังคับฟอนต์ทั้งหน้าเป็น Sarabun (ธีมเดิมใช้ Montserrat หัวข้อ,
         *    Lato เนื้อหา, ปุ่ม/นำทางเป็นตัวพิมพ์ใหญ่ทั้งหมด — ปรับให้อ่าน
         *    ภาษาไทยง่ายขึ้นด้วย Sarabun ล้วน ไม่บังคับ uppercase)
         * 2) แทนสีเดิมของธีม (เขียวมิ้นท์ #18bc9c) ด้วยสีจริงของแอป
         *    (TColors.primary/secondary ใน lib/utils/constants/colors.dart)
         * 3) ไม่ override สีพื้น header — คงสีเริ่มต้นของธีม (#18bc9c) ไว้
         *    เพื่อให้ section แรกของหน้านี้มีสีพื้นเดียวกับ header ของหน้า
         *    ค้นหา (search.php) ซึ่งก็ไม่ได้ override สีนี้เช่นกัน
         */
        :root{
            --brand-primary:#2c3e50;
            --brand-secondary:#4b68ff;
            --brand-accent:#b0c7ff;
        }

        body, p, li, label, input, textarea, select, button,
        .navbar, .navbar-brand, .navbar-nav>li>a,
        h1, h2, h3, h4, h5, h6,
        .btn, .panel-heading, .panel-title, .timeline-title,
        .intro-text .name, .intro-text .skills, .footer-col h3{
            font-family:'Sarabun','THSarabunNew',sans-serif !important;
        }
        h1, h2, h3, h4, h5, h6, .navbar, .navbar-brand{ text-transform:none; }

        a, a:hover, a:focus, a:active, a.active{ color:var(--brand-secondary); }
        a:hover{ color:var(--brand-primary); }

        .navbar-default{ background-color:var(--brand-primary); }
        .navbar-default .navbar-brand{ color:#fff; }
        .navbar-default .navbar-nav>li>a{ color:#e8edf5; }
        .navbar-default .navbar-brand:hover,
        .navbar-default .navbar-nav>li>a:hover,
        .navbar-default .navbar-nav>li>a:focus{ color:var(--brand-accent); }
        .navbar-default .navbar-toggle .icon-bar{ background-color:#fff; }
        .navbar-default .navbar-toggle{ border-color:rgba(255,255,255,.4); }

        /* ไม่ override สี header ตรงนี้ — ให้ใช้สีพื้นเดียวกับ header ของหน้า
           ค้นหา (search.php) ซึ่งไม่ได้ override ไว้เช่นกัน จึงเป็นสีเริ่มต้น
           ของธีม Freelancer (#18bc9c) ทั้งสองหน้า เพื่อให้เหมือนกัน */

        #refresh-title-btn{ font-size:18px; background-color:var(--brand-secondary); border-color:var(--brand-secondary); }
        .panel-primary > .panel-heading{ background-color:var(--brand-primary); border-color:var(--brand-primary); color:#fff; }

        .badge-blue, .badge-red{
            display:inline-block; padding:4px 14px; border-radius:999px;
            font-size:15px; font-weight:600; border:1px solid transparent; margin-right:6px;
        }
        .badge-blue{ background:rgba(33,150,243,.12); color:#1565c0; border-color:rgba(33,150,243,.35); }
        .badge-red{ background:rgba(244,67,54,.10); color:#c62828; border-color:rgba(244,67,54,.3); }

        .btn-danger, .btn-warning{ background-color:var(--brand-secondary); border-color:var(--brand-secondary); color:#fff; }
        .btn-danger:hover, .btn-warning:hover, .btn-danger:focus, .btn-warning:focus{
            background-color:#3a54d6; border-color:#3a54d6; color:#fff;
        }
        .btn-outline{ border-color:var(--brand-primary); color:var(--brand-primary); }
        .btn-outline:hover, .btn-outline:focus{ background:var(--brand-primary); border-color:var(--brand-primary); color:#fff; }

        hr.star-primary{ border-color:var(--brand-primary); }
        hr.star-primary:after{ color:var(--brand-primary); background-color:#fff; }

        section.book_intro{ background:#f7f8fa; color:var(--brand-primary); }
        section.book_intro a, section.book_intro a:hover{ color:var(--brand-secondary); }
        section.project_intro{ background:var(--brand-primary); color:#fff; }
        section.project_intro a{ color:var(--brand-accent); }
        section.project_intro a:hover{ color:#fff; }
        section.project_intro .label-primary{ background-color:var(--brand-secondary); }

        #portfolio .portfolio-item .portfolio-link .caption{ background:rgba(44,62,80,.9); }

        .book-cover-item img, .ebook-item img, .topic-item img{
            border-radius:8px; transition:transform .15s ease, box-shadow .15s ease;
        }
        .book-cover-item:hover img, .topic-item .portfolio-link:hover img{
            transform:translateY(-3px); box-shadow:0 10px 20px rgba(44,62,80,.25);
        }
        .group-heading{ margin:30px 0 14px; font-size:22px; color:var(--brand-primary); }
        .group-heading small{ color:#7c8aa0; font-size:15px; margin-left:8px; }

        .yt-list{ list-style:none; padding:0; max-width:620px; margin:18px auto 0; text-align:left; }
        .yt-list li{ padding:10px 0; border-bottom:1px solid rgba(255,255,255,.15); font-size:19px; }
        .yt-list li:last-child{ border-bottom:0; }
        .yt-list i{ margin-right:8px; }

        .about-copy{ text-align:left; max-width:900px; margin:0 auto; font-size:19px; line-height:1.8; }

        .scroll-top .btn{ background-color:var(--brand-primary); border-color:var(--brand-primary); }
    </style>
</head>

<body id="page-top">

    <!-- Navigation -->
    <nav class="navbar navbar-default navbar-fixed-top">
        <div class="container">
            <div class="navbar-header page-scroll">
                <button type="button" class="navbar-toggle" data-toggle="collapse" data-target="#bs-navbar-collapse">
                    <span class="sr-only">Toggle navigation</span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                </button>
                <a class="navbar-brand" href="#page-top">Tripitaka91.com</a>
            </div>
            <div class="collapse navbar-collapse" id="bs-navbar-collapse">
                <ul class="nav navbar-nav navbar-right">
                    <li class="page-scroll"><a href="#page-top"><i class="fa fa-home"></i> หน้าหลัก</a></li>
                    <li class="page-scroll"><a href="#portfolio">พระไตรปิฎก 91 เล่ม</a></li>
                    <li class="page-scroll"><a href="#project">หัวข้อธรรม/E-book/YouTube</a></li>
                    <li class="page-scroll"><a href="#about">About</a></li>
                    <li><a href="/search"><i class="fa fa-search"></i> สืบค้นข้อมูล</a></li>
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
                        <hr class="star-light">

                        <form role="search" method="get" action="/search" class="form-inline" style="max-width:640px;margin:0 auto 18px;">
                            <input type="hidden" name="submitted" value="1">
                            <div class="input-group" style="width:100%;">
                                <input type="text" class="form-control" name="keyword" id="keyword" placeholder="ค้นหา... (หัวข้อธรรม/พระไตรปิฎก/พจนานุกรม)" style="height:46px;">
                                <span class="input-group-btn">
                                    <button type="submit" class="btn btn-danger" style="height:46px;"><span class="glyphicon glyphicon-search"></span> ค้นหา</button>
                                </span>
                            </div>
                        </form>
                        <a href="/search" class="btn btn-sm btn-outline">เข้าสู่หน้าค้นหาหลัก แบบละเอียด</a>

                        <?php if ($randTitle): ?>
                        <div class="panel panel-primary" style="max-width:680px;margin:26px auto 0;text-align:left;">
                            <div class="panel-heading"><i class="fa fa-refresh"></i> หัวข้อธรรมสุ่มวันนี้</div>
                            <div class="panel-body">
                                <h4 style="margin-top:0;"><?php echo htmlspecialchars((string) $randTitle['tripitaka91_title'], ENT_QUOTES, 'UTF-8'); ?></h4>
                                <span class="badge-blue">เล่มสีน้ำเงิน <?php echo htmlspecialchars((string) $randTitle['tripitaka91_book_blue'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="badge-red">เล่มสีแดง <?php echo htmlspecialchars((string) $randTitle['tripitaka91_book_red'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <div style="margin-top:16px;">
                                    <a class="btn btn-brand" style="background-color:#4b68ff;border-color:#4b68ff;color:#fff;" href="<?php
                                        echo htmlspecialchars(bookLink(
                                            (int) $randTitle['tripitaka91_book'],
                                            (int) $randTitle['tripitaka91_page'],
                                            '',
                                            (int) $randTitle['tripitaka91_line']
                                        ), ENT_QUOTES, 'UTF-8');
                                    ?>"><i class="fa fa-book"></i> เปิดอ่าน</a>
                                    <a class="btn btn-default" href="/web#page-top"><i class="fa fa-refresh"></i> สุ่มหัวข้อธรรมใหม่</a>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="panel panel-primary" style="max-width:680px;margin:26px auto 0;">
                            <div class="panel-body">ไม่สามารถโหลดหัวข้อธรรมได้ในขณะนี้</div>
                        </div>
                        <?php endif; ?>

                        <div class="row" style="margin-top:22px;">
                            <div class="col-lg-2 col-md-2 col-sm-2"></div>
                            <div class="col-lg-4 col-md-4 col-sm-4"><a href="#portfolio" class="btn btn-danger btn-block page-scroll-link"><i class="fa fa-home"></i> พระไตรปิฎก/หัวข้อธรรมสำคัญ 91 เล่ม</a></div>
                            <div class="col-lg-4 col-md-4 col-sm-4"><a href="/search?submitted=1&amp;cat%5B%5D=5&amp;cat%5B%5D=6#dict" class="btn btn-danger btn-block"><i class="fa fa-book"></i> พจนานุกรม ฉบับประมวลศัพท์ / บาลี-ไทย</a></div>
                            <div class="col-lg-2 col-md-2 col-sm-2"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- App download -->
    <section class="app_intro" id="app_info">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>ดาวน์โหลดแอป Tripitaka91</h3>
                    <hr class="star-primary">
                </div>
            </div>
            <div class="row">
                <div class="col-lg-2 col-md-2 col-sm-2"></div>
                <div class="col-lg-4 col-md-4 col-sm-4 text-center">
                    <a href="https://apps.apple.com/us/app/tripitaka-91-v3-0/id1087390266" target="_blank"><img class="img-responsive img-centered" src="/img/web/appstore.png" alt="App Store" style="max-width:220px;"></a>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-4 text-center">
                    <a href="https://play.google.com/store/apps/details?id=com.tripitaka91.tripitaka91&amp;hl=th" target="_blank"><img class="img-responsive img-centered" src="/img/web/playstore.png" alt="Google Play" style="max-width:220px;"></a>
                </div>
                <div class="col-lg-2 col-md-2 col-sm-2"></div>
            </div>
        </div>
    </section>

    <!-- พระไตรปิฎก 91 เล่ม -->
    <section class="book_intro" id="portfolio">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>พระไตรปิฎก และอรรถกถาแปล ชุด 91 เล่ม</h3>
                    <hr class="star-primary">
                    <p>แบ่งตามปิฎก 3 หมวด คลิกที่ปกเล่มเพื่อเปิดสารบัญหัวข้อธรรมของเล่มนั้น</p>
                </div>
            </div>

            <?php foreach ($pitakaGroups as $group): ?>
            <div class="row">
                <div class="col-lg-12">
                    <h4 class="group-heading"><?php echo htmlspecialchars($group['label'], ENT_QUOTES, 'UTF-8'); ?> <small>เล่ม <?php echo $group['start']; ?>-<?php echo $group['end']; ?></small></h4>
                </div>
            </div>
            <div class="row">
                <?php for ($bookId = $group['start']; $bookId <= $group['end']; $bookId++): ?>
                <div class="col-xs-4 col-sm-3 col-md-2 book-cover-item" style="margin-bottom:16px;">
                    <a href="/tripitaka91_1.php?book_code=<?php echo $bookId; ?>">
                        <img src="/img/bookcover/tripitaka91_book<?php echo $bookId; ?>.png" class="img-responsive img-rounded" alt="เล่ม <?php echo $bookId; ?>">
                    </a>
                </div>
                <?php endfor; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- หัวข้อธรรม / E-book / YouTube -->
    <section class="project_intro" id="project">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h2><span class="label label-primary">หัวข้อธรรม / E-book / YouTube</span></h2>
                    <hr class="star-primary">
                </div>
            </div>

            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>หมวดหัวข้อธรรมที่น่าสนใจ</h3>
                </div>
            </div>
            <div class="row">
                <?php foreach ($topicGroups as $topic): ?>
                <div class="col-xs-6 col-sm-4 col-md-3 portfolio-item topic-item" style="margin-bottom:20px;">
                    <a href="/tripitaka91_1.php?book_code=<?php echo urlencode($topic['code']); ?>" class="portfolio-link">
                        <div class="caption">
                            <div class="caption-content">
                                <i class="fa fa-book fa-2x"></i>
                            </div>
                        </div>
                        <img src="/img/title/<?php echo htmlspecialchars($topic['image'], ENT_QUOTES, 'UTF-8'); ?>" class="img-responsive img-rounded" alt="<?php echo htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    </a>
                    <p class="small" style="margin-top:8px;"><?php echo htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>หนังสือแนะนำ (E-book)</h3>
                </div>
            </div>
            <div class="row">
                <?php foreach ($ebooks as $ebook): ?>
                <div class="col-xs-6 col-sm-3 col-md-2 col-md-offset-0 portfolio-item ebook-item" style="margin-bottom:20px;">
                    <a href="https://www.tripitaka91.com/pdf/showpdf.php?filename=<?php echo htmlspecialchars($ebook['pdf'], ENT_QUOTES, 'UTF-8'); ?>" class="portfolio-link" target="_blank">
                        <div class="caption">
                            <div class="caption-content">
                                <i class="fa fa-download fa-2x"></i>
                            </div>
                        </div>
                        <img src="/img/ebook/<?php echo htmlspecialchars($ebook['cover'], ENT_QUOTES, 'UTF-8'); ?>" class="img-responsive img-rounded" alt="E-book">
                    </a>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>YouTube</h3>
                    <p>วีดีโอจาก YouTube ช่องของวัดสามแยก และช่องอื่น ๆ สำหรับศึกษา</p>
                    <ul class="yt-list">
                        <?php foreach ($youtubeChannels as $channel): ?>
                        <li><i class="fa fa-play-circle"></i> <a href="<?php echo htmlspecialchars($channel['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank"><?php echo htmlspecialchars($channel['title'], ENT_QUOTES, 'UTF-8'); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <!-- About -->
    <section id="about">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>เกี่ยวกับเว็บไซต์ Tripitaka91.com</h3>
                    <hr class="star-primary">
                </div>
            </div>
            <div class="row">
                <div class="about-copy">
                    &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;เมื่อประมาณ ปี พ.ศ. 2555 ทีมงาน tripitaka91.com ได้ดำเนินการขออนุญาตกับทางวัดสามแยก เพื่อนำหัวข้อธรรม ที่สรุปและรวบรวมโดยคณะวัดสามแยก นำโดยอดีตพระอาจารย์เกษม อาจิณฺณสีโล ที่เล็งเห็นถึงความสำคัญของการศึกษาพระไตรปิฎก โดยให้คณะลูกศิษย์ (พระสงฆ์และฆราวาสขณะนั้น) อ่านพระไตรปิฎก พร้อมทั้งย่อสาระสำคัญในแต่ละเล่ม เพื่อสรุปเป็นหัวข้อธรรมให้ง่ายต่อการศึกษา และตกลงกันว่าจะใช้พระไตรปิฎก ฉบับ มหามกุฏราชวิทยาลัย ชุด 91 เล่ม พร้อมอรรถกถาแปล เป็นฉบับอ้างอิงสำหรับการดำเนินการ ในช่วงแรกของการจัดทำหัวข้อธรรม ได้จัดทำในรูปแบบหนังสือเป็นเล่มเพื่อแจกจ่ายให้กับผู้ที่ต้องการศึกษา โดยมีการจัดเรียงหัวข้อธรรมเป็นหมวดหมู่ไว้อย่างชัดเจน และต่อมาทางทีมงาน tripitaka91.com จึงนำหัวข้อธรรมดังกล่าวมาจัดทำเพื่อแสดงผลในรูปแบบของ Application ต่าง ๆ ไม่ว่าจะเป็น App บน iOS, Android, Windows และเว็บไซต์
                    <br><br>
                    <strong><u>ข้อมูลอ้างอิงเว็บไซต์</u></strong>
                    <br><strong>พระไตรปิฎก -></strong> อ้างอิงจาก พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับ มหามกุฏราชวิทยาลัย (เล่มสีน้ำเงิน) <br>สำหรับฐานข้อมูลพระไตรปิฎกได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ <a href="http://etipitaka.com/" target="_blank">http://etipitaka.com/</a> ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0
                    <br><strong>หัวข้อธรรม -></strong> เป็นหัวข้อธรรมที่รวบรวมโดยคณะวัดสามแยก <a href="http://www.samyaek.com" target="_blank">http://www.samyaek.com</a>
                    <br><strong>พจนานุกรม ฉบับประมวลศัพท์ -></strong> รวบรวมโดย พระพรหมคุณาภรณ์ (ป.อ. ปยุตฺโต) ฐานข้อมูลได้มาจาก เว็บไซต์ <a href="http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995" target="_blank">http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995</a>
                    <br><strong>พจนานุกรม ไทย-บาลี -></strong> ฐานข้อมูลได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ <a href="http://etipitaka.com/" target="_blank">http://etipitaka.com/</a> ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0
                    <br><strong>คำที่น่าจะพิมพ์ผิด (พิมพ์ตก, พิมพ์หล่น) -></strong> ดำเนินการตรวจสอบและแจ้งโดยกลุ่ม ตรวจสอบคำที่น่าจะผิด (พิมพ์ตก, พิมพ์หล่น) และแจ้งคำที่ถูก เฉพาะคำที่เป็นภาษาไทย <i class="fa fa-facebook"></i><a href="https://www.facebook.com/groups/719264214834970/" target="_blank"> Facebook Tripitaka91</a> และขณะนี้ยังไม่ได้มีการแก้ไขไฟล์ต้นฉบับแต่อย่างใด
                    <br><br>
                    <strong><u>หมายเหตุ</u> :</strong><br>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;เว็บไซต์แห่งนี้จัดทำขึ้นมีวัตถุประสงค์เพื่อเปิดเผยพระธรรมวินัย ไม่ได้มุ่งหมายทำการค้าแต่อย่างใด โดยนำหัวข้อธรรมที่ทางคณะวัดสามแยกได้จัดทำขึ้นมาดำเนินการ และหากมีรูปภาพหรือข้อความส่วนใดที่ละเมิดลิขสิทธิ์ กรุณาแจ้งที่ อีเมล์ chanturbo@hotmail.com เพื่อจะดำเนินการลบข้อมูลออกจากเว็บไซต์ต่อไป
                </div>
            </div>
        </div>
    </section>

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
                            <li><a href="https://www.facebook.com/groups/719264214834970/" class="btn-social btn-outline" target="_blank"><i class="fa fa-fw fa-facebook"></i></a></li>
                            <li><a href="https://twitter.com/chanturbo" class="btn-social btn-outline" target="_blank"><i class="fa fa-fw fa-twitter"></i></a></li>
                        </ul>
                    </div>
                    <div class="footer-col col-md-4">
                        <h3>เกี่ยวกับเว็บไซต์</h3>
                        สามารถแสดงผลได้ดีบน Google Chrome, Mozilla Firefox, Microsoft Edge
                        <br>เว็บไซต์นี้พัฒนาด้วยภาษา PHP, HTML5, JavaScript / ฐานข้อมูล MySQL
                        <br>จัดรูปแบบเว็บไซต์โดย <a href="http://getbootstrap.com/" target="_blank">BOOTSTRAP</a>
                        <br>แทมแพลตที่ใช้ในเว็บไซต์ ชื่อ Freelancer จากเว็บไซต์ <a href="http://startbootstrap.com/template-overviews/freelancer/" target="_blank">startbootstrap.com</a>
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
        <a class="btn btn-primary" href="#page-top"><i class="fa fa-chevron-up"></i></a>
    </div>

    <!-- jQuery -->
    <script src="/tri91_legacy/js/jquery.js"></script>

    <script>
        $(function () {
            $.get('/hitstats.php', function (result) {
                $('#showHitStats').html(result);
            });
            $('form[role="search"]').on('submit', function (e) {
                var $input = $(this).find('#keyword');
                if ($.trim($input.val()) === '') {
                    e.preventDefault();
                    alert('ป้อนข้อความสำหรับค้นหาก่อน...');
                    $input.focus();
                }
            });
        });
    </script>

    <!-- Bootstrap Core JavaScript -->
    <script src="/tri91_legacy/js/bootstrap.min.js"></script>

    <!-- Plugin JavaScript -->
    <script src="/tri91_legacy/js/jquery.easing.min.js"></script>
    <script src="/tri91_legacy/js/classie.js"></script>
    <script src="/tri91_legacy/js/cbpAnimatedHeader.js"></script>

    <!-- Custom Theme JavaScript -->
    <script src="/tri91_legacy/js/freelancer.js"></script>
</body>
</html>
