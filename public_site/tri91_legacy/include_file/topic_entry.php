<?php

function topicEntryTitle(array $topic): string
{
    $location = $topic['tripitaka91_book'] . '/' . $topic['tripitaka91_page'] . '/' . $topic['tripitaka91_line'];
    $title = trim(html_entity_decode(strip_tags(str_replace($location, '', (string) $topic['tripitaka91_title'])), ENT_QUOTES, 'UTF-8'));
    return $title !== '' ? $title : $location;
}

function renderTopicEntry(array $topic, string $url, int $number, bool $openInNewTab = true): void
{
    $titleHtml = htmlspecialchars(topicEntryTitle($topic), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?>
    <div class="catalog-item catalog-topic-item">
        <span class="catalog-item-number" aria-hidden="true"><?= number_format($number) ?></span>
        <span class="catalog-item-body">
            <a class="catalog-item-title catalog-topic-link<?= $topic['tripitaka91_mark'] === 'TRUE' ? ' catalog-item-marked' : '' ?>" href="<?= htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php if ($openInNewTab) echo ' target="_blank" rel="noopener"'; ?>><?= $titleHtml ?></a>
            <span class="catalog-topic-meta">
                <span class="catalog-topic-actions">
                    <button type="button" class="catalog-topic-action" data-topic-action="share" aria-label="แชร์หัวข้อนี้" title="แชร์"><i class="fa fa-share-alt" aria-hidden="true"></i></button>
                    <button type="button" class="catalog-topic-action" data-topic-action="copy" aria-label="คัดลอกลิงก์หัวข้อนี้" title="คัดลอกลิงก์"><i class="fa fa-copy" aria-hidden="true"></i></button>
                </span>
                <?php renderTopicReferences($topic); ?>
            </span>
        </span>
        <i class="fa fa-chevron-right catalog-item-arrow" aria-hidden="true"></i>
    </div>
    <?php
}

function renderTopicReferences(array $topic): void
{
    $blueReference = trim((string) $topic['tripitaka91_book_blue']);
    $redReference = trim((string) $topic['tripitaka91_book_red']);
    if ($blueReference === '' && $redReference === '') {
        return;
    }
    ?>
    <span class="catalog-references">
        <?php if ($blueReference !== ''): ?>
            <span class="catalog-reference catalog-reference-blue"><span class="sr-only">เล่มสีน้ำเงิน </span><?= htmlspecialchars($blueReference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        <?php endif; ?>
        <?php if ($redReference !== ''): ?>
            <span class="catalog-reference catalog-reference-red"><span class="sr-only">เล่มสีแดง </span><?= htmlspecialchars($redReference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
        <?php endif; ?>
    </span>
    <?php
}
