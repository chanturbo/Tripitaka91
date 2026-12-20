<?php
// รับค่า POST จาก AJAX
// Get parameters from the request

// --- เริ่ม: พอร์ตมาจากการแสดงผลฝั่งแอป (lib/features/book/pageviews_html.dart)
// เพื่อให้หน้าทดสอบนี้แสดงผลเหมือนในแอป: ล้างแท็กเก่า/ที่เพี้ยนออกจาก
// book_detail, ตรวจจับบรรทัดหัวข้อ (ตัวหนา) ก่อนล้างแท็ก, และแปลงโทเค็น
// เชิงอรรถ supNNNsup ให้เป็น <sup>NNN</sup> จริง (รองรับทั้งเลขไทย/อารบิก)
// พอร์ตมาจาก readerTabSpaces/normalizeReaderTabs ใน Flutter
// (lib/features/book/reader_page_text.dart) — book_detail บางแถวเก่ามี
// แท็ก <tab/>/<w:tab/> ตกค้างจากการ import แทนอักขระ Tab จริง แปลงเป็น
// Tab ก่อน (ไม่งั้น tri91CleanLegacyTags จะทิ้งเศษ "tab/" ให้เห็นในหน้าเว็บ)
// แล้วขยาย Tab (ทั้งที่มาจากแท็กและ \t จริงที่พิมพ์ไว้แต่ต้น) เป็น 4
// ช่องว่างเหมือนแอป ก่อนที่ tri91PreserveIndentSpacing จะมาห่อช่องว่าง
// ต่อเนื่องอีกที — ไม่งั้น Tab ดิบๆ จะหลุดไปอยู่นอก span ที่ตั้ง
// white-space:pre ไว้ แล้วโดนเบราว์เซอร์ยุบเหลือช่องว่างเดียว
function tri91NormalizeReaderTabs($text) {
    $text = (string) $text;
    $text = preg_replace_callback(
        '/<\s*(\/?)\s*(?:w:)?tab\s*\/?\s*>/iu',
        function ($m) { return $m[1] === '/' ? '' : "\t"; },
        $text
    );
    return str_replace("\t", '    ', $text);
}

function tri91IsHeaderTaggedLine($raw) {
    // PHP 8.1+ deprecates passing null into preg_match_all()/strtoupper()/
    // preg_replace() (internal functions, non-nullable params) — cast first
    // so a NULL book_detail can never leak a warning into the AJAX response.
    $raw = (string) $raw;
    if (!preg_match_all('/<[^>]*>/u', $raw, $m)) {
        return false;
    }
    foreach ($m[0] as $tag) {
        $core = strtoupper((string) preg_replace('/[^A-Za-z0-9]/u', '', $tag));
        if (in_array($core, ['B', 'H1', 'H2', 'H3', 'H4'], true)) {
            return true;
        }
    }
    return false;
}

require_once __DIR__ . '/workspace/reader_text.php';

// พอร์ตมาจาก _parseRangeTextPairs/appendStyledReaderText ใน Flutter
// (lib/features/book/pageviews_html.dart) — ตัวหนา/ตัวเอียงจริงตามต้นฉบับ
// Docx เก็บเป็น (start, text) คู่กัน ไม่เชื่อ start ตรงๆ เพราะ book_detail
// อาจถูกแก้คำผิดไปแล้วหลังคำนวณ ranges ไว้ ค้นหาข้อความเดิมแบบเดินหน้า
// และตรวจตำแหน่งในตัวบทจริงเมื่อช่วงรูปแบบคร่อมเชิงอรรถ
function tri91ParseRangeTextPairs($rangesJson, $textsJson) {
    if ($rangesJson === null || $textsJson === null) {
        return [];
    }
    $ranges = json_decode((string) $rangesJson, true);
    $texts = json_decode((string) $textsJson, true);
    if (!is_array($ranges) || !is_array($texts)) {
        return [];
    }
    $out = [];
    $n = min(count($ranges), count($texts));
    for ($k = 0; $k < $n; $k++) {
        if (!isset($ranges[$k][0]) || !isset($texts[$k])) {
            continue;
        }
        $out[] = ['start' => (int) $ranges[$k][0], 'text' => (string) $texts[$k]];
    }
    return $out;
}

