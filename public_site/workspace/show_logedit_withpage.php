<?php
require_once 'db_connect.php';
require_once 'websiteconfig.php';
header("Access-Control-Allow-Origin: *");
header('Content-Type: application/json');

try {
    $webconfig = new WebsiteConfig();
    $token = isset($_POST["token"]) ? $_POST["token"] : '';
    $user = isset($_POST["username"]) ? $_POST["username"] : '';  
    $bookid = isset($_POST["bookid"]) && $_POST["bookid"] > 0 ? $_POST["bookid"] : 1;
    $pageid = isset($_POST["pageid"]) && $_POST["pageid"] > 0 ? $_POST["pageid"] : 1;
    $pagesub = isset($_POST["pagesub"]) ? $_POST["pagesub"] : '';
    $opt = isset($_POST["opt"]) ? $_POST["opt"] : '0';
    
    $tokenkey = $webconfig->getToken();
    if ($token != $tokenkey) {
        echo json_encode([
            'success' => false,
            'message' => 'Token ไม่ถูกต้อง'
        ], JSON_UNESCAPED_UNICODE);
        die(); // หยุดการทำงานถ้า Token ไม่ถูกต้อง
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (($opt == '0') || ($opt == '1')) {    
        $sql = "
            SELECT
                le.tripitaka91_book,
                le.tripitaka91_page,
                le.tripitaka91_page_sub,
                le.tripitaka91_line,
                GROUP_CONCAT(DISTINCT le.book_detail_old) AS detail_old,
                GROUP_CONCAT(DISTINCT le.book_detail_new) AS detail_new,
                GROUP_CONCAT(DISTINCT le.tripitaka91_wordincorrect) AS wordincorrect,
                GROUP_CONCAT(DISTINCT le.tripitaka91_wordcorrect) AS wordcorrect,
                GROUP_CONCAT(DISTINCT le.tripitaka91_wordcorrectcomment) AS wordcorrectcomment,
                MAX(le.tripitaka91_wordsum) AS wordsum,
                GROUP_CONCAT(DISTINCT le.tripitaka91_user) AS users,
                MAX(le.tripitaka91_dateadd) AS dateadd,
                MAX(le.tripitaka91_dateadd1) AS dateadd1,
                MAX(le.tripitaka91_dateedit) AS dateedit,
                MAX(le.tripitaka91_dateedit1) AS dateedit1,
                MAX(le.tripitaka91_ip) AS ip,
                MAX(le.book_confirm) AS bookconfirm,
                MAX(le.book_suscess) AS booksuscess
            FROM
                log_edit le
            LEFT JOIN
                log_edit_confirm lec ON le.tripitaka91_book = lec.tripitaka91_book
                AND le.tripitaka91_page = lec.tripitaka91_page
                AND le.tripitaka91_page_sub = lec.tripitaka91_page_sub
                AND le.tripitaka91_line = lec.tripitaka91_line
                AND lec.tripitaka91_user = :user";

            if ($opt == '0'){
                $sql .= " WHERE
                    le.book_suscess = 0
                    AND lec.tripitaka91_user IS NULL
                    AND le.tripitaka91_book = :bookid
                    AND le.tripitaka91_page = :pageid";
            }else{
                $sql .= " WHERE
                    le.book_suscess = 0
                    AND lec.tripitaka91_user IS NOT NULL
                    AND le.tripitaka91_book = :bookid
                    AND le.tripitaka91_page = :pageid";
            }

            if ($pagesub !== '') {
                $sql .= " AND le.tripitaka91_page_sub = :pagesub";
            }

            $sql .= " GROUP BY
                    le.tripitaka91_book,
                    le.tripitaka91_page,
                    le.tripitaka91_page_sub,
                    le.tripitaka91_line";

        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':user', $user, PDO::PARAM_STR); // เพิ่มการผูกค่าพารามิเตอร์ :user
        $stmt->bindValue(':bookid', $bookid, PDO::PARAM_STR);
        $stmt->bindValue(':pageid', $pageid, PDO::PARAM_STR);
        if ($pagesub !== '') {
            $stmt->bindValue(':pagesub', $pagesub, PDO::PARAM_STR);
        }
        $stmt->execute();

        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($result) {
            echo json_encode([
                'success' => true,
                'message' => $result
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'ไม่พบข้อมูล'
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
    }else{
        $sql = "
            SELECT
                le.tripitaka91_book,
                le.tripitaka91_page,
                le.tripitaka91_page_sub,
                le.tripitaka91_line,
                GROUP_CONCAT(DISTINCT le.book_detail_old) AS detail_old,
                GROUP_CONCAT(DISTINCT le.book_detail_new) AS detail_new,
                GROUP_CONCAT(DISTINCT le.tripitaka91_wordincorrect) AS wordincorrect,
                GROUP_CONCAT(DISTINCT le.tripitaka91_wordcorrect) AS wordcorrect,
                GROUP_CONCAT(DISTINCT le.tripitaka91_wordcorrectcomment) AS wordcorrectcomment,
                MAX(le.tripitaka91_wordsum) AS wordsum,
                GROUP_CONCAT(DISTINCT le.tripitaka91_user) AS users,
                MAX(le.tripitaka91_dateadd) AS dateadd,
                MAX(le.tripitaka91_dateadd1) AS dateadd1,
                MAX(le.tripitaka91_dateedit) AS dateedit,
                MAX(le.tripitaka91_dateedit1) AS dateedit1,
                MAX(le.tripitaka91_ip) AS ip,
                MAX(le.book_confirm) AS bookconfirm,
                MAX(le.book_suscess) AS booksuscess
            FROM
                log_edit le
            LEFT JOIN
                log_edit_confirm lec ON le.tripitaka91_book = lec.tripitaka91_book
                AND le.tripitaka91_page = lec.tripitaka91_page
                AND le.tripitaka91_page_sub = lec.tripitaka91_page_sub
                AND le.tripitaka91_line = lec.tripitaka91_line
                AND lec.tripitaka91_user = :user";

            if ($opt == '0'){
                $sql .= " WHERE
                    lec.tripitaka91_user IS NULL
                    AND le.tripitaka91_book = :bookid
                    AND le.tripitaka91_page = :pageid";
            }else{
                $sql .= " WHERE
                    lec.tripitaka91_user IS NOT NULL
                    AND le.tripitaka91_book = :bookid
                    AND le.tripitaka91_page = :pageid";
            }

            if ($pagesub !== '') {
                $sql .= " AND le.tripitaka91_page_sub = :pagesub";
            }

            $sql .= " GROUP BY
                    le.tripitaka91_book,
                    le.tripitaka91_page,
                    le.tripitaka91_page_sub,
                    le.tripitaka91_line
                    ORDER BY booksuscess";

        $stmt = $conn->prepare($sql);
        $stmt->bindValue(':user', $user, PDO::PARAM_STR); // เพิ่มการผูกค่าพารามิเตอร์ :user
        $stmt->bindValue(':bookid', $bookid, PDO::PARAM_STR);
        $stmt->bindValue(':pageid', $pageid, PDO::PARAM_STR);
        if ($pagesub !== '') {
            $stmt->bindValue(':pagesub', $pagesub, PDO::PARAM_STR);
        }
        $stmt->execute();

        $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($result) {
            echo json_encode([
                'success' => true,
                'message' => $result
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'ไม่พบข้อมูล'
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'ไม่สามารถดึงข้อมูลได้: ' . $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>
