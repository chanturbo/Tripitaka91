<?php

require_once __DIR__ . '/web_list_page.php';

function log_edit_applied_filters(array $input): array
{
    $filters = [];
    foreach (['book' => 3, 'book_page' => 10, 'line' => 9, 'reporter' => 150, 'query' => 150] as $name => $max) {
        $value = $input[$name] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen(trim($value), 'UTF-8') > $max) {
            throw new InvalidArgumentException('กรุณาตรวจสอบข้อมูลที่ใช้กรอง');
        }
        $filters[$name] = trim($value);
    }

    $thaiDigits = array_combine(mb_str_split('๐๑๒๓๔๕๖๗๘๙'), range(0, 9));
    foreach (['book', 'line', 'book_page'] as $name) {
        $filters[$name] = strtr($filters[$name], $thaiDigits);
    }
    if ($filters['book'] !== '' && (!ctype_digit($filters['book']) || (int) $filters['book'] < 1 || (int) $filters['book'] > 91)) {
        throw new InvalidArgumentException('กรอกเลขเล่มระหว่าง 1 ถึง 91');
    }
    if ($filters['line'] !== '' && (!ctype_digit($filters['line']) || (int) $filters['line'] < 1)) {
        throw new InvalidArgumentException('กรอกเลขบรรทัดเป็นจำนวนเต็มตั้งแต่ 1 ขึ้นไป');
    }
    $filters['page_number'] = $filters['page_sub'] = '';
    if ($filters['book_page'] !== '') {
        if (!preg_match('/^([0-9]{1,9})([ก-ฮ]?)$/uD', $filters['book_page'], $matches) || (int) $matches[1] < 1) {
            throw new InvalidArgumentException('กรอกเลขหน้า เช่น 177 หรือ 177ข');
        }
        [, $filters['page_number'], $filters['page_sub']] = $matches;
    }
    return $filters;
}

function log_edit_applied_page(PDO $conn, int $page, int $limit, array $input = [], bool $showTotal = false): array
{
    $filters = log_edit_applied_filters($input);
    $where = ['book_suscess = 1'];
    $params = [];
    foreach (['book' => 'tripitaka91_book', 'page_number' => 'tripitaka91_page', 'page_sub' => 'tripitaka91_page_sub', 'line' => 'tripitaka91_line'] as $name => $column) {
        if ($filters[$name] !== '') {
            $where[] = "$column = :$name";
            $params[$name] = $name === 'page_sub' ? $filters[$name] : (int) $filters[$name];
        }
    }
    $reporterFilter = '';
    if ($filters['reporter'] !== '') {
        // Filter whole positions while keeping all their reports in the result.
        $reporterFilter = 'HAVING MAX(LOCATE(LOWER(:reporter), LOWER(tripitaka91_user))) > 0';
        $params['reporter'] = $filters['reporter'];
    }
    $reportMatch = $textFilter = $outerLimit = '';
    $innerLimit = 'LIMIT :limit OFFSET :offset';
    $sortFields = [
        'position' => web_line_order(),
        'before' => 'detail_old', 'after' => 'detail_new',
        'reporter' => 'users', 'date' => 'applied_at',
    ];
    if (is_string($input['sort'] ?? null) && isset($sortFields[$input['sort']])) {
        $outerLimit = $innerLimit;
        $innerLimit = '';
    }
    if ($filters['query'] !== '') {
        $reportMatch = ", MAX(LOCATE(:reported_query, CONCAT_WS(CHAR(10), tripitaka91_wordincorrect,
                          tripitaka91_wordcorrect, tripitaka91_wordcorrectcomment))) AS report_match";
        $textFilter = 'WHERE report_match > 0
                       OR LOCATE(:before_query, detail_old) > 0
                       OR LOCATE(:after_query, detail_new) > 0';
        $params['reported_query'] = $params['before_query'] = $params['after_query'] = $filters['query'];
        $outerLimit = 'LIMIT :limit OFFSET :offset';
        $innerLimit = '';
    }
    $whereSql = implode(' AND ', $where);
    $groups = "SELECT tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line,
                    COALESCE(GROUP_CONCAT(DISTINCT tripitaka91_wordincorrect), '') AS wordincorrect,
                    COALESCE(GROUP_CONCAT(DISTINCT tripitaka91_wordcorrect), '') AS wordcorrect,
                    GROUP_CONCAT(DISTINCT tripitaka91_wordcorrectcomment) AS wordcorrectcomment,
                    GROUP_CONCAT(DISTINCT tripitaka91_user ORDER BY tripitaka91_user) AS users,
                    MAX(book_confirm) AS bookconfirm $reportMatch
               FROM log_edit WHERE $whereSql
               GROUP BY tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line
               $reporterFilter";
    $listSql = "SELECT applied.*,
                h.book_detail_before AS detail_old,
                COALESCE(h.book_detail_after, (
                    SELECT b.book_detail FROM tripitaka91_91book_line b
                    WHERE b.book_id = applied.tripitaka91_book
                      AND b.book_pages = applied.tripitaka91_page
                      AND b.book_pages_sub = applied.tripitaka91_page_sub
                      AND b.book_lines = applied.tripitaka91_line
                    ORDER BY b.book_line LIMIT 1
                )) AS detail_new,
                h.applied_at
         FROM ($groups
             ORDER BY tripitaka91_book, tripitaka91_page, tripitaka91_page_sub, tripitaka91_line
             $innerLimit
         ) applied
         LEFT JOIN log_edit_history h ON h.id = (
             SELECT history.id FROM log_edit_history history
             WHERE history.tripitaka91_book = applied.tripitaka91_book
               AND history.tripitaka91_page = applied.tripitaka91_page
               AND history.tripitaka91_page_sub = applied.tripitaka91_page_sub
               AND history.tripitaka91_line = applied.tripitaka91_line
               AND history.reverted_at IS NULL
             ORDER BY history.applied_at DESC, history.id DESC LIMIT 1
         )";
    $alias = 'applied.';
    if ($textFilter !== '') {
        $listSql = "SELECT filtered.* FROM ($listSql) filtered $textFilter";
        $alias = 'filtered.';
    }
    $info = [];
    if ($showTotal) {
        $countSql = $textFilter === '' ? "SELECT COUNT(*) FROM ($groups) matching_groups" : "SELECT COUNT(*) FROM ($listSql) matching_groups";
        $count = $conn->prepare($countSql);
        $count->execute($params);
        $info = web_page_info((int) $count->fetchColumn(), $page, $limit);
        $page = $info['page'];
        if ($info['total'] === 0) {
            return ['data' => []] + $info;
        }
    }
    $sortFields['position'] = web_line_order($alias . 'tripitaka91_');
    $order = web_list_order($input, $sortFields, implode(', ', $sortFields['position']));
    $stmt = $conn->prepare("$listSql ORDER BY $order $outerLimit");
    foreach ($params as $name => $value) {
        $stmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $showTotal ? $limit : $limit + 1, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $hasMore = count($rows) > $limit;
    if ($hasMore) {
        array_pop($rows);
    }
    foreach ($rows as $index => $row) {
        unset($rows[$index]['report_match']);
        $rows[$index]['bookconfirm'] = (int) $row['bookconfirm'];
        $rows[$index]['booksuscess'] = 1;
    }

    return ['data' => $rows] + $info + ['page' => $page, 'has_more' => $hasMore];
}
