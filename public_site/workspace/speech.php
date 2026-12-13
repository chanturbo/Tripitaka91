<?php

require_once 'websiteconfig.php';
require_once 'create_folder.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

$webconfig = new WebsiteConfig();
$folderCreator = new FolderCreator();
$folderCreatorSearch = new FolderCreatorSearch();
$folderCreatorTitle = new FolderCreatorTitle();
$folderCreatorDict = new FolderCreatorDict();
$folderCreatorTmp = new FolderCreatorTmp();

require_once 'user_info.php';
require_once 'db_connect.php';

$speech_api_key = $webconfig->getSpeechApiKey();

$token = $_POST["token"] ?? '';
$file_name = $_POST["file_name"] ?? '';
$text_to_convert = $_POST["text_to_read"] ?? '';
$title = $_POST["title"] ?? '';

// ตรวจสอบความถูกต้องของ Token และค่า $file_name, $text_to_convert ก่อนดำเนินการต่อ
$tokenkey = $webconfig->getToken();
if (empty($token) || empty($file_name) || empty($text_to_convert) || $token !== $tokenkey) {
    echo json_encode([
        'success' => false,
        'message' => 'ข้อมูลไม่ถูกต้อง'
    ], JSON_UNESCAPED_UNICODE);
    die(); // หยุดการทำงานถ้าข้อมูลไม่ถูกต้อง
}

// รับค่าโฟลเดอร์มา
// $audio_folder_path = ($title == '2') ? $folderCreatorSearch->createFolderSearch($file_name) : (($title == '1') ? $folderCreatorTitle->createFolderTitle($file_name) : $folderCreator->createFolder($file_name));
$audio_folder_path = ($title == '2') 
    ? $folderCreatorSearch->createFolderSearch($file_name) 
    : (($title == '1') 
        ? $folderCreatorTitle->createFolderTitle($file_name) 
        : (($title == '3') 
            ? $folderCreatorDict->createFolderDict($file_name) 
            : (($title == '4')
                ? $folderCreatorTmp->createFolderTmp($file_name)
                : $folderCreator->createFolder($file_name)
              )
          )
      );

$audio_filename = $audio_folder_path . '/' . $file_name . '.mp3';

if($title == '4'){        
    $randomNumber = rand(10, 99); // สุ่มเลข 2 หลัก    
    $audio_filename = $audio_folder_path . '/' . $file_name . '-' . $randomNumber . '.mp3';
    if (empty($editorialPreview)) {
        $folderCreator->deleteMp3Files($audio_folder_path);
    }
}

function thaiToArabic($thaiNumber) {
    // อาร์เรย์เก็บคู่ของตัวเลขไทยและอารบิค
    $thaiDigits = ['๑', '๒', '๓', '๔', '๕', '๖', '๗', '๘', '๙', '๐'];
    $arabicDigits = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '0'];
  
    // แทนที่ตัวเลขไทยด้วยตัวเลขอารบิค
    $arabicNumber = str_replace($thaiDigits, $arabicDigits, $thaiNumber);
  
    return $arabicNumber;
  }

function thaiRelece($thaiText) {
    $output = ''; // สตริงผลลัพธ์ที่ต้องการ
    $length = mb_strlen($thaiText, 'UTF-8'); // ใช้ mb_strlen สำหรับข้อความ UTF-8
    
    for ($i = 0; $i < $length; $i++) {
        $char = mb_substr($thaiText, $i, 1, 'UTF-8'); // เอาตัวอักษรทีละตัว
        $prevChar = ($i > 0) ? mb_substr($thaiText, $i - 1, 1, 'UTF-8') : ''; // ตัวอักษรก่อนหน้า
        $nextChar = ($i < $length - 1) ? mb_substr($thaiText, $i + 1, 1, 'UTF-8') : ''; // ตัวอักษรถัดไป

        // ตรวจสอบว่าเป็นอักษรไทยที่มีเว้นวรรคทั้งก่อนหน้าและหลัง
        if (preg_match('/[ก-ฮ]/', $char) && $prevChar === ' ' && $nextChar === ' ') {
            // ถ้าเป็นอักษรไทย และมีเว้นวรรคด้านหน้าและหลัง เพิ่มสระ "ะ"
            $output .= $char . 'ะ';
        } else {
            // ถ้าไม่ใช่กรณีนี้ ให้แค่เพิ่มตัวอักษรนั้นลงในผลลัพธ์
            $output .= $char;
        }
    }
    
    return $output;
}

