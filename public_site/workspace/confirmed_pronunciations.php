<?php
/**
 * confirmed_pronunciations.php
 *
 * ดึง + แทนที่คำอ่านที่ "ยืนยันใช้งานจริงแล้ว" (log_speak.speak_suscess = 1)
 * ลงในข้อความก่อนส่งเข้า TTS — ใช้ได้กับทุกประเภทเนื้อหาเหมือนกันหมด
 * (บรรทัดพระไตรปิฎก, หัวข้อธรรม/สารบัญ, พจนานุกรม, ผลค้นหา) เพราะยึดจาก
 * "คำ" ที่ยืนยันแล้วโดยตรง ไม่ต้องพึ่งตารางเก็บตำแหน่ง (log_speak_result /
 * tripitaka91_91title.book_speak) ที่สร้างไว้ล่วงหน้าต่อหัวข้อ/บรรทัด — จุด
 * นั้นมีช่องโหว่ (ไม่ครอบคลุมหน้าย่อย, ไม่ครอบคลุมหัวข้อธรรม/พจนานุกรม)
 *
 * เดิมโค้ดนี้ query log_speak ทั้งตาราง (SELECT words, words_speak WHERE
 * speak_suscess=1) ใหม่ทุกครั้งที่มีการอ่าน 1 ครั้ง — ใช้ได้ตอนข้อมูลยังน้อย
 * แต่จะช้าลงเรื่อย ๆ ตามจำนวนคำที่ยืนยันเพิ่มขึ้น (ดึง+ส่งข้อมูลทั้งก้อนผ่าน
 * เครือข่ายทุกครั้ง) จึงเพิ่มชั้นแคชไว้ที่นี่:
 *   - แคชรายการ [words => words_speak] (เรียงยาวไปสั้นแล้ว) ลงไฟล์ PHP
 *     (`return [...]`) แล้ว include กลับ — ได้ประโยชน์จาก OPcache ของ PHP เอง
 *     โดยไม่ต้องพึ่ง APCu/Redis (เซิร์ฟเวอร์นี้ไม่มีทั้งคู่)
 *   - เช็คความสดของแคชแบบเบา (ไม่ใช่ query คำทั้งหมด) ด้วย
 *     SELECT MAX(words_dataaddedit) ... ทุก CACHE_FRESHNESS_TTL วินาที
 *     (มี index (speak_suscess, words_dataaddedit) รองรับ) ถ้าค่าที่ได้ใหม่
 *     กว่าที่บันทึกไว้ในแคช ถึงจะดึงทั้งตารางมาสร้างแคชใหม่ — วิธีนี้ทำให้
 *     ไม่ต้องพึ่งการเรียก "invalidate" จากทุกจุดที่เขียน log_speak (ซึ่งเสี่ยง
 *     หลงลืมถ้ามีสคริปต์อื่นนอกเหนือจาก PHP มาเขียนตรง เช่นสคริปต์ python ที่
 *     ใช้ตรวจสอบ/แก้ไขเป็นชุดในงาน LLM review) — แคชจะสดสุดภายใน
 *     CACHE_FRESHNESS_TTL วินาทีเสมอ ไม่ว่าจะเขียนจากทางไหน
 */

const CP_CACHE_FRESHNESS_TTL = 60; // วินาที

function cp_cache_path(): string
{
    return dirname(__DIR__, 2) . '/tri91_config/cache/confirmed_pronunciations.php';
}

function cp_load_rows_from_db(PDO $conn): array
{
    $stmt = $conn->query('SELECT words, words_speak FROM log_speak WHERE speak_suscess = 1');
    $rows = $stmt->fetchAll(PDO::FETCH_KEY_PAIR); // ['words' => 'words_speak', ...]
    // เรียงคำยาวไปสั้นก่อนแทนที่ — ถ้าคำสั้นเป็น substring ของคำยาวกว่า
    // (เช่น "สัง" อยู่ใน "สังฆ") แทนคำสั้นก่อนจะไปกินพื้นที่ของคำยาว จน
    // ไม่เหลือให้แทนที่คำยาวอีกต่อไป
    uksort($rows, function ($a, $b) {
        return mb_strlen($b, 'UTF-8') - mb_strlen($a, 'UTF-8');
    });
    return $rows;
}

function cp_write_cache(array $rows, string $freshAsOf): void
{
    $path = cp_cache_path();
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return; // เขียนแคชไม่สำเร็จ (เช่น permission) ไม่กระทบการอ่าน แค่ไม่ได้แคชรอบนี้
    }
    $payload = [
        'fresh_as_of' => $freshAsOf,
        'checked_at' => time(),
        'rows' => $rows,
    ];
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $written = @file_put_contents($tmp, "<?php\nreturn " . var_export($payload, true) . ";\n");
    if ($written === false) {
        return;
    }
    @rename($tmp, $path);
}

function cp_max_fresh_marker(PDO $conn): string
{
    $stmt = $conn->query('SELECT MAX(words_dataaddedit) AS m FROM log_speak WHERE speak_suscess = 1');
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return (string) ($row['m'] ?? '');
}

/** อ่านแคชไฟล์ตรงๆ (ไม่เช็คความสด) คืน null ถ้าไม่มี/เสีย — ใช้เป็น fallback
 *  สุดท้ายเมื่อต่อฐานข้อมูลไม่ได้เลย (ไม่มี $conn ให้ใช้) */
function cp_read_cache_file(): ?array
{
    $path = cp_cache_path();
    $cached = is_file($path) ? @include $path : null;
    return is_array($cached) && isset($cached['rows']) ? $cached : null;
}

