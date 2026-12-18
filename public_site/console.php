<?php
require_once 'workspace/member_session.php';
require_once 'workspace/db_connect.php';

if (!member_logged_in() && isset($_GET['workflow'])) {
    $workflow = ['disputes' => 'panel-dispute', 'speech' => 'panel-speech'][(string) $_GET['workflow']] ?? 'panel-editorial';
    $target = array_intersect_key($_GET, array_flip(['book', 'page', 'page_sub', 'line']));
    $_SESSION['editorial_return'] = 'console?' . http_build_query($target) . '#' . $workflow;
}
$db = new Database();
member_require_admin($db->getConnection());
require_once __DIR__.'/workspace/review_flag.php';
$communityEnabled=review_enabled($db->getConnection());
$communityReady=review_ready($db->getConnection());

$me = member_current();
$csrfToken = member_csrf_token();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>เครื่องมือผู้ดูแลระบบ - Tripitaka91</title>
    <link rel="shortcut icon" href="favicon.png">
    <link href="tri91_legacy/css/bootstrap.min.css" rel="stylesheet">
    <link href="tri91_legacy/font-awesome/css/font-awesome.min.css" rel="stylesheet">
    <link href="/web_assets/css/web-member.css?v=<?= filemtime(__DIR__ . '/web_assets/css/web-member.css') ?>" rel="stylesheet">
</head>
<body class="member-page admin-page">
<a class="sr-only sr-only-focusable member-skip" href="#member-main">ข้ามไปยังเนื้อหา</a>
<header class="member-header">
    <div class="brand-group">
        <button id="menu-toggle" aria-controls="member-sidebar" aria-expanded="false" aria-label="เมนูผู้ดูแลระบบ"><i class="fa fa-bars" aria-hidden="true"></i></button>
        <a class="member-brand" href="/"><i class="fa fa-book" aria-hidden="true"></i> Tripitaka91</a>
    </div>
    <div class="menu-search">
        <i class="fa fa-search" aria-hidden="true"></i>
        <input type="search" id="menu-query" aria-label="ค้นหาเมนูผู้ดูแลระบบ" placeholder="ค้นหาเมนูผู้ดูแลระบบ..." autocomplete="off" aria-controls="menu-results">
        <kbd>Ctrl K</kbd>
        <div id="menu-results" hidden></div>
    </div>
    <nav class="member-account-nav" aria-label="เมนูบัญชี">
        <a href="member"><i class="fa fa-user" aria-hidden="true"></i> หน้าสมาชิก</a>
        <a href="logout"><i class="fa fa-sign-out" aria-hidden="true"></i> ออกจากระบบ</a>
    </nav>
