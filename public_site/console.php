<?php
require_once 'workspace/member_session.php';
require_once 'workspace/db_connect.php';

$db = new Database();
member_require_admin($db->getConnection());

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
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root{
            --navy:#2c3e50; --navy-dark:#233140; --teal:#18bc9c; --teal-dark:#149d82;
            --amber:#f39c12; --amber-dark:#c87f0a; --red:#e74c3c; --red-dark:#c0392b;
            --blue:#2980b9;
            --bg:#f3f5f8; --card:#ffffff; --border:#e6e9ef;
            --text:#2c3e50; --text-muted:#8a94a6;
            --radius:12px; --radius-sm:8px;
            --shadow:0 2px 10px rgba(32,45,65,.06); --shadow-hover:0 8px 24px rgba(32,45,65,.10);
        }
        *{ box-sizing:border-box; }
        body{
            font-family:"Noto Sans Thai","Segoe UI","Lato",sans-serif;
            background:var(--bg); color:var(--text); -webkit-font-smoothing:antialiased;
        }
        .navbar-member{
            background:linear-gradient(135deg, var(--navy) 0%, var(--navy-dark) 100%);
            border:0; box-shadow:0 2px 12px rgba(0,0,0,.15); margin-bottom:28px;
        }
        .navbar-member .navbar-brand{ color:#fff !important; font-weight:600; display:flex; align-items:center; gap:10px; }
        .navbar-member .navbar-brand i{ color:var(--teal); }
        .navbar-member .navbar-text{ color:rgba(255,255,255,.85) !important; }
        .navbar-member a{ color:var(--teal) !important; font-weight:500; }
        .navbar-member a:hover{ color:#fff !important; text-decoration:none; }

        .stat-card{
            background:var(--card); border:1px solid var(--border); border-top:3px solid var(--navy);
            border-radius:var(--radius); padding:20px 16px; margin-bottom:18px; text-align:center;
            box-shadow:var(--shadow);
        }
        .stat-card .num{ font-size:28px; font-weight:700; color:var(--navy); }
        .stat-card .label{ color:var(--text-muted); font-size:13px; }
        .stat-card.pending{ border-top-color:var(--amber); }
        .stat-card.pending .num{ color:var(--amber-dark); }
        .stat-card.admins{ border-top-color:var(--teal); }
        .stat-card.admins .num{ color:var(--teal-dark); }

        .panel-member{
            background:var(--card); border:1px solid var(--border); border-radius:var(--radius);
            box-shadow:var(--shadow); padding:24px; margin-bottom:24px;
        }
        .section-title{
            margin:0 0 18px; font-size:19px; font-weight:700; color:var(--navy);
            display:flex; align-items:center; gap:10px;
        }
        .section-title .icon-chip{
            width:34px; height:34px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center;
            background:rgba(24,188,156,.12); color:var(--teal-dark); font-size:15px; flex:0 0 auto;
        }

        .nav-tabs{ border-bottom:1px solid var(--border); margin-bottom:20px; }
        .nav-tabs>li>a{ border:0; border-radius:0; color:var(--text-muted); font-weight:500; padding:10px 16px; margin-right:4px; background:transparent; }
        .nav-tabs>li>a:hover{ border:0; background:rgba(24,188,156,.08); color:var(--teal-dark); }
        .nav-tabs>li.active>a, .nav-tabs>li.active>a:hover, .nav-tabs>li.active>a:focus{
            border:0; border-bottom:2px solid var(--teal); color:var(--navy); background:transparent; font-weight:600;
        }

        .top-tabs{ display:flex; gap:8px; margin-bottom:24px; flex-wrap:wrap; }
        .top-tabs button{
            border:1px solid var(--border); background:#fff; color:var(--text-muted); font-weight:600;
            padding:10px 18px; border-radius:999px; cursor:pointer; transition:all .15s ease; font-size:14px;
        }
        .top-tabs button:hover{ border-color:var(--teal); color:var(--teal-dark); }
        .top-tabs button.active{ background:var(--navy); border-color:var(--navy); color:#fff; }

        .table-scroll{ overflow-x:auto; -webkit-overflow-scrolling:touch; margin-top:10px; }
        table.table{ margin-bottom:0; min-width:600px; }
        table.table td, table.table th{ vertical-align:middle; white-space:nowrap; }
        table.table thead th{
            text-transform:uppercase; font-size:11.5px; letter-spacing:.04em; color:var(--text-muted);
            font-weight:600; border-bottom:2px solid var(--border); border-top:0; background:#fafbfc;
        }
        table.table-striped>tbody>tr:nth-of-type(odd){ background:#fbfcfd; }
        table.table-striped>tbody>tr:hover{ background:rgba(24,188,156,.06); }

        .status-badge{ display:inline-block; padding:4px 11px; border-radius:20px; font-size:11.5px; font-weight:600; color:#fff; }
        .status-pending{ background:var(--amber); }
        .status-confirmed{ background:var(--teal); }
        .status-reverted{ background:var(--blue); }
        .status-rejected{ background:var(--text-muted); }
        .status-admin{ background:var(--navy); }

        .btn{ border-radius:var(--radius-sm); font-weight:500; }
        .btn-primary{ background:var(--teal); border-color:var(--teal); }
        .btn-primary:hover, .btn-primary:focus{ background:var(--teal-dark); border-color:var(--teal-dark); }
        .btn i.fa{ margin-right:5px; }
        .btn-outline-danger{ background:#fff; border:1px solid var(--red); color:var(--red-dark); }
        .btn-outline-danger:hover{ background:var(--red); color:#fff; }
        .btn-xs{ margin:2px; }
        .pager-row{ text-align:center; margin-top:16px; }
        .pager-row .btn{ min-width:100px; }
        .filter-row{ display:flex; gap:10px; margin-bottom:16px; flex-wrap:wrap; align-items:center; }
        .filter-row select, .filter-row input{
            border:1px solid var(--border); border-radius:var(--radius-sm); padding:8px 12px; font-size:14px;
        }
        .tab-panel{ display:none; }
        .tab-panel.active{ display:block; }
        .modal-content{ border:0; border-radius:var(--radius); box-shadow:0 20px 50px rgba(10,20,35,.25); }
        .modal-header{ border-bottom:1px solid var(--border); padding:16px 20px; }
        .modal-title{ font-weight:700; color:var(--navy); font-size:16px; }
        .modal-footer{ border-top:1px solid var(--border); }
    </style>
</head>
<body>

<nav class="navbar navbar-member navbar-static-top">
    <div class="container">
        <span class="navbar-brand"><i class="fa fa-shield"></i> Tripitaka91 &middot; เครื่องมือผู้ดูแลระบบ</span>
        <span class="navbar-text pull-right">
            <?php echo htmlspecialchars($me['name'], ENT_QUOTES, 'UTF-8'); ?>
            &nbsp;|&nbsp; <a href="member.php"><i class="fa fa-arrow-left"></i> กลับหน้าสมาชิก</a>
            &nbsp;|&nbsp; <a href="logout.php"><i class="fa fa-sign-out"></i> ออกจากระบบ</a>
        </span>
    </div>
</nav>

<div class="container" style="margin-bottom:60px;">

    <div class="top-tabs" id="top-tabs">
        <button class="active" data-panel="panel-users"><i class="fa fa-users"></i> สมาชิก/สิทธิ์</button>
        <button data-panel="panel-speech"><i class="fa fa-volume-up"></i> คำอ่านผิด</button>
        <button data-panel="panel-dispute"><i class="fa fa-gavel"></i> ข้อโต้แย้ง</button>
        <button data-panel="panel-activity"><i class="fa fa-list-alt"></i> Log กิจกรรม</button>
    </div>

    <!-- ===================== สมาชิก/สิทธิ์ ===================== -->
    <div class="tab-panel active" id="panel-users">
        <div class="row">
            <div class="col-sm-4 col-xs-4">
                <div class="stat-card"><div class="num" id="u-stat-total">-</div><div class="label">สมาชิกทั้งหมด</div></div>
            </div>
            <div class="col-sm-4 col-xs-4">
                <div class="stat-card pending"><div class="num" id="u-stat-pending">-</div><div class="label">รอการยืนยัน</div></div>
            </div>
            <div class="col-sm-4 col-xs-4">
                <div class="stat-card admins"><div class="num" id="u-stat-admins">-</div><div class="label">Admin</div></div>
            </div>
        </div>

        <div class="panel-member">
            <h3 class="section-title"><span class="icon-chip"><i class="fa fa-users"></i></span> จัดการสมาชิกและสิทธิ์</h3>

            <div class="filter-row">
                <select id="u-filter">
                    <option value="ชื่อทั้งหมด">สมาชิกทั้งหมด</option>
                    <option value="Admin">Admin</option>
                    <option value="ผู้มีสิทธิ์ยืนยันเสียงอ่าน">ผู้มีสิทธิ์ยืนยันเสียงอ่าน</option>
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
            <div class="pager-row">
                <button class="btn btn-default btn-sm" id="u-list-prev">&laquo; ก่อนหน้า</button>
                <span id="u-list-page-label" style="margin:0 10px;">หน้า 1</span>
                <button class="btn btn-default btn-sm" id="u-list-next">ถัดไป &raquo;</button>
            </div>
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

            <div class="table-scroll">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>คำต้นฉบับ</th><th>คำอ่านที่แจ้ง</th><th>ผู้แจ้ง</th><th>จำนวนยืนยัน</th><th>วันที่แจ้ง</th><th>การดำเนินการ</th>
                        </tr>
                    </thead>
                    <tbody id="speech-admin-body"><tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr></tbody>
                </table>
            </div>
            <div class="pager-row">
                <button class="btn btn-default btn-sm" id="speech-admin-prev">&laquo; ก่อนหน้า</button>
                <span id="speech-admin-page-label" style="margin:0 10px;">หน้า 1</span>
                <button class="btn btn-default btn-sm" id="speech-admin-next">ถัดไป &raquo;</button>
            </div>
        </div>
    </div>

    <!-- ===================== ข้อโต้แย้ง ===================== -->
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
            <div class="pager-row">
                <button class="btn btn-default btn-sm" id="dispute-admin-prev">&laquo; ก่อนหน้า</button>
                <span id="dispute-admin-page-label" style="margin:0 10px;">หน้า 1</span>
                <button class="btn btn-default btn-sm" id="dispute-admin-next">ถัดไป &raquo;</button>
            </div>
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
            <div class="pager-row">
                <button class="btn btn-default btn-sm" id="activity-list-prev">&laquo; ก่อนหน้า</button>
                <span id="activity-list-page-label" style="margin:0 10px;">หน้า 1</span>
                <button class="btn btn-default btn-sm" id="activity-list-next">ถัดไป &raquo;</button>
            </div>
        </div>
    </div>

</div>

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
                    <input type="text" class="form-control" id="speech-apply-book-speak">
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

    function api(action, params, method) {
        method = method || 'GET';
        if (method === 'GET') {
            var qs = new URLSearchParams(Object.assign({ action: action }, params || {}));
            return fetch('workspace/admin_api.php?' + qs.toString()).then(function (r) { return r.json(); });
        }
        var body = new URLSearchParams(Object.assign({ action: action, csrf_token: CSRF_TOKEN }, params || {}));
        return fetch('workspace/admin_api.php', { method: 'POST', body: body }).then(function (r) { return r.json(); });
    }

    // ===== Top-level tabs =====
    // โหลดข้อมูลของแต่ละแท็บตอนเปิดดูครั้งแรกเท่านั้น (ไม่ใช่โหลดทั้ง 4 แท็บ
    // พร้อมกันตอนเข้าหน้า ทั้งที่เห็นแค่แท็บเดียว) — panel-users โหลดทันทีตอน
    // เข้าหน้าอยู่แล้วเพราะเป็นแท็บเริ่มต้นที่มองเห็น
    var panelsLoaded = { 'panel-users': true };
    var panelLoaders = {
        'panel-speech': function () { loadSpeechAdminList(); },
        'panel-dispute': function () { loadDisputeAdminList(); },
        'panel-activity': function () { loadActivityList(); },
    };

    document.getElementById('top-tabs').addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        Array.prototype.forEach.call(document.querySelectorAll('#top-tabs button'), function (b) { b.classList.remove('active'); });
        Array.prototype.forEach.call(document.querySelectorAll('.tab-panel'), function (p) { p.classList.remove('active'); });
        btn.classList.add('active');
        var panelId = btn.getAttribute('data-panel');
        document.getElementById(panelId).classList.add('active');

        if (!panelsLoaded[panelId]) {
            panelsLoaded[panelId] = true;
            if (panelLoaders[panelId]) { panelLoaders[panelId](); }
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
        html += '<button class="btn btn-xs btn-default act-reset-pass" data-username="' + esc(u.username) + '"><i class="fa fa-key"></i> รีเซ็ตรหัสผ่าน</button>';
        return html;
    }

    function loadUsersList() {
        var tbody = document.getElementById('u-list-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('users_list', {
            filter: document.getElementById('u-filter').value,
            search: document.getElementById('u-search').value,
            page: uPage
        }).then(function (res) {
            document.getElementById('u-list-page-label').textContent = 'หน้า ' + uPage;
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
                    + (u.permission_voice == 1 ? ' <span class="status-badge status-confirmed">สิทธิ์เสียง</span>' : '') + '</td>';
                html += '<td>' + userRowActions(u) + '</td>';
                html += '</tr>';
            });
            tbody.innerHTML = html;
        });
    }

    document.getElementById('u-filter').addEventListener('change', function () { uPage = 1; loadUsersList(); });
    document.getElementById('u-search-btn').addEventListener('click', function () { uPage = 1; loadUsersList(); });
    document.getElementById('u-list-prev').addEventListener('click', function () { if (uPage > 1) { uPage--; loadUsersList(); } });
    document.getElementById('u-list-next').addEventListener('click', function () { uPage++; loadUsersList(); });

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

    function loadSpeechAdminList() {
        var tbody = document.getElementById('speech-admin-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('speech_admin_list', { opt: speechOpt, page: speechPage }).then(function (res) {
            document.getElementById('speech-admin-page-label').textContent = 'หน้า ' + speechPage;
            if (!res.success || res.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center">ไม่พบรายการ</td></tr>';
                return;
            }
            var html = '';
            res.data.forEach(function (row) {
                html += '<tr>';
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
    document.getElementById('speech-admin-prev').addEventListener('click', function () { if (speechPage > 1) { speechPage--; loadSpeechAdminList(); } });
    document.getElementById('speech-admin-next').addEventListener('click', function () { speechPage++; loadSpeechAdminList(); });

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
        api('speech_apply', { words: words, book_speak: bookSpeak }, 'POST').then(function (res) {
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
        var tbody = document.getElementById('dispute-admin-body');
        tbody.innerHTML = '<tr><td colspan="6" class="text-center">กำลังโหลด...</td></tr>';
        api('dispute_list', { opt: disputeOpt, page: disputePage }).then(function (res) {
            document.getElementById('dispute-admin-page-label').textContent = 'หน้า ' + disputePage;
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
    document.getElementById('dispute-admin-prev').addEventListener('click', function () { if (disputePage > 1) { disputePage--; loadDisputeAdminList(); } });
    document.getElementById('dispute-admin-next').addEventListener('click', function () { disputePage++; loadDisputeAdminList(); });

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

    // ===== Log กิจกรรม =====
    var activityPage = 1;

    function loadActivityList() {
        var tbody = document.getElementById('activity-list-body');
        tbody.innerHTML = '<tr><td colspan="3" class="text-center">กำลังโหลด...</td></tr>';
        api('activity_log_list', { page: activityPage }).then(function (res) {
            document.getElementById('activity-list-page-label').textContent = 'หน้า ' + activityPage;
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
    document.getElementById('activity-list-prev').addEventListener('click', function () { if (activityPage > 1) { activityPage--; loadActivityList(); } });
    document.getElementById('activity-list-next').addEventListener('click', function () { activityPage++; loadActivityList(); });

    loadUsersSummary();
    loadUsersList();
})();
</script>
</body>
</html>
