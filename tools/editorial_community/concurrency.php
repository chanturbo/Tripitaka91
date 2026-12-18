<?php
// Disposable full-schema rehearsal only. Coordinate four independent PHP requests.
if (PHP_SAPI !== 'cli' || !is_file('/.dockerenv') || glob('/sys/class/net/*') !== ['/sys/class/net/lo']) exit(2);
require __DIR__.'/../../public_site/workspace/editorial_workflow.php';
$db = new PDO('mysql:host=127.0.0.1;dbname=review_restore_lab;charset=utf8mb4','root','',
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$page = (int)($argv[1] ?? 30001);
if ($page < 30000 || $page > 31000) exit(2);
$p = ['book'=>1,'page'=>$page,'page_sub'=>'ก','line'=>1];
if (isset($argv[2])) {
    $detail = le_proposal_detail($db,$p);
    if (!$detail) exit(3);
    echo "ready\n";
    if (trim(fgets(STDIN)) !== 'go') exit(4);
    $result = editorial_apply_text($db,$p+['revision'=>$detail['revision'],'proposal'=>'แก้แล้ว'],'test-admin');
    echo $result['success'] ? "accepted\n" : "rejected\n";
    exit;
}
if ($db->query('SELECT COUNT(*) FROM users')->fetchColumn() != 0) exit(5);
$db->prepare("INSERT INTO tripitaka91_91book_line(book_id,book_pages,book_pages_sub,book_lines,book_line,book_detail)
    VALUES(1,?,'ก',1,1,'เดิม')")->execute([$page]);
$db->prepare("INSERT INTO log_edit(tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,
    tripitaka91_user,book_detail_old,book_detail_new,book_suscess,book_confirm)
    VALUES(1,?,'ก',1,'test-member','เดิม','แก้แล้ว',0,1)")->execute([$page]);
$jobs=[];
for ($i=0;$i<4;$i++) {
    $proc=proc_open([PHP_BINARY,__FILE__,(string)$page,'worker'],[['pipe','r'],['pipe','w'],STDERR],$pipes);
    $jobs[]=[$proc,$pipes];
}
foreach ($jobs as [$proc,$pipes]) {
    stream_set_timeout($pipes[1],15);
    if (trim(fgets($pipes[1])) !== 'ready') throw new Exception('worker initialization failed');
}
foreach ($jobs as [$proc,$pipes]) {
    fwrite($pipes[0],"go\n");
    fclose($pipes[0]);
}
$results=[];
foreach ($jobs as [$proc,$pipes]) {
    $results[]=trim(fgets($pipes[1]));
    fclose($pipes[1]);
    if (proc_close($proc)!==0) throw new Exception('worker failed');
}
sort($results);
if ($results!==['accepted','rejected','rejected','rejected']) throw new Exception('request outcomes differ');
$counts=$db->query("SELECT COUNT(*),COUNT(e.id),COUNT(a.history_id) FROM log_edit_history h
    LEFT JOIN review_event e ON e.history_id=h.id AND e.kind='apply'
    LEFT JOIN log_edit_audio_review a ON a.history_id=h.id WHERE h.tripitaka91_page=$page AND h.tripitaka91_book=1")->fetch(PDO::FETCH_NUM);
if (array_map('intval',$counts)!==[1,1,1]) throw new Exception('unexpected history or audio count');
echo "PASS 4 concurrent approvals, 1 accepted, 3 rejected, 1 revision, 1 audio task\n";
