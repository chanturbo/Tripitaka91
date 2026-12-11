<?php
require_once 'workspace/member_session.php';
member_require_login();
require_once 'workspace/db_connect.php';

$db = new Database();
$conn = $db->getConnection();

$me = member_current();
$memberName = (string) ($me['name'] ?? $me['username'] ?? '');
$csrfToken = member_csrf_token();
$isAdmin = member_is_admin($conn);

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
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="/web_assets/css/web-member.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-member.css') ?>" rel="stylesheet">
</head>
<body class="member-page">
<a class="sr-only sr-only-focusable member-skip" href="#member-main">ข้ามไปยังเนื้อหา</a>
<header class="member-header">
    <div class="member-shell member-header-inner">
        <a class="member-brand" href="/">
            <span class="member-brand-mark"><i class="fa fa-book" aria-hidden="true"></i></span>
            Tripitaka91
        </a>
        <nav class="member-account-nav" aria-label="เมนูบัญชี">
            <?php if ($isAdmin): ?>
                <a href="console.php"><i class="fa fa-shield" aria-hidden="true"></i> เครื่องมือผู้ดูแลระบบ</a>
            <?php endif; ?>
            <a href="logout.php"><i class="fa fa-sign-out" aria-hidden="true"></i> ออกจากระบบ</a>
        </nav>
    </div>
</header>