/**
 * คืนค่า [words => words_speak] ที่ยืนยันแล้วทั้งหมด (เรียงยาวไปสั้น) โดยใช้
 * แคชไฟล์ถ้ายังสดอยู่ (เช็คครั้งล่าสุดไม่เกิน CP_CACHE_FRESHNESS_TTL วินาที
 * ที่แล้ว และข้อมูลจริงในฐานข้อมูลยังไม่เปลี่ยนนับจากตอนแคชไว้)
 */
function getConfirmedPronunciations(PDO $conn): array
{
    $cached = cp_read_cache_file();

    if (is_array($cached) && isset($cached['rows'], $cached['checked_at'], $cached['fresh_as_of'])) {
        if (time() - (int) $cached['checked_at'] < CP_CACHE_FRESHNESS_TTL) {
            return $cached['rows']; // เพิ่งเช็คความสดไปเมื่อไม่นาน ใช้แคชได้เลย
        }
        try {
            $currentMarker = cp_max_fresh_marker($conn);
        } catch (Exception $e) {
            return $cached['rows']; // เช็คความสดไม่ได้ (เช่น DB ล่ม) ใช้แคชเก่าไปก่อนดีกว่าอ่านไม่ได้เลย
        }
        if ($currentMarker === $cached['fresh_as_of']) {
            // ข้อมูลยังไม่เปลี่ยน แค่ "แตะ" เวลาเช็คล่าสุดใหม่ ไม่ต้องดึงคำทั้งหมดซ้ำ
            cp_write_cache($cached['rows'], $currentMarker);
            return $cached['rows'];
        }
        // ข้อมูลเปลี่ยนแล้ว (มีคนแก้ log_speak ไม่ว่าจากเว็บ แอป หรือสคริปต์อื่น) -- ดึงใหม่ด้านล่าง
    }

    try {
        $rows = cp_load_rows_from_db($conn);
        $marker = cp_max_fresh_marker($conn);
    } catch (Exception $e) {
        // อ่านคำอ่านไม่สำเร็จ (เช่น ต่อฐานข้อมูลไม่ได้) ใช้แคชเก่าไปก่อนถ้ามี
        // ดีกว่าอ่านไม่ได้เลย ไม่ควรทำให้การอ่านออกเสียงทั้งหมดล้มเหลวไปด้วย
        return $cached['rows'] ?? [];
    }
    cp_write_cache($rows, $marker);
    return $rows;
}

/** เรียกใช้ตรงๆ ได้ถ้ามีจุดเขียน log_speak ที่รู้ตัวแน่ชัดและอยากให้สดทันที
 *  (ไม่บังคับต้องเรียก เพราะ getConfirmedPronunciations() จะสดเองภายใน
 *  CP_CACHE_FRESHNESS_TTL วินาทีอยู่แล้วไม่ว่าจะมีใครเรียกฟังก์ชันนี้หรือไม่) */
function invalidateConfirmedPronunciationsCache(): void
{
    $path = cp_cache_path();
    if (is_file($path)) {
        @unlink($path);
    }
}

function applyConfirmedPronunciations(string $text): string
{
    try {
        $db = new Database();
        $conn = $db->getConnection();
        $rows = getConfirmedPronunciations($conn);
    } catch (Exception $e) {
        // ต่อฐานข้อมูลไม่ได้เลย (เช่น DB ล่ม) — ใช้แคชเก่าที่มีอยู่ในไฟล์ไปก่อน
        // ถ้ามี ดีกว่าไม่แทนคำยืนยันใดๆ เลยทั้งที่เพิ่งเช็คความสดไปเมื่อครู่นี้เอง
        $cached = cp_read_cache_file();
        $rows = $cached['rows'] ?? [];
    }

    // ต้องแทนคำยืนยันในข้อความ "ดิบ" ก่อนที่ thaiRelece() จะได้แก้ไขมัน (เช่น
    // ถ้ามีคนแจ้งแก้คำว่า "ก" ตัวเดียวคั่นด้วยเว้นวรรค ถ้า thaiRelece() ทำก่อน
    // จะเติมสระ "ะ" ไปแล้ว ทำให้หาคำเดิมที่ยืนยันไว้ไม่เจอ) แต่ก็ต้องกันไม่ให้
    // thaiRelece() ที่รันต่อจากนี้ไปแก้ไขคำอ่านที่ยืนยันแล้วซ้ำอีกที (เช่นถ้า
    // คำอ่านที่ยืนยันเองก็เป็นพยัญชนะเดี่ยวคั่นด้วยเว้นวรรค) จึงสลับคำยืนยัน
    // เป็น placeholder ที่ไม่มีอักษรไทยไว้ก่อน ให้ thaiRelece() ผ่านไปเฉย ๆ
    // แล้วค่อยแทน placeholder กลับเป็นคำอ่านจริงหลัง thaiRelece() เสร็จแล้ว
    $placeholders = [];
    $i = 0;
    foreach ($rows as $wordOld => $wordNew) {
        if ($wordOld === '' || $wordOld === null || strpos($text, $wordOld) === false) {
            continue;
        }
        $placeholder = "\x01{$i}\x02";
        $text = str_replace($wordOld, $placeholder, $text);
        $placeholders[$placeholder] = $wordNew;
        $i++;
    }

    $text = thaiRelece($text);

    return $placeholders
        ? str_replace(array_keys($placeholders), array_values($placeholders), $text)
        : $text;
}
