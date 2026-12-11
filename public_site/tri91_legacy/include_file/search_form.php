<?php
$guestKeywords = [];
try {
    $guestKeywords = $conn->query("SELECT keyword FROM log_history WHERE username = 'guest' ORDER BY timestamp DESC LIMIT 100")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // Suggestions remain available without the optional history table.
}
?>
<form role="search" method="get" action="/search" class="hero-search">
    <input type="hidden" name="submitted" value="1">
    <div class="hero-search-row">
        <label for="keyword" class="sr-only">คำค้นพระไตรปิฎก หัวข้อธรรม หรือพจนานุกรม</label>
        <input type="search" class="form-control" name="keyword" id="keyword" value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>" placeholder="พิมพ์คำที่ต้องการค้นหา" required>
        <button type="submit" class="btn hero-search-btn"><i class="fa fa-search" aria-hidden="true"></i> ค้นหา</button>
    </div>
    <div class="search-options">
    <details class="hero-search-details">
        <summary>เลือกหมวดค้นหา</summary>
    <fieldset class="hero-search-categories" aria-describedby="search-category-error">
        <legend class="sr-only">เลือกหมวดค้นหา</legend>
        <div class="hero-category-grid">
            <?php foreach ($categories as $categoryId => $category): ?>
            <label class="hero-category">
                <input type="checkbox" name="cat[]" value="<?php echo $categoryId; ?>" <?php echo in_array($categoryId, $selectedCats, true) ? 'checked' : ''; ?>>
                <span><?php echo htmlspecialchars($category['label'], ENT_QUOTES, 'UTF-8'); ?></span>
            </label>
            <?php endforeach; ?>
            <button type="button" class="hero-category-toggle" id="searchCategoryToggle" hidden>ล้างการเลือก</button>
        </div>
        <p class="hero-search-error" id="search-category-error" role="alert" hidden>เลือกหมวดค้นหาอย่างน้อย 1 หมวด</p>
    </fieldset>
    </details>
            <?php if (isset($shareUrl) && $keyword !== ''): ?>
            <div class="share-link-box">
                <i class="fa fa-share-square-o" aria-hidden="true"></i>
                <a href="<?php echo htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8'); ?>">
                    ลิงก์สำหรับแชร์ผลการค้นหา
                </a>
            </div>
            <?php endif; ?>
    </div>
</form>

<script type="application/json" id="guest-keywords"><?= json_encode($guestKeywords, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