<main class="member-shell member-main" id="member-main" tabindex="-1">
    <div class="member-hero">
        <div>
            <h1>หน้าสมาชิก</h1>
            <p>ติดตามรายการที่คุณแจ้งและช่วยตรวจสอบคำแก้ไขพระไตรปิฎก</p>
        </div>
        <div class="member-profile">
            <span class="avatar-circle" aria-hidden="true"><?= htmlspecialchars(mb_substr($memberName, 0, 1, 'UTF-8'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            <span><small>สวัสดี</small><strong><?= htmlspecialchars($memberName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong></span>
        </div>
    </div>

    <div class="member-stats" id="my-summary-cards">
        <div class="stat-card">
            <span class="stat-icon" aria-hidden="true"><i class="fa fa-flag"></i></span>
            <span class="stat-label">รายการที่ฉันแจ้งทั้งหมด</span>
            <strong class="stat-value" id="stat-total">–</strong>
        </div>
        <div class="stat-card pending">
            <span class="stat-icon" aria-hidden="true"><i class="fa fa-clock-o"></i></span>
            <span class="stat-label">รอดำเนินการ</span>
            <strong class="stat-value" id="stat-pending">–</strong>
        </div>
        <div class="stat-card confirmed">
            <span class="stat-icon" aria-hidden="true"><i class="fa fa-check-circle"></i></span>
            <span class="stat-label">ยืนยัน/แก้ไขแล้ว</span>
            <strong class="stat-value" id="stat-confirmed">–</strong>
        </div>
        <div class="stat-card disputes">
            <span class="stat-icon" aria-hidden="true"><i class="fa fa-exclamation-triangle"></i></span>
            <span class="stat-label">ข้อโต้แย้งที่รอตรวจสอบ</span>
            <strong class="stat-value" id="stat-disputes">–</strong>
        </div>
    </div>

    <p class="system-summary" id="system-summary" role="status">กำลังโหลดภาพรวมระบบ...</p>

    <div class="member-tabs" id="member-tabs" aria-label="รายการในหน้าสมาชิก">
        <a id="member-reports-tab" href="#member-reports"><i class="fa fa-pencil" aria-hidden="true"></i> รายการของฉัน</a>
        <a id="member-confirm-tab" href="#member-confirm"><i class="fa fa-check-square-o" aria-hidden="true"></i> รอยืนยัน</a>
        <a id="member-review-tab" href="#member-review"><i class="fa fa-search" aria-hidden="true"></i> ช่วยตรวจสอบ</a>
        <a id="member-disputes-tab" href="#member-disputes"><i class="fa fa-undo" aria-hidden="true"></i> ข้อโต้แย้ง</a>
        <a id="member-speech-tab" href="#member-speech"><i class="fa fa-volume-up" aria-hidden="true"></i> คำอ่านผิด</a>
    </div>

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

        <div class="pager-row">
            <button class="btn btn-default btn-sm" id="my-list-prev">&laquo; ก่อนหน้า</button>
            <span id="my-list-page-label">หน้า 1 / 1</span>
            <button class="btn btn-default btn-sm" id="my-list-next">ถัดไป &raquo;</button>
            <div class="page-numbers" id="my-list-pagenums"></div>
        </div>
    </section>

    <section class="panel-member" id="member-confirm" aria-labelledby="member-confirm-title">
        <h2 class="section-title" id="member-confirm-title"><span class="icon-chip"><i class="fa fa-check-square-o" aria-hidden="true"></i></span> ยืนยันคำผิด-คำถูกที่ผู้อื่นแจ้ง</h2>
        <p class="section-description">
            รายการเหล่านี้ระบบจับคู่คำผิด-คำถูกกับเนื้อหาปัจจุบันได้ชัดเจนแล้ว
            แค่รอสมาชิกคนอื่นช่วยยืนยันว่าถูกต้องจริงก่อนผู้ดูแลระบบจะนำไปใช้งาน
            (ไม่สามารถยืนยันรายการที่คุณแจ้งเองได้)
        </p>

        <div class="pending-confirm-toolbar">
            <label class="pending-confirm-selectall">
                <input type="checkbox" id="pending-confirm-select-all"> เลือกทั้งหมดในหน้านี้
            </label>
            <button class="btn btn-primary btn-sm" id="pending-confirm-bulk-btn" disabled>
                <i class="fa fa-check"></i> ยืนยันที่เลือก (<span id="pending-confirm-selected-count">0</span>)
            </button>
        </div>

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

        <div class="pager-row">
            <button class="btn btn-default btn-sm" id="pending-confirm-prev">&laquo; ก่อนหน้า</button>
            <span id="pending-confirm-page-label">หน้า 1 / 1</span>
            <button class="btn btn-default btn-sm" id="pending-confirm-next">ถัดไป &raquo;</button>
            <div class="page-numbers" id="pending-confirm-pagenums"></div>
        </div>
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

        <div class="pager-row">
            <button class="btn btn-default btn-sm" id="review-list-prev">&laquo; ก่อนหน้า</button>
            <span id="review-list-page-label">หน้า 1 / 1</span>
            <button class="btn btn-default btn-sm" id="review-list-next">ถัดไป &raquo;</button>
            <div class="page-numbers" id="review-list-pagenums"></div>
        </div>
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
        <div class="pager-row">
            <button class="btn btn-default btn-sm" id="my-disputes-prev">&laquo; ก่อนหน้า</button>
            <span id="my-disputes-page-label">หน้า 1 / 1</span>
            <button class="btn btn-default btn-sm" id="my-disputes-next">ถัดไป &raquo;</button>
            <div class="page-numbers" id="my-disputes-pagenums"></div>
        </div>
    </section>

    <section class="panel-member" id="member-speech" aria-labelledby="member-speech-title">
        <div class="member-section-header">
            <h2 class="section-title tone-sound" id="member-speech-title"><span class="icon-chip"><i class="fa fa-volume-up" aria-hidden="true"></i></span> แจ้งการอ่านออกเสียง (คำอ่านผิด)</h2>
            <button class="btn btn-primary" id="speech-add-btn">
                <i class="fa fa-plus" aria-hidden="true"></i> แจ้งคำอ่านผิด
            </button>
        </div>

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

        <ul class="nav nav-tabs" id="speech-status-tabs">
            <li class="active" data-status="all"><a href="#">ทั้งหมด</a></li>
            <li data-status="pending"><a href="#">รอดำเนินการ</a></li>
            <li data-status="confirmed"><a href="#">ยืนยันแล้ว</a></li>
        </ul>

        <div class="table-scroll" role="region" tabindex="0" aria-labelledby="member-speech-title">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>คำต้นฉบับ</th>
                        <th>คำอ่านที่แจ้ง</th>
                        <th>หมายเหตุ</th>
                        <th>จำนวนยืนยัน</th>
                        <th>วันที่แจ้ง</th>
                        <th>สถานะ</th>
                    </tr>
                </thead>
                <tbody id="speech-list-body">
                    <tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>
                </tbody>
            </table>
        </div>

        <div class="pager-row">
            <button class="btn btn-default btn-sm" id="speech-list-prev">&laquo; ก่อนหน้า</button>
            <span id="speech-list-page-label">หน้า 1 / 1</span>
            <button class="btn btn-default btn-sm" id="speech-list-next">ถัดไป &raquo;</button>
            <div class="page-numbers" id="speech-list-pagenums"></div>
        </div>
    </section>

    <section class="panel-member panel-danger-zone" aria-labelledby="member-account-title">
        <h2 class="section-title tone-danger" id="member-account-title"><span class="icon-chip"><i class="fa fa-user-times" aria-hidden="true"></i></span> บัญชีผู้ใช้งาน</h2>
        <p class="section-description">
            การลบบัญชีจะลบข้อมูลส่วนตัวของคุณออกจากระบบอย่างถาวรและไม่สามารถกู้คืนได้
            ส่วนคำผิด-คำถูก/คำอ่านผิดที่คุณเคยแจ้งไว้จะยังแสดงอยู่เพื่อประโยชน์ของระบบ
            แต่จะเปลี่ยนชื่อผู้แจ้งเป็น "บัญชีที่ถูกลบ" แทนชื่อของคุณ
        </p>
        <button class="btn btn-outline-danger" id="delete-account-btn">
            <i class="fa fa-user-times"></i> ลบบัญชีผู้ใช้งาน
        </button>
    </section>
</main>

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
                    <input type="text" class="form-control" id="speech-words-speak" placeholder="เช่น สัง-คะ-ราด">
                </div>
                <div class="form-group">
                    <label for="speech-comments">หมายเหตุ (ถ้ามี)</label>
                    <textarea class="form-control" id="speech-comments" rows="2"></textarea>
                </div>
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
<script src="/web_assets/js/web-member-tabs.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-member-tabs.js') ?>" defer></script>
<script>
(function () {
    'use strict';

    var CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
    var currentStatus = 'all';
    var myListPage = 1;
    var myListHasMore = false;
    var myDisputesPage = 1;
    var myDisputesHasMore = false;

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // แสดงปุ่มตัวเลขหน้าให้กดข้ามไปหน้าไหนก็ได้โดยตรง (ไม่ใช่แค่ก่อนหน้า/ถัดไป)
    // ใช้ร่วมกันทั้ง 4 รายการที่แบ่งหน้าในหน้านี้ — ถ้าหน้าทั้งหมดมีไม่เกิน 7
    // หน้า แสดงครบทุกหมายเลข ถ้าเกินนั้นแสดงแบบย่อ (หน้าแรก, หน้าสุดท้าย, และ
    // หน้ารอบๆ หน้าปัจจุบัน คั่นด้วย "...") กันแถวปุ่มยาวเกินไปเวลามีหลักร้อย/พันหน้า
    function renderPageNumbers(containerId, currentPage, totalPages, onGoToPage) {
        var container = document.getElementById(containerId);
        if (!container) return;

        if (totalPages <= 1) {
            container.innerHTML = '';
            return;
        }

        var pages = [];
        if (totalPages <= 7) {
            for (var i = 1; i <= totalPages; i++) { pages.push(i); }
        } else {
            pages.push(1);
            var start = Math.max(2, currentPage - 1);
            var end = Math.min(totalPages - 1, currentPage + 1);
            if (start > 2) { pages.push('...'); }
            for (var j = start; j <= end; j++) { pages.push(j); }
            if (end < totalPages - 1) { pages.push('...'); }
            pages.push(totalPages);
        }

        var html = '';
        pages.forEach(function (p) {
            if (p === '...') {
                html += '<span class="ellipsis">&hellip;</span>';
            } else {
                html += '<button type="button"' + (p === currentPage ? ' class="active"' : '') +
                    ' data-page="' + p + '">' + p + '</button>';
            }
        });
        container.innerHTML = html;

        container.querySelectorAll('button[data-page]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var page = parseInt(btn.getAttribute('data-page'), 10);
                if (page !== currentPage) { onGoToPage(page); }
            });
        });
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
            document.getElementById('system-summary').textContent =
                'ภาพรวมทั้งระบบ: แจ้งแล้วทั้งหมด ' + res.data.total.toLocaleString('th-TH') +
                ' รายการ, ยืนยัน/แก้ไขแล้ว ' + res.data.confirmed.toLocaleString('th-TH') +
                ' รายการ, รอดำเนินการ ' + res.data.pending.toLocaleString('th-TH') +
                ' รายการ, ข้อโต้แย้งรอตรวจสอบ ' + res.data.pending_disputes.toLocaleString('th-TH') + ' รายการ';
        });
    }

    function loadMyList() {
        var tbody = document.getElementById('my-list-body');
        tbody.innerHTML = '<tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr>';

        fetch('workspace/member_api.php?action=my_list&status=' + encodeURIComponent(currentStatus) + '&page=' + myListPage)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                // หน้าที่ขอไว้อาจเกินช่วงไปแล้ว (เช่น กดแจ้งข้อโต้แย้งจนรายการ
                // ในสถานะที่กรองอยู่หมดไปจากหน้าสุดท้าย) — ดึงหน้าสุดท้ายที่ยัง
                // มีจริงแทน ไม่ปล่อยให้ค้างที่หน้าว่างเปล่าพร้อมป้าย "หน้า 3 / 2"
                if (res.page > res.total_pages) {
                    myListPage = res.total_pages;
                    loadMyList();
                    return;
                }
                myListHasMore = res.has_more;
                document.getElementById('my-list-page-label').textContent = 'หน้า ' + res.page + ' / ' + res.total_pages;
                renderPageNumbers('my-list-pagenums', res.page, res.total_pages, function (page) {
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
                    html += '<td>' + bookLink(row.tripitaka91_book, row.tripitaka91_page, row.tripitaka91_line) + '</td>';
                    html += '<td class="word-wrong">' + esc(row.tripitaka91_wordincorrect) + '</td>';
                    html += '<td class="word-correct">' + esc(row.tripitaka91_wordcorrect) + '</td>';
                    html += '<td>' + esc(row.tripitaka91_wordcorrectcomment) + '</td>';
                    html += '<td>' + esc(row.tripitaka91_dateadd) + '</td>';
                    html += '<td>' + statusBadge(row.book_suscess) + '</td>';
                    html += '<td>';
                    if (row.book_suscess == 1) {
                        html += '<button class="btn btn-xs btn-outline-danger btn-dispute" ' +
                            'data-book="' + esc(row.tripitaka91_book) + '" ' +
                            'data-page="' + esc(row.tripitaka91_page) + '" ' +
                            'data-line="' + esc(row.tripitaka91_line) + '"><i class="fa fa-undo"></i> แจ้งคืนการแก้ไข</button>';
                    }
                    html += '</td>';
                    html += '</tr>';
                });
                tbody.innerHTML = html;
            });
    }

    function loadMyDisputes() {
        var tbody = document.getElementById('my-disputes-body');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>';

        fetch('workspace/member_api.php?action=my_disputes&page=' + myDisputesPage)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                if (res.page > res.total_pages) {
                    myDisputesPage = res.total_pages;
                    loadMyDisputes();
                    return;
                }
                myDisputesHasMore = res.has_more;
                document.getElementById('my-disputes-page-label').textContent = 'หน้า ' + res.page + ' / ' + res.total_pages;
                renderPageNumbers('my-disputes-pagenums', res.page, res.total_pages, function (page) {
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
                    html += '<td>' + bookLink(row.tripitaka91_book, row.tripitaka91_page, row.tripitaka91_line) + '</td>';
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

    document.getElementById('my-list-prev').addEventListener('click', function () {
        if (myListPage > 1) { myListPage--; loadMyList(); }
    });
    document.getElementById('my-list-next').addEventListener('click', function () {
        if (myListHasMore) { myListPage++; loadMyList(); }
    });
    document.getElementById('my-disputes-prev').addEventListener('click', function () {
        if (myDisputesPage > 1) { myDisputesPage--; loadMyDisputes(); }
    });
    document.getElementById('my-disputes-next').addEventListener('click', function () {
        if (myDisputesHasMore) { myDisputesPage++; loadMyDisputes(); }
    });

    document.getElementById('my-list-body').addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-dispute');
        if (!btn) return;
        document.getElementById('dispute-book').textContent = btn.getAttribute('data-book');
        document.getElementById('dispute-page').textContent = btn.getAttribute('data-page');
        document.getElementById('dispute-line').textContent = btn.getAttribute('data-line');
        document.getElementById('dispute-comment').value = '';
        document.getElementById('dispute-error').style.display = 'none';
        document.getElementById('dispute-submit').setAttribute('data-book', btn.getAttribute('data-book'));
        document.getElementById('dispute-submit').setAttribute('data-page', btn.getAttribute('data-page'));
        document.getElementById('dispute-submit').setAttribute('data-line', btn.getAttribute('data-line'));
        window.jQuery('#disputeModal').modal('show');
    });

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
        body.set('line', btn.getAttribute('data-line'));
        body.set('comment', comment);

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
        var tbody = document.getElementById('pending-confirm-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        pendingConfirmSelected = {};
        updatePendingConfirmToolbar();
        document.getElementById('pending-confirm-select-all').checked = false;

        fetch('workspace/member_api.php?action=pending_confirm_list&page=' + pendingConfirmPage)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                if (res.page > res.total_pages) {
                    pendingConfirmPage = res.total_pages;
                    loadPendingConfirmList();
                    return;
                }
                document.getElementById('pending-confirm-page-label').textContent = 'หน้า ' + res.page + ' / ' + res.total_pages;
                renderPageNumbers('pending-confirm-pagenums', res.page, res.total_pages, function (page) {
                    pendingConfirmPage = page;
                    loadPendingConfirmList();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการที่รอยืนยันตอนนี้</td></tr>';
                    return;
                }

                var html = '';
                res.data.forEach(function (row) {
                    var disabled = row.is_self_reported || row.already_confirmed;
                    var key = pendingConfirmKey(row);
                    html += '<tr' + (disabled ? ' class="pending-confirm-row-disabled"' : '') + '>';
                    html += '<td>';
                    if (!disabled) {
                        html += '<input type="checkbox" class="pending-confirm-row-check" data-key="' + esc(key) + '">';
                    }
                    html += '</td>';
                    html += '<td>' + bookLink(row.book, row.page, row.line) + '</td>';
                    html += '<td class="word-wrong">' + esc(row.current_text) + '</td>';
                    html += '<td class="word-correct">' + esc(row.proposed_text) + '</td>';
                    html += '<td>' + esc(row.confirm_count) + '</td>';
                    html += '<td>';
                    if (row.is_self_reported) {
                        html += '<span class="confirm-note">คุณเป็นผู้แจ้งรายการนี้เอง</span>';
                    } else if (row.already_confirmed) {
                        html += '<span class="status-badge status-confirmed">ยืนยันแล้ว</span>';
                    } else {
                        html += '<button class="btn btn-xs btn-primary btn-pending-confirm-one" data-key="' + esc(key) + '"' +
                            ' data-book="' + esc(row.book) + '" data-page="' + esc(row.page) + '"' +
                            ' data-pagesub="' + esc(row.page_sub) + '" data-line="' + esc(row.line) + '">' +
                            '<i class="fa fa-check"></i> ยืนยัน</button>';
                    }
                    html += '</td></tr>';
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

    document.getElementById('pending-confirm-prev').addEventListener('click', function () {
        if (pendingConfirmPage > 1) { pendingConfirmPage--; loadPendingConfirmList(); }
    });
    document.getElementById('pending-confirm-next').addEventListener('click', function () {
        pendingConfirmPage++;
        loadPendingConfirmList();
    });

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
            return { book: p.book, page: p.page, page_sub: p.page_sub, line: p.line };
        })));

        return fetch('workspace/member_api.php', { method: 'POST', body: body }).then(function (r) { return r.json(); });
    }

    document.getElementById('pending-confirm-body').addEventListener('click', function (e) {
        var btn = e.target.closest('.btn-pending-confirm-one');
        if (!btn) return;
        submitPendingConfirm([{
            book: btn.getAttribute('data-book'),
            page: btn.getAttribute('data-page'),
            page_sub: btn.getAttribute('data-pagesub'),
            line: btn.getAttribute('data-line'),
        }]).then(function (res) {
            if (res.results && res.results[0] && !res.results[0].success) {
                window.alert(res.results[0].message || 'เกิดข้อผิดพลาด');
            }
            loadPendingConfirmList();
            loadSummary();
        });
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
    var reviewHasMore = false;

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
            return '<button class="btn btn-xs btn-primary btn-confirm-existing" ' + attrs +
                '><i class="fa fa-check"></i> ยืนยันคำแก้เดิม</button> ' +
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
        var tbody = document.getElementById('review-list-body');
        tbody.innerHTML = '<tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>';

        var qs = 'action=review_list&page=' + reviewPage + (reviewBucket ? '&bucket=' + encodeURIComponent(reviewBucket) : '');
        fetch('workspace/member_api.php?' + qs)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                // รายการนี้เปลี่ยนแปลงบ่อยจากการกระทำของสมาชิกเอง (เสนอ/ยืนยัน/
                // แจ้งไม่ตรง) ทำให้หน้าที่เคยอยู่อาจเกินช่วงไปทันทีหลังกดปุ่ม
                if (res.page > res.total_pages) {
                    reviewPage = res.total_pages;
                    loadReviewList();
                    return;
                }
                reviewHasMore = res.has_more;
                document.getElementById('review-list-page-label').textContent = 'หน้า ' + res.page + ' / ' + res.total_pages;
                renderPageNumbers('review-list-pagenums', res.page, res.total_pages, function (page) {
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

    document.getElementById('review-list-prev').addEventListener('click', function () {
        if (reviewPage > 1) { reviewPage--; loadReviewList(); }
    });
    document.getElementById('review-list-next').addEventListener('click', function () {
        if (reviewHasMore) { reviewPage++; loadReviewList(); }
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
    var speechListHasMore = false;

    function speechStatusBadge(speakSuscess) {
        return speakSuscess == 1
            ? '<span class="status-badge status-confirmed">ยืนยันแล้ว</span>'
            : '<span class="status-badge status-pending">รอดำเนินการ</span>';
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
        var tbody = document.getElementById('speech-list-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';

        fetch('workspace/member_api.php?action=speech_my_list&status=' + encodeURIComponent(speechStatus) + '&page=' + speechListPage)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">โหลดข้อมูลไม่สำเร็จ</td></tr>';
                    return;
                }
                if (res.page > res.total_pages) {
                    speechListPage = res.total_pages;
                    loadSpeechList();
                    return;
                }
                speechListHasMore = res.has_more;
                document.getElementById('speech-list-page-label').textContent = 'หน้า ' + res.page + ' / ' + res.total_pages;
                renderPageNumbers('speech-list-pagenums', res.page, res.total_pages, function (page) {
                    speechListPage = page;
                    loadSpeechList();
                });

                if (res.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการ</td></tr>';
                    return;
                }

                var html = '';
                res.data.forEach(function (row) {
                    html += '<tr>';
                    html += '<td>' + esc(row.words) + '</td>';
                    html += '<td>' + esc(row.words_speak) + '</td>';
                    html += '<td>' + esc(row.comments) + '</td>';
                    html += '<td>' + esc(row.words_comfirm) + '</td>';
                    html += '<td>' + esc(row.words_dataaddedit) + '</td>';
                    html += '<td>' + speechStatusBadge(row.speak_suscess) + '</td>';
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

    document.getElementById('speech-list-prev').addEventListener('click', function () {
        if (speechListPage > 1) { speechListPage--; loadSpeechList(); }
    });
    document.getElementById('speech-list-next').addEventListener('click', function () {
        if (speechListHasMore) { speechListPage++; loadSpeechList(); }
    });

    document.getElementById('speech-add-btn').addEventListener('click', function () {
        document.getElementById('speech-words').value = '';
        document.getElementById('speech-words-speak').value = '';
        document.getElementById('speech-comments').value = '';
        document.getElementById('speech-error').style.display = 'none';
        window.jQuery('#speechModal').modal('show');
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
        body.set('action', 'submit_speech');
        body.set('csrf_token', CSRF_TOKEN);
        body.set('words', words);
        body.set('words_speak', wordsSpeak);
        body.set('comments', comments);

        fetch('workspace/member_api.php', { method: 'POST', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res.success) {
                    errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                    errorBox.style.display = 'block';
                    return;
                }
                window.jQuery('#speechModal').modal('hide');
                loadSpeechList();
                loadSpeechSummary();
            });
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
                window.location.href = 'login.php';
            });
    });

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
