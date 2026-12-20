<?php
define('TRI91_PROCESS_AS_LIBRARY', true);
require __DIR__ . '/../../public_site/tri91_process.php';

function checkReader($condition, $description) {
    if (!$condition) {
        throw new RuntimeException($description);
    }
}

$raw = '                            สุขวรรค<sup>๑</sup>ที่   ๑๕';
$text = tri91CleanReaderText($raw);
$styles = [
    ['start' => 28, 'text' => 'สุขวรรค', 'bold' => true, 'italic' => false],
    ['start' => 36, 'text' => 'sup>๑</s', 'bold' => true, 'italic' => false],
    ['start' => 40, 'text' => '๑', 'bold' => false, 'italic' => true],
];
$html = tri91BuildStyledSegments($text, $styles, function ($part) {
    return tri91RenderFootnotes($part, ['๑']);
}, $raw);
checkReader(substr_count($html, '<sup>') === 1, 'Footnote must be rendered once.');
checkReader(str_contains($html, '<span style="font-style:italic;"><span style="font-weight:bold;"><sup><span style="color: red;">๑</span></sup>'), 'Whole footnote must retain both styles and number highlight.');
checkReader(!str_contains($html, 'sup>๑</s'), 'Partial markup must not leak.');

$raw = 'ก<SUP>๑</SUP>ข<sup>๑</sup>คsup๒sup';
$text = tri91CleanReaderText($raw);
checkReader($text === 'กsup๑supขsup๑supคsup๒sup', 'Both source note forms must normalize.');
$styles = [
    ['start' => mb_strpos($raw, 'sup>๑</s', 0, 'UTF-8'), 'text' => 'sup>๑</s', 'bold' => true, 'italic' => false],
    ['start' => mb_strpos($raw, 'sup๒sup', 0, 'UTF-8'), 'text' => 'sup๒sup', 'bold' => false, 'italic' => true],
];
$html = tri91BuildStyledSegments($text, $styles, function ($part) {
    return tri91RenderFootnotes($part, ['sup']);
}, $raw);
checkReader($html === 'ก<sup>๑</sup>ข<span style="font-weight:bold;"><sup>๑</sup></span>ค<span style="font-style:italic;"><sup>๒</sup></span>', 'Repeated numbers must be styled at the verified source position.');

checkReader(tri91RenderFootnotes('คำsup๑๒supท้าย', ['๒']) === 'คำ<sup><span style="color: red;">๑๒</span></sup>ท้าย', 'Search must highlight an entire note number.');

$previous = tri91ParagraphInfo('          สัญจร-  ');
$current = tri91ParagraphInfo('อยู่ พระ-สุคต-');
checkReader(tri91ParagraphJoins($current, $previous), 'Continuation must join the previous line.');
checkReader(tri91ParagraphStart($current, $previous) === '', 'Hyphenated continuation must not insert a space.');
checkReader(!tri91ParagraphJoins(tri91ParagraphInfo('          ย่อหน้าใหม่'), $current), 'New paragraph must keep its boundary.');
$html = tri91MarkSourceLineEdges('  <span style="font-weight:bold;">สัญจร</span><span style="color: red;">-</span>  ', true);
checkReader(strip_tags($html) === '  สัญจร-  ', 'Original source characters must survive.');
checkReader(str_contains($html, '<span style="color: red;"><span class="reading-source-only">-</span></span>'), 'Hide the joined hyphen even when separately styled.');
checkReader(tri91MarkSourceLineEdges('พระ-สุคต-', false) === 'พระ-สุคต-', 'Internal and unjoined hyphens must survive.');
checkReader(tri91MarkSourceLineEdges('  <span>อยู่</span> ', false) === '<span class="reading-source-only">  </span><span>อยู่</span><span class="reading-source-only"> </span>', 'Flow must hide leading and trailing source whitespace.');
echo "Reader footnote tests passed.\n";
