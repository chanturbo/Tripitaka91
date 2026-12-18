<?php

require_once 'db_connect.php';
require_once 'websiteconfig.php';
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

function sanitizeString($str) {
    // แปลงอักขระไม่ถูกต้องไปเป็น UTF-8
    $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');

    // ตัด tag HTML ออก
    $str = strip_tags($str);

    // แทนที่ "LineNull" ด้วยค่าว่าง
    $str = str_replace('LineNull', '', $str);

    // ตัดช่องว่างที่มากกว่า 1 ให้เหลือเพียง 1 ช่องว่าง
    $str = preg_replace('/\s+/', ' ', $str);

    // แทนที่ Tab ด้วย 1 ช่องว่าง
    $str = str_replace("\t", ' ', $str);

    return $str;
}

try {
    $webconfig = new WebsiteConfig();
    $wordsearch = isset($_POST["wordsearch"]) ? $_POST["wordsearch"] : '';
    $token = isset($_POST["token"]) ? $_POST["token"] : '';
    $username = isset($_POST["username"]) ? $_POST["username"] : 'guest';
    $page = isset($_POST["page"]) ? $_POST["page"] : 1;    
    $recordsPerPage = 50;

    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die();
    }

    $db = new Database();
    $conn = $db->getConnection();

    if ($wordsearch != '') {
        $totalRecords = null;
        if ((int) $page === 1) {
            $countStmt = $conn->prepare("SELECT COUNT(*) FROM tripitaka91_91title WHERE tripitaka91_detail LIKE :wordsearch");
            $countStmt->bindValue(':wordsearch', '%' . $wordsearch . '%', PDO::PARAM_STR);
            $countStmt->execute();
            $totalRecords = (int) $countStmt->fetchColumn();
        }
        $startFrom = ($page - 1) * $recordsPerPage;
        $sql = "SELECT * FROM tripitaka91_91title WHERE tripitaka91_detail LIKE :wordsearch ORDER BY tripitaka91_no LIMIT :startFrom, :recordsPerPage";
        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':wordsearch', '%' . $wordsearch . '%', PDO::PARAM_STR);
        $stmt->bindValue(':startFrom', $startFrom, PDO::PARAM_INT);
        $stmt->bindValue(':recordsPerPage', $recordsPerPage, PDO::PARAM_INT);
        $stmt->execute();
                
        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $response = array();
        foreach ($result as $row_title) {            
            $cleanedString = sanitizeString($row_title['tripitaka91_title'] . "|" . $row_title['tripitaka91_book'] 
                             . "|" . $row_title['tripitaka91_page'] . "|" . $row_title['tripitaka91_line']
                             . "|" . $row_title['tripitaka91_book_red'] . "|" . $row_title['tripitaka91_code']
                             . "|" . $row_title['tripitaka91_no'] . "|" . $row_title['tripitaka91_mark']
                             . "|" . $row_title['tripitaka91_group'] . "|" . $row_title['tripitaka91_category']
                             . "|" . $row_title['tripitaka91_detail']);
            $response[] = $cleanedString;
        }        

        if (!empty($response)) {
            echo json_encode([
                'success' => true,
                'message' => $response,
                'total_records' => $totalRecords
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'ไม่พบข้อมูล/โหลดข้อมูลหมดแล้ว',
                'total_records' => $totalRecords,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }

    } else {
        echo json_encode([
            'success' => false,
            'message' => 'กรุณาป้อนข้อมูลก่อน'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);     
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถดึงข้อมูลได้: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>
