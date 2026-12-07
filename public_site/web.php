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

// ข้อความสำหรับปุ่ม อ่านออกเสียง/แชร์/คัดลอก ของการ์ดสุ่มหัวข้อธรรม — เลียน
// ตรรกะเดียวกับ TitleCard ของแอป (lib/widget/card/title_card.dart) ที่ใช้
// TextTitleReplace.replaceText() ตัดรหัสเล่มสีน้ำเงินที่อาจแปะอยู่ในข้อความ
// ชื่อเรื่องออก แล้วแทน "(อ." ด้วย "(อรรถกถา" และ "." ด้วยช่องว่าง
$randSpeakText = '';
$randShareText = '';
$randShareUrl = '';
$randCopyText = '';
if ($randTitle) {
    $cleanTitle = str_replace((string) $randTitle['tripitaka91_book_blue'], '', (string) $randTitle['tripitaka91_title']);
    $cleanTitle = str_replace('(อ.', '(อรรถกถา', $cleanTitle);
    $cleanTitle = trim(str_replace('.', ' ', $cleanTitle));

    $randSpeakText = $cleanTitle;
    $randShareUrl = 'https://www.tripitaka91.com/' . bookLink(
        (int) $randTitle['tripitaka91_book'],
        (int) $randTitle['tripitaka91_page'],
        '',
        (int) $randTitle['tripitaka91_line']
    );
    $randShareText = $cleanTitle . ' สรุปเนื้อความจากพระไตรปิฎก ฉบับ มมร. เล่ม '
        . (int) $randTitle['tripitaka91_book'] . ' หน้า ' . (int) $randTitle['tripitaka91_page']
        . ' บรรทัด ' . (int) $randTitle['tripitaka91_line'];
    $randCopyText = $randShareText . ' อ่านรายละเอียด -> ' . $randShareUrl;
}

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
        /* header{color:#fff} ของธีม Freelancer ไหลลงมาทับตัวอักษรใน
           .panel-body ด้วย (ซึ่งพื้นเป็นสีขาว) ทำให้มองไม่เห็นตัวอักษร —
           กำหนดสีตัวอักษรเข้มให้ panel-body ของการ์ดนี้ตรง ๆ */
        .panel-primary > .panel-body{ color:#1f2d3d; }
        /* การ์ดสุ่มหัวข้อธรรม: มุมโค้ง พื้นขาว แถบสีด้านซ้าย เหมือนการ์ดเมนู
           หมวดพระไตรปิฎก (.pitaka-menu-item) */
        .panel.rand-card{
            border:1px solid #e3e7ec; border-left:5px solid var(--brand-secondary);
            border-radius:12px; overflow:hidden; background:#fff;
            box-shadow:0 6px 18px rgba(44,62,80,.18);
        }
        .panel.rand-card > .panel-heading{
            background:#fff; border-color:#eef0f3; border-radius:0;
            color:var(--brand-secondary); font-size:18px; font-weight:600; padding:12px 16px;
        }
        .panel.rand-card > .panel-body{ padding:14px 16px 16px; }
        /* ปุ่มสุ่มใหม่อยู่กึ่งกลางแถวหัวการ์ด: 3 คอลัมน์ (ชื่อ | ปุ่ม | ช่องว่างกว้าง
           เท่าคอลัมน์ชื่อ) ปุ่มจึงอยู่กลางการ์ดพอดี จอแคบไม่พอให้กึ่งกลางโดยชื่อ
           ไม่ตัดบรรทัด จึงให้ปุ่มไปชิดขวาแทน */
        .rand-heading{ display:grid; grid-template-columns:1fr auto 1fr; align-items:center; gap:10px; }
        .rand-heading-title{ white-space:nowrap; }
        .rand-new-btn{ font-size:14px; padding:4px 12px; }
        /* ปุ่มเปิดอ่านต่อท้ายข้อความหัวข้อธรรม (inline ในบรรทัดเดียวกับข้อความ) */
        .rand-read-btn{
            background-color:var(--brand-secondary); border-color:var(--brand-secondary); color:#fff;
            font-family:'Sarabun',sans-serif !important; font-size:14px; padding:3px 10px;
            margin-left:6px; vertical-align:middle; white-space:nowrap;
        }
        .rand-read-btn:hover, .rand-read-btn:focus{ background-color:#3a54d6; border-color:#3a54d6; color:#fff; }
        @media (max-width:520px){
            .rand-heading{ grid-template-columns:1fr auto; }
            .rand-heading-spacer{ display:none; }
        }
        /* เฉพาะข้อความหัวข้อธรรมที่สุ่มได้ ให้เป็นฟอนต์ THSarabunNew (ต่าง
           จากฟอนต์ Sarabun ของส่วนอื่นในหน้านี้) ต้อง override กฎ h1-h6 ด้าน
           บนที่บังคับ Sarabun ไว้ด้วย !important เหมือนกัน ด้วย selector ที่
           เจาะจงกว่า (.rand-title-text) */
        h4.rand-title-text{ font-family:'THSarabunNew','Sarabun',sans-serif !important; font-size:26px; font-weight:400; }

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
        /* .btn-outline ใช้เฉพาะปุ่ม social (Facebook/Twitter) ในฟุตเตอร์ ซึ่งพื้น
           เป็นสีเข้ม (footer-above) ต้องใช้สีขาวแบบ default ของธีม Freelancer
           เดิม ไม่ override เป็น brand-primary (สีกรมท่า) เพราะจะกลายเป็นไอคอน
           สีเข้มบนพื้นเข้ม มองไม่เห็น */

        hr.star-primary{ border-color:var(--brand-primary); }
        hr.star-primary:after{ color:var(--brand-primary); background-color:#fff; }

        /* ปุ่ม อ่านออกเสียง/แชร์/คัดลอก ของการ์ดสุ่มหัวข้อธรรม สีเดียวกับไอคอน
           Colors.blue[300] ที่ TitleCard ของแอปใช้ */
        .rand-actions{ display:flex; align-items:center; flex-wrap:wrap; gap:18px; margin-top:12px; }
        .rand-action-btn{
            background:none; border:0; padding:0; margin:0;
            color:#64b5f6; font-size:20px; line-height:1; cursor:pointer;
        }
        .rand-action-btn:hover, .rand-action-btn:focus{ color:var(--brand-primary); outline:0; }
        .rand-actions-spacer{ flex:1 1 auto; min-width:8px; }
        /* ป้ายเล่มสีน้ำเงิน/แดง รวมเป็นกลุ่มเดียว (flex item เดียวของแถว
           rand-actions) เพื่อให้ตอนจอแคบแล้วพื้นที่ไม่พอ ทั้งคู่ตกไปขึ้น
           บรรทัดใหม่พร้อมกัน แทนที่จะแยกตกไปคนละบรรทัด (ป้ายแดงตกไปอยู่คนเดียว
           ส่วนป้ายน้ำเงินค้างอยู่แถวไอคอน) ตามที่พบในจอมือถือ */
        .rand-badges{ display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
        .rand-actions .badge-blue, .rand-actions .badge-red{ margin-right:0; }

        /* section.app_intro ไม่มีคลาส padding ของตัวเองเหมือน book_intro/
           project_intro จึงตกไปใช้ section{padding:100px 0} ของธีมเดิม ทำให้
           สูงเกินไป ลดให้แคบลง */
        section.app_intro{ padding:30px 0; }
        /* ให้ระยะห่างหัวข้อ-เนื้อหาเท่ากับ section หัวข้อธรรมที่น่าสนใจ
           (hr margin-top 25px + margin-bottom 10px เหมือนกัน) */
        section.app_intro hr.star-primary{ margin-bottom:10px; }

        section.book_intro{ background:#f7f8fa; color:var(--brand-primary); }
        section.book_intro a, section.book_intro a:hover{ color:var(--brand-secondary); }
        section.book_intro hr.star-primary{ margin-bottom:10px; }
        /* section.project_intro เองไม่มีคลาส padding ในธีมเดิม (ต่างจาก
           book_intro ที่มี padding:30px 0 ติดมาด้วย) จึงตกไปใช้
           section{padding:100px 0} ของธีมเดิม ทำให้ระยะห่างสูงกว่า book_intro
           มาก ปรับให้เท่ากันเพื่อให้ขนาด/ระยะห่างของหัวข้อตรงกันทุก section */
        section.project_intro{ background:var(--brand-primary); color:#fff; padding:30px 0; }
        section.project_intro a{ color:var(--brand-accent); }
        section.project_intro a:hover{ color:#fff; }
        section.project_intro .label-primary{ background-color:var(--brand-secondary); }
        section.project_intro hr.star-primary{ margin-bottom:10px; }
        /* ระยะห่างระหว่างหัวข้อ (h3) กับคำอธิบายใต้หัวข้อ (section-subtitle)
           กำหนดรวมไว้ที่เดียวให้ทุก section เท่ากัน (ชิดกันเหมือน
           "หัวข้อธรรมที่น่าสนใจ" / "คลิกที่ปกหนังสือ...") แทนที่จะกำหนด
           เฉพาะ project_intro แล้วปล่อยให้ book_intro ใช้ค่า default ของ <p>
           ที่ห่างกว่ามาก */
        .section-subtitle{ font-size:16px; line-height:1.7; margin:-10px 0 0; opacity:.85; }
        section.project_intro .section-subtitle{ color:var(--brand-accent); }
        section.project_intro .scroll-hint{ color:var(--brand-accent); opacity:.7; }
        /* section "หนังสือแนะนำ (E-book)" ไม่มีเส้น hr คั่นหัวข้อกับเนื้อหา
           (ลบออกแล้วตามคำขอ) จึงต้องเพิ่ม margin-bottom ให้หัวข้อกับเนื้อหา
           ห่างเท่ากับ section หัวข้อธรรมที่น่าสนใจ (ที่คั่นด้วย hr) แทน */
        #ebook .section-subtitle{ margin-bottom:40px; }

        /* หมวดหัวข้อธรรม แสดงเป็นปกหนังสือแถวเดียวกับปกพระไตรปิฎก (reuse
           .book-strip/.book-cover-item) คลิกที่ปกแล้วเปิดกล่องเมนูหัวข้อย่อย
           ด้านล่าง (topic-menu-wrap) แทนที่จะลิงก์ตรงไปหน้ารวมทั้งหมวด —
           พื้นแผงเป็นสีขาวเสมอ แม้ section แม่จะเป็นพื้นเข้ม (project_intro)
           เพื่อให้อ่านรายการหัวข้อย่อยได้ชัดเจน */
        /* มีแค่ 9 หมวด จึงแสดงปกครบทุกหมวดเสมอ (ขึ้นบรรทัดใหม่ตามความกว้างจอ)
           ไม่จำกัดความสูงหรือให้เลื่อนดู */
        .topic-strip{ margin-bottom:10px; flex-wrap:wrap; justify-content:center; overflow:visible; scroll-snap-type:none; }
        .topic-cover-item{ background:none; border:0; padding:0; cursor:pointer; }
        .topic-cover-item img{ border:3px solid transparent; }
        .topic-cover-item.active img{
            border-color:var(--brand-secondary);
            box-shadow:0 10px 20px rgba(44,62,80,.3);
        }
        .topic-menu-wrap{
            background:#fff; border-radius:12px; margin-top:10px;
            box-shadow:0 8px 24px rgba(0,0,0,.2); overflow:hidden; text-align:left;
        }
        .topic-menu-header{
            display:flex; align-items:center; justify-content:space-between;
            padding:14px 18px; background:var(--brand-primary); color:#fff;
            font-size:18px; font-weight:600;
        }
        .topic-menu-close{
            background:none; border:0; color:#fff; font-size:18px;
            opacity:.8; cursor:pointer; padding:4px 8px;
        }
        .topic-menu-close:hover{ opacity:1; }
        .topic-sub-list{ list-style:none; margin:0; padding:0; max-height:360px; overflow-y:auto; }
        .topic-sub-list li a{
            display:block; padding:10px 20px; color:var(--brand-primary);
            border-top:1px solid #eef0f3; transition:background .15s ease;
        }
        .topic-sub-list li:first-child a{ border-top:0; }
        .topic-sub-list li a:hover{ background:#eef2ff; color:var(--brand-secondary); }
        .topic-sub-list li a i{ color:#9aa6b4; margin-right:6px; }

        /* เมนู 3 หมวดปิฎก — คลิกแล้วเปิดแผงการ์ดปก (ใช้กล่อง topic-menu-wrap
           เดียวกับหัวข้อธรรมที่น่าสนใจ) แถบสีด้านซ้ายใช้สีประจำหมวดเหมือนแอป */
        .pitaka-menu{ display:flex; flex-wrap:wrap; justify-content:center; gap:14px; margin:6px 0 4px; }
        .pitaka-menu-item{
            display:flex; align-items:center; gap:12px; flex:1 1 260px; max-width:340px;
            background:#fff; border:1px solid #e3e7ec; border-left:5px solid var(--pitaka-accent);
            border-radius:12px; padding:10px 14px 10px 10px; text-align:left; cursor:pointer;
            color:var(--brand-primary); box-shadow:0 1px 3px rgba(44,62,80,.1);
            transition:box-shadow .15s ease, transform .15s ease;
        }
        .pitaka-menu-item:hover, .pitaka-menu-item:focus{
            box-shadow:0 8px 18px rgba(44,62,80,.18); transform:translateY(-2px); outline:0;
        }
        .pitaka-menu-item img{ height:72px; width:auto; border-radius:6px; flex:0 0 auto; }
        .pitaka-menu-text{ display:flex; flex-direction:column; flex:1 1 auto; line-height:1.4; }
        .pitaka-menu-text strong{ font-size:19px; color:var(--pitaka-accent); }
        .pitaka-menu-text small{ font-size:14px; color:#7c8aa0; }
        .pitaka-menu-caret{ color:#9aa6b4; transition:transform .15s ease; }
        .pitaka-menu-item.active{ border-color:var(--pitaka-accent); box-shadow:0 8px 18px rgba(44,62,80,.2); }
        .pitaka-menu-item.active .pitaka-menu-caret{ transform:rotate(180deg); color:var(--pitaka-accent); }
        .pitaka-panel-wrap{ margin-top:16px; }
        .pitaka-panel{ padding:14px 14px 4px; }

        /* การ์ดปกหนังสือพระไตรปิฎก — ใช้ความสูงคงที่ตามเกณฑ์เดียวกับแอป
           (lib/features/book/show_book.dart: widget.isMobile ? 180 : 200)
           แทนการให้ Bootstrap grid ยืด/หดภาพตามความกว้างคอลัมน์ ซึ่งทำให้
           ขนาดการ์ดต่างจากแอปมากในหลายขนาดหน้าจอ — จุดตัด 600px ตรงกับ
           breakpoint มือถือของ ResponsiveLayoutClass (lib/widget/screen/respond_screen.dart)
           ใช้แถบเลื่อนแนวนอนแทนการ wrap ขึ้นบรรทัดใหม่ เพื่อให้ขนาดการ์ดไม่ถูก
           บีบโดยความกว้างคอลัมน์บนจอแคบเหมือนที่ grid เดิมเป็น */
        .book-strip{
            display:flex; gap:14px; overflow-x:auto; padding:6px 2px 14px;
            -webkit-overflow-scrolling:touch; scroll-snap-type:x proximity;
        }
        .book-strip::-webkit-scrollbar{ height:8px; }
        .book-strip::-webkit-scrollbar-thumb{ background:#d8dde3; border-radius:8px; }
        .book-cover-item{ flex:0 0 auto; scroll-snap-align:start; display:block; }
        .book-cover-item img{
            height:180px; width:auto; display:block;
            border-radius:10px; box-shadow:0 1px 3px rgba(44,62,80,.15);
            transition:transform .15s ease, box-shadow .15s ease;
        }
        @media (min-width:600px){
            .book-cover-item img{ height:200px; }
        }
        .book-cover-item:hover img{ transform:translateY(-3px); box-shadow:0 10px 20px rgba(44,62,80,.25); }

        /* แถบปกพระไตรปิฎกแต่ละปิฎก (ไม่ใช่ .topic-strip ของหัวข้อธรรม ซึ่งยัง
           เลื่อนแนวนอนแถวเดียวแบบเดิม) แสดง 2 แถว แล้วเลื่อนขึ้น-ลงดูเล่ม
           ที่เหลือแทน เพราะบางปิฎกมีหลายสิบเล่ม ไม่พอดีกับแถวเดียว */
        section.book_intro .book-strip{
            flex-wrap:wrap; overflow-x:hidden; overflow-y:auto;
            max-height:394px; scroll-snap-type:y proximity;
        }
        @media (min-width:600px){
            section.book_intro .book-strip{ max-height:434px; }
        }
        section.book_intro .book-strip::-webkit-scrollbar{ width:8px; height:8px; }
        .scroll-hint{
            text-align:center; font-size:14px; color:#7c8aa0;
            margin:-4px 0 10px;
        }
        .scroll-hint i{ margin-right:4px; }

        /* สีเดียวกับ _kYoutubeAccent (0xFFB3261E) ในเมนูแอป */
        .yt-summary-card{
            display:flex; align-items:center; gap:14px; text-align:left;
            max-width:620px; margin:16px auto 0; padding:14px 18px;
            background:#B3261E; border-radius:10px; color:#fff; text-decoration:none;
            box-shadow:0 4px 14px rgba(0,0,0,.2); transition:box-shadow .15s ease, transform .15s ease;
        }
        .yt-summary-card:hover, .yt-summary-card:focus{
            color:#fff; text-decoration:none; transform:translateY(-2px);
            box-shadow:0 8px 20px rgba(0,0,0,.3);
        }
        .yt-summary-card i{ font-size:30px; flex:0 0 auto; }
        .yt-summary-card span{ display:flex; flex-direction:column; gap:2px; }
        .yt-summary-card strong{ font-size:18px; }
        .yt-summary-card small{ font-size:13px; opacity:.9; }
        .yt-list{ list-style:none; padding:0; max-width:620px; margin:6px auto 0; text-align:left; }
        .yt-list li{ padding:10px 0; border-bottom:1px solid rgba(255,255,255,.15); font-size:19px; }
        .yt-list li:last-child{ border-bottom:0; }
        .yt-list i{ margin-right:8px; }

        .about-copy{ text-align:left; max-width:900px; margin:0 auto; font-size:19px; line-height:1.8; padding:0 15px; }
        /* .container ของ Bootstrap มี padding ซ้าย-ขวาแค่ 15px บนจอเล็ก ซึ่งชิด
           ขอบเกินไปสำหรับย่อหน้ายาว ๆ แบบนี้ เพิ่ม padding ของ .about-copy เอง
           อีกชั้นเฉพาะจอมือถือ */
        @media (max-width:767px){
            .about-copy{ padding:0 24px; font-size:17px; }
        }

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
                        <span class="name"><i class="fa fa-book"></i> Tripitaka91.com</span>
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

                        <?php if ($randTitle): ?>
                        <div class="panel panel-primary rand-card" style="margin:26px 0 0;text-align:left;">
                            <div class="panel-heading rand-heading">
                                <span class="rand-heading-title"><i class="fa fa-random"></i> หัวข้อธรรมสุ่มวันนี้</span>
                                <a class="btn btn-default btn-sm rand-new-btn" href="/web"><i class="fa fa-refresh"></i> สุ่มหัวข้อธรรมใหม่</a>
                                <span class="rand-heading-spacer"></span>
                            </div>
                            <div class="panel-body">
                                <h4 class="rand-title-text" style="margin-top:0;"><?php echo htmlspecialchars((string) $randTitle['tripitaka91_title'], ENT_QUOTES, 'UTF-8'); ?>
                                    <a class="btn btn-sm rand-read-btn" href="<?php
                                        echo htmlspecialchars(bookLink(
                                            (int) $randTitle['tripitaka91_book'],
                                            (int) $randTitle['tripitaka91_page'],
                                            '',
                                            (int) $randTitle['tripitaka91_line']
                                        ), ENT_QUOTES, 'UTF-8');
                                    ?>" target="_blank" rel="noopener"><i class="fa fa-book"></i> เปิดอ่าน</a></h4>

                                <!-- ปุ่ม อ่านออกเสียง/แชร์/คัดลอก เหมือนกับ TitleCard ของแอป
                                     (lib/widget/card/title_card.dart) แต่ใช้ Web Speech API /
                                     Web Share API / Clipboard API ของเบราว์เซอร์แทน — ป้ายเล่ม
                                     สีน้ำเงิน/แดง อยู่บรรทัดเดียวกับแถวไอคอนนี้ -->
                                <div class="rand-actions">
                                    <button type="button" class="rand-action-btn" id="randSpeakBtn" title="อ่านออกเสียง" data-text="<?php echo htmlspecialchars($randSpeakText, ENT_QUOTES, 'UTF-8'); ?>" style="display:none;"><i class="fa fa-volume-up"></i></button>
                                    <button type="button" class="rand-action-btn" id="randShareBtn" title="แชร์" data-text="<?php echo htmlspecialchars($randShareText, ENT_QUOTES, 'UTF-8'); ?>" data-url="<?php echo htmlspecialchars($randShareUrl, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-share-alt"></i></button>
                                    <button type="button" class="rand-action-btn" id="randCopyBtn" title="คัดลอก" data-text="<?php echo htmlspecialchars($randCopyText, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa fa-copy"></i></button>
                                    <span class="rand-actions-spacer"></span>
                                    <span class="rand-badges">
                                        <span class="badge-blue">เล่มสีน้ำเงิน <?php echo htmlspecialchars((string) $randTitle['tripitaka91_book_blue'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <span class="badge-red">เล่มสีแดง <?php echo htmlspecialchars((string) $randTitle['tripitaka91_book_red'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    </span>
                                </div>

                            </div>
                        </div>
                        <?php else: ?>
                        <div class="panel panel-primary rand-card" style="margin:26px 0 0;">
                            <div class="panel-body">ไม่สามารถโหลดหัวข้อธรรมได้ในขณะนี้</div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- พระไตรปิฎก 91 เล่ม -->
    <section class="book_intro" id="portfolio">
        <div class="container">
            <div class="row">
                <div class="col-lg-12 text-center">
                    <h3>พระไตรปิฎก และอรรถกถาแปล ชุด 91 เล่ม</h3>
                    <hr class="star-primary">
                </div>
            </div>

            <!-- เมนู 3 หมวดปิฎก คลิกแล้วเปิดแผงการ์ดปกทุกเล่มของหมวดนั้นด้านล่าง
                 (เลื่อนดูได้) แบบเดียวกับ section หัวข้อธรรมที่น่าสนใจ -->
            <div class="pitaka-menu" id="pitakaMenu">
                <?php foreach ($pitakaGroups as $gIdx => $group): ?>
                <button type="button" class="pitaka-menu-item" data-target="pitakaPanel<?php echo $gIdx; ?>" style="--pitaka-accent:<?php echo $group['accent']; ?>;">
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
                    <h3><i class="fa fa-leaf" style="margin-right:10px;"></i>หัวข้อธรรมที่น่าสนใจ</h3>
                    <p class="section-subtitle">คลิกที่ปกหนังสือเพื่อดูหัวข้อย่อยในหมวดนั้น</p>
                    <hr class="star-primary">
                </div>
            </div>
            <!-- แสดงเป็นปกหนังสือ (รูปภาพ title_XX.png มีชื่อหมวดพิมพ์ในภาพอยู่แล้ว)
                 ต่อแถวเดียวกับปกพระไตรปิฎกด้านบน (reuse .book-strip/.book-cover-item)
                 คลิกที่ปกแล้วเปิดเมนูหัวข้อย่อยด้านล่าง แทนการลิงก์ตรงไปหน้ารวม -->
            <div class="book-strip topic-strip" id="topicStrip">
                <?php foreach ($topicGroups as $tIdx => $topic): ?>
                <button type="button" class="book-cover-item topic-cover-item" data-target="topicPanel<?php echo $tIdx; ?>" title="<?php echo htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8'); ?>">
                    <img src="/img/title/<?php echo htmlspecialchars($topic['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8'); ?>">
                </button>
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
                    <h3><i class="fa fa-book" style="margin-right:10px;"></i>หนังสือแนะนำ (E-book)</h3>
                    <p class="section-subtitle">เลือกอ่านหนังสือธรรมะฉบับ PDF</p>
                </div>
            </div>
            <!-- ขนาดการ์ดเท่ากับการ์ดปกพระไตรปิฎก (reuse .book-strip/.book-cover-item
                 แทน Bootstrap grid เดิมที่ยืด/หดภาพตามความกว้างคอลัมน์) -->
            <div class="book-strip">
                <?php foreach ($ebooks as $ebook): ?>
                <a href="https://www.tripitaka91.com/pdf/showpdf.php?filename=<?php echo htmlspecialchars($ebook['pdf'], ENT_QUOTES, 'UTF-8'); ?>" class="book-cover-item" target="_blank" rel="noopener">
                    <img src="/img/ebook/<?php echo htmlspecialchars($ebook['cover'], ENT_QUOTES, 'UTF-8'); ?>" alt="E-book">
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
                    <h3><i class="fa fa-youtube-play" style="margin-right:10px;"></i>YouTube</h3>
                    <p class="section-subtitle">วีดีโอจาก YouTube ช่องของวัดสามแยก และช่องอื่น ๆ สำหรับศึกษา</p>
                    <hr class="star-primary">
                    <!-- เมนู "สรุปหัวข้อธรรมจาก YouTube" เหมือนกับในแอป
                         (lib/widget/menu/list_menu.dart / list_menu_mobile.dart
                         หมวดสื่อเสริมจาก YouTube) ลิงก์ไปเว็บย่อย
                         youtube.tripitaka91.com -->
                    <a class="yt-summary-card" href="https://youtube.tripitaka91.com" target="_blank" rel="noopener">
                        <i class="fa fa-play-circle"></i>
                        <span>
                            <strong>สรุปหัวข้อธรรมจาก YouTube</strong>
                            <small>ค้นหาและสรุปหัวข้อธรรมที่เคยบรรยายใน YouTube พร้อมลิงก์กระโดดไปยังช่วงเวลาที่กล่าวถึงโดยตรง</small>
                        </span>
                    </a>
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
                    <h3>ดาวน์โหลดแอป Tripitaka91</h3>
                    <hr class="star-primary">
                </div>
            </div>
            <div class="row">
                <div class="col-lg-2 col-md-2 col-sm-2"></div>
                <div class="col-lg-4 col-md-4 col-sm-4 text-center">
                    <a href="https://apps.apple.com/us/app/tripitaka-91-v3-0/id1087390266" target="_blank" rel="noopener"><img class="img-responsive img-centered" src="/img/web/appstore.png" alt="App Store" style="max-width:220px;"></a>
                </div>
                <div class="col-lg-4 col-md-4 col-sm-4 text-center">
                    <a href="https://play.google.com/store/apps/details?id=com.tripitaka91.tripitaka91&amp;hl=th" target="_blank" rel="noopener"><img class="img-responsive img-centered" src="/img/web/playstore.png" alt="Google Play" style="max-width:220px;"></a>
                </div>
                <div class="col-lg-2 col-md-2 col-sm-2"></div>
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
                    <br><strong>พระไตรปิฎก -></strong> อ้างอิงจาก พระไตรปิฎกและอรรถกถาแปล ชุด 91 เล่ม ฉบับ มหามกุฏราชวิทยาลัย (เล่มสีน้ำเงิน) <br>สำหรับฐานข้อมูลพระไตรปิฎกได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ <a href="http://etipitaka.com/" target="_blank" rel="noopener">http://etipitaka.com/</a> ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0
                    <br><strong>หัวข้อธรรม -></strong> เป็นหัวข้อธรรมที่รวบรวมโดยคณะวัดสามแยก <a href="http://www.samyaek.com" target="_blank" rel="noopener">http://www.samyaek.com</a>
                    <br><strong>พจนานุกรม ฉบับประมวลศัพท์ -></strong> รวบรวมโดย พระพรหมคุณาภรณ์ (ป.อ. ปยุตฺโต) ฐานข้อมูลได้มาจาก เว็บไซต์ <a href="http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995" target="_blank" rel="noopener">http://www.mahamodo.com/downloads/programsdetail.aspx?id=999995</a>
                    <br><strong>พจนานุกรม ไทย-บาลี -></strong> ฐานข้อมูลได้มาจากโปรแกรม E-Tipitaka เว็บไซต์ <a href="http://etipitaka.com/" target="_blank" rel="noopener">http://etipitaka.com/</a> ซึ่งอนุญาตแจกจ่ายได้ ฟรี ภายใต้สัญญา Apache License, Version 2.0
                    <br><strong>คำที่น่าจะพิมพ์ผิด (พิมพ์ตก, พิมพ์หล่น) -></strong> ดำเนินการตรวจสอบและแจ้งโดยกลุ่ม ตรวจสอบคำที่น่าจะผิด (พิมพ์ตก, พิมพ์หล่น) และแจ้งคำที่ถูก เฉพาะคำที่เป็นภาษาไทย <i class="fa fa-facebook"></i><a href="https://www.facebook.com/groups/719264214834970/" target="_blank" rel="noopener"> Facebook Tripitaka91</a> และขณะนี้ยังไม่ได้มีการแก้ไขไฟล์ต้นฉบับแต่อย่างใด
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
                            <li><a href="https://www.facebook.com/groups/719264214834970/" class="btn-social btn-outline" target="_blank" rel="noopener"><i class="fa fa-fw fa-facebook"></i></a></li>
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
                $topicStrip.find('.topic-cover-item').removeClass('active');
            }

            $topicStrip.on('click', '.topic-cover-item', function () {
                var $btn = $(this);
                var wasActive = $btn.hasClass('active');
                $topicStrip.find('.topic-cover-item').removeClass('active');
                $topicMenuWrap.find('.topic-menu-list').hide();

                if (wasActive) {
                    closeTopicMenu();
                    return;
                }

                $btn.addClass('active');
                var $panel = $('#' + $btn.data('target'));
                $panel.show();
                $topicMenuTitle.text($panel.data('title') || '');
                $topicMenuWrap.stop(true, true).slideDown(150, function () {
                    $topicMenuWrap[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            });

            $('#topicMenuClose').on('click', closeTopicMenu);

            // เมนูหมวดปิฎก: คลิกแล้วเปิดแผงการ์ดปกของหมวดนั้น คลิกซ้ำหรือกดปิดเพื่อย่อ
            var $pitakaMenu = $('#pitakaMenu');
            var $pitakaPanelWrap = $('#pitakaPanelWrap');

            function closePitakaPanel() {
                $pitakaPanelWrap.stop(true, true).slideUp(150);
                $pitakaMenu.find('.pitaka-menu-item').removeClass('active');
            }

            $pitakaMenu.on('click', '.pitaka-menu-item', function () {
                var $btn = $(this);
                var wasActive = $btn.hasClass('active');
                $pitakaMenu.find('.pitaka-menu-item').removeClass('active');
                $pitakaPanelWrap.find('.pitaka-panel').hide();

                if (wasActive) {
                    closePitakaPanel();
                    return;
                }

                $btn.addClass('active');
                var $panel = $('#' + $btn.data('target'));
                $panel.show();
                $panel.find('.book-strip').scrollTop(0);
                $('#pitakaPanelTitle').text($panel.data('title') || '');
                $pitakaPanelWrap.stop(true, true).slideDown(150, function () {
                    $pitakaPanelWrap[0].scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                });
            });

            $('#pitakaPanelClose').on('click', closePitakaPanel);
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