// แยก $text (ข้อความล้างแท็กแล้ว) ตามคู่ (start,text,bold,italic) ที่ส่งมา
// ตรวจช่วงเดิมที่คร่อมแท็กกับตัวบทจริง แล้วจับคู่เชิงอรรถด้วยลำดับของมัน
// เพื่อไม่ให้เลขเชิงอรรถที่ซ้ำกันถูกเน้นผิดตำแหน่ง
function tri91ResolveRawFootnoteStyle($raw, $text, array $item, array $rawNotes, array $notes) {
    if (!$rawNotes || count($rawNotes) !== count($notes)) return null;
    $source = $item['text'];
    $start = (int) $item['start'];
    if ($start >= 0 && mb_substr($raw, $start, mb_strlen($source, 'UTF-8'), 'UTF-8') === $source) {
        $start = strlen(mb_substr($raw, 0, $start, 'UTF-8'));
    } else {
        $start = strpos($raw, $source);
        if ($start === false || strpos($raw, $source, $start + 1) !== false) return null;
    }
    $end = $start + strlen($source);
    $first = null;
    $last = null;
    foreach ($rawNotes as $index => $note) {
        if ($start < $note['end'] && $end > $note['start']) {
            $first ??= $index;
            $last = $index;
        }
    }
    if ($first === null) return null;
    $expandedStart = min($start, $rawNotes[$first]['start']);
    $expandedEnd = max($end, $rawNotes[$last]['end']);
    $snippet = tri91CleanReaderText(tri91NormalizeReaderTabs(substr($raw, $expandedStart, $expandedEnd - $expandedStart)));
    $anchor = tri91FootnoteMatches($snippet)[0] ?? null;
    if ($anchor === null) return null;
    $offset = $notes[$first]['start'] - $anchor['start'];
    if ($offset < 0 || substr($text, $offset, strlen($snippet)) !== $snippet) return null;
    return [$offset, $offset + strlen($snippet)];
}

// หาช่วงรูปแบบบนข้อความเต็มก่อน แล้วตัด segment ที่ไม่แบ่งกลางเชิงอรรถ
function tri91BuildStyledSegments($text, array $ordered, callable $format, $raw = null) {
    $raw = $raw ?? $text;
    $rawNotes = tri91FootnoteMatches($raw);
    $notes = tri91FootnoteMatches($text);
    $styles = [];
    $cursor = 0;
    foreach ($ordered as $item) {
        if ($item['text'] === '') continue;
        $range = tri91ResolveRawFootnoteStyle($raw, $text, $item, $rawNotes, $notes);
        if ($range === null) {
            $needle = tri91NormalizeReaderFootnotes(tri91NormalizeReaderTabs($item['text']));
            if ($needle === '') continue;
            $index = strpos($text, $needle, $cursor);
            while ($index !== false) {
                $end = $index + strlen($needle);
                $cutsNote = false;
                foreach ($notes as $note) {
                    if ($index < $note['end'] && $end > $note['start']
                        && ($index > $note['start'] || $end < $note['end'])) {
                        $cutsNote = true;
                        break;
                    }
                }
                if (!$cutsNote) {
                    $range = [$index, $end];
                    break;
                }
                $index = strpos($text, $needle, $index + 1);
            }
        }
        if ($range === null) continue;
        $styles[] = ['start' => $range[0], 'end' => $range[1], 'bold' => $item['bold'], 'italic' => $item['italic']];
        $cursor = max($cursor, $range[1]);
    }

    $boundaries = [0, strlen($text)];
    foreach ($styles as $item) {
        $boundaries[] = $item['start'];
        $boundaries[] = $item['end'];
    }
    $boundaries = array_values(array_unique($boundaries));
    sort($boundaries, SORT_NUMERIC);
    $html = '';
    for ($i = 0; $i < count($boundaries) - 1; $i++) {
        $start = $boundaries[$i];
        $end = $boundaries[$i + 1];
        $bold = false;
        $italic = false;
        foreach ($styles as $item) {
            if ($item['start'] <= $start && $item['end'] >= $end) {
                $bold = $bold || $item['bold'];
                $italic = $italic || $item['italic'];
            }
        }
        $segmentHtml = $format(substr($text, $start, $end - $start));
        if ($bold) {
            $segmentHtml = '<span style="font-weight:bold;">' . $segmentHtml . '</span>';
        }
        if ($italic) {
            $segmentHtml = '<span style="font-style:italic;">' . $segmentHtml . '</span>';
        }
        $html .= $segmentHtml;
    }
    return $html;
}

// ค้นเฉพาะข้อความและเลขเชิงอรรถก่อนสร้าง HTML จึงไม่มีแท็กถูกแยกระหว่างไฮไลต์
function tri91RenderFootnotes($text, array $keywords = []) {
    $pattern = $keywords ? '/' . implode('|', array_map(function ($word) {
        return preg_quote($word, '/');
    }, $keywords)) . '/iu' : null;
    $highlight = function ($part) use ($pattern) {
        if ($pattern === null) return $part;
        return preg_replace_callback($pattern, function ($match) {
            return '<span style="color: red;">' . $match[0] . '</span>';
        }, $part);
    };
    $html = '';
    $cursor = 0;
    foreach (tri91FootnoteMatches($text) as $note) {
        $html .= $highlight(substr($text, $cursor, $note['start'] - $cursor));
        $number = $note['number'];
        if ($pattern !== null && preg_match($pattern, $number)) {
            $number = '<span style="color: red;">' . $number . '</span>';
        }
        $html .= '<sup>' . $number . '</sup>';
        $cursor = $note['end'];
    }
    return $html . $highlight(substr($text, $cursor));
}