// แทนที่คำอ่านที่ "ใช้งานจริง" แล้วทุกคำ (log_speak.speak_suscess = 1) ลงใน
// ข้อความที่จะส่งเข้า TTS รอบนี้ — ใช้ได้กับทุกประเภทเนื้อหาเหมือนกันหมด
// (บรรทัดพระไตรปิฎก, หัวข้อธรรม/สารบัญ, พจนานุกรม, ผลค้นหา) เพราะยึดจาก
// "คำ" ที่ยืนยันแล้วโดยตรง ไม่ต้องพึ่งตารางเก็บตำแหน่ง (log_speak_result /
// tripitaka91_91title.book_speak) ที่สร้างไว้ล่วงหน้าต่อหัวข้อ/บรรทัด — จุด
// นั้นมีช่องโหว่ (ไม่ครอบคลุมหน้าย่อย, ไม่ครอบคลุมหัวข้อธรรม/พจนานุกรม) เพราะ
// ต้องแม็ปตำแหน่งให้ถูกไว้ก่อนล่วงหน้า วิธีนี้เลี่ยงปัญหานั้นไปเลยด้วยการเช็ค
// จากเนื้อความจริงที่จะอ่านโดยตรง — เป็นการแทนที่ข้อความชั่วคราวในหน่วยความจำ
// เท่านั้น ไม่เขียนกลับฐานข้อมูล และ query ด้วย SELECT อย่างเดียว จึงไม่กระทบ
// ข้อมูลพระไตรปิฎกที่เก็บไว้จริงแต่อย่างใด
function applyConfirmedPronunciations($text) {
    $rows = [];
    try {
        $db = new Database();
        $conn = $db->getConnection();
        $stmt = $conn->query('SELECT words, words_speak FROM log_speak WHERE speak_suscess = 1');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        // อ่านคำอ่านไม่สำเร็จ (เช่น ต่อฐานข้อมูลไม่ได้) ใช้ข้อความเดิมแทน
        // ไม่ควรทำให้การอ่านออกเสียงทั้งหมดล้มเหลวไปด้วย ถือว่าไม่มีคำยืนยัน
        $rows = [];
    }

    if ($rows) {
        // เรียงคำยาวไปสั้นก่อนแทนที่ — ถ้าคำสั้นเป็น substring ของคำยาวกว่า
        // (เช่น "สัง" อยู่ใน "สังฆ") แทนคำสั้นก่อนจะไปกินพื้นที่ของคำยาว จน
        // ไม่เหลือให้แทนที่คำยาวอีกต่อไป
        usort($rows, function ($a, $b) {
            return mb_strlen($b['words'], 'UTF-8') - mb_strlen($a['words'], 'UTF-8');
        });
    }

    // ต้องแทนคำยืนยันในข้อความ "ดิบ" ก่อนที่ thaiRelece() จะได้แก้ไขมัน (เช่น
    // ถ้ามีคนแจ้งแก้คำว่า "ก" ตัวเดียวคั่นด้วยเว้นวรรค ถ้า thaiRelece() ทำก่อน
    // จะเติมสระ "ะ" ไปแล้ว ทำให้หาคำเดิมที่ยืนยันไว้ไม่เจอ) แต่ก็ต้องกันไม่ให้
    // thaiRelece() ที่รันต่อจากนี้ไปแก้ไขคำอ่านที่ยืนยันแล้วซ้ำอีกที (เช่นถ้า
    // คำอ่านที่ยืนยันเองก็เป็นพยัญชนะเดี่ยวคั่นด้วยเว้นวรรค) จึงสลับคำยืนยัน
    // เป็น placeholder ที่ไม่มีอักษรไทยไว้ก่อน ให้ thaiRelece() ผ่านไปเฉย ๆ
    // แล้วค่อยแทน placeholder กลับเป็นคำอ่านจริงหลัง thaiRelece() เสร็จแล้ว
    $placeholders = [];
    foreach ($rows as $i => $row) {
        $wordOld = $row['words'];
        $wordNew = $row['words_speak'];
        if ($wordOld === '' || $wordOld === null || strpos($text, $wordOld) === false) {
            continue;
        }
        $placeholder = "\x01{$i}\x02";
        $text = str_replace($wordOld, $placeholder, $text);
        $placeholders[$placeholder] = $wordNew;
    }

    $text = thaiRelece($text);

    return $placeholders
        ? str_replace(array_keys($placeholders), array_values($placeholders), $text)
        : $text;
}

  $text_to_convert = thaiToArabic($text_to_convert);

  // แทนที่คำอ่านที่ยืนยันแล้วทุกประเภทเนื้อหา และรัน thaiRelece() ให้ (ดู
  // เหตุผลของลำดับการทำงานในฟังก์ชัน applyConfirmedPronunciations ด้านบน) —
  // ไม่จำกัดเฉพาะ title ใดค่าหนึ่ง เพราะใช้ได้ทั้งบรรทัดพระไตรปิฎก, หัวข้อธรรม/
  // สารบัญ, พจนานุกรม, ผลค้นหา
  if (empty($editorialLiteralPreview)) {
      $text_to_convert = applyConfirmedPronunciations($text_to_convert);
  }
  if ($title !== '4') {
      $audio_filename = $audio_folder_path . '/f-' . hash('sha256', $file_name . "\0" . $text_to_convert) . '.mp3';
  }

