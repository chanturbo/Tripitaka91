<?php

require_once __DIR__ . '/log_edit_applied.php';

function speech_report_sort_columns(string $prefix = ''): array
{
    return [
        'word' => $prefix . 'words', 'reading' => $prefix . 'words_speak',
        'reporter' => $prefix . 'username', 'note' => $prefix . 'comments',
        'confirmations' => $prefix . 'words_comfirm', 'date' => $prefix . 'words_dataaddedit',
        'status' => $prefix . 'speak_suscess',
    ];
}

function speech_report_page(PDO $conn, int $page, int $limit, array $input, string $status, ?bool $voted = null, string $username = '', bool $showTotal = false): array
{
    $input['query'] ??= $input['q'] ?? '';
    $filters = log_edit_applied_filters($input);
    $where = [];
    $params = [];
    if ($status !== 'all') {
        $where[] = 's.speak_suscess = :applied';
        $params['applied'] = $status === 'applied' ? 1 : 0;
    }
    if ($voted !== null) {
        $where[] = ($voted ? '' : 'NOT ') . 'EXISTS (
            SELECT 1 FROM log_speak_confirm v WHERE v.words = s.words AND v.tripitaka91_user = :username)';
        $params['username'] = $username;
    }
    if ($filters['reporter'] !== '') {
        $where[] = 'LOCATE(LOWER(:reporter), LOWER(s.username)) > 0';
        $params['reporter'] = $filters['reporter'];
    }
    if ($filters['query'] !== '') {
        $where[] = 'LOCATE(:query, CONCAT_WS(CHAR(10), s.words, s.words_speak, s.comments)) > 0';
        $params['query'] = $filters['query'];
    }

    $location = [];
    foreach (['book' => 'book_id', 'page_number' => 'book_pages', 'page_sub' => 'book_pages_sub', 'line' => 'book_lines'] as $name => $column) {
        if ($filters[$name] !== '') {
            $location[] = "b.$column = :$name";
            $params[$name] = $name === 'page_sub' ? $filters[$name] : (int) $filters[$name];
        }
    }
    if ($location !== []) {
        // Match current text rather than a legacy list of positions created on approval.
        $where[] = "s.words <> '' AND EXISTS (
            SELECT 1 FROM tripitaka91_91book_line b WHERE " . implode(' AND ', $location) . '
            AND LOCATE(BINARY s.words, BINARY b.book_detail) > 0)';
    }

    $whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
    $sql = "SELECT s.words, s.words_speak, s.words_length, s.comments, s.username,
                s.words_comfirm, s.speak_suscess, s.words_dataaddedit,
                CONVERT_TZ(s.words_dataaddedit, '+00:00', 'Asia/Bangkok') AS words_dataaddedit_local
         FROM log_speak s $whereSql";
    $order = web_list_order($input, speech_report_sort_columns('s.'), 's.speak_suscess, s.words');
    if ($showTotal) {
        $result = web_list_page($conn, $sql, $order, $params, $page, $limit, "SELECT COUNT(*) FROM log_speak s $whereSql");
    } else {
        $stmt = $conn->prepare("$sql ORDER BY $order LIMIT :limit OFFSET :offset");
        foreach ($params as $name => $value) {
            $stmt->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit + 1, PDO::PARAM_INT);
        $stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $result = ['data' => array_slice($rows, 0, $limit), 'has_more' => count($rows) > $limit];
    }
    foreach ($result['data'] as &$row) {
        $row['words_comfirm'] = (int) $row['words_comfirm'];
        $row['speak_suscess'] = (int) $row['speak_suscess'];
    }
    return $result;
}
