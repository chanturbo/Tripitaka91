    <?php
    $homeSection = empty($isHomePage) ? '/web' : '';
    if (!empty($isHomePage)) {
        $appModeSwitch = <<<'HTML'
<a class="site-nav-mode-switch" href="/" title="สลับเป็นโหมดเว็บแอป" aria-label="สลับเป็นโหมดเว็บแอป">
    <i class="fa fa-exchange" aria-hidden="true"></i>
    <span class="site-nav-mode-label">สลับเป็นโหมดเว็บแอป</span>
</a>
HTML;
    }
    ?>
    <a class="sr-only sr-only-focusable skip-link" href="#main-content">ข้ามไปยังเนื้อหา</a>
    <nav class="navbar navbar-default site-nav<?php if (!empty($isHomePage)) echo ' site-nav-home'; ?><?php if (!empty($showAppAndWebNav)) echo ' site-nav-destinations'; ?>" aria-label="เมนูหลัก">
        <div class="container">
            <div class="navbar-header page-scroll">
                <?php if (empty($showAppAndWebNav)): ?>
                <button type="button" class="navbar-toggle collapsed" data-toggle="collapse" data-target="#bs-navbar-collapse" aria-controls="bs-navbar-collapse" aria-expanded="false">
                    <span class="sr-only">เปิดหรือปิดเมนูหลัก</span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                    <span class="icon-bar"></span>
                </button>
                <?php endif; ?>
                <a class="navbar-brand" href="/">
                    <?php if (!empty($isHomePage) || !empty($showDharmaWheel)): ?>
                    <svg class="dharma-wheel" width="32" height="32" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true" focusable="false">
                        <circle cx="20" cy="20" r="16"/>
                        <circle cx="20" cy="20" r="4"/>
                        <path d="M4 20h32M20 4v32M8.686 8.686l22.628 22.628m0-22.628L8.686 31.314"/>
                    </svg>
                    <?php endif; ?>
                    <img class="brand-logo" src="/img/web/tripitaka91-logo.png" alt="Tripitaka91" width="976" height="254">
                </a>
                <?php if (!empty($isHomePage)): ?>
                <?= $appModeSwitch ?>
                <?php endif; ?>
            </div>
            <?php if (!empty($showAppAndWebNav)): ?>
            <?php if (!empty($siteNavTitle)): ?>
            <span class="site-nav-context"><span><?php echo htmlspecialchars($siteNavTitle, ENT_QUOTES, 'UTF-8'); ?></span></span>
            <?php endif; ?>
            <div class="site-nav-destination-links">
                <a href="/">
                    <i class="fa fa-exchange" aria-hidden="true"></i>
                    <span>เปิดเว็บแอป</span>
                </a>
                <a href="/web">
                    <i class="fa fa-home" aria-hidden="true"></i>
                    <span>หน้าแรกเว็บไซต์</span>
                </a>
            </div>
            <?php else: ?>
            <div class="collapse navbar-collapse" id="bs-navbar-collapse">
                <ul class="nav navbar-nav navbar-right">
                    <li><a href="<?php echo $homeSection; ?>#portfolio">พระไตรปิฎก 91 เล่ม</a></li>
                    <li><a href="<?php echo $homeSection; ?>#project">หัวข้อธรรม</a></li>
                    <li>
                        <a class="nav-search" <?php echo empty($isSearchPage) ? 'href="/search"' : 'href="#main-content" aria-current="page"'; ?>><i class="fa fa-search" aria-hidden="true"></i> สืบค้นข้อมูล</a>
                    </li>
                    <li class="nav-group-start"><a href="<?php echo $homeSection; ?>#ebook">หนังสือแนะนำ</a></li>
                    <li><a href="<?php echo $homeSection; ?>#youtube">สื่อการศึกษา</a></li>
                    <li><a href="<?php echo $homeSection; ?>#about">เกี่ยวกับ</a></li>
                    <?php if (!empty($isHomePage)): ?>
                    <li class="nav-group-start site-nav-mode-item"><?= $appModeSwitch ?></li>
                    <?php endif; ?>
                    <li class="nav-group-start<?php if (!empty($isHomePage)) echo ' site-nav-account'; ?>"><a href="/login.php"><i class="fa fa-user" aria-hidden="true"></i> เข้าสู่ระบบสมาชิก</a></li>
                </ul>
            </div>
            <?php endif; ?>
        </div>
    </nav>