function tri91CorrectionEscape($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function tri91CorrectionComparison(array $reports, array $bookRow, bool $isFixed, bool $isInProgress): array {
    if (!$isFixed && !$isInProgress) {
        return [];
    }

    $savedOld = trim((string) ($bookRow['book_detail_old'] ?? ''));
    $savedNew = trim((string) ($bookRow['book_detail'] ?? ''));
    if ($isFixed && $savedOld !== '' && $savedNew !== '' && $savedOld !== $savedNew) {
        return [$savedOld, $savedNew];
    }

    $reportedOld = '';
    foreach ($reports as $report) {
        $reportIsFixed = (int) $report['book_suscess'] === 1;
        if ($reportIsFixed !== $isFixed || (!$isFixed && (int) $report['book_confirm'] === 0)) {
            continue;
        }
        $old = trim((string) ($report['book_detail_old'] ?? ''));
        $new = trim((string) ($report['book_detail_new'] ?? ''));
        if ($old !== '' && $new !== '') {
            return $isInProgress ? [str_replace('"', '', $old), str_replace('"', '', $new)] : [$old, $new];
        }
        if ($reportedOld === '' && $old !== '') {
            $reportedOld = $old;
        }
    }

    // Older approved reports often stored the original only. The published line is the correction.
    return $isFixed && $reportedOld !== '' && $savedNew !== '' && $reportedOld !== $savedNew
        ? [$reportedOld, $savedNew]
        : [];
}

// ต้นฉบับเว้นวรรคคั่นคำ/ย่อหน้าด้วยช่องว่างหลายตัว (3-8 ตัว) แต่ HTML จะยุบช่องว่าง
// ติดกันเหลือตัวเดียวเสมอ (ต่างจาก Flutter Text ที่ไม่ยุบ) ทำให้ระยะย่อหน้าบนเว็บ
// จึงเก็บไว้ใน span เพื่อให้ CSS ยุบช่องว่างได้เฉพาะโหมดอ่านสบาย
function tri91PreserveIndentSpacing($text, $screen) {
    return preg_replace_callback('/ {2,}/', function ($m) use ($screen) {
        $len = ($screen == 1) ? 2 : strlen($m[0]);
        return '<span class="source-space">' . str_repeat(' ', $len) . '</span>';
    }, (string) $text);
}
// Keep these paragraph boundaries in sync with ReaderParagraphs in Flutter.
function tri91ParagraphInfo($raw) {
    $line = tri91CleanReaderText(tri91NormalizeReaderTabs($raw));
    $text = trim($line);
    $indent = strlen($line) - strlen(ltrim($line));
    if ($text === '' || $text === 'LineNull') {
        $kind = 'blank';
    } elseif (tri91IsHeaderTaggedLine($raw) || $indent >= 22 || preg_match('/^(?:คำนำ$|จบ(?:\s|$))/u', $text)) {
        $kind = 'heading';
    } elseif (preg_match('/^[๐-๙0-9]+[.)]\s/u', $text)) {
        $kind = 'list';
    } elseif (preg_match('/^\[[๐-๙0-9]+\]/u', $text)) {
        $kind = 'numbered';
    } elseif ($indent >= 12 || preg_match('/\S {6,}\S/u', $text)) {
        $kind = 'verse';
    } else {
        $kind = 'prose';
    }
    return [$kind, $indent, substr($text, -1) === '-'];
}

function tri91ParagraphJoins($current, $previous) {
    [$kind, $indent] = $current;
    return $kind === 'prose' && $previous !== null
        && in_array($previous[0], ['prose', 'numbered', 'list'], true)
        && $indent < $previous[1] + 3
        && !($indent >= 8 && $indent <= 10 && $indent === $previous[1]);
}

function tri91ParagraphStart($current, &$previous) {
    $join = tri91ParagraphJoins($current, $previous);
    $prefix = $join ? ($previous[2] ? '' : ' ') : (($previous === null ? '' : '</span>')
        . '<span class="reading-block reading-' . $current[0] . '">');
    $previous = $current;
    return $prefix;
}

// Preserve source line edges for original mode, including when they are split
// across bold, italic or search-highlight spans.
function tri91MarkSourceLineEdges($html, $hideHyphen) {
    $text = strip_tags($html);
    $start = strlen($text) - strlen(ltrim($text));
    $trimmed = rtrim($text);
    $end = max($start, strlen($trimmed) - ($hideHyphen && substr($trimmed, -1) === '-' ? 1 : 0));
    if ($start === 0 && $end === strlen($text)) return $html;

    $parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $offset = 0;
    $wrap = function ($part) {
        return $part === '' ? '' : '<span class="reading-source-only">' . $part . '</span>';
    };
    for ($i = 0; $i < count($parts); $i += 2) {
        $part = $parts[$i];
        $length = strlen($part);
        $leading = min($length, max(0, $start - $offset));
        $trailing = max($leading, min($length, $end - $offset));
        $parts[$i] = $wrap(substr($part, 0, $leading))
            . substr($part, $leading, $trailing - $leading)
            . $wrap(substr($part, $trailing));
        $offset += $length;
    }
    return implode('', $parts);
}

// สร้าง HTML ของหน้าที่ขอ ใช้ร่วมกันระหว่าง AJAX (ด้านล่าง) และ tripitaka91.php
// ที่เรนเดอร์หน้าแรกฝั่งเซิร์ฟเวอร์ไว้ใน HTML เลย เพื่อให้ตัวดึงเว็บที่ไม่รัน
// JavaScript (AI, เครื่องมือค้นหา) เห็นเนื้อความด้วย — $input มีคีย์เดียวกับ POST เดิม
function tri91RenderReaderPages(PDO $conn, array $input) {

                        $book_pages = $input['book_page'] ?? '1';
			$start_row = $book_pages;
			// ตัวอักษรหน้าย่อย (ดู tripitaka91.php) ส่งมาแยกเป็นฟิลด์ของตัวเอง
			// ไม่ปนกับเลขหน้า เพื่อไม่กระทบ query/loop เดิมที่ใช้ $book_pages
			// เป็นเลขล้วนอยู่แล้ว ใช้แค่ตอนเทียบไฮไลต์บรรทัดที่ขอมา (ด้านล่าง)
			$book_pages_sub = isset($input['book_page_sub']) ? trim($input['book_page_sub']) : '';
			$book_id = $input['book_id'] ?? '1';
			$book_line = $input['book_line'] ?? '1';
			$book_pageMax = $input['book_pageMax'] ?? '1';
			$keyword = $input['keyword'] ?? '';
			$book_line = trim($book_line);
			$screen = $input['screen'] ?? 0;
                        $row_count = $input['row_count'] ?? '3';
			$include_reports = $input['include_reports'] ?? true;
			// ขนาดตัวอักษรของรายละเอียด: 3 ระดับตาม breakpoint เดิมของ
			// .tri-font-detail ใน tri91_legacy/css/tri-font.css แต่ปรับจอเล็กสุด
			// (≤480px) จาก 24 เป็น 25 ตามที่ขอ (เดิมเล็กไป) ส่วน 481-767px=25,
			// ≥768px=26 ยังเท่าเดิม — กำหนดตรงๆ ในไฟล์นี้แทนที่จะพึ่ง CSS
			// ที่ใช้ร่วมกับหน้าอื่น
			$screen_width = $input['screen_width'] ?? 768;
			if ($screen_width <= 480){
				$detail_font_size = 26;
			}elseif ($screen_width <= 767){
				$detail_font_size = 25;
			}else{
				$detail_font_size = 26;
			}
			if ($book_pages <= 0){

				$sql = "
				    SELECT *
				    FROM tripitaka91_91book_line
				    WHERE book_id = :book_id AND book_pages = :book_pages
				    ORDER BY book_line
				";

				$stmt = $conn->prepare($sql);
				$stmt->bindValue(':book_id', 0, PDO::PARAM_INT);
				$stmt->bindValue(':book_pages', 1, PDO::PARAM_INT);
				$stmt->execute();

                $previous = null;
                echo '<div class="reader-intro">';
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $index => $row) {
                    $current = tri91ParagraphInfo($row['book_detail']);
                    $hideHyphen = $current[2] && isset($rows[$index + 1])
                        && tri91ParagraphJoins(tri91ParagraphInfo($rows[$index + 1]['book_detail']), $current);
                    echo tri91ParagraphStart($current, $previous);
				    if ($screen == 1){
					$intro_div_style = "color:#475859;font-size:{$detail_font_size}px;line-height:1.35;text-align:center;";
				    }else{
					$intro_div_style = "color:#475859;font-size:{$detail_font_size}px;line-height:1.35;display:table;margin:0 auto;max-width:100%;text-align:left;";
				    }
				    if ($row['book_detail'] == "LineNull"){
					$book_detail_text = "<span class=\"tri-font-detail\" style=\"{$intro_div_style}\"><br></span>";
				    }else{
					$is_header_line = tri91IsHeaderTaggedLine($row['book_detail']);
                        $clean_text = tri91MarkSourceLineEdges(tri91RenderFootnotes(tri91CleanReaderText(tri91NormalizeReaderTabs($row['book_detail']))), $hideHyphen);
                        $clean_text = tri91PreserveIndentSpacing($clean_text, $screen);
					if ($is_header_line) {
					    $clean_text = "<span style=\"font-weight:500;\">" . $clean_text . "</span>";
					}
                        $book_detail_text = "<span class=\"tri-font-detail\" style=\"{$intro_div_style}\"><span class=\"reading-source-only\"> </span>" .$clean_text ."<br></span>";
				    }
				    echo $book_detail_text;
				}
                echo ($previous === null ? '' : '</span>') . '</div>';


			}else{
                            // Fetch book title and maximum page count
                            $sql = "SELECT * FROM tripitaka91_91title_1 WHERE book_ids = :book_id";
                            $stmt = $conn->prepare($sql);
                            $stmt->bindParam(':book_id', $book_id, PDO::PARAM_INT);
                            $stmt->execute();
                            $row = $stmt->fetch(PDO::FETCH_ASSOC);
                            $book_title = $row["book_title_tri"];

                            // Ensure start row does not exceed maximum page count
                            $start_row = min($start_row, $book_pageMax);

                            // ตำแหน่ง/ความกว้างให้ตรงกับแอป (lib/features/book/pageviews_html.dart):
                            // เนื้อหาถูกจำกัดความกว้างสูงสุด 700px กึ่งกลางจอ (ไม่ใช่เต็มความกว้าง
                            // พาเนลแบบเดิม) และบรรทัดหัวข้อ (ชื่อเล่ม-หน้าที่) ขยับย่อหน้าเพิ่มตาม
                            // หมวด: พระวินัยปิฎก (1-10) และพระอภิธรรมปิฎก (75-91) ขยับ 10 เคาะ,
                            // พระสุตตันตปิฎก (11-74) ขยับ 8 เคาะ — คำนวณจาก fontSize เดสก์ท็อป
                            // ของแอป (24) เหมือนสูตร headerIndent * _fontSize * 0.25 ในแอป
                            // เหมือนแอป: จอแคบ (isSmallScreen) ไม่เยื้องเลย (headerIndent = 0)
                            $is_vinaya_or_abhidhamma = ($book_id >= 1 && $book_id <= 10) || ($book_id >= 75 && $book_id <= 91);
                            $is_suttanta = ($book_id >= 11 && $book_id <= 74);
                            $header_indent_chars = ($screen == 1) ? 0 : ($is_vinaya_or_abhidhamma ? 10 : ($is_suttanta ? 8 : 0));
                            $header_indent_px = $header_indent_chars * 24 * 0.25;

                            // จอแคบแสดงไอคอนดินสอในบรรทัด จอกว้างให้ไอคอนและเลขบรรทัดอยู่ที่ขอบ
                            $gutter_left_style = ($screen == 1) ? '' : 'position:absolute;left:0;';
                            $gutter_right_style = ($screen == 1) ? '' : 'position:absolute;right:0;';

                            // Loop through rows to display book details
                            for ($i = $start_row; $i < $start_row + $row_count; $i++) {
                            	if ($i > $book_pageMax){break;}
	                        $chk_book_line =0;
                                // ตำแหน่ง/ความกว้างของ "รายละเอียด" (เนื้อหาตัวบท) คืนกลับไปเหมือนเดิม
                                // ก่อนที่จะเริ่มลองจำกัด max-width:700px (ผู้ใช้ขอให้คืนค่านี้) — เหลือ
                                // ไว้แค่กล่องหัวเรื่องที่ยังเยื้องข้อความซ้าย/ขวาตามหมวดหนังสือด้านล่าง
                                // ใช้ padding-left แทน margin-left: พื้นหลังสีเทาของกล่องหัวเรื่องยังเต็ม
                                // ความกว้างคอลัมน์เหมือนเดิม (ไม่ถูกบีบแคบจากด้านซ้าย) มีแค่ตัวอักษร
                                // ข้างในที่ถูกเยื้องขวาเข้ามาตามหมวดหนังสือ
                                $pageNumber = (int) $i;
                                echo "<div class='well well-sm tri-font-24 reader-page-title' style='padding-left:{$header_indent_px}px'>"
                                    . "<span>$book_title - หน้าที่ $pageNumber</span>"
                                    . "<button type='button' class='page-actions' data-page='$pageNumber' aria-expanded='false' aria-controls='report-options'"
                                    . " aria-label='แจ้งคำผิดหรือคำอ่าน หน้า $pageNumber' title='แจ้งคำผิดหรือคำอ่าน'>"
                                    . "<i class='fa fa-ellipsis-v' aria-hidden='true'></i></button></div>";

                                $sql = "SELECT * FROM tripitaka91_91book_line WHERE book_id = :book_id AND book_pages = :page ORDER BY book_line";
                                $stmt = $conn->prepare($sql);
                                $stmt->bindParam(':book_id', $book_id, PDO::PARAM_INT);
                                $stmt->bindParam(':page', $i, PDO::PARAM_INT);
                                $stmt->execute();
                                $book_detail = "";
                                $previous = null;

                                // รายงานคำผิดของทั้งหน้าใน query เดียว (เดิม query ทีละบรรทัด ~20-60 ครั้งต่อหน้า)
                                // แล้วจัดกลุ่มตาม หน้าย่อย+บรรทัด — ลำดับภายในกลุ่มคงตาม ORDER BY เดิม
                                // (คีย์หลักของ log_edit ขึ้นต้นด้วย book, page จึงใช้ index ได้)
                                $sql = "SELECT le.*, u.first_nameid, u.firstName, u.lastName
                                        FROM log_edit le
                                        INNER JOIN users u ON le.tripitaka91_user = u.username
                                        WHERE le.tripitaka91_book = :book
                                          AND le.tripitaka91_page = :page
                                        ORDER BY le.book_suscess DESC, le.book_confirm DESC,
                                            le.tripitaka91_dateedit DESC, le.tripitaka91_dateadd DESC, le.tripitaka91_user";
                                $page_reports = [];
                                // include_reports = false: tripitaka91.php ไม่ใส่รายงานคำผิด (มีชื่อจริงผู้แจ้ง)
                                // ลงใน HTML ที่ bot เก็บได้ — web-reader.js ดึงผ่าน AJAX มาเติมภายหลัง
                                if ($include_reports) {
                                    $stmt_correct = $conn->prepare($sql);
                                    $stmt_correct->bindValue(':book', (int) $book_id, PDO::PARAM_INT);
                                    $stmt_correct->bindValue(':page', (int) $i, PDO::PARAM_INT);
                                    $stmt_correct->execute();
                                    while ($report_row = $stmt_correct->fetch(PDO::FETCH_ASSOC)) {
                                        $page_reports[rtrim((string) $report_row['tripitaka91_page_sub']) . '|' . (int) $report_row['tripitaka91_line']][] = $report_row;
                                    }
                                }

                                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($rows as $index => $row) {
                                    $current = tri91ParagraphInfo($row['book_detail']);
                                    $hideHyphen = $current[2] && isset($rows[$index + 1])
                                        && tri91ParagraphJoins(tri91ParagraphInfo($rows[$index + 1]['book_detail']), $current);
                                    $book_detail .= tri91ParagraphStart($current, $previous);
                                    $is_header_line = ($row["book_detail"] !== "LineNull") && tri91IsHeaderTaggedLine($row["book_detail"]);
                                    $book_lines = $row["book_lines"];

                                    // ตัวหนา/ตัวเอียงจริงตามต้นฉบับ Docx (ดู tri91BuildStyledSegments
                                    // ด้านบน) แทน heuristic ทั้งบรรทัดเดิม เมื่อมีข้อมูลสำหรับบรรทัดนั้น
                                    $boldPairs = tri91ParseRangeTextPairs($row['book_bold_ranges'] ?? null, $row['book_bold_text'] ?? null);
                                    $italicPairs = tri91ParseRangeTextPairs($row['book_italic_ranges'] ?? null, $row['book_italic_text'] ?? null);
                                    $hasBoldRangeData = count($boldPairs) > 0;
                                    $hasItalicRangeData = count($italicPairs) > 0;
                                    $keywords = array_values(array_filter(
                                        explode('+', str_replace(' ', '+', $keyword)),
                                        function ($word) { return $word !== ''; }
                                    ));
                                    $formatSegment = function ($segmentText) use ($keywords) {
                                        return tri91RenderFootnotes($segmentText, $keywords);
                                    };

                                    if ($row["book_detail"] === "LineNull") {
                                        $book_detail_text = "<br>";
                                    } elseif ($hasBoldRangeData || $hasItalicRangeData) {
                                        $ordered = [];
                                        foreach ($boldPairs as $p) {
                                            $ordered[] = ['start' => $p['start'], 'text' => $p['text'], 'bold' => true, 'italic' => false];
                                        }
                                        foreach ($italicPairs as $p) {
                                            $ordered[] = ['start' => $p['start'], 'text' => $p['text'], 'bold' => false, 'italic' => true];
                                        }
                                        usort($ordered, function ($a, $b) { return $a['start'] <=> $b['start']; });
                                        $book_detail_text = tri91BuildStyledSegments(
                                            tri91CleanReaderText(tri91NormalizeReaderTabs($row["book_detail"])),
                                            $ordered, $formatSegment, $row["book_detail"]
                                        );
                                    } else {
                                        $book_detail_text = $formatSegment(tri91CleanReaderText(tri91NormalizeReaderTabs($row["book_detail"])));
                                    }

                                    $result_correct = $page_reports[rtrim((string) ($row['book_pages_sub'] ?? '')) . '|' . (int) $book_lines] ?? [];
                                    if ($result_correct) {
                                        $latestReport = $result_correct[0];
                                        $isFixed = (int) $latestReport['book_suscess'] === 1;
                                        $isInProgress = !$isFixed && (int) $latestReport['book_confirm'] !== 0;
                                        $status = $isFixed ? 'fixed' : ($isInProgress ? 'progress' : 'pending');
                                        $statusLabel = [
                                            'fixed' => 'แก้ไขข้อมูลเรียบร้อยแล้ว',
                                            'progress' => 'อยู่ในกระบวนการแก้ไขข้อมูล',
                                            'pending' => 'ยังไม่มีการแก้ไข',
                                        ][$status];
                                        $pencilColor = ['fixed' => 'green', 'progress' => 'orange', 'pending' => '#0D47A1'][$status];
                                        $reportHtml = "<div class='reader-correction-content'><p class='reader-correction-status reader-correction-{$status}'>{$statusLabel}</p>";

                                        foreach ($result_correct as $report) {
                                            $namePrefix = $report['first_nameid'];
                                            if ($report['tripitaka91_user'] === 'Rotor206') {
                                                $dateAdded = strtotime((string) $report['tripitaka91_dateadd']);
                                                $namePrefix = $dateAdded >= strtotime('2023-11-13') && $dateAdded < strtotime('2026-08-30') ? 'พระ' : 'นาย';
                                            }
                                            $reportHtml .= "<div class='reader-correction-entry'>คำที่น่าจะผิด: <strong>"
                                                . tri91CorrectionEscape($report['tripitaka91_wordincorrect'])
                                                . '</strong> คำที่น่าจะถูก: <strong>'
                                                . tri91CorrectionEscape($report['tripitaka91_wordcorrect'])
                                                . '</strong><br>แจ้งโดย: '
                                                . tri91CorrectionEscape($namePrefix . $report['firstName'] . ' ' . $report['lastName']);

                                            $comment = trim((string) ($report['tripitaka91_wordcorrectcomment'] ?? ''));
                                            if ($comment !== '') {
                                                $reportHtml .= '<br><strong>หมายเหตุ:</strong> ' . nl2br(tri91CorrectionEscape($comment), false);
                                            }

                                            $reportHtml .= '</div>';
                                        }

                                        $comparison = tri91CorrectionComparison($result_correct, $row, $isFixed, $isInProgress);
                                        if ($comparison) {
                                            [$oldText, $newText] = $comparison;
                                            $reportHtml .= "<dl class='reader-correction-comparison'><dt>ข้อความเดิม</dt>"
                                                . "<dd class='reader-correction-old'><del>"
                                                . tri91CorrectionEscape(tri91CleanLegacyTags($oldText))
                                                . "</del></dd><dt>ข้อความที่แก้ไข</dt>"
                                                . "<dd class='reader-correction-new'>"
                                                . tri91CorrectionEscape(tri91CleanLegacyTags($newText))
                                                . '</dd></dl>';
                                        }

                                        if ((int) $book_lines > 0) {
                                            $memberQuery = http_build_query([
                                                'dispute_book' => (int) $row['book_id'],
                                                'dispute_page' => (int) $row['book_pages'],
                                                'dispute_page_sub' => (string) ($row['book_pages_sub'] ?? ''),
                                                'dispute_line' => (int) $book_lines,
                                                'proposal' => $isFixed ? 0 : 1,
                                            ]);
                                            $memberUrl = '/member?' . $memberQuery . ($isFixed ? '#member-applied' : '#member-proposal-queue');
                                            $linkLabel = $isFixed ? 'แจ้งข้อโต้แย้งการแก้ไข' : 'ตรวจและเสนอคำแก้';
                                            $reportHtml .= '<p class="reader-correction-action"><a href="' . tri91CorrectionEscape($memberUrl) . '">' . $linkLabel . '</a></p>';
                                        }

                                        $reportHtml = tri91CorrectionEscape($reportHtml . '</div>');
                                        $book_detail .= "<span style=\"{$gutter_left_style}\"><span class=\"showCorrect\" role=\"button\" tabindex=\"0\""
                                            . " aria-label=\"ดูรายงานคำที่น่าจะผิด\" data-correction=\"{$reportHtml}\">"
                                            . "<i class=\"fa fa-edit\" style=\"color:{$pencilColor};\" aria-hidden=\"true\"></i></span></span>";
                                    }

                                    $book_detail_text = preg_replace('/^(\s*)(\[[๐-๙0-9]+\])/u',
                                        '$1<span class="reading-number">$2</span>', $book_detail_text);
                                    $book_detail_text = tri91MarkSourceLineEdges($book_detail_text, $hideHyphen);
                                    $book_detail_text = tri91PreserveIndentSpacing($book_detail_text, $screen);
                                    // บรรทัดหัวข้อ (เดิมมีแท็ก <B>/<H1>-<H4> ก่อนล้างแท็ก) ให้ตัวหนาเหมือนแอป —
                                    // ข้าม heuristic เดิมถ้ามีข้อมูลตัวหนาจริงจาก book_bold_ranges แล้ว
                                    // (กันห่อซ้อนกัน เหมือนฝั่งแอป)
                                    if ($is_header_line && !$hasBoldRangeData && $book_detail_text !== "<br>") {
                                        $book_detail_text = "<span style=\"font-weight:500;\">" . $book_detail_text . "</span>";
                                    }

                                    // Display book detail
                                    $mobileLineNumber = $screen == 1 && $row['book_detail'] !== 'LineNull'
                                        ? '<span class="hide-line reader-inline-line-number"><span class="line-no" data-line="' . (int) $book_lines . '"></span></span>'
                                        : '';
                                    if (($book_line == $book_lines) && ($book_pages == $i) && ($row["book_pages_sub"] == $book_pages_sub) && ($chk_book_line == '0')){
						if($book_lines=='7'){
							$book_detail_text = "<span class=\"badge badge-warning1\"><span class=\"tri-font-detail\" id=\"middle\">" .$book_detail_text ."</span></span>";
							if (($screen == 0) && ($row["book_detail"] != "LineNull")){
							$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\"><span class=\"hide-line\"><span class=\"badge badge-warning1\"><span class=\"tri-font-detail\"><span class=\"line-no\" data-line=\"" . (int) $book_lines . "\"></span></span></span></span></span><br>";
							}else{
								if ($row["book_detail"] == "LineNull"){
									$book_detail = $book_detail . "<br>";
								}else{
									$book_detail = $book_detail . $book_detail_text . $mobileLineNumber . "<br>";
								}
							}
							$chk_book_line++;
						}elseif($book_lines=='17'){
							$book_detail_text = "<span class=\"badge badge-warning1\"><span class=\"tri-font-detail\" id=\"bottom\">" .$book_detail_text ."</span></span>";
							if (($screen == 0) && ($row["book_detail"] != "LineNull")){
							$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\"><span class=\"hide-line\"><span class=\"badge badge-warning1\"><span class=\"tri-font-detail\"><span class=\"line-no\" data-line=\"" . (int) $book_lines . "\"></span></span></span></span></span><br>";
							}else{
								if ($row["book_detail"] == "LineNull"){
									$book_detail = $book_detail . "<br>";
								}else{
									$book_detail = $book_detail . $book_detail_text . $mobileLineNumber . "<br>";
								}
							}
							$chk_book_line++;
						}else{
							$book_detail_text = "<span class=\"badge badge-warning1\"><span class=\"tri-font-detail\">" .$book_detail_text ."</span></span>";
							if (($screen == 0) && ($row["book_detail"] != "LineNull")){
							$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\"><span class=\"hide-line\"><span class=\"badge badge-warning1\"><span class=\"tri-font-detail\"><span class=\"line-no\" data-line=\"" . (int) $book_lines . "\"></span></span></span></span></span><br>";
							}else{
								if ($row["book_detail"] == "LineNull"){
									$book_detail = $book_detail . "<br>";
								}else{
									$book_detail = $book_detail . $book_detail_text . $mobileLineNumber . "<br>";
								}

							}
							$chk_book_line++;
						}
                                    }else{
                                    	if($book_lines=='7'){
							if (($screen == 0) && ($row["book_detail"] != "LineNull")){
							$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\" id=\"middle\"><span class=\"hide-line\"><span class=\"line-no\" data-line=\"" . (int) $book_lines . "\"></span></span></span><br>";
							}else{
								$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\" id=\"middle\"></span>" . $mobileLineNumber . "<br>";
							}
						}elseif($book_lines=='17'){
							if (($screen == 0) && ($row["book_detail"] != "LineNull")){
							$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\" id=\"bottom\"><span class=\"hide-line\"><span class=\"line-no\" data-line=\"" . (int) $book_lines . "\"></span></span></span><br>";
							}else{
								$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\" id=\"bottom\"></span>" . $mobileLineNumber . "<br>";
							}
						}else{
							if (($screen == 0) && ($row["book_detail"] != "LineNull")){
							$book_detail = $book_detail . $book_detail_text . "<span style=\"{$gutter_right_style}\"><span class=\"hide-line\"><span class=\"line-no\" data-line=\"" . (int) $book_lines . "\"></span></span></span><br>";
							}else{
								if ($row["book_detail"] != "LineNull"){
									$book_detail = $book_detail . $book_detail_text . $mobileLineNumber . "<br>";
								}else{
								$book_detail = $book_detail . $book_detail_text;
								}
							}
						}

                                    }

                                }
                                if ($previous !== null) $book_detail .= '</span>';

                                if ($screen == 1){
                                    echo "<div class=\"tri-font-detail\" style=\"color:#475859;font-size:{$detail_font_size}px;line-height:1.35;text-align:center;\">$book_detail<br></div>";
                                }else{
                                    echo "<div style=\"position:relative;padding:0 36px;\"><div class=\"tri-font-detail\" style=\"color:#475859;font-size:{$detail_font_size}px;line-height:1.35;display:table;margin:0 auto;max-width:100%;text-align:left;\">$book_detail<br></div></div>";
                                }
                            }
			}
}

// tripitaka91.php กำหนดค่าคงที่นี้ก่อน require เพื่อใช้เฉพาะฟังก์ชัน
if (!defined('TRI91_PROCESS_AS_LIBRARY')) {
    // ผลลัพธ์มีรายงานคำผิด (ชื่อจริงผู้แจ้ง) — ไม่ให้เครื่องมือค้นหาเก็บ และรับเฉพาะ POST จาก
    // web-reader.js (เดิม GET เปล่า ๆ ได้เล่ม 1 หน้า 1-3 พร้อมชื่อผู้แจ้งด้วยค่าเริ่มต้น)
    header('X-Robots-Tag: noindex, nofollow');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        header('Content-Type: text/plain; charset=utf-8');
        echo "Method Not Allowed\n";
        exit;
    }
    include __DIR__ . '/workspace/db_connect.php';
    $database = new Database();
    tri91RenderReaderPages($database->getConnection(), $_POST);
}
?>