if ($title == '4'){
    $speech_data = getSound($text_to_convert);

    // ตรวจสอบว่าสามารถอ่านเสียงได้หรือไม่
    if ($speech_data) {
        // แปลงเสียงจาก base64 ไปยังไฟล์
        $audio_file_content = base64_decode($speech_data);

        // เขียนไฟล์ลงเครื่อง
        file_put_contents($audio_filename, $audio_file_content);

        // สร้างลิงค์เสียง
        $audio_link =  $audio_filename;

        echo json_encode([
            'success' => true,
            'message' => $audio_link
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'มีปัญหาในการดึงเสียง'
        ], JSON_UNESCAPED_UNICODE);
    }
}else{
    // ตรวจสอบว่าไฟล์เสียงมีอยู่หรือไม่
    if (file_exists($audio_filename)) {
        $audio_link =  $audio_filename;

        echo json_encode([
            'success' => true,
            'message' => $audio_link
        ], JSON_UNESCAPED_UNICODE);
    } else {
        // รับข้อความที่จะอ่าน
        $speech_data = getSound($text_to_convert);

        // ตรวจสอบว่าสามารถอ่านเสียงได้หรือไม่
        if ($speech_data) {
        
	    // ดึงข้อมูล IP Address และ User-Agent
	    $ip_address = getUserIP();
	    $user_agent = 'Female -> ' . $_SERVER['HTTP_USER_AGENT'];

	    // ดึงข้อมูล Browser และ OS
	    $browser = getBrowser($user_agent) . '- [' . $audio_filename . ']';
	    $os = getOS($user_agent);

	    // เชื่อมต่อฐานข้อมูล
	    $db = new Database();
	    $conn = $db->getConnection();

	    // บันทึกข้อมูลลงตาราง
	    $sql = "INSERT INTO voice_generation_log (ip_address, browser, os, user_agent) 
		    VALUES (:ip_address, :browser, :os, :user_agent)";
	    $stmt = $conn->prepare($sql);
	    $stmt->bindParam(':ip_address', $ip_address);
	    $stmt->bindParam(':browser', $browser);
	    $stmt->bindParam(':os', $os);
	    $stmt->bindParam(':user_agent', $user_agent);
	    $stmt->execute();
	    
            // แปลงเสียงจาก base64 ไปยังไฟล์
            $audio_file_content = base64_decode($speech_data);

            // เขียนไฟล์ลงเครื่อง
            file_put_contents($audio_filename, $audio_file_content);

            // สร้างลิงค์เสียง
            $audio_link =  $audio_filename;

            echo json_encode([
                'success' => true,
                'message' => $audio_link
            ], JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'มีปัญหาในการดึงเสียง'
            ], JSON_UNESCAPED_UNICODE);
        }
    }
}

// ฟังก์ชันสำหรับการดึงเสียง
function getSound($text)
{
    global $speech_api_key;

    $params = [
        "audioConfig" => [
            "audioEncoding" => "LINEAR16",
            "effectsProfileId" => [
                "small-bluetooth-speaker-class-device"
            ],
            "pitch" => 0,
            "speakingRate" => 1
        ],
        "input" => [
            "text" => $text
        ],
        "voice" => [
            "languageCode" => "th-TH",
            "name" => "th-TH-Standard-A"
        ]
    ];

    $data_string = json_encode($params);
    $url = 'https://texttospeech.googleapis.com/v1beta1/text:synthesize?key=' . $speech_api_key;

    $handle = curl_init($url);

    curl_setopt($handle, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($handle, CURLOPT_POSTFIELDS, $data_string);
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Content-Length: ' . strlen($data_string)
    ]);

    $response = curl_exec($handle);
    $responseDecoded = json_decode($response, true);
    curl_close($handle);

    return $responseDecoded['audioContent'] ?? false;
}
?>
