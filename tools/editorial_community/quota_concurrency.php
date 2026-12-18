<?php
// Run after test.php on a fresh isolated fixture. No external DSN or credentials.
if (PHP_SAPI !== 'cli' || !is_file('/.dockerenv') || glob('/sys/class/net/*') !== ['/sys/class/net/lo']) exit(2);
require __DIR__.'/../../public_site/workspace/review_community.php';

function quotaConnection(): PDO {
    return new PDO('mysql:host=127.0.0.1;dbname=fixture;charset=utf8mb4', 'root', '',
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
}
function postEvent(PDO $db, string $actor, array $input): void {
    $result = review_community($db, $actor, $input + [
        'book'=>1,'page'=>2,'page_sub'=>'','line'=>3,'op'=>'request','body'=>'ทดสอบ','category'=>'other'
    ]);
    if (!$result['success']) throw new RuntimeException('Fixture disabled');
}
function rejected(PDO $db, string $actor, array $input, string $reason): void {
    try {
        postEvent($db, $actor, $input);
    } catch (InvalidArgumentException $e) {
        if (strpos($e->getMessage(), $reason) !== false) return;
        throw $e;
    }
    throw new RuntimeException("Unexpected success for $actor");
}
function overlap(PDO $a, PDO $b, string $actor, array $first, array $second, string $reason, int $expected): void {
    $a->beginTransaction();
    $b->beginTransaction();
    // Pin an old snapshot before the first write, then retry after its commit.
    $b->query('SELECT COUNT(*) FROM review_event')->fetchColumn();
    postEvent($a, $actor, $first);
    rejected($b, $actor, $second, 'กรุณาลองอีกครั้ง');
    $a->commit();
    rejected($b, $actor, $second, $reason);
    $b->rollBack();
    rejected($b, $actor, $second, $reason);
    if ($b->inTransaction()) throw new RuntimeException('Transaction leaked');
    $count = review_query($a, 'SELECT COUNT(*) FROM review_event WHERE actor=?', [$actor])->fetchColumn();
    if ((int)$count !== $expected) throw new RuntimeException("$actor count=$count");
    echo "$actor OK ($count)\n";
}

$a = quotaConnection();
$b = quotaConnection();
overlap($a, $b, 'qa_duplicate', [], [], 'ยังค้างในบรรทัดนี้', 1);
$seed = $a->prepare("INSERT INTO review_event(book,page_no,sub,line_no,actor,kind,status) VALUES(1,2,'',?,?,?,?)");
for ($i=1; $i<=9; $i++) $seed->execute([100+$i,'qa_queue','request','pending']);
overlap($a, $b, 'qa_queue', ['page_sub'=>'ก'], ['page_sub'=>'ก','line'=>4], 'ค้างครบ 10', 10);
postEvent($a, 'qa_hour', []);
$id = $a->query("SELECT id FROM review_event WHERE actor='qa_hour'")->fetchColumn();
for ($i=1; $i<=28; $i++) $seed->execute([3,'qa_hour','comment','recorded']);
overlap($a, $b, 'qa_hour', ['op'=>'comment'], ['op'=>'withdraw','id'=>$id], 'ครบ 30', 30);
if ($a->query("SELECT status FROM review_event WHERE id=$id")->fetchColumn() !== 'pending') {
    throw new RuntimeException('Rejected withdrawal closed the request');
}
postEvent($b, 'qa_other', []);
$id = $b->query("SELECT id FROM review_event WHERE actor='qa_other'")->fetchColumn();
postEvent($b, 'qa_other', ['op'=>'withdraw','id'=>$id]);
try {
    $a->exec("INSERT INTO log_edit_history SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='',tripitaka91_line=3,source='bulk_auto_apply'");
    throw new RuntimeException('Bulk hold lost');
} catch (PDOException $e) {
    if ($e->getCode() !== '45000') throw $e;
}
echo "remaining requests hold bulk OK\n";
