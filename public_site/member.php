<?php
require_once 'workspace/member_session.php';

$speechSectionRequested = ($_GET['section'] ?? '') === 'speech';
if ($speechSectionRequested && !member_logged_in()) $_SESSION['member_speech_return'] = true;

$disputeTarget = null;
$position = [];
foreach (['book', 'page', 'line'] as $part) {
    $position[$part] = filter_var($_GET['dispute_' . $part] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
}
$pageSub = $_GET['dispute_page_sub'] ?? '';
if (!in_array(false, $position, true) && is_string($pageSub) && preg_match('/^[ก-ฮ]?$/uD', $pageSub) === 1) {
    $disputeTarget = $position + ['pageSub' => $pageSub, 'proposal' => ($_GET['proposal'] ?? '') === '1'];
    if (!member_logged_in()) {
        $_SESSION['member_dispute_target'] = $disputeTarget;
    }
}
member_require_login();
if (isset($_SESSION['editorial_return'])) {
    $editorialReturn = $_SESSION['editorial_return'];
    unset($_SESSION['editorial_return']);
    header('Location: ' . $editorialReturn);
    exit;
}
if ($speechSectionRequested || !empty($_SESSION['member_speech_return'])) {
    unset($_SESSION['member_speech_return']);
    header('Location: member#member-speech');
    exit;
}
$disputeTarget ??= $_SESSION['member_dispute_target'] ?? null;
unset($_SESSION['member_dispute_target']);
require_once 'workspace/db_connect.php';

$db = new Database();
$conn = $db->getConnection();

$me = member_current();
$memberName = (string) ($me['name'] ?? $me['username'] ?? '');
$csrfToken = member_csrf_token();
$isAdmin = member_is_admin($conn);
require_once __DIR__ . '/workspace/user_permissions.php';
// สิทธิ์ลงคะแนนยืนยัน ใช้ซ่อนปุ่มเท่านั้น member_api.php ตรวจซ้ำทุกครั้ง
$memberPerms = tri91_user_permissions($conn, (string) ($me['username'] ?? ''));
require_once __DIR__.'/workspace/review_flag.php';
$communityEnabled = review_enabled($conn);

// บัญชีที่ผูก Google ไว้ไม่เคยมีรหัสผ่านจริงให้กรอก (ดู google_auth.php) —
// ไม่แสดงช่องกรอกรหัสผ่านตอนลบบัญชีสำหรับบัญชีกลุ่มนี้ ตรวจสอบสดจากฐานข้อมูล
// เสมอ (คิวรีเดียว คอลัมน์เดียว ต้นทุนต่ำมาก) ไม่ใช้ค่าจาก session ที่ cache
// ไว้ตั้งแต่ตอน login เพียงอย่างเดียว เพราะ session เก่าก่อนมีการ cache ค่านี้
// จะไม่มีคีย์นี้เลย ทำให้บัญชี Google ล้วนที่ login ไว้นานแล้วเจอช่องขอ
// รหัสผ่านที่ไม่มีจริงให้กรอก ทั้งที่ backend (member_api.php) เองก็เช็คสด
// จากฐานข้อมูลอยู่แล้วและจะปล่อยผ่านได้โดยไม่ต้องใช้รหัสผ่าน
$stmtGoogleSub = $conn->prepare('SELECT google_sub FROM users WHERE username = :username LIMIT 1');
$stmtGoogleSub->bindValue(':username', $me['username'] ?? '', PDO::PARAM_STR);
$stmtGoogleSub->execute();
$needsPasswordToDelete = empty($stmtGoogleSub->fetchColumn());
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>หน้าสมาชิก - Tripitaka91</title>
    <link rel="shortcut icon" href="favicon.png">
    <link href="tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet">
    <link href="/web_assets/css/web-member.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-member.css') ?>" rel="stylesheet">
</head>
<body class="member-page">
<a class="sr-only sr-only-focusable member-skip" href="#member-main">ข้ามไปยังเนื้อหา</a>
<header class="member-header">
    <div class="brand-group">
        <button id="menu-toggle" aria-controls="member-sidebar" aria-expanded="false" aria-label="เมนูสมาชิก"><i class="fa fa-bars" aria-hidden="true"></i></button>
        <a class="member-brand" href="/"><i class="fa fa-book" aria-hidden="true"></i> Tripitaka91</a>
    </div>
    <div class="menu-search">
        <i class="fa fa-search" aria-hidden="true"></i>
        <input type="search" id="menu-query" aria-label="ค้นหาเมนูสมาชิก" placeholder="ค้นหาเมนูสมาชิก..." autocomplete="off" aria-controls="menu-results">
        <kbd>Ctrl K</kbd>
        <div id="menu-results" hidden></div>
    </div>
    <nav class="member-account-nav" aria-label="เมนูบัญชี">
        <?php if ($isAdmin): ?>
            <a href="console"><i class="fa fa-shield" aria-hidden="true"></i> ผู้ดูแลระบบ</a>
        <?php endif; ?>
        <a href="logout"><i class="fa fa-sign-out" aria-hidden="true"></i> ออกจากระบบ</a>
    </nav>
</header>
<aside id="member-sidebar">
    <nav id="member-tabs" aria-label="เมนูสมาชิก">
        <a href="#member-home"><i class="fa fa-home" aria-hidden="true"></i>ภาพรวม</a>
        <small>รายการที่แจ้ง</small>
        <a href="#member-reports"><i class="fa fa-pencil" aria-hidden="true"></i>รายการของฉัน</a>
        <a href="#member-disputes"><i class="fa fa-undo" aria-hidden="true"></i>ข้อโต้แย้ง</a>
        <a href="#member-speech"><i class="fa fa-volume-up" aria-hidden="true"></i>คำอ่านผิด</a>
        <small>ร่วมตรวจทาน</small>
        <a href="#member-proposal-queue"><i class="fa fa-list-alt" aria-hidden="true"></i>คำแจ้งรอเสนอคำแก้</a>
        <a href="#member-confirm"><i class="fa fa-check-square-o" aria-hidden="true"></i>รอยืนยัน</a>
        <a href="#member-applied"><i class="fa fa-check-circle-o" aria-hidden="true"></i>แก้ไขแล้วของทุกคน</a>
        <?php if ($communityEnabled): ?><a href="#member-community"><i class="fa fa-history" aria-hidden="true"></i>ประวัติและอภิปราย</a><?php endif; ?>
        <a href="#member-review"><i class="fa fa-search" aria-hidden="true"></i>ช่วยตรวจสอบ</a>
        <small>บัญชี</small>
        <a href="#member-account"><i class="fa fa-cog" aria-hidden="true"></i>ตั้งค่าบัญชี</a>
    </nav>
    <a class="member-profile" href="#member-account">
        <span class="avatar-circle" aria-hidden="true"><?= htmlspecialchars(mb_substr($memberName, 0, 1, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        <span><strong><?= htmlspecialchars($memberName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><small><?= $isAdmin ? 'ผู้ดูแลระบบ' : 'สมาชิก Tripitaka91' ?></small></span>
        <i class="fa fa-angle-right" aria-hidden="true"></i>
    </a>
</aside>
<main id="member-main" tabindex="-1">
    <section id="member-home" aria-labelledby="home-title">
        <div class="member-hero">
            <h1 id="home-title">สวัสดี <?= htmlspecialchars($memberName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1>
            <div>
                <a href="/"><i class="fa fa-book" aria-hidden="true"></i> อ่านพระไตรปิฎก</a>
                <a href="#member-confirm"><i class="fa fa-check" aria-hidden="true"></i> ช่วยยืนยันคำ</a>
            </div>
        </div>
        <div class="member-stats" id="my-summary-cards">
            <a class="stat-card total" href="#member-reports">
                <span class="stat-label">รายการที่ฉันแจ้งทั้งหมด <i class="fa fa-flag" aria-hidden="true"></i></span>
                <strong class="stat-value" id="stat-total">–</strong>
                <span class="stat-link">ดูรายการ <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
            <a class="stat-card pending" href="#member-reports">
                <span class="stat-label">รอดำเนินการ <i class="fa fa-clock-o" aria-hidden="true"></i></span>
                <strong class="stat-value" id="stat-pending">–</strong>
                <span class="stat-link">ติดตามผล <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
            <a class="stat-card confirmed" href="#member-reports">
                <span class="stat-label">ยืนยัน/แก้ไขแล้ว <i class="fa fa-check-circle-o" aria-hidden="true"></i></span>
                <strong class="stat-value" id="stat-confirmed">–</strong>
                <span class="stat-link">ดูรายละเอียด <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
            <a class="stat-card disputes" href="#member-disputes">
                <span class="stat-label">ข้อโต้แย้งที่รอตรวจสอบ <i class="fa fa-comments-o" aria-hidden="true"></i></span>
                <strong class="stat-value" id="stat-disputes">–</strong>
                <span class="stat-link">ดูข้อโต้แย้ง <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
        </div>
        <div class="dashboard-heading">
            <h2>เครื่องมือสมาชิก</h2>
            <a href="#member-review">ช่วยตรวจสอบรายการ <i class="fa fa-angle-right" aria-hidden="true"></i></a>
        </div>
        <div class="member-grid">
            <a href="#member-reports">
                <svg viewBox="0 0 64 64" aria-hidden="true"><path fill="white" d="M13 13q10-4 19 3 9-7 19-3v35q-10-4-19 3-9-7-19-3z"/><path d="M32 16v35M8 18v35q14-2 24 3 10-5 24-3V18M18 22l8 2m-8 5 8 2m12-7 8-2m-8 9 8-2"/></svg>
                <strong>รายการของฉัน</strong>
                <span><small>คำผิดและคำถูก</small><small>ติดตามสถานะ</small></span>
            </a>
            <a href="#member-confirm">
                <svg viewBox="0 0 64 64" aria-hidden="true"><g transform="rotate(-12 32 32)"><rect x="14" y="11" width="35" height="45" rx="5" fill="white"/><rect x="23" y="7" width="17" height="9" rx="3" fill="#f6bca0"/><path d="M22 26h18M22 33h12M22 40h7"/></g><circle cx="46" cy="44" r="12" fill="#f39a70"/><path stroke="white" stroke-width="3" d="m40 44 4 4 8-9"/></svg>
                <strong>รอยืนยัน</strong>
                <span><small>ตรวจคำแก้ไข</small><small>ยืนยันหลายรายการ</small></span>
            </a>
            <a href="#member-review">
                <svg viewBox="0 0 64 64" aria-hidden="true"><circle cx="27" cy="26" r="18" fill="white"/><path d="M40 39l4 4m-3 3 5-5 11 11-5 5zM18 22h18M18 29h12"/><path stroke="white" stroke-width="3" d="M51 8v10m-5-5h10M12 44v10m-5-5h10"/></svg>
                <strong>ช่วยตรวจสอบ</strong>
                <span><small>อ่านบริบท</small><small>เสนอคำแก้ไข</small></span>
            </a>
            <a href="#member-speech">
                <svg viewBox="0 0 64 64" aria-hidden="true"><path fill="white" d="M9 25h10l14-13v40L19 39H9z"/><path d="M19 25v14m21-16q9 9 0 18m6-24q15 15 0 30m6-36q21 21 0 42"/><path stroke="white" d="M9 9v10m-5-5h10"/></svg>
                <strong>คำอ่านผิด</strong>
                <span><small>แจ้งคำอ่าน</small><small>ติดตามผล</small></span>
            </a>
        </div>
        <h2>ภาพรวมทั้งระบบ</h2>
        <div class="member-grid" id="system-summary" role="status">กำลังโหลดภาพรวมระบบ...</div>
    </section>

    <section class="panel-member" id="member-reports" aria-labelledby="member-reports-title">
        <h2 class="section-title" id="member-reports-title"><span class="icon-chip"><i class="fa fa-pencil" aria-hidden="true"></i></span> รายการคำผิด-คำถูกที่ฉันแจ้ง</h2>

        <ul class="nav nav-tabs" id="status-tabs">
            <li class="active" data-status="all"><a href="#">ทั้งหมด</a></li>
            <li data-status="pending"><a href="#">คำที่มีปัญหา (รอดำเนินการ)</a></li>
            <li data-status="confirmed"><a href="#">คำที่ยืนยันแล้ว</a></li>
        </ul>

        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-reports-title">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>เล่ม/หน้า/บรรทัด</th>
                        <th>คำผิด</th>
                        <th>คำถูก</th>
                        <th>ความเห็น</th>
                        <th>วันที่แจ้ง</th>
                        <th>สถานะ</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody id="my-list-body">
                    <tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>

        <div class="pager-row" id="my-list-pager"></div>
    </section>

    <?php if ($communityEnabled): ?>
    <section class="panel-member" id="member-community" aria-labelledby="community-title" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <h2 class="section-title tone-review" id="community-title"><span class="icon-chip"><i class="fa fa-history" aria-hidden="true"></i></span>ประวัติและการตรวจชำระร่วมกัน</h2>
        <div id="review-community"></div>
    </section>
    <script defer src="/web_assets/js/review-community.js?v=<?= filemtime(__DIR__ . '/web_assets/js/review-community.js') ?>"></script>
    <?php endif; ?>
    <section class="panel-member" id="member-applied" aria-labelledby="member-applied-title">
        <h2 class="section-title tone-review" id="member-applied-title"><span class="icon-chip"><i class="fa fa-check-circle-o" aria-hidden="true"></i></span> รายการแก้ไขแล้วของทุกคน</h2>
        <form id="applied-list-filter" class="applied-list-filter" aria-label="กรองรายการแก้ไขแล้ว">
            <label>เล่ม <input name="book" class="form-control" inputmode="numeric" maxlength="3" placeholder="1–91"></label>
            <label>หน้า <input name="book_page" class="form-control" maxlength="10" placeholder="เช่น 177 หรือ 177ข"></label>
            <label>บรรทัด <input name="line" class="form-control" inputmode="numeric" maxlength="9"></label>
            <label>ชื่อผู้แจ้ง <input name="reporter" class="form-control" type="search" maxlength="150"></label>
            <label>คำหรือข้อความ <input name="query" class="form-control" type="search" maxlength="150" placeholder="ค้นในตัวบทหรือคำแจ้ง"></label>
            <div class="applied-list-filter-actions">
                <button type="submit" class="btn btn-primary">กรองรายการ</button>
                <button type="reset" class="btn btn-default" id="applied-list-reset">ล้างตัวกรอง</button>
            </div>
        </form>
        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-applied-title">
            <table class="table table-striped">
                <thead><tr><th>เล่ม/หน้า/บรรทัด</th><th>ข้อความก่อนแก้</th><th>ข้อความหลังแก้</th><th>ผู้แจ้ง</th><th>วันที่นำคำแก้ขึ้นใช้</th><th>การดำเนินการ</th></tr></thead>
                <tbody id="applied-list-body"><tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr></tbody>
            </table>
        </div>
        <div class="pager-row" id="applied-list-pager"></div>
    </section>

    <section class="panel-member" id="member-proposal-queue" aria-labelledby="member-proposal-queue-title">
        <h2 class="section-title tone-review" id="member-proposal-queue-title" tabindex="-1"><span class="icon-chip"><i class="fa fa-list-alt" aria-hidden="true"></i></span> คำแจ้งรอเสนอคำแก้</h2>
        <form id="proposal-queue-filter" class="applied-list-filter" aria-label="กรองคำแจ้งรอเสนอคำแก้">
            <label>เล่ม <input name="book" class="form-control" inputmode="numeric" maxlength="3" placeholder="1–91"></label>
            <label>หน้า <input name="book_page" class="form-control" maxlength="10" placeholder="เช่น 177 หรือ 177ข"></label>
            <label>บรรทัด <input name="line" class="form-control" inputmode="numeric" maxlength="9"></label>
            <label>ชื่อผู้แจ้ง <input name="reporter" class="form-control" type="search" maxlength="150"></label>
            <label>คำหรือหมายเหตุ <input name="query" class="form-control" type="search" maxlength="150"></label>
            <div class="applied-list-filter-actions">
                <button type="submit" class="btn btn-primary">กรองรายการ</button>
                <button type="reset" class="btn btn-default">ล้างตัวกรอง</button>
            </div>
        </form>
        <p id="proposal-queue-feedback" class="text-success" role="status" hidden></p>
        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-proposal-queue-title">
            <table class="table table-striped">
                <thead id="proposal-queue-head">
                    <tr>
                        <th scope="col"><button type="button" class="proposal-queue-sort" data-sort="position">เล่ม/หน้า/บรรทัด <span aria-hidden="true">↕</span></button></th>
                        <th scope="col"><button type="button" class="proposal-queue-sort" data-sort="incorrect">คำที่แจ้งว่าผิด <span aria-hidden="true">↕</span></button></th>
                        <th scope="col"><button type="button" class="proposal-queue-sort" data-sort="correct">คำที่เสนอว่าถูก <span aria-hidden="true">↕</span></button></th>
                        <th scope="col"><button type="button" class="proposal-queue-sort" data-sort="reporters">ผู้แจ้ง <span aria-hidden="true">↕</span></button></th>
                        <th scope="col" aria-sort="descending"><button type="button" class="proposal-queue-sort" data-sort="reported_at">คำแจ้งล่าสุด <span aria-hidden="true">↓</span></button></th>
                        <th scope="col"><button type="button" class="proposal-queue-sort" data-sort="has_proposal">ข้อเสนอเต็มบรรทัด <span aria-hidden="true">↕</span></button></th>
                    </tr>
                </thead>
                <tbody id="proposal-queue-body"></tbody>
            </table>
        </div>
        <div class="pager-row" id="proposal-queue-pager"></div>
    </section>

    <section class="panel-member" id="member-confirm" aria-labelledby="member-confirm-title">
        <h2 class="section-title" id="member-confirm-title"><span class="icon-chip"><i class="fa fa-check-square-o" aria-hidden="true"></i></span> ยืนยันคำผิด-คำถูกที่ผู้อื่นแจ้ง</h2>
        <p class="section-description">
            รายการเหล่านี้ระบบจับคู่คำผิด-คำถูกกับเนื้อหาปัจจุบันได้ชัดเจนแล้ว
            แค่รอสมาชิกคนอื่นช่วยยืนยันว่าถูกต้องจริงก่อนผู้ดูแลระบบจะนำไปใช้งาน
            (ไม่สามารถยืนยันรายการที่คุณแจ้งเองได้)
        </p>
        <?php if (!$memberPerms['logedit']): ?>
        <p class="alert alert-info">การยืนยันคำผิด-คำถูกต้องได้รับสิทธิ์จากผู้ดูแลระบบก่อน คุณดูรายการได้ แต่ยังกดยืนยันไม่ได้</p>
        <?php endif; ?>

        <div class="pending-confirm-toolbar"<?= $memberPerms['logedit'] ? '' : ' hidden' ?>>
            <label class="pending-confirm-selectall">
                <input type="checkbox" id="pending-confirm-select-all"> เลือกทั้งหมดในหน้านี้
            </label>
            <button class="btn btn-primary btn-sm" id="pending-confirm-bulk-btn" disabled>
                <i class="fa fa-check"></i> ยืนยันที่เลือก (<span id="pending-confirm-selected-count">0</span>)
            </button>
        </div>

        <p id="pending-confirm-feedback" role="status" aria-live="polite" hidden></p>
        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-confirm-title">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th><span class="sr-only">เลือก</span></th>
                        <th>เล่ม/หน้า/บรรทัด</th>
                        <th>เนื้อหาปัจจุบัน</th>
                        <th>ข้อความที่เสนอแก้</th>
                        <th>จำนวนยืนยัน</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody id="pending-confirm-body">
                    <tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>

        <div class="pager-row" id="pending-confirm-pager"></div>
    </section>

    <section class="panel-member" id="member-review" aria-labelledby="member-review-title">
        <h2 class="section-title tone-review" id="member-review-title"><span class="icon-chip"><i class="fa fa-search" aria-hidden="true"></i></span> ช่วยตรวจสอบรายการที่ต้องใช้คนตัดสิน</h2>

        <p class="section-description">
            ระบบลองจับคู่คำผิด-คำถูกที่มีผู้แจ้งไว้กับเนื้อหาปัจจุบันโดยอัตโนมัติไม่ได้
            รายการด้านล่างนี้ต้องให้สมาชิกช่วยพิจารณา
        </p>

        <ul class="nav nav-tabs" id="review-bucket-tabs">
            <li class="active" data-bucket=""><a href="#">ทั้งหมด</a></li>
            <li data-bucket="conflict"><a href="#">ข้อเสนอขัดแย้งกัน</a></li>
            <li data-bucket="ambiguous_occurrence"><a href="#">คำซ้ำในบรรทัด</a></li>
            <li data-bucket="manual_fulltext_changed"><a href="#">ข้อความเปลี่ยนไปแล้ว</a></li>
            <li data-bucket="no_match,noop_or_empty,line_not_found"><a href="#">ไม่พบ/ไม่ตรง</a></li>
        </ul>

        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-review-title">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>เล่ม/หน้า/บรรทัด</th>
                        <th>สถานะ</th>
                        <th>รายละเอียด</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody id="review-list-body">
                    <tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>

        <div class="pager-row" id="review-list-pager"></div>
    </section>

    <section class="panel-member" id="member-disputes" aria-labelledby="member-disputes-title">
        <h2 class="section-title tone-review" id="member-disputes-title"><span class="icon-chip"><i class="fa fa-undo" aria-hidden="true"></i></span> ข้อโต้แย้งที่ฉันแจ้งไว้ (แจ้งคืนการแก้ไข)</h2>
        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-disputes-title">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>เล่ม/หน้า/บรรทัด</th>
                        <th>ความเห็นของฉัน</th>
                        <th>วันที่แจ้ง</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>
                <tbody id="my-disputes-body">
                    <tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>
        <div class="pager-row" id="my-disputes-pager"></div>
    </section>

    <section class="panel-member" id="member-speech" aria-labelledby="member-speech-title">
        <div class="member-section-header">
            <h2 class="section-title tone-sound" id="member-speech-title"><span class="icon-chip"><i class="fa fa-volume-up" aria-hidden="true"></i></span> แจ้งการอ่านออกเสียง (คำอ่านผิด)</h2>
            <button class="btn btn-primary" id="speech-add-btn">
                <i class="fa fa-plus" aria-hidden="true"></i> แจ้งคำอ่านผิด
            </button>
        </div>

        <section id="speech-community" class="well" data-can-confirm="<?= $memberPerms['voice'] ? '1' : '0' ?>" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <h3>ตรวจคำอ่านของทุกคน</h3>
            <form id="speech-community-filter" class="applied-list-filter" aria-label="กรองรายการแจ้งคำอ่าน">
                <label>สถานะ
                    <select name="status" id="speech-community-state" class="form-control">
                        <option value="pending">รอตรวจและยืนยัน</option><option value="applied">นำไปใช้แล้ว</option><option value="all">ทุกสถานะ</option>
                    </select>
                </label>
                <label>เล่มที่พบคำ <input name="book" class="form-control" inputmode="numeric" maxlength="3" placeholder="1–91"></label>
                <label>หน้าที่พบคำ <input name="book_page" class="form-control" maxlength="10" placeholder="เช่น 177 หรือ 177ข"></label>
                <label>บรรทัดที่พบคำ <input name="line" class="form-control" inputmode="numeric" maxlength="9"></label>
                <label>ชื่อผู้แจ้ง <input name="reporter" class="form-control" type="search" maxlength="150"></label>
                <label>คำหรือข้อความ <input name="query" class="form-control" type="search" maxlength="150" placeholder="ค้นคำต้นฉบับ คำอ่าน หรือหมายเหตุ"></label>
                <div class="applied-list-filter-actions">
                    <button class="btn btn-primary" type="submit">กรองรายการ</button>
                    <button class="btn btn-default" type="reset">ล้างตัวกรอง</button>
                </div>
            </form>
            <p id="speech-community-status" role="status" aria-live="polite"></p>
            <audio id="speech-community-audio" controls hidden></audio>
            <div class="table-scroll"><table class="table table-striped">
                <thead><tr><th>คำต้นฉบับ</th><th>คำอ่าน</th><th>ผู้แจ้ง</th><th>หมายเหตุ</th><th>การตรวจ</th></tr></thead>
                <tbody id="speech-community-rows"></tbody>
            </table></div>
            <div class="pager-row" id="speech-community-pager"></div>
            <dialog id="speech-community-dispute" aria-labelledby="speech-community-dispute-title">
                <form id="speech-community-dispute-form">
                    <h3 id="speech-community-dispute-title">แจ้งข้อโต้แย้งคำอ่าน</h3>
                    <p id="speech-community-dispute-word"></p>
                    <label for="speech-community-reason">เหตุผล</label>
                    <textarea id="speech-community-reason" class="form-control" rows="4" required maxlength="2000"></textarea>
                    <p id="speech-community-dispute-status" role="status"></p>
                    <button type="button" class="btn btn-default" id="speech-community-cancel">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary" id="speech-community-submit">ส่งข้อโต้แย้ง</button>
                </form>
            </dialog>
        </section>

        <div class="member-stats speech-stats">
            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true"><i class="fa fa-flag"></i></span>
                <span class="stat-label">คำที่ฉันแจ้งทั้งหมด</span>
                <strong class="stat-value" id="speech-stat-total">–</strong>
            </div>
            <div class="stat-card pending">
                <span class="stat-icon" aria-hidden="true"><i class="fa fa-clock-o"></i></span>
                <span class="stat-label">รอดำเนินการ</span>
                <strong class="stat-value" id="speech-stat-pending">–</strong>
            </div>
            <div class="stat-card confirmed">
                <span class="stat-icon" aria-hidden="true"><i class="fa fa-check-circle"></i></span>
                <span class="stat-label">ยืนยัน/แก้ไขแล้ว</span>
                <strong class="stat-value" id="speech-stat-confirmed">–</strong>
            </div>
        </div>

        <p class="system-summary" id="speech-system-summary" role="status">กำลังโหลดภาพรวมระบบ...</p>
        <p id="speech-feedback" role="status" aria-live="polite"></p>

        <ul class="nav nav-tabs" id="speech-status-tabs">
            <li class="active" data-status="all"><a href="#">ทั้งหมด</a></li>
            <li data-status="pending"><a href="#">รอตรวจและยืนยัน</a></li>
            <li data-status="confirmed"><a href="#">นำไปใช้แล้ว</a></li>
        </ul>

        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-speech-title">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>คำต้นฉบับ</th>
                        <th>คำอ่านที่แจ้ง</th>
                        <th>หมายเหตุ</th>
                        <th>จำนวนยืนยัน</th>
                        <th>วันที่แจ้ง/แก้ไข</th>
                        <th>สถานะ</th>
                        <th>การดำเนินการ</th>
                    </tr>
                </thead>
                <tbody id="speech-list-body">
                    <tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>

        <div class="pager-row" id="speech-list-pager"></div>
    </section>

    <section class="panel-member" id="member-account" aria-labelledby="member-account-title">
        <h2 class="section-title" id="member-account-title"><span class="icon-chip"><i class="fa fa-cog" aria-hidden="true"></i></span> ตั้งค่าบัญชี</h2>

        <?php if (!$needsPasswordToDelete): ?>
            <p>หากเข้าสู่ระบบด้วย Google อย่างเดียว จัดการรหัสผ่านได้ที่ <a href="https://myaccount.google.com/security" target="_blank" rel="noopener noreferrer">บัญชี Google</a></p>
            <details>
                <summary>เปลี่ยนรหัสผ่าน Tripitaka91 ที่ใช้อยู่</summary>
        <?php else: ?>
            <h3>เปลี่ยนรหัสผ่าน Tripitaka91</h3>
        <?php endif; ?>
            <form id="change-password-form" class="member-password-form" method="post" action="workspace/member_api.php">
                <input type="hidden" name="action" value="change_password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <div class="form-group">
                    <label for="change-password-current">รหัสผ่านเดิม</label>
                    <input id="change-password-current" name="current_password" type="password" class="form-control" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label for="change-password-new">รหัสผ่านใหม่</label>
                    <input id="change-password-new" name="new_password" type="password" class="form-control" autocomplete="new-password" minlength="6" maxlength="72" aria-describedby="change-password-help" required>
                    <p class="help-block" id="change-password-help">อย่างน้อย 6 ตัวอักษร และไม่เกิน 72 ไบต์</p>
                </div>
                <div class="form-group">
                    <label for="change-password-confirm">ยืนยันรหัสผ่านใหม่</label>
                    <input id="change-password-confirm" name="confirm_password" type="password" class="form-control" autocomplete="new-password" required>
                </div>
                <button type="submit" class="btn btn-primary">บันทึกรหัสผ่านใหม่</button>
                <p id="change-password-status" role="status" class="help-block"></p>
            </form>
        <?php if (!$needsPasswordToDelete): ?>
            </details>
        <?php endif; ?>

        <section class="member-account-delete" aria-labelledby="member-delete-title">
            <h3 id="member-delete-title">ลบบัญชีผู้ใช้งาน</h3>
            <p class="section-description">
                การลบบัญชีจะลบข้อมูลส่วนตัวของคุณออกจากระบบอย่างถาวรและไม่สามารถกู้คืนได้
                ส่วนคำผิด-คำถูก/คำอ่านผิดที่คุณเคยแจ้งไว้จะยังแสดงอยู่เพื่อประโยชน์ของระบบ
                แต่จะเปลี่ยนชื่อผู้แจ้งเป็น "บัญชีที่ถูกลบ" แทนชื่อของคุณ
            </p>
            <button type="button" class="btn btn-outline-danger" id="delete-account-btn">
                <i class="fa fa-user-times"></i> ลบบัญชีผู้ใช้งาน
            </button>
        </section>
    </section>
</main>

<div class="modal fade" id="lineProposalModal" tabindex="-1" role="dialog" aria-labelledby="line-proposal-modal-title">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="ปิด">&times;</button>
                <h2 class="modal-title" id="line-proposal-modal-title">ตรวจและเสนอคำแก้</h2>
            </div>
            <div class="modal-body">
                <p id="line-proposal-position"></p>
                <p id="line-proposal-status" role="status" aria-live="polite"></p>
                <form id="line-proposal-form" hidden>
                    <div class="form-group">
                        <strong>คำแจ้งของสมาชิก</strong>
                        <ul id="line-proposal-reports"></ul>
                        <div class="pager-row" id="line-proposal-reports-pager"></div>
                        <ul id="line-proposal-existing"></ul>
                        <div class="pager-row" id="line-proposal-existing-pager"></div>
                    </div>
                    <div class="row">
                        <div class="col-sm-6 form-group">
                            <label for="line-proposal-current">ข้อความปัจจุบัน</label>
                            <textarea id="line-proposal-current" class="form-control" rows="4" readonly></textarea>
                        </div>
                        <div class="col-sm-6 form-group">
                            <label for="line-proposal-text">ข้อความที่เสนอแก้เต็มบรรทัด</label>
                            <textarea id="line-proposal-text" class="form-control" rows="4" maxlength="150" required aria-describedby="line-proposal-help"></textarea>
                        </div>
                    </div>
                    <p id="line-proposal-help" class="help-block">ส่งไว้รอตรวจยืนยัน หากเปลี่ยนคำเสนอเดิม ระบบจะเริ่มนับการยืนยันใหม่จากผู้เสนอครั้งนี้</p>
                </form>
                <div class="line-proposal-actions">
                    <button type="submit" form="line-proposal-form" class="btn btn-primary" id="line-proposal-submit">ส่งข้อเสนอ</button>
                    <button type="button" class="btn btn-default" id="line-proposal-reload">โหลดข้อมูลล่าสุด</button>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: แจ้งคำอ่านผิด (speech report) -->
<div class="modal fade" id="speechModal" tabindex="-1" role="dialog" aria-labelledby="speech-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="ปิด">&times;</button>
                <h2 class="modal-title" id="speech-modal-title">แจ้งคำอ่านผิด</h2>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="speech-words">คำต้นฉบับ</label>
                    <input type="text" class="form-control" id="speech-words" placeholder="เช่น สังฆราช">
                </div>
                <div class="form-group">
                    <label for="speech-words-speak">คำอ่านที่ถูกต้อง</label>
                    <input type="text" class="form-control" id="speech-words-speak" maxlength="255" placeholder="เช่น สัง-คะ-ราด">
                </div>
                <div class="form-group">
                    <label for="speech-comments">หมายเหตุ (ถ้ามี)</label>
                    <textarea class="form-control" id="speech-comments" rows="2" maxlength="250"></textarea>
                </div>
                <p class="help-block">คำอ่านที่บันทึกจะรอให้สมาชิกตรวจและยืนยัน</p>
                <div class="alert alert-danger" id="speech-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="speech-submit">บันทึก</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: เสนอข้อความที่ถูกต้องทั้งบรรทัด (review_propose) -->
<div class="modal fade" id="reviewProposeModal" tabindex="-1" role="dialog" aria-labelledby="review-propose-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="ปิด">&times;</button>
                <h2 class="modal-title" id="review-propose-modal-title">เสนอข้อความที่ถูกต้องทั้งบรรทัด</h2>
            </div>
            <div class="modal-body">
                <p>เล่ม <span id="review-propose-book"></span> หน้า <span id="review-propose-page"></span>
                   บรรทัด <span id="review-propose-line"></span></p>
                <div class="form-group">
                    <label for="review-propose-text">ข้อความที่ถูกต้องทั้งบรรทัด</label>
                    <textarea class="form-control" id="review-propose-text" rows="4"></textarea>
                </div>
                <div class="alert alert-danger" id="review-propose-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="review-propose-submit">บันทึก</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: แจ้งคืนการแก้ไข (dispute) -->
<div class="modal fade" id="disputeModal" tabindex="-1" role="dialog" aria-labelledby="dispute-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="ปิด">&times;</button>
                <h2 class="modal-title" id="dispute-modal-title">แจ้งคืนการแก้ไข</h2>
            </div>
            <div class="modal-body">
                <p>แจ้งว่าการแก้ไขของรายการนี้ไม่ถูกต้อง เล่ม <span id="dispute-book"></span>
                   หน้า <span id="dispute-page"></span> บรรทัด <span id="dispute-line"></span></p>
                <div class="form-group">
                    <label for="dispute-comment">เหตุผล / รายละเอียดที่ยังไม่ถูกต้อง</label>
                    <textarea class="form-control" id="dispute-comment" rows="4" placeholder="เช่น แก้ไขแล้วแต่ยังมีคำผิดอยู่ หรือแก้ไขผิดจุด"></textarea>
                </div>
                <div class="alert alert-danger" id="dispute-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-danger" id="dispute-submit">ส่งข้อโต้แย้ง</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ลบบัญชีผู้ใช้งาน -->
<div class="modal fade" id="deleteAccountModal" tabindex="-1" role="dialog" aria-labelledby="delete-account-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="ปิด">&times;</button>
                <h2 class="modal-title" id="delete-account-modal-title">ยืนยันการลบบัญชีผู้ใช้งาน</h2>
            </div>
            <div class="modal-body">
                <?php if ($needsPasswordToDelete): ?>
                    <p>การลบบัญชีเป็นการดำเนินการถาวรและไม่สามารถย้อนกลับได้ กรุณากรอกรหัสผ่านปัจจุบันของคุณเพื่อยืนยัน</p>
                    <div class="form-group">
                        <label for="delete-account-password">รหัสผ่าน</label>
                        <input type="password" class="form-control" id="delete-account-password" autocomplete="current-password">
                    </div>
                <?php else: ?>
                    <p>การลบบัญชีเป็นการดำเนินการถาวรและไม่สามารถย้อนกลับได้ บัญชีนี้เข้าสู่ระบบด้วย Google กดยืนยันด้านล่างเพื่อลบบัญชี</p>
                <?php endif; ?>
                <div class="alert alert-danger" id="delete-account-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-danger" id="delete-account-submit">ลบบัญชีถาวร</button>
            </div>
        </div>
    </div>
</div>

<script src="tri91_legacy/js/jquery.js"></script>
<script src="tri91_legacy/js/bootstrap.min.js"></script>
<script src="/web_assets/js/web-list-pager.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-list-pager.js') ?>"></script>
<script src="/web_assets/js/web-member-tabs.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-member-tabs.js') ?>" defer></script>
<script src="/web_assets/js/editorial-member.js?v=<?= filemtime(__DIR__ . '/web_assets/js/editorial-member.js') ?>" defer></script>
<script>
(function () {
    'use strict';

    var CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
    var canReturnProposal = <?= json_encode($isAdmin) ?>;
    var canConfirmText = <?= json_encode($memberPerms['logedit']) ?>;
    var initialDispute = <?= json_encode($disputeTarget, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;
    var currentStatus = 'all';
    var myListPage = 1;
    var myDisputesPage = 1;

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function statusBadge(bookSuscess) {
        return bookSuscess == 1
            ? '<span class="status-badge status-confirmed">ยืนยันแล้ว</span>'
            : '<span class="status-badge status-pending">รอดำเนินการ</span>';
    }

    function disputeStatusBadge(status) {
        status = parseInt(status, 10);
        if (status === 1) return '<span class="status-badge status-reverted">แก้ไขกลับแล้ว</span>';
        if (status === 2) return '<span class="status-badge status-rejected">ไม่อนุมัติ</span>';
        return '<span class="status-badge status-pending">รอตรวจสอบ</span>';
    }

    function bookLink(book, page, line) {
        var url = 'tripitaka91.php?book=' + encodeURIComponent(book) + '&page=' + encodeURIComponent(page) + '&line=' + encodeURIComponent(line);
        return '<a href="' + url + '" target="_blank">เล่ม ' + esc(book) + ' / หน้า ' + esc(page) + ' / บรรทัด ' + esc(line) + '</a>';
    }

    function reportPage(row) {
        return String(row.tripitaka91_page) + (row.tripitaka91_page_sub || '');
    }

    function disputeButton(row) {
        return '<button type="button" class="btn btn-xs btn-outline-danger btn-dispute" ' +
            'data-book="' + esc(row.tripitaka91_book) + '" ' +
            'data-page="' + esc(row.tripitaka91_page) + '" ' +
            'data-page-sub="' + esc(row.tripitaka91_page_sub) + '" ' +
            'data-line="' + esc(row.tripitaka91_line) + '"><i class="fa fa-undo" aria-hidden="true"></i> แจ้งคืนการแก้ไข</button>';
    }

    var appliedListPage = 1;
    var appliedLoaded = false;
    var appliedRequest = 0;
    var appliedFilters = new URLSearchParams();

    async function loadAppliedList(page) {
        var request = ++appliedRequest;
        var tbody = document.getElementById('applied-list-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';

        try {
            var params = new URLSearchParams(appliedFilters);
            params.set('action', 'applied_list');
            params.set('page', page);
            Object.entries(window.tri91ListPager.sortParams('applied-list-body')).forEach(function ([key, value]) {
                params.set(key, value);
            });
            var response = await fetch('workspace/member_api.php?' + params);
            var result = await response.json();
            if (request !== appliedRequest) return;
            if (result.error === 'invalid_filters') {
                appliedLoaded = true;
                document.getElementById('applied-list-pager').replaceChildren();
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">' + esc(result.message) + '</td></tr>';
                return;
            }
            if (!response.ok || !result.success) throw new Error();
            appliedListPage = result.page;
            appliedLoaded = true;
            window.tri91ListPager.render('applied-list-pager', result, loadAppliedList);
            tbody.innerHTML = result.data.map(function (row) {
                return '<tr><td>' + bookLink(row.tripitaka91_book, reportPage(row), row.tripitaka91_line) + '</td>' +
                    '<td>' + esc(row.detail_old ?? 'ไม่มีประวัติข้อความก่อนแก้') + '</td>' +
                    '<td>' + (row.applied_at ? '' : '<small>ตัวบทปัจจุบัน</small><br>') + esc(row.detail_new ?? '–') + '</td>' +
                    '<td>' + esc(row.users ?? '–') + '</td>' +
                    '<td>' + esc(row.applied_at ?? 'ไม่มีบันทึกวันที่') + '</td>' +
                    '<td>' + disputeButton(row) + (<?=json_encode($communityEnabled)?> ? ' <a href="/member?' + esc(new URLSearchParams({
                        book:row.tripitaka91_book, page:row.tripitaka91_page,
                        page_sub:row.tripitaka91_page_sub || '', line:row.tripitaka91_line
                    }).toString()) + '#member-community">ประวัติและอภิปราย</a>' : '') + '</td></tr>';
            }).join('') || '<tr><td colspan="6" class="text-center">ไม่พบรายการตามตัวกรอง</td></tr>';
        } catch (error) {
            if (request !== appliedRequest) return;
            appliedLoaded = false;
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ <button type="button" class="btn btn-default btn-xs" id="applied-list-retry">ลองอีกครั้ง</button></td></tr>';
            document.getElementById('applied-list-retry').onclick = function () { loadAppliedList(page); };
        }
    }

    document.getElementById('member-main').addEventListener('panelchange', function (event) {
        if (event.detail.id === 'member-applied' && !appliedLoaded) loadAppliedList(appliedListPage);
    });
    var appliedFilterForm = document.getElementById('applied-list-filter');
    appliedFilterForm.addEventListener('submit', function (event) {
        event.preventDefault();
        appliedFilters = new URLSearchParams();
        new FormData(appliedFilterForm).forEach(function (value, name) {
            if (value.trim()) appliedFilters.set(name, value.trim());
        });
        appliedListPage = 1;
        loadAppliedList(1);
    });
    appliedFilterForm.addEventListener('reset', function () {
        appliedFilters = new URLSearchParams();
        appliedListPage = 1;
        loadAppliedList(1);
    });

    var proposalQueuePage = 1;
    var proposalQueueFilters = new URLSearchParams();
    var proposalQueueForm = document.getElementById('proposal-queue-filter');
    var proposalQueueSort = 'reported_at';
    var proposalQueueDirection = 'desc';

    async function loadProposalQueue(page = 1) {
        var isCurrent = window.tri91ListPager.begin('proposal-queue-pager');
        var tbody = document.getElementById('proposal-queue-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        try {
            var params = new URLSearchParams(proposalQueueFilters);
            params.set('action', 'proposal_queue');
            params.set('page', page);
            params.set('sort', proposalQueueSort);
            params.set('direction', proposalQueueDirection);
            var response = await fetch('workspace/member_api.php?' + params);
            var result = await response.json();
            if (!isCurrent()) return;
            if (!response.ok || !result.success) {
                throw new Error(result.error === 'invalid_filters' ? result.message : '');
            }
            proposalQueuePage = result.page;
            window.tri91ListPager.render('proposal-queue-pager', result, loadProposalQueue);
            tbody.innerHTML = result.data.map(function (row) {
                var position = new URLSearchParams({
                    dispute_book: row.book,
                    dispute_page: row.book_page,
                    dispute_page_sub: row.page_sub ?? '',
                    dispute_line: row.line,
                    proposal: '1'
                });
                var entry = 'member?' + position + '#member-proposal-queue';
                return '<tr><td>' + bookLink(row.book, String(row.book_page) + (row.page_sub ?? ''), row.line) + '</td>' +
                    '<td>' + esc(row.incorrect ?? '–') + '</td>' +
                    '<td>' + esc(row.correct ?? '–') + '</td>' +
                    '<td>' + esc(row.reporters ?? '–') + '</td>' +
                    '<td>' + esc(row.reported_at ?? '–') + '</td>' +
                    '<td><small>' + (Number(row.returned_for_revision) ? 'ส่งกลับแก้ไข' : (Number(row.has_proposal) ? 'มีข้อเสนอแล้ว' : 'ยังไม่ได้ระบุ')) + '</small><br>' +
                    '<a class="btn btn-xs btn-default btn-queue-proposal" aria-haspopup="dialog" href="' + esc(entry) + '">ตรวจและเสนอคำแก้</a></td></tr>';
            }).join('') || '<tr><td colspan="6" class="text-center">ไม่พบรายการตามตัวกรอง</td></tr>';
        } catch (error) {
            if (!isCurrent()) return;
            document.getElementById('proposal-queue-pager').replaceChildren();
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">' + esc(error.message || 'โหลดข้อมูลไม่สำเร็จ') + '</td></tr>';
        }
    }

    var proposalQueueHead = document.getElementById('proposal-queue-head');
    proposalQueueHead.addEventListener('click', function (event) {
        var button = event.target.closest('button[data-sort]');
        if (!button) return;
        var sort = button.dataset.sort;
        proposalQueueDirection = sort === proposalQueueSort
            ? (proposalQueueDirection === 'asc' ? 'desc' : 'asc')
            : (sort === 'reported_at' ? 'desc' : 'asc');
        proposalQueueSort = sort;
        proposalQueueHead.querySelectorAll('button[data-sort]').forEach(function (header) {
            var column = header.closest('th');
            var active = header.dataset.sort === proposalQueueSort;
            if (active) column.setAttribute('aria-sort', proposalQueueDirection === 'asc' ? 'ascending' : 'descending');
            else column.removeAttribute('aria-sort');
            header.querySelector('span').textContent = active ? (proposalQueueDirection === 'asc' ? '↑' : '↓') : '↕';
        });
        loadProposalQueue(1);
    });

    proposalQueueForm.addEventListener('submit', function (event) {
        event.preventDefault();
        proposalQueueFilters = new URLSearchParams(new FormData(proposalQueueForm));
        loadProposalQueue();
    });
    proposalQueueForm.addEventListener('reset', function () {
        proposalQueueFilters = new URLSearchParams();
        loadProposalQueue();
    });
    document.getElementById('member-main').addEventListener('panelchange', function (event) {
        if (event.detail.id === 'member-proposal-queue') loadProposalQueue(proposalQueuePage);
    });

    var lineProposalModal = window.jQuery('#lineProposalModal');
    var proposalTrigger;
    var proposalSaving = false;

    document.getElementById('proposal-queue-body').addEventListener('click', function (event) {
        var link = event.target.closest('.btn-queue-proposal');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        var position = new URL(link.href).searchParams;
        openLineProposal({
            book: position.get('dispute_book'),
            page: position.get('dispute_page'),
            pageSub: position.get('dispute_page_sub'),
            line: position.get('dispute_line')
        }, link);
    });

    lineProposalModal.on('hide.bs.modal', function (event) {
        if (proposalSaving) event.preventDefault();
    });
    lineProposalModal.on('hidden.bs.modal', function () {
        window.tri91ListPager.begin('line-proposal-editor');
        var focusTarget = proposalTrigger && proposalTrigger.isConnected
            ? proposalTrigger
            : document.getElementById('member-proposal-queue-title');
        focusTarget.focus({preventScroll: true});
    });

    function loadSummary() {
        fetch('workspace/member_api.php?action=my_summary').then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success) return;
            document.getElementById('stat-total').textContent = res.data.total;
            document.getElementById('stat-pending').textContent = res.data.pending;
            document.getElementById('stat-confirmed').textContent = res.data.confirmed;
            document.getElementById('stat-disputes').textContent = res.data.pending_disputes;
        });

        fetch('workspace/member_api.php?action=system_summary').then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success) return;
            var summary = document.getElementById('system-summary');
            summary.textContent = '';
            var labels = {
                total: 'แจ้งแล้วทั้งหมด',
                pending: 'รอดำเนินการ',
                confirmed: 'ยืนยัน/แก้ไขแล้ว',
                pending_disputes: 'ข้อโต้แย้งรอตรวจสอบ'
            };
            Object.keys(labels).forEach(function (key) {
                var item = document.createElement('div');
                item.textContent = labels[key];
                var value = document.createElement('strong');
                value.textContent = Number(res.data[key]).toLocaleString('th-TH');
                item.appendChild(value);
                summary.appendChild(item);
            });
        });
    }

    function loadMyList() {
        var isCurrent = window.tri91ListPager.begin('my-list-pager');
        var tbody = document.getElementById('my-list-body');
        tbody.innerHTML = '<tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr>';

        fetch('workspace/member_api.php?action=my_list&status=' + encodeURIComponent(currentStatus) + '&page=' + myListPage
            + window.tri91ListPager.sortQuery('my-list-body'))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!isCurrent()) return;
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                // หน้าที่ขอไว้อาจเกินช่วงไปแล้ว (เช่น กดแจ้งข้อโต้แย้งจนรายการ
                // ในสถานะที่กรองอยู่หมดไปจากหน้าสุดท้าย) — ดึงหน้าสุดท้ายที่ยัง
                // มีจริงแทน ไม่ปล่อยให้ค้างที่หน้าว่างเปล่าพร้อมป้าย "หน้า 3 / 2"
                myListPage = res.page;
                window.tri91ListPager.render('my-list-pager', res, function (page) {
                    myListPage = page;
                    loadMyList();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center">ไม่พบรายการ</td></tr>';
                    return;
                }

                var html = '';
                res.data.forEach(function (row) {
                    html += '<tr>';
                    html += '<td>' + bookLink(row.tripitaka91_book, reportPage(row), row.tripitaka91_line) + '</td>';
                    html += '<td class="word-wrong">' + esc(row.tripitaka91_wordincorrect) + '</td>';
                    html += '<td class="word-correct">' + esc(row.tripitaka91_wordcorrect) + '</td>';
                    html += '<td>' + esc(row.tripitaka91_wordcorrectcomment) + '</td>';
                    html += '<td>' + esc(row.tripitaka91_dateadd) + '</td>';
                    html += '<td>' + statusBadge(row.book_suscess) + '</td>';
                    html += '<td>';
                    if (row.book_suscess == 1) {
                        html += disputeButton(row);
                    }
                    html += '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            });
    }

    function loadMyDisputes() {
        var isCurrent = window.tri91ListPager.begin('my-disputes-pager');
        var tbody = document.getElementById('my-disputes-body');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>';

        fetch('workspace/member_api.php?action=my_disputes&page=' + myDisputesPage
            + window.tri91ListPager.sortQuery('my-disputes-body'))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!isCurrent()) return;
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                myDisputesPage = res.page;
                window.tri91ListPager.render('my-disputes-pager', res, function (page) {
                    myDisputesPage = page;
                    loadMyDisputes();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center">ยังไม่มีข้อโต้แย้งที่แจ้งไว้</td></tr>';
                    return;
                }

                var html = '';
                res.data.forEach(function (row) {
                    html += '<tr>';
                    html += '<td>' + bookLink(row.tripitaka91_book, reportPage(row), row.tripitaka91_line) + '</td>';
                    html += '<td>' + esc(row.tripitaka91_comment) + '</td>';
                    html += '<td>' + esc(row.tripitaka91_dateadd) + '</td>';
                    html += '<td>' + disputeStatusBadge(row.status) + '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            });
    }

    document.getElementById('status-tabs').addEventListener('click', function (e) {
        var li = e.target.closest('li');
        if (!li) return;
        e.preventDefault();
        Array.prototype.forEach.call(document.querySelectorAll('#status-tabs li'), function (el) {
            el.classList.remove('active');
        });
        li.classList.add('active');
        currentStatus = li.getAttribute('data-status');
        myListPage = 1;
        loadMyList();
    });


    function openDisputeForm(position) {
        document.getElementById('dispute-book').textContent = position.book;
        document.getElementById('dispute-page').textContent = String(position.page) + position.pageSub;
        document.getElementById('dispute-line').textContent = position.line;
        document.getElementById('dispute-comment').value = '';
        document.getElementById('dispute-error').style.display = 'none';
        Object.assign(document.getElementById('dispute-submit').dataset, position);
        window.jQuery('#disputeModal').modal('show');
    }

    document.getElementById('member-main').addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-dispute');
        if (btn) openDisputeForm(btn.dataset);
    });

    if (initialDispute) {
        history.replaceState(null, '', initialDispute.proposal ? 'member#member-proposal-queue' : 'member#member-applied');
        document.addEventListener('DOMContentLoaded', function () {
            if (initialDispute.proposal) openLineProposal(initialDispute);
            else openDisputeForm(initialDispute);
        });
    }

    function openLineProposal(position, trigger = null) {
        var isCurrent = window.tri91ListPager.begin('line-proposal-editor');
        var form = document.getElementById('line-proposal-form');
        var status = document.getElementById('line-proposal-status');
        var reload = document.getElementById('line-proposal-reload');
        var submit = document.getElementById('line-proposal-submit');
        var feedback = document.getElementById('proposal-queue-feedback');
        var fields = new URLSearchParams({book: position.book, page: position.page, page_sub: position.pageSub, line: position.line});
        var revision;
        proposalTrigger = trigger;
        feedback.hidden = true;
        submit.disabled = false;
        document.getElementById('line-proposal-position').textContent = 'เล่ม ' + position.book + ' หน้า ' + position.page + position.pageSub + ' บรรทัด ' + position.line;

        function renderItems(id, values) {
            var list = document.getElementById(id);
            window.tri91ListPager.local(id + '-pager', values, function (rows) {
                list.replaceChildren();
                rows.forEach(function (value) {
                    var item = document.createElement('li');
                    item.textContent = value;
                    list.appendChild(item);
                });
            });
        }

        async function load() {
            reload.disabled = true;
            status.textContent = 'กำลังโหลดข้อมูลบรรทัด...';
            form.hidden = true;
            try {
                var response = await fetch('workspace/member_api.php?action=proposal_detail&' + fields);
                var result = await response.json();
                if (!isCurrent()) return;
                if (!result.success) throw new Error(result.message);
                var detail = result.data;
                revision = detail.revision;
                document.getElementById('line-proposal-current').value = detail.current_text;
                document.getElementById('line-proposal-text').value = detail.proposals.length === 1 ? detail.proposals[0] : detail.current_text;
                renderItems('line-proposal-reports', detail.reports.map(function (report) {
                    return report.tripitaka91_user + ' — ' + (report.tripitaka91_wordincorrect || '–') + ' → ' + (report.tripitaka91_wordcorrect || '–') +
                        (report.tripitaka91_wordcorrectcomment ? ' · ' + report.tripitaka91_wordcorrectcomment : '');
                }));
                renderItems('line-proposal-existing', detail.proposals.map(function (text) { return 'ข้อเสนอเดิม: ' + text; }));
                status.textContent = detail.returned_for_revision ? 'รายการนี้ถูกส่งกลับมาเพื่อเสนอคำแก้ใหม่' : '';
                form.hidden = false;
            } catch (error) {
                if (isCurrent()) status.textContent = error.message || 'โหลดข้อมูลไม่สำเร็จ';
            } finally {
                if (isCurrent()) reload.disabled = false;
            }
        }

        reload.onclick = load;
        form.onsubmit = async function (event) {
            event.preventDefault();
            if (submit.disabled) return;
            var body = new URLSearchParams(fields);
            body.set('action', 'proposal_submit');
            body.set('csrf_token', CSRF_TOKEN);
            body.set('revision', revision);
            body.set('proposal', document.getElementById('line-proposal-text').value);
            reload.disabled = submit.disabled = true;
            proposalSaving = true;
            try {
                var response = await fetch('workspace/member_api.php', {method: 'POST', body: body});
                var result = await response.json();
                if (!isCurrent()) return;
                status.textContent = result.message || 'ส่งข้อเสนอไม่สำเร็จ';
                if (result.success) {
                    form.hidden = true;
                    feedback.textContent = status.textContent;
                    feedback.hidden = false;
                    proposalSaving = false;
                    lineProposalModal.modal('hide');
                    loadProposalQueue(proposalQueuePage);
                    loadReviewList();
                    loadPendingConfirmList();
                }
            } catch (error) {
                if (isCurrent()) status.textContent = 'ส่งข้อเสนอไม่สำเร็จ กรุณาลองอีกครั้ง';
            } finally {
                proposalSaving = false;
                if (isCurrent()) reload.disabled = submit.disabled = false;
            }
        };
        load();
        lineProposalModal.modal('show');
    }

    document.getElementById('dispute-submit').addEventListener('click', function () {
        var btn = this;
        var comment = document.getElementById('dispute-comment').value.trim();
        var errorBox = document.getElementById('dispute-error');

        if (comment === '') {
            errorBox.textContent = 'กรุณากรอกเหตุผล';
            errorBox.style.display = 'block';
            return;
        }

        var body = new URLSearchParams();
        body.set('action', 'submit_dispute');
        body.set('csrf_token', CSRF_TOKEN);
        body.set('book', btn.getAttribute('data-book'));
        body.set('page', btn.getAttribute('data-page'));
        body.set('page_sub', btn.dataset.pageSub);
        body.set('line', btn.getAttribute('data-line'));
        body.set('comment', comment);

        btn.disabled = true;
        fetch('workspace/member_api.php', { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                    errorBox.style.display = 'block';
                    return;
                }
                window.jQuery('#disputeModal').modal('hide');
                loadMyList();
                loadMyDisputes();
                loadSummary();
            })
            .catch(function () {
                errorBox.textContent = 'ส่งข้อโต้แย้งไม่สำเร็จ กรุณาลองอีกครั้ง';
                errorBox.style.display = 'block';
            })
            .finally(function () {
                btn.disabled = false;
            });
    });

    // ===== ยืนยันคำผิด-คำถูกที่ผู้อื่นแจ้ง (auto_apply/manual_fulltext) =====
    var pendingConfirmPage = 1;
    var pendingConfirmSelected = {}; // key "book|page|page_sub|line" -> position object

    function pendingConfirmKey(row) {
        return row.book + '|' + row.page + '|' + row.page_sub + '|' + row.line;
    }

    function updatePendingConfirmToolbar() {
        var count = Object.keys(pendingConfirmSelected).length;
        document.getElementById('pending-confirm-selected-count').textContent = count;
        document.getElementById('pending-confirm-bulk-btn').disabled = count === 0;
    }

    function loadPendingConfirmList() {
        var isCurrent = window.tri91ListPager.begin('pending-confirm-pager');
        var tbody = document.getElementById('pending-confirm-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        pendingConfirmSelected = {};
        updatePendingConfirmToolbar();
        document.getElementById('pending-confirm-select-all').checked = false;

        fetch('workspace/member_api.php?action=pending_confirm_list&page=' + pendingConfirmPage
            + window.tri91ListPager.sortQuery('pending-confirm-body'))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!isCurrent()) return;
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                pendingConfirmPage = res.page;
                window.tri91ListPager.render('pending-confirm-pager', res, function (page) {
                    pendingConfirmPage = page;
                    loadPendingConfirmList();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการที่รอยืนยันตอนนี้</td></tr>';
                    return;
                }

                var html = '';
                res.data.forEach(function (row) {
                    var disabled = !canConfirmText || row.is_self_reported || row.already_confirmed;
                    var key = pendingConfirmKey(row);
                    html += '<tr' + (disabled ? ' class="pending-confirm-row-disabled"' : '') + '>';
                    html += '<td>';
                    if (!disabled) {
                        html += '<input type="checkbox" class="pending-confirm-row-check" data-key="' + esc(key) + '">';
                    }
                    html += '</td>';
                    html += '<td>' + bookLink(row.book, String(row.page) + row.page_sub, row.line) + '</td>';
                    html += '<td class="word-wrong">' + esc(row.current_text) + '</td>';
                    html += '<td class="word-correct">' + esc(row.proposed_text) + '</td>';
                    html += '<td>' + esc(row.confirm_count) + '</td>';
                    html += '<td><div class="pending-confirm-actions">';
                    var positionData = ' data-book="' + esc(row.book) + '" data-page="' + esc(row.page) + '"' +
                        ' data-pagesub="' + esc(row.page_sub) + '" data-line="' + esc(row.line) + '" data-revision="' + esc(row.revision) + '"';
                    if (row.is_self_reported) {
                        html += '<span class="confirm-note">คุณเป็นผู้แจ้งรายการนี้เอง</span>';
                    } else if (row.already_confirmed) {
                        html += '<span class="status-badge status-confirmed">ยืนยันแล้ว</span>';
                    } else if (canConfirmText) {
                        html += '<button type="button" class="btn btn-xs btn-primary btn-pending-confirm-one"' + positionData + '>' +
                            '<i class="fa fa-check"></i> ยืนยัน</button>';
                    } else {
                        html += '<span class="confirm-note">ต้องได้รับสิทธิ์ยืนยันคำผิด-คำถูก</span>';
                    }
                    if (canReturnProposal) {
                        html += '<button type="button" class="btn btn-xs btn-default btn-pending-confirm-return"' + positionData + '>ส่งกลับแก้ไข</button>';
                    }
                    html += '</div></td></tr>';
                });
                tbody.innerHTML = html;

                var rowObjects = {};
                res.data.forEach(function (row) { rowObjects[pendingConfirmKey(row)] = row; });

                tbody.querySelectorAll('.pending-confirm-row-check').forEach(function (cb) {
                    cb.addEventListener('change', function () {
                        var k = cb.getAttribute('data-key');
                        if (cb.checked) {
                            pendingConfirmSelected[k] = rowObjects[k];
                        } else {
                            delete pendingConfirmSelected[k];
                        }
                        updatePendingConfirmToolbar();
                    });
                });
            });
    }

    document.getElementById('pending-confirm-select-all').addEventListener('change', function () {
        var checked = this.checked;
        document.querySelectorAll('.pending-confirm-row-check').forEach(function (cb) {
            cb.checked = checked;
            cb.dispatchEvent(new Event('change'));
        });
    });

    function submitPendingConfirm(positions) {
        var body = new URLSearchParams();
        body.set('action', 'pending_confirm_submit');
        body.set('csrf_token', CSRF_TOKEN);
        body.set('positions', JSON.stringify(positions.map(function (p) {
            return { book: p.book, page: p.page, page_sub: p.page_sub, line: p.line, revision: p.revision };
        })));

        return fetch('workspace/member_api.php', { method: 'POST', body: body }).then(function (r) { return r.json(); });
    }

    document.getElementById('pending-confirm-body').addEventListener('click', async function (e) {
        var btn = e.target.closest('.btn-pending-confirm-one, .btn-pending-confirm-return');
        if (!btn) return;
        var returning = btn.classList.contains('btn-pending-confirm-return');
        if (returning && !window.confirm('ส่งรายการกลับไปเสนอคำแก้ใหม่และเริ่มนับการยืนยันใหม่หรือไม่')) return;
        var position = {
            book: btn.dataset.book, page: btn.dataset.page, page_sub: btn.dataset.pagesub,
            line: btn.dataset.line, revision: btn.dataset.revision,
        };
        var feedback = document.getElementById('pending-confirm-feedback');
        feedback.hidden = true;
        btn.disabled = true;
        try {
            var result;
            if (returning) {
                var body = new URLSearchParams(position);
                body.set('action', 'pending_confirm_return');
                body.set('csrf_token', CSRF_TOKEN);
                var response = await fetch('workspace/member_api.php', {method: 'POST', body: body});
                result = await response.json();
            } else {
                var res = await submitPendingConfirm([position]);
                result = res.results?.[0] ?? res;
            }
            if (!result.success) throw new Error(result.message || 'บันทึกไม่สำเร็จ');
            feedback.className = 'text-success';
            feedback.textContent = result.message;
            feedback.hidden = false;
            loadPendingConfirmList();
            if (returning) loadProposalQueue(proposalQueuePage);
            else loadSummary();
        } catch (error) {
            feedback.className = 'text-danger';
            feedback.textContent = error.message || 'บันทึกไม่สำเร็จ';
            feedback.hidden = false;
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('pending-confirm-bulk-btn').addEventListener('click', function () {
        var selected = Object.keys(pendingConfirmSelected).map(function (k) { return pendingConfirmSelected[k]; });
        if (selected.length === 0) return;
        submitPendingConfirm(selected).then(function (res) {
            var failed = (res.results || []).filter(function (r) { return !r.success; });
            if (failed.length > 0) {
                window.alert('ยืนยันสำเร็จ ' + res.confirmed_count + ' จาก ' + res.total_requested + ' รายการ\n' +
                    'รายการที่ไม่สำเร็จ: ' + failed.map(function (r) { return r.message; }).join(', '));
            }
            loadPendingConfirmList();
            loadSummary();
        });
    });

    // ===== ช่วยตรวจสอบรายการที่ต้องใช้คนตัดสิน (log_edit bucket review) =====
    var reviewBucket = '';
    var reviewPage = 1;

    function bucketLabel(bucket) {
        switch (bucket) {
            case 'conflict': return '<span class="status-badge status-rejected">ข้อเสนอขัดแย้งกัน</span>';
            case 'ambiguous_occurrence': return '<span class="status-badge status-pending">คำซ้ำในบรรทัด</span>';
            case 'manual_fulltext_changed': return '<span class="status-badge status-reverted">ข้อความเปลี่ยนไปแล้ว</span>';
            case 'no_match': return '<span class="status-badge">ไม่พบคำนี้ในบรรทัด</span>';
            case 'noop_or_empty': return '<span class="status-badge">ไม่มีอะไรต้องแก้</span>';
            case 'line_not_found': return '<span class="status-badge">ไม่พบบรรทัดนี้</span>';
            default: return esc(bucket);
        }
    }

    function highlightOccurrences(text, needle) {
        if (!needle) { return esc(text); }
        var parts = String(text == null ? '' : text).split(needle);
        return parts.map(esc).join('<mark>' + esc(needle) + '</mark>');
    }

    function reviewRowAttrs(row) {
        return 'data-book="' + esc(row.book) + '" data-page="' + esc(row.page) + '" ' +
            'data-pagesub="' + esc(row.page_sub) + '" data-line="' + esc(row.line) + '"';
    }

    function buildReviewDetail(row) {
        var d = row.detail || {};
        var attrs = reviewRowAttrs(row);

        if (row.bucket === 'conflict') {
            var html = '<div>เนื้อหาปัจจุบัน: ' + esc(d.current_text) + '</div>' +
                '<div style="margin-top:6px;">เลือกข้อเสนอที่ถูกต้อง:</div>';
            Object.keys(d.variants || {}).forEach(function (newText) {
                html += '<div style="margin-top:4px;"><button class="btn btn-xs btn-default btn-pick-variant" ' +
                    attrs + ' data-text="' + esc(newText) + '">' + esc(newText) + '</button></div>';
            });
            return html;
        }
        if (row.bucket === 'ambiguous_occurrence') {
            var firstAmb = (d.ambiguous || [])[0];
            var marked = firstAmb ? highlightOccurrences(d.current_text, firstAmb[0]) : esc(d.current_text);
            return '<div>' + marked + '</div>' +
                '<div class="text-muted" style="margin-top:4px;">พบคำที่แจ้งซ้ำกันหลายครั้งในบรรทัดนี้ โปรดพิมพ์บรรทัดที่ถูกต้องทั้งบรรทัด</div>';
        }
        if (row.bucket === 'manual_fulltext_changed') {
            return '<div><strong>ที่แจ้งไว้ (เนื้อหาเดิมตอนแจ้ง):</strong> ' + esc(d.reported_old) + '</div>' +
                '<div><strong>เนื้อหาปัจจุบัน:</strong> ' + esc(d.current_text) + '</div>' +
                '<div><strong>ข้อความที่เสนอแก้:</strong> ' + esc(d.book_detail_new) + '</div>';
        }
        if (row.bucket === 'no_match' || row.bucket === 'noop_or_empty') {
            return '<div>เนื้อหาปัจจุบัน: ' + esc(d.current_text || '') + '</div>' +
                '<div class="text-muted">ผู้แจ้ง: ' + esc((row.reporters || []).join(', ')) + '</div>';
        }
        return '<div class="text-muted">ไม่พบบรรทัดนี้ในฐานข้อมูลปัจจุบัน</div>';
    }

    function buildReviewActions(row) {
        var attrs = reviewRowAttrs(row);
        if (row.bucket === 'conflict' || row.bucket === 'ambiguous_occurrence') {
            return '<button class="btn btn-xs btn-primary btn-open-propose" ' + attrs +
                '><i class="fa fa-pencil"></i> พิมพ์ข้อความที่ถูกต้อง</button>';
        }
        if (row.bucket === 'manual_fulltext_changed') {
            var prefill = (row.detail && row.detail.book_detail_new) || '';
            return (canConfirmText ? '<button class="btn btn-xs btn-primary btn-confirm-existing" ' + attrs +
                '><i class="fa fa-check"></i> ยืนยันคำแก้เดิม</button> ' : '') +
                '<button class="btn btn-xs btn-default btn-open-propose" ' + attrs +
                ' data-prefill="' + esc(prefill) + '"><i class="fa fa-pencil"></i> พิมพ์ใหม่</button>';
        }
        if (row.bucket === 'no_match' || row.bucket === 'noop_or_empty' || row.bucket === 'line_not_found') {
            var countLabel = ' <span class="text-muted">(' + esc(row.flag_count) + ' คนแจ้ง)</span>';
            if (row.already_flagged) {
                return '<button class="btn btn-xs btn-default" disabled>คุณแจ้งไว้แล้ว</button>' + countLabel;
            }
            return '<button class="btn btn-xs btn-outline-danger btn-flag-invalid" ' + attrs +
                '><i class="fa fa-flag"></i> แจ้งว่าไม่ตรง</button>' + countLabel;
        }
        return '';
    }

    function loadReviewList() {
        var isCurrent = window.tri91ListPager.begin('review-list-pager');
        var tbody = document.getElementById('review-list-body');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>';

        var qs = 'action=review_list&page=' + reviewPage + (reviewBucket ? '&bucket=' + encodeURIComponent(reviewBucket) : '')
            + window.tri91ListPager.sortQuery('review-list-body');
        fetch('workspace/member_api.php?' + qs)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!isCurrent()) return;
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                // รายการนี้เปลี่ยนแปลงบ่อยจากการกระทำของสมาชิกเอง (เสนอ/ยืนยัน/
                // แจ้งไม่ตรง) ทำให้หน้าที่เคยอยู่อาจเกินช่วงไปทันทีหลังกดปุ่ม
                reviewPage = res.page;
                window.tri91ListPager.render('review-list-pager', res, function (page) {
                    reviewPage = page;
                    loadReviewList();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center">ไม่พบรายการ</td></tr>';
                    return;
                }

                var html = '';
                res.data.forEach(function (row) {
                    html += '<tr>';
                    html += '<td>' + bookLink(row.book, row.page, row.line) + '</td>';
                    html += '<td>' + bucketLabel(row.bucket) + '</td>';
                    html += '<td>' + buildReviewDetail(row) + '</td>';
                    html += '<td>' + buildReviewActions(row) + '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            });
    }

    document.getElementById('review-bucket-tabs').addEventListener('click', function (e) {
        var li = e.target.closest('li');
        if (!li) return;
        e.preventDefault();
        Array.prototype.forEach.call(document.querySelectorAll('#review-bucket-tabs li'), function (el) {
            el.classList.remove('active');
        });
        li.classList.add('active');
        reviewBucket = li.getAttribute('data-bucket');
        reviewPage = 1;
        loadReviewList();
    });


    function openProposeModal(book, page, pagesub, line, prefillText) {
        document.getElementById('review-propose-book').textContent = book;
        document.getElementById('review-propose-page').textContent = page + (pagesub || '');
        document.getElementById('review-propose-line').textContent = line;
        document.getElementById('review-propose-text').value = prefillText || '';
        document.getElementById('review-propose-error').style.display = 'none';
        var submitBtn = document.getElementById('review-propose-submit');
        submitBtn.setAttribute('data-book', book);
        submitBtn.setAttribute('data-page', page);
        submitBtn.setAttribute('data-pagesub', pagesub || '');
        submitBtn.setAttribute('data-line', line);
        window.jQuery('#reviewProposeModal').modal('show');
    }

    document.getElementById('review-list-body').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;

        if (btn.classList.contains('btn-pick-variant') || btn.classList.contains('btn-open-propose')) {
            var prefill = btn.classList.contains('btn-pick-variant')
                ? btn.getAttribute('data-text')
                : (btn.getAttribute('data-prefill') || '');
            openProposeModal(
                btn.getAttribute('data-book'), btn.getAttribute('data-page'),
                btn.getAttribute('data-pagesub'), btn.getAttribute('data-line'), prefill
            );
            return;
        }

        if (btn.classList.contains('btn-confirm-existing')) {
            var body = new URLSearchParams();
            body.set('action', 'review_confirm');
            body.set('csrf_token', CSRF_TOKEN);
            body.set('book', btn.getAttribute('data-book'));
            body.set('page', btn.getAttribute('data-page'));
            body.set('page_sub', btn.getAttribute('data-pagesub'));
            body.set('line', btn.getAttribute('data-line'));
            fetch('workspace/member_api.php', { method: 'POST', body: body })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) { window.alert(res.message || 'เกิดข้อผิดพลาด'); return; }
                    loadReviewList();
                });
            return;
        }

        if (btn.classList.contains('btn-flag-invalid')) {
            var body2 = new URLSearchParams();
            body2.set('action', 'review_flag_invalid');
            body2.set('csrf_token', CSRF_TOKEN);
            body2.set('book', btn.getAttribute('data-book'));
            body2.set('page', btn.getAttribute('data-page'));
            body2.set('page_sub', btn.getAttribute('data-pagesub'));
            body2.set('line', btn.getAttribute('data-line'));
            fetch('workspace/member_api.php', { method: 'POST', body: body2 })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) { window.alert(res.message || 'เกิดข้อผิดพลาด'); return; }
                    loadReviewList();
                });
            return;
        }
    });

    document.getElementById('review-propose-submit').addEventListener('click', function () {
        var btn = this;
        var text = document.getElementById('review-propose-text').value.trim();
        var errorBox = document.getElementById('review-propose-error');

        if (text === '') {
            errorBox.textContent = 'กรุณากรอกข้อความที่ถูกต้อง';
            errorBox.style.display = 'block';
            return;
        }

        var body = new URLSearchParams();
        body.set('action', 'review_propose');
        body.set('csrf_token', CSRF_TOKEN);
        body.set('book', btn.getAttribute('data-book'));
        body.set('page', btn.getAttribute('data-page'));
        body.set('page_sub', btn.getAttribute('data-pagesub'));
        body.set('line', btn.getAttribute('data-line'));
        body.set('book_detail_new', text);

        fetch('workspace/member_api.php', { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                    errorBox.style.display = 'block';
                    return;
                }
                window.jQuery('#reviewProposeModal').modal('hide');
                loadReviewList();
            });
    });

    // ===== แจ้งการอ่านออกเสียง (log_speak) =====
    var speechStatus = 'all';
    var speechListPage = 1;
    var speechRows = [];
    var speechEditing = null;

    function speechStatusBadge(speakSuscess, confirmations) {
        return speakSuscess == 1
            ? '<span class="status-badge status-confirmed">นำไปใช้แล้ว</span>'
            : '<span class="status-badge status-pending">' + (confirmations > 0 ? 'กำลังตรวจยืนยัน' : 'รอตรวจ') + '</span>';
    }

    function loadSpeechSummary() {
        fetch('workspace/member_api.php?action=speech_my_summary').then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success) return;
            document.getElementById('speech-stat-total').textContent = res.data.total;
            document.getElementById('speech-stat-pending').textContent = res.data.pending;
            document.getElementById('speech-stat-confirmed').textContent = res.data.confirmed;
        });

        fetch('workspace/member_api.php?action=speech_system_summary').then(function (r) { return r.json(); }).then(function (res) {
            if (!res.success) return;
            document.getElementById('speech-system-summary').textContent =
                'ภาพรวมทั้งระบบ: แจ้งคำอ่านทั้งหมด ' + res.data.total.toLocaleString('th-TH') +
                ' คำ, ยืนยัน/แก้ไขแล้ว ' + res.data.confirmed.toLocaleString('th-TH') +
                ' คำ, รอดำเนินการ ' + res.data.pending.toLocaleString('th-TH') + ' คำ';
        });
    }

    function loadSpeechList() {
        var isCurrent = window.tri91ListPager.begin('speech-list-pager');
        var tbody = document.getElementById('speech-list-body');
        speechRows = [];
        tbody.innerHTML = '<tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr>';

        fetch('workspace/member_api.php?action=speech_my_list&status=' + encodeURIComponent(speechStatus) + '&page=' + speechListPage
            + window.tri91ListPager.sortQuery('speech-list-body'))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!isCurrent()) return;
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                speechListPage = res.page;
                window.tri91ListPager.render('speech-list-pager', res, function (page) {
                    speechListPage = page;
                    loadSpeechList();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center">ไม่พบรายการ</td></tr>';
                    return;
                }

                var html = '';
                speechRows = res.data;
                speechRows.forEach(function (row, index) {
                    html += '<tr>';
                    html += '<td>' + esc(row.words) + '</td>';
                    html += '<td>' + esc(row.words_speak) + '</td>';
                    html += '<td>' + esc(row.comments) + '</td>';
                    html += '<td>' + esc(row.words_comfirm) + '</td>';
                    html += '<td>' + esc(row.words_dataaddedit) + '</td>';
                    html += '<td>' + speechStatusBadge(row.speak_suscess, row.words_comfirm) + '</td>';
                    html += '<td>';
                    if (Number(row.speak_suscess) === 0 && Number(row.words_comfirm) === 0) {
                        html += '<button type="button" class="btn btn-default btn-xs" data-speech-edit="' + index + '">แก้คำอ่าน</button>';
                    }
                    html += '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            });
    }

    document.getElementById('speech-status-tabs').addEventListener('click', function (e) {
        var li = e.target.closest('li');
        if (!li) return;
        e.preventDefault();
        Array.prototype.forEach.call(document.querySelectorAll('#speech-status-tabs li'), function (el) {
            el.classList.remove('active');
        });
        li.classList.add('active');
        speechStatus = li.getAttribute('data-status');
        speechListPage = 1;
        loadSpeechList();
    });


    function openSpeechForm(row) {
        speechEditing = row || null;
        document.getElementById('speech-feedback').textContent = '';
        var word = document.getElementById('speech-words');
        document.getElementById('speech-modal-title').textContent = row ? 'แก้คำอ่านที่ฉันแจ้ง' : 'แจ้งคำอ่านผิด';
        word.value = row ? row.words : '';
        word.readOnly = Boolean(row);
        document.getElementById('speech-words-speak').value = row ? row.words_speak : '';
        document.getElementById('speech-comments').value = row && row.comments !== '-' ? row.comments || '' : '';
        document.getElementById('speech-error').style.display = 'none';
        window.jQuery('#speechModal').modal('show');
    }

    document.getElementById('speech-add-btn').addEventListener('click', function () {
        openSpeechForm(null);
    });
    document.getElementById('speech-list-body').addEventListener('click', function (event) {
        var button = event.target.closest('[data-speech-edit]');
        if (button) openSpeechForm(speechRows[Number(button.dataset.speechEdit)]);
    });

    document.getElementById('speech-submit').addEventListener('click', function () {
        var words = document.getElementById('speech-words').value.trim();
        var wordsSpeak = document.getElementById('speech-words-speak').value.trim();
        var comments = document.getElementById('speech-comments').value.trim();
        var errorBox = document.getElementById('speech-error');

        if (words === '' || wordsSpeak === '') {
            errorBox.textContent = 'กรุณากรอกคำต้นฉบับและคำอ่านให้ครบถ้วน';
            errorBox.style.display = 'block';
            return;
        }

        var body = new URLSearchParams();
        body.set('action', speechEditing ? 'edit_speech' : 'submit_speech');
        body.set('csrf_token', CSRF_TOKEN);
        body.set('words', speechEditing ? speechEditing.words : words);
        body.set('words_speak', wordsSpeak);
        body.set('comments', comments);
        if (speechEditing) {
            body.set('expected_reading', speechEditing.words_speak || '');
            body.set('expected_comments', speechEditing.comments || '');
        }

        this.disabled = true;
        var submit = this;
        fetch('workspace/member_api.php', { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                    errorBox.style.display = 'block';
                    return;
                }
                window.jQuery('#speechModal').modal('hide');
                document.getElementById('speech-feedback').textContent = res.message || 'บันทึกคำอ่านแล้ว';
                loadSpeechList();
                loadSpeechSummary();
            })
            .catch(function () {
                errorBox.textContent = 'บันทึกคำอ่านไม่สำเร็จ กรุณาลองอีกครั้ง';
                errorBox.style.display = 'block';
            })
            .finally(function () {
                submit.disabled = false;
            });
    });

    var changePasswordForm = document.getElementById('change-password-form');
    changePasswordForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        var submit = changePasswordForm.querySelector('button[type="submit"]');
        if (submit.disabled) return;
        var status = document.getElementById('change-password-status');
        var values = new FormData(changePasswordForm);
        status.classList.remove('text-danger', 'text-success');

        if (values.get('new_password') !== values.get('confirm_password')) {
            status.textContent = 'รหัสผ่านใหม่และการยืนยันไม่ตรงกัน';
            status.classList.add('text-danger');
            document.getElementById('change-password-confirm').focus();
            return;
        }

        submit.disabled = true;
        status.textContent = 'กำลังบันทึก...';
        try {
            var response = await fetch(changePasswordForm.action, {method: 'POST', body: new URLSearchParams(values)});
            var result = await response.json();
            if (!response.ok || !result.success) throw new Error(response.status >= 500 ? '' : result.message);
            changePasswordForm.reset();
            status.textContent = result.message;
            status.classList.add('text-success');
        } catch (error) {
            status.textContent = error.message || 'เปลี่ยนรหัสผ่านไม่สำเร็จ กรุณาลองอีกครั้ง';
            status.classList.add('text-danger');
        } finally {
            submit.disabled = false;
        }
    });

    // ===== ลบบัญชีผู้ใช้งาน =====
    var deleteAccountNeedsPassword = <?php echo $needsPasswordToDelete ? 'true' : 'false'; ?>;
    var deleteAccountPasswordInput = document.getElementById('delete-account-password');

    document.getElementById('delete-account-btn').addEventListener('click', function () {
        if (deleteAccountPasswordInput) { deleteAccountPasswordInput.value = ''; }
        document.getElementById('delete-account-error').style.display = 'none';
        window.jQuery('#deleteAccountModal').modal('show');
    });

    document.getElementById('delete-account-submit').addEventListener('click', function () {
        var password = deleteAccountPasswordInput ? deleteAccountPasswordInput.value : '';
        var errorBox = document.getElementById('delete-account-error');

        if (deleteAccountNeedsPassword && password === '') {
            errorBox.textContent = 'กรุณากรอกรหัสผ่าน';
            errorBox.style.display = 'block';
            return;
        }

        var body = new URLSearchParams();
        body.set('action', 'delete_account');
        body.set('csrf_token', CSRF_TOKEN);
        body.set('password', password);

        fetch('workspace/member_api.php', { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                    errorBox.style.display = 'block';
                    return;
                }
                window.jQuery('#deleteAccountModal').modal('hide');
                window.location.href = 'login';
            });
    });

    var sortTable = window.tri91ListPager.bindSort;
    sortTable('my-list-body', ['position', 'incorrect', 'correct', 'note', 'date', 'status'], function () {
        myListPage = 1;
        loadMyList();
    }, {sort: 'date', direction: 'desc'});
    sortTable('applied-list-body', ['position', 'before', 'after', 'reporter', 'date'], function () {
        loadAppliedList(1);
    }, {sort: 'position', direction: 'asc'});
    sortTable('pending-confirm-body', [null, 'position', null, null, 'confirmations'], function () {
        pendingConfirmPage = 1;
        loadPendingConfirmList();
    }, {sort: 'confirmations', direction: 'asc'});
    sortTable('review-list-body', ['position', 'status'], function () {
        reviewPage = 1;
        loadReviewList();
    }, {sort: 'status', direction: 'asc'});
    sortTable('my-disputes-body', ['position', 'note', 'date', 'status'], function () {
        myDisputesPage = 1;
        loadMyDisputes();
    }, {sort: 'date', direction: 'desc'});
    sortTable('speech-list-body', ['word', 'reading', 'note', 'confirmations', 'date', 'status'], function () {
        speechListPage = 1;
        loadSpeechList();
    }, {sort: 'date', direction: 'desc'});

    loadSummary();
    loadMyList();
    loadPendingConfirmList();
    loadReviewList();
    loadMyDisputes();
    loadSpeechSummary();
    loadSpeechList();
})();
</script>
</body>
</html>