</header>
<aside id="member-sidebar">
    <nav id="member-tabs" aria-label="เมนูผู้ดูแลระบบ">
        <a href="#member-home"><i class="fa fa-home" aria-hidden="true"></i>ภาพรวมระบบ</a>
        <small>จัดการผู้ใช้งาน</small>
        <a href="#panel-users"><i class="fa fa-users" aria-hidden="true"></i>สมาชิกและสิทธิ์</a>
        <small>จัดการเนื้อหา</small>
        <a href="#panel-speech"><i class="fa fa-volume-up" aria-hidden="true"></i>คำอ่านผิด</a>
        <a href="#panel-dispute"><i class="fa fa-gavel" aria-hidden="true"></i>ข้อโต้แย้ง</a>
        <a href="#panel-editorial"><i class="fa fa-check-square-o" aria-hidden="true"></i>อนุมัติตัวบทและตรวจเสียง</a>
        <a href="#panel-review-flags"><i class="fa fa-flag" aria-hidden="true"></i>รายการปักหมุด</a>
        <a href="#panel-bulk-apply"><i class="fa fa-magic" aria-hidden="true"></i>แก้ไขแบบกลุ่ม</a>
        <small>ผลตรวจสอบ AI</small>
        <a href="#panel-llm-review"><i class="fa fa-search" aria-hidden="true"></i>ตรวจคำแก้ไขด้วย AI</a>
        <a href="#panel-speak-llm-review"><i class="fa fa-microphone" aria-hidden="true"></i>ตรวจคำอ่านด้วย AI</a>
        <small>ระบบ</small>
        <a href="#panel-activity"><i class="fa fa-list-alt" aria-hidden="true"></i>กิจกรรมผู้ดูแล</a>
    </nav>
    <a class="member-profile" href="member">
        <span class="avatar-circle" aria-hidden="true"><i class="fa fa-shield"></i></span>
        <span><strong><?= htmlspecialchars($me['name'] ?? $me['username'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><small>ผู้ดูแลระบบ</small></span>
        <i class="fa fa-angle-right" aria-hidden="true"></i>
    </a>
</aside>
<main id="member-main" tabindex="-1">
    <section id="member-home" aria-labelledby="home-title">
        <div class="member-hero">
            <h1 id="home-title">ภาพรวมผู้ดูแลระบบ</h1>
            <div>
                <a href="#panel-activity"><i class="fa fa-list-alt" aria-hidden="true"></i> ดูกิจกรรม</a>
                <a href="#panel-users"><i class="fa fa-users" aria-hidden="true"></i> จัดการสมาชิก</a>
            </div>
        </div>
        <div class="member-stats" id="my-summary-cards">
            <a class="stat-card" href="#panel-users" data-filter="ชื่อทั้งหมด">
                <span class="stat-label">สมาชิกทั้งหมด <i class="fa fa-users" aria-hidden="true"></i></span>
                <strong class="stat-value" id="u-stat-total">–</strong>
                <span class="stat-link">ดูรายชื่อ <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
            <a class="stat-card" href="#panel-users" data-filter="รอการยืนยัน">
                <span class="stat-label">รอการยืนยัน <i class="fa fa-clock-o" aria-hidden="true"></i></span>
                <strong class="stat-value" id="u-stat-pending">–</strong>
                <span class="stat-link">ดูรายชื่อ <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
            <a class="stat-card" href="#panel-users" data-filter="Admin">
                <span class="stat-label">ผู้ดูแลระบบ <i class="fa fa-shield" aria-hidden="true"></i></span>
                <strong class="stat-value" id="u-stat-admins">–</strong>
                <span class="stat-link">ดูรายชื่อ <i class="fa fa-angle-right" aria-hidden="true"></i></span>
            </a>
        </div>
        <h2>จัดการเนื้อหา</h2>
        <div class="member-grid">
            <a href="#panel-speech">
                <svg viewBox="0 0 64 64" aria-hidden="true"><path fill="white" d="M8 25h10l14-12v38L18 39H8z"/><path d="M18 25v14m21-16q9 9 0 18m6-24q15 15 0 30m6-36q21 21 0 42"/></svg>
                <strong>คำอ่านผิด</strong>
                <span><small>ยืนยันคำอ่าน</small></span>
            </a>
            <a href="#panel-dispute">
                <svg viewBox="0 0 64 64" aria-hidden="true"><path d="M24 48h27q6 0 6-6V26q0-6-6-6H24q-6 0-6 6v16q0 6 6 6h17l10 8v-8"/><path fill="white" d="M12 10h27q6 0 6 6v16q0 6-6 6H23l-11 9v-9q-6 0-6-6V16q0-6 6-6z"/><path d="M15 20h21m-21 8h13"/></svg>
                <strong>ข้อโต้แย้ง</strong>
                <span><small>พิจารณาคำร้อง</small></span>
            </a>
            <a href="#panel-review-flags">
                <svg viewBox="0 0 64 64" aria-hidden="true"><path fill="white" d="M15 12c13-9 21 9 36 0v26c-15 9-23-9-36 0z"/><path d="M15 8v48m-6 0h12"/></svg>
                <strong>รายการปักหมุด</strong>
                <span><small>ตรวจจุดที่ไม่ตรง</small></span>
            </a>
            <a href="#panel-bulk-apply">
                <svg viewBox="0 0 64 64" aria-hidden="true"><path fill="white" d="M18 17H8v39h32v-9"/><path fill="white" d="M17 8h28v38H17z"/><path d="M24 17h14m-14 7h10m-10 7h5"/><path fill="#b6cac4" d="M32 36l18-18 6 6-18 18-8 2z"/><path d="M46 22l6 6"/></svg>
                <strong>แก้ไขแบบกลุ่ม</strong>
                <span><small>ดูตัวอย่างก่อนแก้ไข</small></span>
            </a>
        </div>
        <h2>ผลตรวจสอบ AI</h2>
        <div class="member-grid ai-tools">
            <a href="#panel-llm-review"><strong><i class="fa fa-search" aria-hidden="true"></i> ตรวจคำแก้ไขด้วย AI</strong><span>ทบทวนคำผิดและคำถูกที่ AI ระบุว่าน่าสงสัย</span></a>
            <a href="#panel-speak-llm-review"><strong><i class="fa fa-microphone" aria-hidden="true"></i> ตรวจคำอ่านด้วย AI</strong><span>ตรวจคำอ่านที่ควรแก้ไขหรือยังไม่แน่ชัด</span></a>
        </div>
    </section>
    <div class="tab-panel" id="panel-users">

        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-users"></i></span> จัดการสมาชิกและสิทธิ์</h3>

            <div class="filter-row">
                <select id="u-filter">
                    <option value="ชื่อทั้งหมด">สมาชิกทั้งหมด</option>
                    <option value="Admin">Admin</option>
                    <option value="ผู้มีสิทธิ์ยืนยันเสียงอ่าน">ผู้มีสิทธิ์ยืนยันเสียงอ่าน</option>
                    <option value="ผู้มีสิทธิ์ยืนยันคำผิด-คำถูก">ผู้มีสิทธิ์ยืนยันคำผิด-คำถูก</option>
                    <option value="รอการยืนยัน">รอการยืนยัน</option>
                </select>
                <input type="text" id="u-search" placeholder="ค้นหาด้วยชื่อผู้ใช้/ชื่อจริง">
                <button class="btn btn-primary btn-sm" id="u-search-btn"><i class="fa fa-search"></i> ค้นหา</button>
            </div>

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Username</th><th>ชื่อ</th><th>อีเมล</th><th>สถานะ</th><th>สิทธิ์</th><th>การดำเนินการ</th>
                        </tr>
                    </thead>
                    <tbody id="u-list-body"><tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="u-list-pager"></div>
        </div>
    </div>

    <!-- ===================== คำอ่านผิด ===================== -->
    <div class="tab-panel" id="panel-speech">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-volume-up"></i></span> ยืนยัน/แก้ไขคำอ่านผิด</h3>

            <ul class="nav nav-tabs" id="speech-admin-tabs">
                <li class="active" data-opt="0"><a href="#">รอยืนยัน</a></li>
                <li data-opt="1"><a href="#">ยืนยันแล้ว (รอใช้งานจริง)</a></li>
            </ul>

            <div style="margin:10px 0;">
                <label style="font-weight:normal; margin-right:14px;">
                    <input type="checkbox" id="speech-select-all"> เลือกทั้งหมดในหน้านี้
                </label>
                <button class="btn btn-sm btn-primary" id="speech-bulk-confirm-btn" style="display:none;">
                    <i class="fa fa-check"></i> ยืนยันที่เลือก
                </button>
                <button class="btn btn-sm btn-danger" id="speech-bulk-apply-btn" style="display:none;">
                    <i class="fa fa-bolt"></i> ใช้งานจริงที่เลือก
                </button>
                <span id="speech-bulk-status" style="margin-left:10px; color:#666;"></span>
            </div>

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th style="width:30px;"></th>
                            <th>คำต้นฉบับ</th><th>คำอ่านที่แจ้ง</th><th>ผู้แจ้ง</th><th>จำนวนยืนยัน</th><th>วันที่แจ้ง</th><th>การดำเนินการ</th>
                        </tr>
                    </thead>
                    <tbody id="speech-admin-body"><tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="speech-admin-pager"></div>
        </div>
    </div>

    <!-- ===================== ข้อโต้แย้ง ===================== -->
    <div class="tab-panel" id="panel-editorial" data-csrf="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>" data-community="<?= $communityEnabled ? '1' : '0' ?>">
        <section class="panel-member">
            <h2>อนุมัติตัวบทและตรวจเสียง</h2>
            <?php if ($communityReady): ?>
            <details>
                <summary>จัดการผู้เชี่ยวชาญตรวจชำระ</summary>
                <p>สิทธิ์นี้ใช้บันทึกผลตรวจในหน้าอภิปราย การอนุมัติตัวบทยังเป็นหน้าที่ของผู้ดูแล<?= $communityEnabled ? '' : ' · ระบบชุมชนยังปิดอยู่ มอบสิทธิ์ล่วงหน้าได้' ?></p>
                <label>ชื่อบัญชีสมาชิก <input id="review-expert-name" maxlength="150"></label>
                <label>สาขา <input id="review-specialty" maxlength="150"></label>
                <label>วันสิ้นสุดสิทธิ์ (ถ้ามี) <input type="date" id="review-expiry"></label>
                <div id="review-expert-actions"></div>
                <p id="review-expert-result" role="status"></p>
            </details>
            <?php endif; ?>
            <form id="editorial-text-form" class="form-inline">
                <label for="editorial-book">เล่ม</label><input class="form-control" id="editorial-book" name="book" type="number" min="1" max="91" required>
                <label for="editorial-page">หน้า</label><input class="form-control" id="editorial-page" name="page" type="number" min="1" required>
                <label for="editorial-sub">หน้าย่อย</label><input class="form-control" id="editorial-sub" name="page_sub" maxlength="1" size="2">
                <label for="editorial-line">บรรทัด</label><input class="form-control" id="editorial-line" name="line" type="number" min="1" required>
                <button type="submit" class="btn btn-primary">เปิดคำเสนอแก้</button>
            </form>
            <p id="editorial-status" role="status" aria-live="polite"></p>
            <div id="editorial-text-result"></div>
            <div class="pager-row" id="editorial-text-pager"></div>
            <audio id="editorial-audio" controls hidden></audio>
        </section>
        <section class="panel-member">
            <h2>คิวตรวจเสียงหลังแก้ตัวบท</h2>
            <div class="editorial-sort-picker" id="editorial-audio-sort">
                <label>เรียงตาม <select class="form-control"><option value="status">สถานะ</option><option value="position">เล่ม/หน้า/บรรทัด</option><option value="date">วันที่นำคำแก้ขึ้นใช้</option></select></label>
                <button type="button" class="btn btn-default btn-sm"></button>
            </div>
            <div id="editorial-audio-list"></div>
            <div class="pager-row" id="editorial-audio-list-pager"></div>
        </section>
        <section class="panel-member">
            <h2>ข้อโต้แย้งคำอ่าน</h2>
            <div class="editorial-sort-picker" id="editorial-dispute-sort">
                <label>เรียงตาม <select class="form-control"><option value="date">วันที่แจ้ง</option><option value="word">คำต้นฉบับ</option><option value="reading">คำอ่าน</option><option value="reporter">ผู้แจ้ง</option></select></label>
                <button type="button" class="btn btn-default btn-sm"></button>
            </div>
            <div id="editorial-speech-disputes"></div>
            <div class="pager-row" id="editorial-speech-disputes-pager"></div>
        </section>
    </div>

    <div class="tab-panel" id="panel-dispute">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-gavel"></i></span> ตรวจสอบข้อโต้แย้งการแก้ไข</h3>

            <ul class="nav nav-tabs" id="dispute-admin-tabs">
                <li class="active" data-opt="0"><a href="#">รอตรวจสอบ</a></li>
                <li data-opt="1"><a href="#">ตรวจสอบแล้ว</a></li>
            </ul>

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>เล่ม/หน้า/บรรทัด</th><th>ผู้แจ้ง</th><th>ความเห็น</th><th>เนื้อหาปัจจุบัน</th><th>วันที่แจ้ง</th><th>การดำเนินการ</th>
                        </tr>
                    </thead>
                    <tbody id="dispute-admin-body"><tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="dispute-admin-pager"></div>
        </div>
    </div>

    <!-- ===================== ปักหมุดไม่ตรง (log_edit_invalid_flag) ===================== -->
    <div class="tab-panel" id="panel-review-flags">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-flag"></i></span> ตรวจสอบรายการที่สมาชิกปักหมุดว่าไม่ตรง</h3>
            <p class="text-muted" style="margin-top:-10px; margin-bottom:16px;">
                รายการที่สมาชิกแจ้งว่าคำผิด-คำถูกที่รายงานไว้หาไม่พบในเนื้อหาปัจจุบัน หรือไม่มีอะไรต้องแก้ไข
                — อนุมัติเพื่อลบรายการ log_edit ที่ยังไม่ถูกแก้ไขของตำแหน่งนั้น หรือปฏิเสธถ้าพิจารณาแล้วยังควรเก็บไว้
            </p>

            <button class="btn btn-default btn-sm" id="review-flags-recompute-btn" style="margin-bottom:16px;">
                <i class="fa fa-refresh"></i> คำนวณกลุ่มรายการใหม่ทั้งหมด (bucket)
            </button>

            <ul class="nav nav-tabs" id="review-flags-admin-tabs">
                <li class="active" data-opt="0"><a href="#">รอตรวจสอบ</a></li>
                <li data-opt="1"><a href="#">ตรวจสอบแล้ว</a></li>
            </ul>

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>เล่ม/หน้า/บรรทัด</th><th>ผู้ปักหมุด</th><th>เหตุผล</th><th>เนื้อหาปัจจุบัน</th><th>วันที่แจ้ง</th><th>การดำเนินการ</th>
                        </tr>
                    </thead>
                    <tbody id="review-flags-admin-body"><tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="review-flags-admin-pager"></div>
        </div>
    </div>

    <!-- ===================== แก้ไขอัตโนมัติแบบกลุ่ม (bulk apply) ===================== -->
    <div class="tab-panel" id="panel-bulk-apply">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-magic"></i></span> แก้ไขอัตโนมัติแบบกลุ่ม (auto_apply / manual_fulltext)</h3>
            <p class="text-muted" style="margin-top:-10px; margin-bottom:16px;">
                ใช้กับรายการ log_edit ที่ระบบตรวจแล้วว่าปลอดภัย (คำตอบไม่ขัดแย้งกัน หรือมีคนพิมพ์คำแก้เต็มบรรทัดไว้แล้วตรงกับเนื้อหาปัจจุบัน)
                ตรวจสอบตัวอย่างก่อนเสมอ แล้วค่อยยืนยันรันจริง — ระบบจะเขียนประวัติย้อนกลับ (log_edit_history) ก่อนแก้ไขทุกครั้ง
                ย้อนกลับรายการที่แก้ไปแล้วได้ผ่านแท็บ "ข้อโต้แย้ง" เหมือนการแก้ไขปกติ
            </p>

            <button class="btn btn-default btn-sm" id="bulk-apply-preview-btn" style="margin-bottom:16px;">
                <i class="fa fa-search"></i> ตรวจสอบตัวอย่างก่อนรัน (dry-run)
            </button>

            <div id="bulk-apply-summary" style="margin-bottom:16px;"></div>

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr><th>เล่ม/หน้า/บรรทัด</th><th>กลุ่ม</th><th>เนื้อหาเดิม</th><th>เนื้อหาใหม่</th></tr>
                    </thead>
                    <tbody id="bulk-apply-sample-body"><tr><td colspan="4" class="text-center">กด "ตรวจสอบตัวอย่างก่อนรัน" เพื่อเริ่ม</td></tr></tbody>
                </table>
            </div>

            <div class="pager-row" id="bulk-apply-pager"></div>
            <button class="btn btn-danger" id="bulk-apply-execute-btn" style="margin-top:16px;" disabled>
                <i class="fa fa-bolt"></i> ยืนยันรันจริง
            </button>
        </div>
    </div>

    <!-- ===================== ผลตรวจสอบ AI (log_edit_llm_verdict) ===================== -->
    <div class="tab-panel" id="panel-llm-review">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-balance-scale"></i></span> ผลตรวจสอบความสมเหตุสมผลโดย AI</h3>
            <p class="text-muted" style="margin-top:-10px; margin-bottom:16px;">
                ผลจากการตรวจ auto_apply / manual_fulltext ด้วย AI (<code>tools/log_edit_bulk_review/llm_review.py</code>,
                รันจากเครื่องผู้ดูแลระบบเอง ไม่ใช่จากหน้านี้) หน้านี้เป็นมุมมองอ่านอย่างเดียว ไม่มีปุ่มนำไปใช้จริง
                — การนำไปใช้จริงยังทำผ่าน <code>bulk_apply_safe.py --verdicts-file</code> เท่านั้น
            </p>

            <div id="llm-review-summary" style="margin-bottom:16px;"></div>

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr><th>กลุ่ม</th><th>ปลอดภัย (ok)</th><th>น่าสงสัย (suspicious)</th><th>ไม่มั่นใจ (uncertain)</th></tr>
                    </thead>
                    <tbody id="llm-review-crosstab-body"><tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>

            <div class="pager-row" id="llm-review-crosstab-pager"></div>
            <h4 style="margin-top:24px;">รายการที่ถูกตีว่าน่าสงสัย/ไม่มั่นใจ</h4>
            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr><th>เล่ม/หน้า/บรรทัด</th><th>กลุ่ม</th><th>คำตัดสิน</th><th>เหตุผล</th><th>วันที่ตรวจ</th></tr>
                    </thead>
                    <tbody id="llm-review-sample-body"><tr><td colspan="5" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="llm-review-pager"></div>
        </div>
    </div>

    <!-- ===================== ตรวจคำอ่าน AI (log_speak_llm_verdict) ===================== -->
    <div class="tab-panel" id="panel-speak-llm-review">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-microphone"></i></span> ตรวจคำอ่านออกเสียงโดย AI</h3>
            <p class="text-muted" style="margin-top:-10px; margin-bottom:16px;">
                ผลจาก <code>tools/log_speak_review/llm_review.py</code> (รันจากเครื่องผู้ดูแลระบบเอง) — ต่างจากแท็บ
                "ผลตรวจสอบ AI" (log_edit) ตรงที่หน้านี้ให้กดใช้งานจริงได้เลย เพราะ AI เป็นคน "แต่ง" คำอ่านใหม่เองด้วย
                ไม่ใช่แค่ตัดสินของที่คนแจ้งไว้แล้ว — คำตัดสิน "ok" (คำอ่านเดิมถูกอยู่แล้ว แค่จัดรูปแบบใหม่ด้วยขีด)
                กดใช้งานจริงเป็นชุดได้เลย ส่วน "needs_fix"/"uncertain" (AI เสนอคำอ่านใหม่ หรือไม่มั่นใจ) ต้องมีแอดมินตรวจ
                ทีละรายการก่อนเสมอ
            </p>

            <div id="speak-llm-summary" style="margin-bottom:16px;"></div>

            <button class="btn btn-sm btn-primary" id="speak-llm-apply-ok-btn">
                <i class="fa fa-bolt"></i> ใช้งานจริงรายการ "ok" ทั้งหมด (ทำเป็นชุด)
            </button>
            <span id="speak-llm-apply-ok-status" style="margin-left:10px; color:#666;"></span>

            <h4 style="margin-top:24px;">รายการรอตรวจ (needs_fix / uncertain)</h4>
            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr><th>คำบาลี</th><th>คำอ่านปัจจุบัน</th><th>AI เสนอ</th><th>คำตัดสิน</th><th>เหตุผล</th><th>การดำเนินการ</th></tr>
                    </thead>
                    <tbody id="speak-llm-pending-body"><tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="speak-llm-pager"></div>
        </div>
    </div>

    <!-- ===================== Log กิจกรรม ===================== -->
    <div class="tab-panel" id="panel-activity">
        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-list-alt"></i></span> Log กิจกรรมแอดมิน</h3>
            <div class="table-scroll">
                <table class="table table-striped">
                    <thead><tr><th>เวลา</th><th>ผู้ดำเนินการ</th><th>กิจกรรม</th></tr></thead>
                    <tbody id="activity-list-body"><tr><td colspan="3" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row" id="activity-list-pager"></div>
        </div>
    </div>

</main>

<!-- Modal: รีเซ็ตรหัสผ่าน -->
<div class="modal fade" id="resetPassModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">รีเซ็ตรหัสผ่าน: <span id="reset-pass-username"></span></h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>รหัสผ่านใหม่ (อย่างน้อย 6 ตัวอักษร)</label>
                    <input type="text" class="form-control" id="reset-pass-value">
                </div>
                <div class="alert alert-danger" id="reset-pass-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="reset-pass-submit">บันทึก</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ใช้งานคำอ่านจริง -->
<div class="modal fade" id="speechApplyModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">ยืนยันใช้งานคำอ่าน: <span id="speech-apply-words"></span></h4>
            </div>
            <div class="modal-body">
                <p>การใช้งานจริงจะล้างไฟล์เสียงที่แคชไว้ของคำนี้ทั้งหมด เพื่อให้สร้างใหม่ด้วยคำอ่านนี้</p>
                <div class="form-group">
                    <label>คำอ่านที่จะใช้จริง</label>
                    <input type="text" class="form-control" id="speech-apply-book-speak" readonly>
                </div>
                <div class="alert alert-danger" id="speech-apply-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="speech-apply-submit">ยืนยันใช้งานจริง</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ปักหมุดไม่ตรง approve/reject -->
<div class="modal fade" id="reviewFlagResolveModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="review-flag-resolve-title"></h4>
            </div>
            <div class="modal-body">
                <p id="review-flag-resolve-desc"></p>
                <div class="alert alert-danger" id="review-flag-resolve-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-danger" id="review-flag-resolve-submit">ยืนยัน</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ยืนยันรัน bulk-apply จริง -->
<div class="modal fade" id="bulkApplyConfirmModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">ยืนยันรันการแก้ไขอัตโนมัติจริง</h4>
            </div>
            <div class="modal-body">
                <p id="bulk-apply-confirm-desc"></p>
                <div class="alert alert-danger" id="bulk-apply-confirm-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-danger" id="bulk-apply-confirm-submit">ยืนยัน</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: แก้ไขคำอ่านเองแล้วยอมรับ (speak LLM review) -->
<div class="modal fade" id="speakLlmEditAcceptModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title">แก้ไขคำอ่านเอง: <span id="speak-llm-edit-words"></span></h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label>คำอ่านที่จะใช้จริง (เว้นวรรคด้วยขีด -)</label>
                    <input type="text" class="form-control" id="speak-llm-edit-words-speak">
                </div>
                <div class="alert alert-danger" id="speak-llm-edit-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-primary" id="speak-llm-edit-submit">บันทึกและใช้งานจริง</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal: ข้อโต้แย้ง revert/reject -->
<div class="modal fade" id="disputeResolveModal" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal">&times;</button>
                <h4 class="modal-title" id="dispute-resolve-title"></h4>
            </div>
            <div class="modal-body">
                <p id="dispute-resolve-desc"></p>
                <div class="alert alert-danger" id="dispute-resolve-error" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">ยกเลิก</button>
                <button type="button" class="btn btn-danger" id="dispute-resolve-submit">ยืนยัน</button>
            </div>
        </div>
    </div>
</div>

<script src="tri91_legacy/js/jquery.js"></script>
<script src="tri91_legacy/js/bootstrap.min.js"></script>
<script src="/web_assets/js/web-list-pager.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-list-pager.js') ?>"></script>
<script src="/web_assets/js/web-member-tabs.js?v=<?= filemtime(__DIR__ . '/web_assets/js/web-member-tabs.js') ?>" defer></script>
<script src="/web_assets/js/editorial-admin.js?v=<?= filemtime(__DIR__ . '/web_assets/js/editorial-admin.js') ?>" defer></script>
<script>
(function () {
    'use strict';

    var CSRF_TOKEN = <?php echo json_encode($csrfToken); ?>;
    var ME_USERNAME = <?php echo json_encode($me['username']); ?>;

    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    // URLSearchParams(obj) ไม่รองรับ value ที่เป็น array (จะ toString() รวมเป็น
    // สตริงเดียวคั่นด้วย comma แทนที่จะส่งเป็น key[]=v1&key[]=v2 หลายรายการ) —
    // ฟังก์ชันนี้ไล่ใส่เองเพื่อให้ PHP ฝั่ง $_POST['key'] ได้ array จริงๆ เวลามี
    // ค่าเป็น array (เช่น words: ['a','b']) ส่วน value ปกติพฤติกรรมเดิมทุกอย่าง
    function buildParams(obj) {
        var p = new URLSearchParams();
        Object.keys(obj || {}).forEach(function (key) {
            var value = obj[key];
            if (Array.isArray(value)) {
                value.forEach(function (item) { p.append(key + '[]', item); });
            } else {
                p.append(key, value);
            }
        });
        return p;
    }

    var sortableLists = {
        users_list: 'u-list-body', speech_admin_list: 'speech-admin-body',
        dispute_list: 'dispute-admin-body', review_flags_list: 'review-flags-admin-body',
        bulk_apply_preview: 'bulk-apply-sample-body', llm_review_summary: 'llm-review-sample-body',
        speak_llm_review_summary: 'speak-llm-pending-body', activity_log_list: 'activity-list-body'
    };

    function api(action, params, method) {
        method = method || 'GET';
        if (method === 'GET') {
            var qs = buildParams(Object.assign({ action: action }, params || {}, window.tri91ListPager.sortParams(sortableLists[action])));
            return fetch('workspace/admin_api.php?' + qs.toString()).then(function (r) { return r.json(); });
        }
        var body = buildParams(Object.assign({ action: action, csrf_token: CSRF_TOKEN }, params || {}));
        return fetch('workspace/admin_api.php', { method: 'POST', body: body }).then(function (r) { return r.json(); });
    }

    // โหลดข้อมูลเมื่อเปิดเครื่องมือครั้งแรก
    var panelsLoaded = {};
    var panelLoaders = {
        'panel-users': function () { loadUsersList(); },
        'panel-speech': function () { loadSpeechAdminList(); },
        'panel-dispute': function () { loadDisputeAdminList(); },
        'panel-review-flags': function () { loadReviewFlagsAdminList(); },
        'panel-llm-review': function () { loadLlmReviewSummary(); },
        'panel-speak-llm-review': function () { loadSpeakLlmReviewSummary(); },
        'panel-activity': function () { loadActivityList(); },
    };

    document.getElementById('member-main').addEventListener('panelchange', function (event) {
        var panelId = event.detail.id;
        var source = event.detail.source;
        if (panelId === 'panel-users' && source && source.dataset.filter) {
            document.getElementById('u-filter').value = source.dataset.filter;
            document.getElementById('u-search').value = '';
            uPage = 1;
            panelsLoaded[panelId] = false;
        }
        if (panelLoaders[panelId] && !panelsLoaded[panelId]) {
            panelsLoaded[panelId] = true;
            panelLoaders[panelId]();
        }
    });

    // ===== สมาชิก/สิทธิ์ =====
    var uPage = 1;

    function loadUsersSummary() {
        api('users_summary').then(function (res) {
            if (!res.success) return;
            document.getElementById('u-stat-total').textContent = res.data.total;
            document.getElementById('u-stat-pending').textContent = res.data.pending;
            document.getElementById('u-stat-admins').textContent = res.data.admins;
        });
    }

    function userRowActions(u) {
        var html = '';
        if (u.active == 0) {
            html += '<button class="btn btn-xs btn-primary act-confirm-regis" data-username="' + esc(u.username) + '"><i class="fa fa-check"></i> ยืนยันสมัคร</button>';
        }
        if (u.level_access == 1) {
            if (u.username !== ME_USERNAME) {
                html += '<button class="btn btn-xs btn-outline-danger act-set-admin" data-username="' + esc(u.username) + '" data-grant="0"><i class="fa fa-user-times"></i> ยกเลิก Admin</button>';
            }
        } else {
            html += '<button class="btn btn-xs btn-default act-set-admin" data-username="' + esc(u.username) + '" data-grant="1"><i class="fa fa-user-plus"></i> ตั้งเป็น Admin</button>';
        }
        if (u.permission_voice == 1) {
            html += '<button class="btn btn-xs btn-outline-danger act-set-voice" data-username="' + esc(u.username) + '" data-grant="0"><i class="fa fa-microphone-slash"></i> ยกเลิกสิทธิ์เสียง</button>';
        } else {
            html += '<button class="btn btn-xs btn-default act-set-voice" data-username="' + esc(u.username) + '" data-grant="1"><i class="fa fa-microphone"></i> ให้สิทธิ์เสียง</button>';
        }
        if (u.permission_logedit == 1) {
            html += '<button class="btn btn-xs btn-outline-danger act-set-logedit" data-username="' + esc(u.username) + '" data-grant="0"><i class="fa fa-times"></i> ยกเลิกสิทธิ์คำแก้</button>';
        } else {
            html += '<button class="btn btn-xs btn-default act-set-logedit" data-username="' + esc(u.username) + '" data-grant="1"><i class="fa fa-check-square-o"></i> ให้สิทธิ์คำแก้</button>';
        }
        html += '<button class="btn btn-xs btn-default act-reset-pass" data-username="' + esc(u.username) + '"><i class="fa fa-key"></i> รีเซ็ตรหัสผ่าน</button>';
        return html;
    }

    function loadUsersList() {
        var isCurrent = window.tri91ListPager.begin('u-list-pager');
        var tbody = document.getElementById('u-list-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('users_list', {
            filter: document.getElementById('u-filter').value,
            search: document.getElementById('u-search').value,
            page: uPage
        }).then(function (res) {
            if (!isCurrent()) return;
            if (res.success) {
                uPage = res.page;
                window.tri91ListPager.render('u-list-pager', res, function (page) {
                    uPage = page;
                    loadUsersList();
                });
            }
            if (!res.success || res.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการ</td></tr>';
                return;
            }
            var html = '';
            res.data.forEach(function (u) {
                html += '<tr>';
                html += '<td>' + esc(u.username) + '</td>';
                html += '<td>' + esc(u.firstName) + ' ' + esc(u.lastName) + '</td>';
                html += '<td>' + esc(u.email) + '</td>';
                html += '<td>' + (u.active == 1
                    ? '<span class="status-badge status-confirmed">ใช้งานได้</span>'
                    : '<span class="status-badge status-pending">รอยืนยัน</span>') + '</td>';
                html += '<td>' + (u.level_access == 1 ? '<span class="status-badge status-admin">Admin</span>' : '-')
                    + (u.permission_voice == 1 ? ' <span class="status-badge status-confirmed">สิทธิ์เสียง</span>' : '')
                    + (u.permission_logedit == 1 ? ' <span class="status-badge status-confirmed">สิทธิ์คำแก้</span>' : '') + '</td>';
                html += '<td>' + userRowActions(u) + '</td>';
                html += '</tr>';
            });
            tbody.innerHTML = html;
        });
    }

    document.getElementById('u-filter').addEventListener('change', function () { uPage = 1; loadUsersList(); });
    document.getElementById('u-search-btn').addEventListener('click', function () { uPage = 1; loadUsersList(); });

    document.getElementById('u-list-body').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        var username = btn.getAttribute('data-username');

        if (btn.classList.contains('act-confirm-regis')) {
            if (!confirm('ยืนยันการสมัครของ "' + username + '"?')) return;
            api('confirm_registration', { username: username }, 'POST').then(function () { loadUsersList(); loadUsersSummary(); });
        } else if (btn.classList.contains('act-set-admin')) {
            var grant = btn.getAttribute('data-grant');
            if (!confirm((grant === '1' ? 'ตั้งให้ ' : 'ยกเลิกสิทธิ์ Admin ของ ') + '"' + username + '" ?')) return;
            api('set_admin', { username: username, grant: grant }, 'POST').then(function (res) {
                if (!res.success) { alert(res.message); return; }
                loadUsersList(); loadUsersSummary();
            });
        } else if (btn.classList.contains('act-set-voice')) {
            var grantV = btn.getAttribute('data-grant');
            api('set_voice_permission', { username: username, grant: grantV }, 'POST').then(function () { loadUsersList(); });
        } else if (btn.classList.contains('act-set-logedit')) {
            var grantL = btn.getAttribute('data-grant');
            api('set_logedit_permission', { username: username, grant: grantL }, 'POST').then(function (res) {
                if (!res.success) { alert(res.message); return; }
                loadUsersList();
            });
        } else if (btn.classList.contains('act-reset-pass')) {
            document.getElementById('reset-pass-username').textContent = username;
            document.getElementById('reset-pass-value').value = '';
            document.getElementById('reset-pass-error').style.display = 'none';
            document.getElementById('reset-pass-submit').setAttribute('data-username', username);
            window.jQuery('#resetPassModal').modal('show');
        }
    });

    document.getElementById('reset-pass-submit').addEventListener('click', function () {
        var username = this.getAttribute('data-username');
        var pass = document.getElementById('reset-pass-value').value;
        var errorBox = document.getElementById('reset-pass-error');
        api('reset_password', { username: username, new_password: pass }, 'POST').then(function (res) {
            if (!res.success) {
                errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                errorBox.style.display = 'block';
                return;
            }
            window.jQuery('#resetPassModal').modal('hide');
        });
    });

    // ===== คำอ่านผิด =====
    var speechOpt = '0';
    var speechPage = 1;

    function speechUpdateBulkButtons() {
        document.getElementById('speech-bulk-confirm-btn').style.display = speechOpt === '0' ? '' : 'none';
        document.getElementById('speech-bulk-apply-btn').style.display = speechOpt === '1' ? '' : 'none';
    }

    function speechSelectedWords() {
        return Array.prototype.map.call(
            document.querySelectorAll('#speech-admin-body input.speech-row-check:checked'),
            function (el) { return el.getAttribute('data-words'); }
        );
    }

    function loadSpeechAdminList() {
        var isCurrent = window.tri91ListPager.begin('speech-admin-pager');
        var tbody = document.getElementById('speech-admin-body');
        tbody.innerHTML = '<tr><td colspan="7" class="text-center">กำลังโหลด...</td></tr>';
        document.getElementById('speech-select-all').checked = false;
        document.getElementById('speech-bulk-status').textContent = '';
        speechUpdateBulkButtons();
        api('speech_admin_list', { opt: speechOpt, page: speechPage }).then(function (res) {
            if (!isCurrent()) return;
            if (res.success) {
                speechPage = res.page;
                window.tri91ListPager.render('speech-admin-pager', res, function (page) {
                    speechPage = page;
                    loadSpeechAdminList();
                });
            }
            if (!res.success || res.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center">ไม่พบรายการ</td></tr>';
                return;
            }
            var html = '';
            res.data.forEach(function (row) {
                html += '<tr>';
                html += '<td><input type="checkbox" class="speech-row-check" data-words="' + esc(row.words) + '"></td>';
                html += '<td>' + esc(row.words) + '</td>';
                html += '<td>' + esc(row.words_speak) + '</td>';
                html += '<td>' + esc(row.username) + '</td>';
                html += '<td>' + esc(row.words_comfirm) + '</td>';
                html += '<td>' + esc(row.words_dataaddedit_local || row.words_dataaddedit) + '</td>';
                html += '<td>';
                if (speechOpt === '0') {
                    html += '<button class="btn btn-xs btn-default act-speech-confirm" data-words="' + esc(row.words) + '"><i class="fa fa-check"></i> ยืนยัน</button>';
                } else {
                    html += '<button class="btn btn-xs btn-primary act-speech-apply" data-words="' + esc(row.words) + '" data-speak="' + esc(row.words_speak) + '"><i class="fa fa-bolt"></i> ใช้งานจริง</button>';
                }
                html += '</td></tr>';
            });
            tbody.innerHTML = html;
        });
    }

    document.getElementById('speech-admin-tabs').addEventListener('click', function (e) {
        var li = e.target.closest('li');
        if (!li) return;
        e.preventDefault();
        Array.prototype.forEach.call(document.querySelectorAll('#speech-admin-tabs li'), function (el) { el.classList.remove('active'); });
        li.classList.add('active');
        speechOpt = li.getAttribute('data-opt');
        speechPage = 1;
        loadSpeechAdminList();
    });

    document.getElementById('speech-select-all').addEventListener('change', function () {
        var checked = this.checked;
        Array.prototype.forEach.call(document.querySelectorAll('#speech-admin-body input.speech-row-check'), function (el) {
            el.checked = checked;
        });
    });

    document.getElementById('speech-bulk-confirm-btn').addEventListener('click', function () {
        var words = speechSelectedWords();
        if (words.length === 0) {
            alert('กรุณาเลือกอย่างน้อย 1 รายการ');
            return;
        }
        if (!confirm('ยืนยัน ' + words.length + ' คำที่เลือก?')) return;
        var statusEl = document.getElementById('speech-bulk-status');
        statusEl.textContent = 'กำลังดำเนินการ...';
        api('speech_confirm_bulk', { words: words }, 'POST').then(function (res) {
            statusEl.textContent = res.message || '';
            loadSpeechAdminList();
        });
    });

    document.getElementById('speech-bulk-apply-btn').addEventListener('click', function () {
        var words = speechSelectedWords();
        if (words.length === 0) {
            alert('กรุณาเลือกอย่างน้อย 1 รายการ');
            return;
        }
        if (!confirm(
            'ใช้งานจริง ' + words.length + ' คำที่เลือก? การกระทำนี้จะแทนที่คำอ่านในทุกบรรทัด/หัวข้อธรรม/พจนานุกรม ' +
            'ที่มีคำเหล่านี้ และลบไฟล์เสียงแคชที่เกี่ยวข้องให้สร้างใหม่ (ยังไม่มีระบบย้อนกลับสำหรับส่วนนี้)'
        )) return;
        var statusEl = document.getElementById('speech-bulk-status');
        statusEl.textContent = 'กำลังดำเนินการ (อาจใช้เวลาสักครู่)...';
        api('speech_apply_bulk', { words: words }, 'POST').then(function (res) {
            statusEl.textContent = res.message || '';
            loadSpeechAdminList();
        });
    });

    document.getElementById('speech-admin-body').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        if (btn.classList.contains('act-speech-confirm')) {
            api('speech_confirm', { words: btn.getAttribute('data-words') }, 'POST').then(function (res) {
                alert(res.message);
                loadSpeechAdminList();
            });
        } else if (btn.classList.contains('act-speech-apply')) {
            document.getElementById('speech-apply-words').textContent = btn.getAttribute('data-words');
            document.getElementById('speech-apply-book-speak').value = btn.getAttribute('data-speak') || '';
            document.getElementById('speech-apply-error').style.display = 'none';
            document.getElementById('speech-apply-submit').setAttribute('data-words', btn.getAttribute('data-words'));
            window.jQuery('#speechApplyModal').modal('show');
        }
    });

    document.getElementById('speech-apply-submit').addEventListener('click', function () {
        var words = this.getAttribute('data-words');
        var bookSpeak = document.getElementById('speech-apply-book-speak').value;
        var errorBox = document.getElementById('speech-apply-error');
        api('speech_apply', { words: words, book_speak: '{' + words + ':' + bookSpeak + '}' }, 'POST').then(function (res) {
            if (!res.success) {
                errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                errorBox.style.display = 'block';
                return;
            }
            window.jQuery('#speechApplyModal').modal('hide');
            loadSpeechAdminList();
        });
    });

    // ===== ข้อโต้แย้ง =====
    var disputeOpt = '0';
    var disputePage = 1;

    function loadDisputeAdminList() {
        var isCurrent = window.tri91ListPager.begin('dispute-admin-pager');
        var tbody = document.getElementById('dispute-admin-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('dispute_list', { opt: disputeOpt, page: disputePage }).then(function (res) {
            if (!isCurrent()) return;
            if (res.success) {
                disputePage = res.page;
                window.tri91ListPager.render('dispute-admin-pager', res, function (page) {
                    disputePage = page;
                    loadDisputeAdminList();
                });
            }
            if (!res.success || res.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการ</td></tr>';
                return;
            }
            var html = '';
            res.data.forEach(function (row) {
                var loc = 'เล่ม ' + esc(row.tripitaka91_book) + ' / หน้า ' + esc(row.tripitaka91_page)
                    + (row.tripitaka91_page_sub ? esc(row.tripitaka91_page_sub) : '') + ' / บรรทัด ' + esc(row.tripitaka91_line);
                html += '<tr>';
                html += '<td><a href="tripitaka91.php?book=' + esc(row.tripitaka91_book) + '&page=' + esc(row.tripitaka91_page) + '&line=' + esc(row.tripitaka91_line) + '" target="_blank">' + loc + '</a></td>';
                html += '<td>' + esc(row.users) + '</td>';
                html += '<td>' + esc(row.comments) + '</td>';
                html += '<td>' + esc(row.current_book_detail) + '</td>';
                html += '<td>' + esc(row.dateadd) + '</td>';
                html += '<td>';
                if (disputeOpt === '0') {
                    html += '<button class="btn btn-xs btn-primary act-dispute-revert" data-book="' + esc(row.tripitaka91_book) + '" data-page="' + esc(row.tripitaka91_page) + '" data-pagesub="' + esc(row.tripitaka91_page_sub) + '" data-line="' + esc(row.tripitaka91_line) + '"><i class="fa fa-undo"></i> ย้อนกลับ</button>';
                    html += '<button class="btn btn-xs btn-outline-danger act-dispute-reject" data-book="' + esc(row.tripitaka91_book) + '" data-page="' + esc(row.tripitaka91_page) + '" data-pagesub="' + esc(row.tripitaka91_page_sub) + '" data-line="' + esc(row.tripitaka91_line) + '"><i class="fa fa-times"></i> ปฏิเสธ</button>';
                }
                html += '</td></tr>';
            });
            tbody.innerHTML = html;
        });
    }

    document.getElementById('dispute-admin-tabs').addEventListener('click', function (e) {
        var li = e.target.closest('li');
        if (!li) return;
        e.preventDefault();
        Array.prototype.forEach.call(document.querySelectorAll('#dispute-admin-tabs li'), function (el) { el.classList.remove('active'); });
        li.classList.add('active');
        disputeOpt = li.getAttribute('data-opt');
        disputePage = 1;
        loadDisputeAdminList();
    });

    document.getElementById('dispute-admin-body').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        var isRevert = btn.classList.contains('act-dispute-revert');
        var isReject = btn.classList.contains('act-dispute-reject');
        if (!isRevert && !isReject) return;

        document.getElementById('dispute-resolve-title').textContent = isRevert ? 'ยืนยันการย้อนกลับ' : 'ยืนยันการปฏิเสธ';
        document.getElementById('dispute-resolve-desc').textContent = isRevert
            ? 'จะคืนค่าเนื้อหาเดิมก่อนแก้ไข และเปิดให้เสนอแก้ไขใหม่อีกครั้ง'
            : 'จะปิดข้อโต้แย้งนี้ และคงเนื้อหาที่แก้ไขแล้วไว้เหมือนเดิม';
        document.getElementById('dispute-resolve-error').style.display = 'none';
        var submitBtn = document.getElementById('dispute-resolve-submit');
        submitBtn.setAttribute('data-book', btn.getAttribute('data-book'));
        submitBtn.setAttribute('data-page', btn.getAttribute('data-page'));
        submitBtn.setAttribute('data-pagesub', btn.getAttribute('data-pagesub'));
        submitBtn.setAttribute('data-line', btn.getAttribute('data-line'));
        submitBtn.setAttribute('data-resolve-action', isRevert ? 'revert' : 'reject');
        window.jQuery('#disputeResolveModal').modal('show');
    });

    document.getElementById('dispute-resolve-submit').addEventListener('click', function () {
        var errorBox = document.getElementById('dispute-resolve-error');
        api('dispute_resolve', {
            book: this.getAttribute('data-book'),
            page: this.getAttribute('data-page'),
            page_sub: this.getAttribute('data-pagesub'),
            line: this.getAttribute('data-line'),
            resolve_action: this.getAttribute('data-resolve-action')
        }, 'POST').then(function (res) {
            if (!res.success) {
                errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                errorBox.style.display = 'block';
                return;
            }
            window.jQuery('#disputeResolveModal').modal('hide');
            loadDisputeAdminList();
        });
    });

    // ===== ปักหมุดไม่ตรง (log_edit_invalid_flag) =====
    var reviewFlagsOpt = '0';
    var reviewFlagsPage = 1;

    function loadReviewFlagsAdminList() {
        var isCurrent = window.tri91ListPager.begin('review-flags-admin-pager');
        var tbody = document.getElementById('review-flags-admin-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('review_flags_list', { opt: reviewFlagsOpt, page: reviewFlagsPage }).then(function (res) {
            if (!isCurrent()) return;
            if (res.success) {
                reviewFlagsPage = res.page;
                window.tri91ListPager.render('review-flags-admin-pager', res, function (page) {
                    reviewFlagsPage = page;
                    loadReviewFlagsAdminList();
                });
            }
            if (!res.success || res.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการ</td></tr>';
                return;
            }
            var html = '';
            res.data.forEach(function (row) {
                var loc = 'เล่ม ' + esc(row.tripitaka91_book) + ' / หน้า ' + esc(row.tripitaka91_page)
                    + (row.tripitaka91_page_sub ? esc(row.tripitaka91_page_sub) : '') + ' / บรรทัด ' + esc(row.tripitaka91_line);
                html += '<tr>';
                html += '<td><a href="tripitaka91.php?book=' + esc(row.tripitaka91_book) + '&page=' + esc(row.tripitaka91_page) + '&line=' + esc(row.tripitaka91_line) + '" target="_blank">' + loc + '</a></td>';
                html += '<td>' + esc(row.users) + ' (' + esc(row.flag_count) + ')</td>';
                html += '<td>' + esc(row.reasons) + '</td>';
                html += '<td>' + esc(row.current_book_detail) + '</td>';
                html += '<td>' + esc(row.dateadd) + '</td>';
                html += '<td>';
                if (reviewFlagsOpt === '0') {
                    html += '<button class="btn btn-xs btn-danger act-flag-approve" data-book="' + esc(row.tripitaka91_book) + '" data-page="' + esc(row.tripitaka91_page) + '" data-pagesub="' + esc(row.tripitaka91_page_sub) + '" data-line="' + esc(row.tripitaka91_line) + '"><i class="fa fa-trash"></i> อนุมัติ+ลบ</button>';
                    html += '<button class="btn btn-xs btn-outline-danger act-flag-reject" data-book="' + esc(row.tripitaka91_book) + '" data-page="' + esc(row.tripitaka91_page) + '" data-pagesub="' + esc(row.tripitaka91_page_sub) + '" data-line="' + esc(row.tripitaka91_line) + '"><i class="fa fa-times"></i> ปฏิเสธ</button>';
                }
                html += '</td></tr>';
            });
            tbody.innerHTML = html;
        });
    }

    document.getElementById('review-flags-admin-tabs').addEventListener('click', function (e) {
        var li = e.target.closest('li');
        if (!li) return;
        e.preventDefault();
        Array.prototype.forEach.call(document.querySelectorAll('#review-flags-admin-tabs li'), function (el) { el.classList.remove('active'); });
        li.classList.add('active');
        reviewFlagsOpt = li.getAttribute('data-opt');
        reviewFlagsPage = 1;
        loadReviewFlagsAdminList();
    });

    document.getElementById('review-flags-recompute-btn').addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        api('review_recompute_all', {}, 'POST').then(function (res) {
            btn.disabled = false;
            if (!res.success) {
                window.alert(res.message || 'เกิดข้อผิดพลาด');
                return;
            }
            window.alert('คำนวณกลุ่มรายการใหม่เรียบร้อยแล้ว');
        });
    });

    document.getElementById('review-flags-admin-body').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        var isApprove = btn.classList.contains('act-flag-approve');
        var isReject = btn.classList.contains('act-flag-reject');
        if (!isApprove && !isReject) return;

        document.getElementById('review-flag-resolve-title').textContent = isApprove ? 'ยืนยันการอนุมัติ+ลบ' : 'ยืนยันการปฏิเสธ';
        document.getElementById('review-flag-resolve-desc').textContent = isApprove
            ? 'จะลบรายการ log_edit ที่ยังไม่ถูกแก้ไขของตำแหน่งนี้ทั้งหมด (ไม่สามารถย้อนกลับได้)'
            : 'จะปิดการปักหมุดนี้ และคงรายการ log_edit ไว้เหมือนเดิม';
        document.getElementById('review-flag-resolve-error').style.display = 'none';
        var submitBtn = document.getElementById('review-flag-resolve-submit');
        submitBtn.setAttribute('data-book', btn.getAttribute('data-book'));
        submitBtn.setAttribute('data-page', btn.getAttribute('data-page'));
        submitBtn.setAttribute('data-pagesub', btn.getAttribute('data-pagesub'));
        submitBtn.setAttribute('data-line', btn.getAttribute('data-line'));
        submitBtn.setAttribute('data-resolve-action', isApprove ? 'approve_delete' : 'reject');
        window.jQuery('#reviewFlagResolveModal').modal('show');
    });

    document.getElementById('review-flag-resolve-submit').addEventListener('click', function () {
        var errorBox = document.getElementById('review-flag-resolve-error');
        api('review_flags_resolve', {
            book: this.getAttribute('data-book'),
            page: this.getAttribute('data-page'),
            page_sub: this.getAttribute('data-pagesub'),
            line: this.getAttribute('data-line'),
            resolve_action: this.getAttribute('data-resolve-action')
        }, 'POST').then(function (res) {
            if (!res.success) {
                errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                errorBox.style.display = 'block';
                return;
            }
            window.jQuery('#reviewFlagResolveModal').modal('hide');
            loadReviewFlagsAdminList();
        });
    });

    // ===== แก้ไขอัตโนมัติแบบกลุ่ม (bulk apply) =====
    // ไม่ลงทะเบียนใน panelLoaders โดยตั้งใจ -- ต้องกด "ตรวจสอบตัวอย่างก่อนรัน"
    // เองเสมอ ไม่ auto-run ตอนเปิดแท็บ เพราะเป็นการสแกนทั้งฐานข้อมูล
    var bulkApplyHasFreshPreview = false;
    var bulkApplyPreviewRequested = false;

    function renderBulkApplySummary(data) {
        var html = '<strong>ปลอดภัยทั้งหมด: ' + esc(data.total_safe) + '</strong>'
            + ' (auto_apply: ' + esc(data.counts.auto_apply || 0) + ', manual_fulltext: ' + esc(data.counts.manual_fulltext || 0) + ')';
        if (data.stale_mismatch > 0) {
            html += '<br><span class="text-muted">พบ ' + esc(data.stale_mismatch) + ' รายการที่ bucket ที่แคชไว้ไม่ตรงกับข้อมูลจริงแล้ว (จะไม่ถูกรวมในการรันจริง)</span>';
        }
        document.getElementById('bulk-apply-summary').innerHTML = html;
    }

    function renderBulkApplySamples(rows) {
        var tbody = document.getElementById('bulk-apply-sample-body');
        if (rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center">ไม่พบรายการ</td></tr>';
            return;
        }
        var html = '';
        rows.forEach(function (row) {
            var loc = 'เล่ม ' + esc(row.book) + ' / หน้า ' + esc(row.page) + (row.page_sub ? esc(row.page_sub) : '') + ' / บรรทัด ' + esc(row.line);
            html += '<tr>';
            html += '<td><a href="tripitaka91.php?book=' + esc(row.book) + '&page=' + esc(row.page) + '&line=' + esc(row.line) + '" target="_blank">' + loc + '</a></td>';
            html += '<td>' + esc(row.bucket) + '</td>';
            html += '<td>' + esc(row.old_text) + '</td>';
            html += '<td>' + esc(row.new_text) + '</td>';
            html += '</tr>';
        });
        tbody.innerHTML = html;
    }

    function loadBulkApplyPreview(page = 1) {
        bulkApplyPreviewRequested = true;
        var isCurrent = window.tri91ListPager.begin('bulk-apply-pager');
        var btn = document.getElementById('bulk-apply-preview-btn');
        var execBtn = document.getElementById('bulk-apply-execute-btn');
        btn.disabled = true;
        execBtn.disabled = true;
        bulkApplyHasFreshPreview = false;
        document.getElementById('bulk-apply-sample-body').innerHTML = '<tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>';
        api('bulk_apply_preview', {page: page}).then(function (res) {
            if (!isCurrent()) return;
            btn.disabled = false;
            if (!res.success) {
                window.alert(res.message || 'เกิดข้อผิดพลาด');
                return;
            }
            renderBulkApplySummary(res.data);
            renderBulkApplySamples(res.data.rows);
            window.tri91ListPager.render('bulk-apply-pager', res.data, loadBulkApplyPreview);
            if (res.data.total_safe > 0) {
                execBtn.disabled = false;
                bulkApplyHasFreshPreview = true;
                execBtn.setAttribute('data-total-safe', res.data.total_safe);
            }
        });
    }

    document.getElementById('bulk-apply-preview-btn').addEventListener('click', function () { loadBulkApplyPreview(); });

    document.getElementById('bulk-apply-execute-btn').addEventListener('click', function () {
        if (!bulkApplyHasFreshPreview) { return; }
        var total = this.getAttribute('data-total-safe') || '0';
        document.getElementById('bulk-apply-confirm-desc').textContent =
            'จะแก้ไข ' + total + ' ตำแหน่งที่ปลอดภัยทันที (เขียนประวัติย้อนกลับไว้ก่อนทุกครั้ง) ต้องการดำเนินการต่อหรือไม่?';
        document.getElementById('bulk-apply-confirm-error').style.display = 'none';
        window.jQuery('#bulkApplyConfirmModal').modal('show');
    });

    document.getElementById('bulk-apply-confirm-submit').addEventListener('click', function () {
        var errorBox = document.getElementById('bulk-apply-confirm-error');
        var submitBtn = this;
        submitBtn.disabled = true;
        api('bulk_apply_execute', {}, 'POST').then(function (res) {
            submitBtn.disabled = false;
            if (!res.success) {
                errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                errorBox.style.display = 'block';
                return;
            }
            window.jQuery('#bulkApplyConfirmModal').modal('hide');
            // บังคับให้ต้องกด "ตรวจสอบตัวอย่าง" ใหม่ก่อนรันซ้ำอีกครั้งเสมอ ไม่ให้
            // preview เดิมค้างเปิดปุ่มรันจริงต่อได้โดยไม่เช็คซ้ำ
            document.getElementById('bulk-apply-execute-btn').disabled = true;
            bulkApplyHasFreshPreview = false;
            window.alert('รันเสร็จแล้ว: auto_apply ' + res.data.applied.auto_apply + ' + manual_fulltext ' + res.data.applied.manual_fulltext
                + ' รายการ, ข้าม ' + res.data.skipped_count + ' รายการ');
            loadBulkApplyPreview();
        });
    });

    // ===== ผลตรวจสอบ AI (log_edit_llm_verdict, อ่านอย่างเดียว) =====
    var LLM_BUCKET_LABELS = {
        auto_apply: 'auto_apply',
        manual_fulltext: 'manual_fulltext',
        __resolved__: 'ถูกแก้ไปแล้ว / ไม่อยู่ใน backlog แล้ว',
    };

    function renderLlmReviewCrossTab(data) {
        document.getElementById('llm-review-summary').innerHTML =
            '<strong>ตรวจแล้วทั้งหมด: ' + esc(data.total_reviewed) + ' ตำแหน่ง</strong>';

        var tbody = document.getElementById('llm-review-crosstab-body');
        window.tri91ListPager.local('llm-review-crosstab-pager', Object.keys(data.cross_tab), function (buckets) {
            if (buckets.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center">ยังไม่มีผลตรวจสอบ</td></tr>';
                return;
            }
            var html = '';
            buckets.forEach(function (bucket) {
                var row = data.cross_tab[bucket] || {};
                html += '<tr>';
                html += '<td>' + esc(LLM_BUCKET_LABELS[bucket] || bucket) + '</td>';
                html += '<td>' + esc(row.ok || 0) + '</td>';
                html += '<td>' + esc(row.suspicious || 0) + '</td>';
                html += '<td>' + esc(row.uncertain || 0) + '</td>';
                html += '</tr>';
            });
            tbody.innerHTML = html;
        });
    }

    function renderLlmReviewSamples(rows) {
        var tbody = document.getElementById('llm-review-sample-body');
        if (!rows || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center">ไม่พบรายการ</td></tr>';
            return;
        }
        var html = '';
        rows.forEach(function (row) {
            var loc = 'เล่ม ' + esc(row.book_id) + ' / หน้า ' + esc(row.book_pages) + (row.book_pages_sub ? esc(row.book_pages_sub) : '') + ' / บรรทัด ' + esc(row.book_lines);
            html += '<tr>';
            html += '<td><a href="tripitaka91.php?book=' + esc(row.book_id) + '&page=' + esc(row.book_pages) + '&line=' + esc(row.book_lines) + '" target="_blank">' + loc + '</a></td>';
            html += '<td>' + esc(LLM_BUCKET_LABELS[row.bucket] || row.bucket || '-') + '</td>';
            html += '<td>' + esc(row.verdict) + '</td>';
            html += '<td>' + esc(row.reason || '') + '</td>';
            html += '<td>' + esc(row.reviewed_at) + '</td>';
            html += '</tr>';
        });
        tbody.innerHTML = html;
    }

    function loadLlmReviewSummary(page = 1) {
        var isCurrent = window.tri91ListPager.begin('llm-review-pager');
        document.getElementById('llm-review-crosstab-body').innerHTML = '<tr><td colspan="4" class="text-center">กำลังโหลด...</td></tr>';
        document.getElementById('llm-review-sample-body').innerHTML = '<tr><td colspan="5" class="text-center">กำลังโหลด...</td></tr>';
        api('llm_review_summary', {page: page}).then(function (res) {
            if (!isCurrent()) return;
            if (!res.success) {
                window.alert(res.message || 'เกิดข้อผิดพลาด');
                return;
            }
            renderLlmReviewCrossTab(res.data);
            renderLlmReviewSamples(res.data.data);
            window.tri91ListPager.render('llm-review-pager', res.data, loadLlmReviewSummary);
        });
    }

    // ===== ตรวจคำอ่าน AI (log_speak_llm_verdict) =====
    var SPEAK_LLM_VERDICT_LABELS = { ok: 'ok (ปลอดภัย)', needs_fix: 'needs_fix (AI เสนอคำอ่านใหม่)', uncertain: 'uncertain (ไม่มั่นใจ)' };

    function renderSpeakLlmSummary(counts) {
        var parts = [];
        ['ok', 'needs_fix', 'uncertain'].forEach(function (v) {
            var c = counts[v] || { total: 0, pending: 0, done: 0 };
            parts.push(
                '<strong>' + esc(SPEAK_LLM_VERDICT_LABELS[v] || v) + '</strong>: ' + esc(c.total) +
                ' (รอดำเนินการ ' + esc(c.pending) + ', เสร็จแล้ว ' + esc(c.done) + ')'
            );
        });
        document.getElementById('speak-llm-summary').innerHTML = parts.join(' &nbsp;|&nbsp; ');
    }

    function renderSpeakLlmPending(rows) {
        var tbody = document.getElementById('speak-llm-pending-body');
        if (!rows || rows.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่มีรายการรอตรวจ</td></tr>';
            return;
        }
        var html = '';
        rows.forEach(function (row) {
            html += '<tr>';
            html += '<td>' + esc(row.words) + '</td>';
            html += '<td>' + esc(row.current_words_speak) + '</td>';
            html += '<td>' + esc(row.suggested_words_speak || '(ไม่มีคำเสนอ)') + '</td>';
            html += '<td>' + esc(SPEAK_LLM_VERDICT_LABELS[row.verdict] || row.verdict) + '</td>';
            html += '<td>' + esc(row.reason || '') + '</td>';
            html += '<td>';
            if (row.suggested_words_speak) {
                html += '<button class="btn btn-xs btn-primary act-speak-llm-accept" data-words="' + esc(row.words) + '"><i class="fa fa-check"></i> ยอมรับคำเสนอ</button> ';
            }
            html += '<button class="btn btn-xs btn-default act-speak-llm-edit" data-words="' + esc(row.words) + '" data-speak="' + esc(row.suggested_words_speak || row.current_words_speak) + '"><i class="fa fa-pencil"></i> แก้ไขเอง</button> ';
            html += '<button class="btn btn-xs btn-outline-danger act-speak-llm-reject" data-words="' + esc(row.words) + '"><i class="fa fa-times"></i> ปฏิเสธ</button>';
            html += '</td></tr>';
        });
        tbody.innerHTML = html;
    }

    var speakLlmPage = 1;

    function loadSpeakLlmReviewSummary(page = speakLlmPage) {
        var isCurrent = window.tri91ListPager.begin('speak-llm-pager');
        document.getElementById('speak-llm-summary').textContent = 'กำลังโหลด...';
        document.getElementById('speak-llm-pending-body').innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('speak_llm_review_summary', {page: page}).then(function (res) {
            if (!isCurrent()) return;
            if (!res.success) {
                window.alert(res.message || 'เกิดข้อผิดพลาด');
                return;
            }
            renderSpeakLlmSummary(res.data.counts);
            speakLlmPage = res.data.page;
            renderSpeakLlmPending(res.data.data);
            window.tri91ListPager.render('speak-llm-pager', res.data, loadSpeakLlmReviewSummary);
        });
    }

    document.getElementById('speak-llm-apply-ok-btn').addEventListener('click', function () {
        if (!confirm('ใช้งานจริงรายการ "ok" ทั้งหมดที่ยังไม่ได้ทำ? จะทำเป็นชุดๆ จนกว่าจะหมด (อาจใช้เวลาสักครู่ถ้ามีจำนวนมาก)')) return;
        var btn = this;
        var statusEl = document.getElementById('speak-llm-apply-ok-status');
        btn.disabled = true;
        var totalApplied = 0, totalSkipped = 0, totalFailed = 0;

        function runBatch() {
            statusEl.textContent = 'กำลังดำเนินการ... (ใช้งานจริงแล้ว ' + totalApplied + ')';
            api('speak_llm_apply_ok', {}, 'POST').then(function (res) {
                if (!res.success) {
                    statusEl.textContent = res.message || 'เกิดข้อผิดพลาด';
                    btn.disabled = false;
                    return;
                }
                totalApplied += res.data.applied;
                totalSkipped += res.data.skipped;
                totalFailed += res.data.failed;
                if (res.data.remaining) {
                    runBatch();
                } else {
                    statusEl.textContent = 'เสร็จสิ้น: ใช้งานจริง ' + totalApplied + ', ข้าม ' + totalSkipped + ', ล้มเหลว ' + totalFailed;
                    btn.disabled = false;
                    loadSpeakLlmReviewSummary();
                }
            });
        }
        runBatch();
    });

    document.getElementById('speak-llm-pending-body').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        var words = btn.getAttribute('data-words');

        if (btn.classList.contains('act-speak-llm-accept')) {
            if (!confirm('ยอมรับคำเสนอของ AI สำหรับ "' + words + '" และใช้งานจริง?')) return;
            api('speak_llm_resolve', { words: words, resolve_action: 'accept' }, 'POST').then(function (res) {
                if (!res.success) { alert(res.message); return; }
                loadSpeakLlmReviewSummary();
            });
        } else if (btn.classList.contains('act-speak-llm-edit')) {
            document.getElementById('speak-llm-edit-words').textContent = words;
            document.getElementById('speak-llm-edit-words-speak').value = btn.getAttribute('data-speak') || '';
            document.getElementById('speak-llm-edit-error').style.display = 'none';
            document.getElementById('speak-llm-edit-submit').setAttribute('data-words', words);
            window.jQuery('#speakLlmEditAcceptModal').modal('show');
        } else if (btn.classList.contains('act-speak-llm-reject')) {
            if (!confirm('ปฏิเสธคำเสนอของ AI สำหรับ "' + words + '"? จะไม่มีการแก้ไขคำอ่านในระบบ')) return;
            api('speak_llm_resolve', { words: words, resolve_action: 'reject' }, 'POST').then(function (res) {
                if (!res.success) { alert(res.message); return; }
                loadSpeakLlmReviewSummary();
            });
        }
    });

    document.getElementById('speak-llm-edit-submit').addEventListener('click', function () {
        var words = this.getAttribute('data-words');
        var wordsSpeak = document.getElementById('speak-llm-edit-words-speak').value;
        var errorBox = document.getElementById('speak-llm-edit-error');
        api('speak_llm_resolve', { words: words, resolve_action: 'edit_accept', words_speak: wordsSpeak }, 'POST').then(function (res) {
            if (!res.success) {
                errorBox.textContent = res.message || 'เกิดข้อผิดพลาด';
                errorBox.style.display = 'block';
                return;
            }
            window.jQuery('#speakLlmEditAcceptModal').modal('hide');
            loadSpeakLlmReviewSummary();
        });
    });

    // ===== Log กิจกรรม =====
    var activityPage = 1;

    function loadActivityList() {
        var isCurrent = window.tri91ListPager.begin('activity-list-pager');
        var tbody = document.getElementById('activity-list-body');
        tbody.innerHTML = '<tr><td colspan="3" class="text-center">กำลังโหลด...</td></tr>';
        api('activity_log_list', { page: activityPage }).then(function (res) {
            if (!isCurrent()) return;
            if (res.success) {
                activityPage = res.page;
                window.tri91ListPager.render('activity-list-pager', res, function (page) {
                    activityPage = page;
                    loadActivityList();
                });
            }
            if (!res.success || res.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="3" class="text-center">ไม่พบรายการ</td></tr>';
                return;
            }
            var html = '';
            res.data.forEach(function (row) {
                html += '<tr><td>' + esc(row.timestamp) + '</td><td>' + esc(row.user_email) + '</td><td>' + esc(row.activity) + '</td></tr>';
            });
            tbody.innerHTML = html;
        });
    }

    var sortTable = window.tri91ListPager.bindSort;
    sortTable('u-list-body', ['username', 'name', 'email', 'status', 'permissions'], function () {
        uPage = 1;
        loadUsersList();
    });
    sortTable('speech-admin-body', [null, 'word', 'reading', 'reporter', 'confirmations', 'date'], function () {
        speechPage = 1;
        loadSpeechAdminList();
    });
    sortTable('dispute-admin-body', ['position', 'reporter', 'note', 'text', 'date'], function () {
        disputePage = 1;
        loadDisputeAdminList();
    }, {sort: 'date', direction: 'desc'});
    sortTable('review-flags-admin-body', ['position', 'reporter', 'note', 'text', 'date'], function () {
        reviewFlagsPage = 1;
        loadReviewFlagsAdminList();
    }, {sort: 'date', direction: 'desc'});
    sortTable('bulk-apply-sample-body', ['position'], function () {
        if (bulkApplyPreviewRequested) loadBulkApplyPreview();
    }, {sort: 'position', direction: 'asc'});
    sortTable('llm-review-sample-body', ['position', 'group', 'verdict', 'note', 'date'], function () {
        loadLlmReviewSummary(1);
    }, {sort: 'date', direction: 'desc'});
    sortTable('speak-llm-pending-body', ['word', 'reading', 'proposed', 'verdict', 'note'], function () {
        loadSpeakLlmReviewSummary(1);
    });
    sortTable('activity-list-body', ['date', 'actor', 'activity'], function () {
        activityPage = 1;
        loadActivityList();
    }, {sort: 'date', direction: 'desc'});

    loadUsersSummary();
})();
</script>
</body>
</html>
