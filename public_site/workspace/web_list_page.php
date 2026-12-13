<?php

const WEB_LIST_PAGE_SIZE = 50;

function web_list_order(array $input, array $columns, string $default): string
{
    $key = $input['sort'] ?? null;
    if (!is_string($key) || !isset($columns[$key])) {
        return $default;
    }
    $direction = ($input['direction'] ?? '') === 'desc' ? 'DESC' : 'ASC';
    $parts = array_map(static fn (string $column): string => "$column $direction", (array) $columns[$key]);
    return implode(', ', $parts) . ", $default";
}

function web_line_order(string $prefix = 'tripitaka91_'): array
{
    return array_map(static fn (string $part): string => $prefix . $part, ['book', 'page', 'page_sub', 'line']);
}

function web_page_info(int $total, int $requestedPage, int $limit = WEB_LIST_PAGE_SIZE): array
{
    $pages = max(1, (int) ceil($total / $limit));
    $page = max(1, min($requestedPage, $pages));
    return ['total' => $total, 'page' => $page, 'total_pages' => $pages, 'has_more' => $page < $pages];
}

function web_list_page(PDO $conn, string $sql, string $order, array $params, int $page, int $limit = WEB_LIST_PAGE_SIZE, ?string $countSql = null): array
{
    $count = $conn->prepare($countSql ?? "SELECT COUNT(*) FROM ($sql) page_items");
    $count->execute($params);
    $info = web_page_info((int) $count->fetchColumn(), $page, $limit);
    if ($info['total'] === 0) {
        return ['data' => []] + $info;
    }

    $list = $conn->prepare("$sql ORDER BY $order LIMIT :list_limit OFFSET :list_offset");
    foreach ($params as $name => $value) {
        $list->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $list->bindValue(':list_limit', $limit, PDO::PARAM_INT);
    $list->bindValue(':list_offset', ($info['page'] - 1) * $limit, PDO::PARAM_INT);
    $list->execute();
    return ['data' => $list->fetchAll(PDO::FETCH_ASSOC)] + $info;
}
