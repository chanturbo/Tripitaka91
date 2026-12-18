<?php
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/../../public_site/workspace/review_community.php';
require __DIR__.'/../../public_site/workspace/reader_reports.php';
require __DIR__.'/../../public_site/workspace/editorial_workflow.php';
$name=$argv[1]??'fixture';
if (!preg_match('/^(trial[0-9]_)?fixture$/D',$name)) exit(2);
$db=new PDO("mysql:host=127.0.0.1;dbname=$name;charset=utf8mb4",'root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
function runReview($op,$params=[],$actor='alice') {
    global $db;
    return review_community($db,$actor,$params+['op'=>$op,'book'=>1,'page'=>2,'page_sub'=>'ก','line'=>3,'category'=>'pali','body'=>'ทดสอบ']);
}
function denied($op,$params) {
    try {runReview($op,$params);} catch (InvalidArgumentException $e) {return;}
    throw new Exception("unexpected success $op");
}
// Same definition as compat.php. Created before the transaction because DDL commits.
$db->exec('CREATE TABLE IF NOT EXISTS users(username VARCHAR(150) PRIMARY KEY,password VARCHAR(255),email VARCHAR(255),level_access INT,active INT,google_sub VARCHAR(150)) ENGINE=MyISAM');
$db->exec("INSERT IGNORE INTO users VALUES('carol','dummy-admin-hash','',1,1,NULL)");
$db->beginTransaction();
assert(!review_enabled($db));
assert(review_ready($db));
assert(!runReview('line')['success']);
$db->exec('SAVEPOINT disabled_case');
$db->exec("INSERT INTO log_edit SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='ก',tripitaka91_line=3,tripitaka91_user='legacy'");
assert($db->query("SELECT COUNT(*) FROM review_event WHERE kind='report'")->fetchColumn()==1);
$db->exec('ROLLBACK TO SAVEPOINT disabled_case');
$db->exec('UPDATE review_settings SET enabled=1 WHERE ready=1');
assert(review_enabled($db));
assert(runReview('line')['events'][0]['revision_no']==2);
assert(count(runReview('line')['events'])===2);
assert(runReview('line',['page_sub'=>''])['events']===[]);
runReview('watch');
runReview('watch',['scope'=>'page']);
runReview('comment',[],'bob');
$events=runReview('inbox')['events'];
assert(count($events)===1 && !isset($events[0]['actor']));
$id=$events[0]['id'];
denied('comment',compact('id')+['page_sub'=>'']);
denied('reference',['url'=>'javascript:alert(1)']);
runReview('reference',compact('id')+['url'=>'https://example.org/scan.jpg','edition'=>'ตัวอย่าง']);
assert($db->query("SELECT edition FROM review_reference")->fetchColumn()==='ตัวอย่าง');
runReview('vote',compact('id')+['value'=>1]);
runReview('vote',compact('id')+['value'=>-1]);
assert(runReview('line')['events'][1]['disagree']==1);
runReview('seen',compact('id'));
assert(!runReview('inbox')['events']);
runReview('request');
$db->exec('SAVEPOINT flag_off');
$db->exec('UPDATE review_settings SET enabled=0');
$db->exec("INSERT INTO log_edit_history SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='ก',tripitaka91_line=3,source='bulk_auto_apply'");
assert($db->query('SELECT MAX(revision_no) FROM review_event')->fetchColumn()==3);
$db->exec('ROLLBACK TO SAVEPOINT flag_off');
try {
    $db->exec("INSERT INTO log_edit_history SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='ก',tripitaka91_line=3,source='bulk_auto_apply'");
    throw new Exception('bulk apply should wait for expert review');
} catch (PDOException $e) {
    assert($e->getCode()==='45000');
}
$id=runReview('queue')['events'][0]['id'];
denied('verdict',compact('id'));
$db->exec("INSERT INTO review_expert(actor,expires_at) VALUES ('bob',NOW()-INTERVAL 1 DAY)");
assert(!runReview('line',[],'bob')['expert']);
$db->exec("UPDATE review_expert SET expires_at=NULL WHERE actor='bob'");
runReview('verdict',compact('id'),'bob');
try {
    runReview('verdict',compact('id'),'bob');
    throw new Exception('second verdict accepted');
} catch(InvalidArgumentException $e) {}
assert(!runReview('queue')['events']);
// Withdraw: requester or admin only. It closes the queue item and releases the bulk hold.
$bulk="INSERT INTO log_edit_history SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='ก',tripitaka91_line=3,source='bulk_auto_apply'";
runReview('request');
denied('request',[]);
$id=runReview('queue')['events'][0]['id'];
try {runReview('withdraw',compact('id'),'bob'); throw new Exception('stranger withdrew');} catch (InvalidArgumentException $e) {}
$line=runReview('line');
assert($line['admin']===false && $line['events'][0]['own']==1 && $line['events'][0]['status']==='pending');
runReview('withdraw',compact('id'));
assert(!runReview('queue')['events']);
assert(review_query($db,'SELECT status FROM review_event WHERE id=?',[$id])->fetchColumn()==='withdrawn');
denied('verdict',compact('id'));
$db->exec('SAVEPOINT released'); $db->exec($bulk); $db->exec('ROLLBACK TO SAVEPOINT released');
runReview('request');
$id=runReview('queue')['events'][0]['id'];
assert(runReview('line',[],'carol')['admin']===true);
runReview('withdraw',compact('id'),'carol');
runReview('seen',['id'=>review_query($db,"SELECT MAX(id) FROM review_event WHERE kind='withdraw' AND actor='carol'")->fetchColumn()]);
assert(!runReview('queue')['events']);
// A hidden pending request no longer holds bulk apply, matching the queue.
runReview('request');
$db->exec("UPDATE review_event SET hidden_at=NOW() WHERE kind='request' AND status='pending'");
assert(!runReview('queue')['events']);
$db->exec('SAVEPOINT hidden_request'); $db->exec($bulk); $db->exec('ROLLBACK TO SAVEPOINT hidden_request');
// Limits per account: open requests, then hourly posts.
for ($n=1; $n<=REVIEW_OPEN_REQUESTS; $n++) {
    $db->exec("INSERT INTO review_event(book,page_no,sub,line_no,actor,kind,body,status,happened) VALUES(1,2,'ก',4,'dave','request','x','pending',NOW()-INTERVAL 2 HOUR)");
}
try {runReview('request',[],'dave'); throw new Exception('open request limit ignored');} catch (InvalidArgumentException $e) {}
for ($n=1; $n<=REVIEW_HOURLY_POSTS; $n++) {
    $db->exec("INSERT INTO review_event(book,page_no,sub,line_no,actor,kind,body) VALUES(1,2,'ก',4,'erin','comment','x')");
}
try {runReview('comment',[],'erin'); throw new Exception('hourly limit ignored');} catch (InvalidArgumentException $e) {}
$db->exec("DELETE FROM review_event WHERE actor IN ('dave','erin')");
$db->exec("UPDATE review_event SET hidden_at=NULL WHERE kind='request'");
$db->exec("UPDATE review_event SET status='withdrawn' WHERE kind='request' AND status='pending'");
$db->exec("SET @tri91_origin='web',@tri91_reason='test decision'");
foreach (['log_edit','log_edit_history','log_edit_confirm','log_edit_dispute'] as $table) {
    $db->exec("INSERT INTO $table SET tripitaka91_book=1,tripitaka91_page=2,tripitaka91_page_sub='ก',tripitaka91_line=4,tripitaka91_user='bob'");
}
$db->exec("UPDATE log_edit SET book_detail_new='test'");
$db->exec("UPDATE log_edit_history SET reverted_at=NOW() WHERE reverted_at IS NULL");
$db->exec("UPDATE log_edit_dispute SET status=2");
assert(count(runReview('inbox')['events'])===8);
assert($db->query("SELECT reason FROM review_event WHERE line_no=4 AND kind='apply'")->fetchColumn()==='test decision');
assert($db->query("SELECT source FROM review_event WHERE line_no=4 AND kind='confirm'")->fetchColumn()==='web');
assert($db->query('SELECT COUNT(*) FROM log_edit_audio_review')->fetchColumn()==2);
$db->exec("UPDATE review_event SET body='new' WHERE kind='comment'");
assert($db->query('SELECT COUNT(*) FROM review_comment_history')->fetchColumn()==1);
$db->exec("UPDATE review_event SET hidden_at=NOW() WHERE kind='comment'");
assert(!in_array('comment',array_column(runReview('line')['events'],'kind')));
runReview('unwatch',['scope'=>'page','line'=>0]);
assert(count(runReview('inbox')['events'])===1);
$db->rollBack();
// Exercise real write paths in the disposable fixture, including the older proposal format.
foreach ([0=>'',1=>'ก'] as $enabled=>$sub) {
    $db->exec("UPDATE review_settings SET enabled=$enabled");
    $position=['book'=>1,'page'=>2,'page_sub'=>$sub,'line'=>3];
    $old=$sub==='ก'?'ข้อความ':'อื่น';
    $item=['line'=>3,'sub'=>$sub,'revision'=>hash('sha256',$old),'incorrect'=>$old,'correct'=>'ทดสอบ','comment'=>''];
    reader_submit_reports($db,$position+['items'=>json_encode([$item])],'web-user');
    $detail=le_proposal_detail($db,$position);
    $reply=le_submit_proposal($db,$position,'legacy-user',$detail['revision'],'ทดสอบ');
    assert($reply['success']);
    $detail=le_proposal_detail($db,$position);
    $reply=editorial_apply_text($db,$position+['revision'=>$detail['revision'],'proposal'=>'ทดสอบ','reason'=>'ตรวจแล้ว'],'admin');
    assert($reply['success']);
    assert(review_query($db,'SELECT COUNT(*) FROM log_edit_audio_review WHERE history_id=?',[$reply['history_id']])->fetchColumn()==1);
    if ($enabled) {
        define('MEMBER_APP_REQUEST',true);
        runReview('comment');
        $events=runReview('line')['events'];
        assert($events[0]['source']==='app');
        assert($events[1]['reason']==='ตรวจแล้ว' && $events[1]['revision_no']==3);
        assert(runReview('line')['text']==='ทดสอบ');
    }
}
echo "community fixture OK\n";
