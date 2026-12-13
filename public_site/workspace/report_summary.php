<?php
// Keep the status definitions shared by the web member page and the app.
function report_summary(PDO $conn, bool $speech, ?string $username): array
{
    [$table, $owner, $applied] = $speech
        ? ['log_speak', 'username', 'speak_suscess']
        : ['log_edit', 'tripitaka91_user', 'book_suscess'];
    $where = $username === null ? '' : " WHERE $owner = :username";
    $params = $username === null ? [] : ['username' => $username];
    $stmt = $conn->prepare("SELECT COUNT(*) AS total,
        COUNT(CASE WHEN $applied = 1 THEN 1 END) AS confirmed,
        COUNT(CASE WHEN $applied = 0 THEN 1 END) AS pending
        FROM $table$where");
    $stmt->execute($params);
    $counts = array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC));
    if (!$speech) {
        $query = 'SELECT COUNT(*) FROM log_edit_dispute WHERE status = 0';
        if ($username !== null) $query .= ' AND tripitaka91_user = :username';
        $stmt = $conn->prepare($query);
        $stmt->execute($params);
        $counts['pending_disputes'] = (int) $stmt->fetchColumn();
    }
    return $counts;
}
