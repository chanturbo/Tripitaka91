<?php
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
