<?php
function tri91FootnotePattern() {
    return '/<\s*sup\s*>\s*([๐-๙0-9]+)\s*<\s*\/\s*sup\s*>|sup([๐-๙0-9]+)sup/iu';
}

function tri91NormalizeReaderFootnotes($text) {
    return preg_replace_callback(tri91FootnotePattern(), function ($match) {
        $number = $match[1] !== '' ? $match[1] : $match[2];
        return 'sup' . $number . 'sup';
    }, (string) $text);
}

// PREG_OFFSET_CAPTURE ใช้ตำแหน่ง byte จึงค้นหาและตัดช่วงด้วย strpos/substr
// บนข้อความ UTF-8 ต้นฉบับโดยไม่ตัดอักขระกลางตัว
function tri91FootnoteMatches($text) {
    preg_match_all(tri91FootnotePattern(), $text, $matches,
        PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
    $result = [];
    foreach ($matches as $match) {
        $result[] = [
            'start' => $match[0][1],
            'end' => $match[0][1] + strlen($match[0][0]),
            'number' => $match[1][0] ?? $match[2][0],
        ];
    }
    return $result;
}

function tri91CleanLegacyTags($text) {
    $text = (string) $text;
    static $replacements = [
        '<  /B>' => '', '<  /SUP>' => '', '<  /H1>' => '', '<  /H2>' => '',
        '< /B>' => '', '< /H1>' => '', '< /H2>' => '',
        '<ฺฺB>' => '', '<ฺฺ/B>' => '',
        '</็H2>' => '', '<H/1>' => '', '</H2 >' => '', '</3 1>' => '',
        '</SUP' => '', '/SUP>' => '', 'SUP>' => '', '</H >' => '',
        '/B>' => '', '</H4' => '', '</H3' => '', '</H2' => '', '</H1' => '',
        '</I' => '', '</B' => '', 'H1>' => '', 'B>' => '',
        '</' => '', '<' => '', '>' => '',
    ];
    return str_replace(array_keys($replacements), array_values($replacements), $text);
}

function tri91CleanReaderText($text) {
    return tri91CleanLegacyTags(tri91NormalizeReaderFootnotes($text));
}
