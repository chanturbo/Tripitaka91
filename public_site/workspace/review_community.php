<?php
require_once __DIR__ . '/log_edit_proposal.php';
require_once __DIR__ . '/review_flag.php';

// Limits that keep one account from flooding the queue or holding back bulk apply.
const REVIEW_HOURLY_POSTS = 30;
const REVIEW_OPEN_REQUESTS = 10;

function review_query(PDO $db, string $sql, array $args = []): PDOStatement
{
    $q = $db->prepare($sql);
    $q->execute($args);
    return $q;
}

function review_community(PDO $db, string $me, array $input): array
{
    $op = $input['op'] ?? 'inbox';
    if (!review_enabled($db)) return ['success'=>false,'enabled'=>false,'message'=>'ระบบประวัติและอภิปรายยังไม่เปิดให้บริการ'];
    $expert = (bool) review_query($db, 'SELECT 1 FROM review_expert WHERE actor=? AND active=1 AND (expires_at IS NULL OR expires_at>NOW())', [$me])->fetchColumn();
    $result = ['success'=>true, 'expert'=>$expert];
    $location = 'book=? AND page_no=? AND sub=? AND line_no=?';
    $offset = max(0, (int)($input['offset'] ?? 0));
    $id = (int)($input['id'] ?? 0);
    $fields = "e.id,e.book,e.page_no AS page,e.sub AS page_sub,e.line_no AS line,
        e.kind,e.body,e.previous_text,e.category,e.url,e.parent_id,e.happened,
        e.history_id,e.revision_no,e.source,e.reason,e.status,e.edited_at,
        (SELECT CONCAT_WS(' · ',title,edition,publisher,published_year,citation,excerpt) FROM review_reference WHERE event_id=e.id) AS bibliography,
        (SELECT MIN(a.id) FROM review_event a WHERE a.actor=e.actor) AS alias_id,
        (SELECT COUNT(*) FROM review_vote v WHERE v.event_id=e.id AND v.value=1) AS agree,
        (SELECT COUNT(*) FROM review_vote v WHERE v.event_id=e.id AND v.value=-1) AS disagree,
        (SELECT COUNT(*) FROM review_event r WHERE r.parent_id=e.id AND r.kind='verdict') AS reviewed";
    $unread = "FROM review_event e
        WHERE e.hidden_at IS NULL AND EXISTS (SELECT 1 FROM review_watch w WHERE w.actor=? AND w.book=e.book
        AND w.page_no=e.page_no AND w.sub=e.sub AND w.line_no IN (0,e.line_no) AND e.id>w.since_id)
        AND NOT (e.actor <=> ?) AND NOT EXISTS (SELECT 1 FROM review_seen s WHERE s.actor=? AND s.event_id=e.id)";
    if ($op === 'inbox' || $op === 'queue') {
        $queue = $op === 'queue';
        $sql = $queue ? "FROM review_event e WHERE e.kind='request' AND e.status='pending' AND e.hidden_at IS NULL" : $unread;
        $rows = review_query($db, "SELECT $fields $sql ORDER BY e.id DESC LIMIT 41 OFFSET $offset",
            $queue ? [] : [$me,$me,$me])->fetchAll(PDO::FETCH_ASSOC);
        $result['more'] = count($rows)>40;
        $result['events'] = array_slice($rows,0,40);
        $result['watches'] = review_query($db, 'SELECT book,page_no AS page,sub AS page_sub,line_no AS line
            FROM review_watch WHERE actor=? ORDER BY book,page_no,sub,line_no', [$me])->fetchAll(PDO::FETCH_ASSOC);
        $result['stats'] = (object) review_query($db, 'SELECT kind,COUNT(*) AS total FROM review_event WHERE actor=? GROUP BY kind', [$me])->fetchAll(PDO::FETCH_KEY_PAIR);
        return $result;
    }
    if ($op === 'seen') {
        review_query($db, "INSERT IGNORE INTO review_seen(actor,event_id) SELECT ?,e.id $unread AND e.id=?",[$me,$me,$me,$me,$id]);
        return $result;
    }
    if ($op==='unwatch' && ($input['scope']??'')==='page') {
        $input['line']=1;
    }
    $p = le_proposal_position($input);
    if (!$p) throw new InvalidArgumentException('ตรวจสอบเล่ม หน้า หน้าย่อย และบรรทัด');
    $key = array_values($p);
    $pageKey = [$p['book'],$p['page'],$p['page_sub'],0];
    if ($op==='unwatch') {
        $scope = ($input['scope']??'')==='page' ? $pageKey : $key;
        review_query($db,"DELETE FROM review_watch WHERE actor=? AND $location",[$me,...$scope]);
        return $result;
    }
    $text = review_query($db, "SELECT book_detail FROM tripitaka91_91book_line
        WHERE book_id=? AND book_pages=? AND book_pages_sub=? AND book_lines=?", $key)->fetchAll(PDO::FETCH_COLUMN);
    if (count($text)!==1 || !is_string($text[0]) || $text[0]==='LineNull') throw new InvalidArgumentException('ไม่พบบรรทัดที่ระบุ');
    if ($op === 'line') {
        $result['text'] = $text[0];
        $result['admin'] = review_is_admin($db, $me);
        $result['events'] = review_query($db, "SELECT $fields,
            (SELECT value FROM review_vote WHERE actor=? AND event_id=e.id) AS mine,
            (e.actor <=> ?) AS own
            FROM review_event e WHERE $location AND e.hidden_at IS NULL ORDER BY happened DESC,id DESC", [$me,$me,...$key])->fetchAll(PDO::FETCH_ASSOC);
        foreach (['watchLine'=>$key,'watchPage'=>$pageKey] as $name=>$scope) {
            $result[$name] = (bool) review_query($db, "SELECT 1 FROM review_watch WHERE actor=? AND $location",[$me,...$scope])->fetchColumn();
        }
        return $result;
    }
    if ($op==='watch') {
        $scope = ($input['scope']??'')==='page' ? $pageKey : $key;
        review_query($db, 'INSERT IGNORE INTO review_watch(actor,book,page_no,sub,line_no,since_id)
            SELECT ?,?,?,?,?,COALESCE(MAX(id),0) FROM review_event',[$me,...$scope]);
        return $result;
    }
    if ($id || in_array($op,['vote','verdict','withdraw'],true)) {
        $parent = review_query($db,"SELECT kind FROM review_event WHERE id=? AND hidden_at IS NULL AND $location",[$id,...$key])->fetchColumn();
        if (!$parent) throw new InvalidArgumentException('ไม่พบรายการในบรรทัดนี้');
    }
    if ($op==='vote') {
        $value = (string)($input['value']??'');
        if (!in_array($value,['-1','0','1'],true)) throw new InvalidArgumentException('คะแนนไม่ถูกต้อง');
        review_query($db,'INSERT INTO review_vote(actor,event_id,value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)',[$me,$id,$value]);
        return $result;
    }
    if ($op==='withdraw') {
        if ($parent!=='request') throw new InvalidArgumentException('ถอนได้เฉพาะคำขอผู้เชี่ยวชาญตรวจ');
        return review_withdraw($db, $me, $id, $key, $input, $result);
    }
    if (!in_array($op,['comment','reference','request','verdict'],true)) throw new InvalidArgumentException('ไม่รองรับรายการนี้');
    if ($op==='verdict' && (!$expert || $parent!=='request')) throw new InvalidArgumentException('เฉพาะผู้เชี่ยวชาญที่ได้รับมอบหมายเท่านั้น');
    if (!is_string($input['body']??null) || !is_string($input['url']??'')) {
        throw new InvalidArgumentException('ตรวจสอบข้อความและลิงก์');
    }
    $body = trim($input['body']);
    $category = $input['category']??'';
    $url = trim((string)($input['url']??''));
    if ($body==='' || mb_strlen($body,'UTF-8')>2000) throw new InvalidArgumentException('กรอกข้อความ 1–2,000 ตัวอักษร');
    if (!in_array($category,['ocr','marks','space','old','pali','missing','meaning','other'],true)) throw new InvalidArgumentException('เลือกประเภทคำแก้');
    if ($url!=='' && ($op!=='reference' || strlen($url)>1500 || !filter_var($url,FILTER_VALIDATE_URL)
        || parse_url($url,PHP_URL_SCHEME)!=='https' || parse_url($url,PHP_URL_USER)!==null)) {
        throw new InvalidArgumentException('ใช้ลิงก์ https ที่ถูกต้องสำหรับหลักฐานเท่านั้น');
    }
    $reference=[];
    if ($op==='reference') {
        foreach (['title'=>250,'edition'=>150,'published_year'=>30,'publisher'=>200,'citation'=>250,'excerpt'=>2000] as $field=>$limit) {
            $value=$input[$field]??'';
            if (!is_string($value) || mb_strlen($value,'UTF-8')>$limit) throw new InvalidArgumentException('ข้อมูลอ้างอิงยาวเกินกำหนด');
            $reference[]=trim($value)==='' ? null : trim($value);
        }
        $reference[]=preg_match('/\.(png|jpe?g|webp)$/i', (string)parse_url($url,PHP_URL_PATH)) ? $url : null;
    }
    $owner=!$db->inTransaction();
    if ($owner) $db->beginTransaction();
    try {
        if ($op==='verdict') {
            $locked=review_query($db,"SELECT id FROM review_event WHERE id=? AND kind='request' AND status='pending' AND hidden_at IS NULL FOR UPDATE",[$id])->fetchColumn();
            if (!$locked) throw new InvalidArgumentException('คำขอนี้ปิดแล้ว');
            review_query($db,"UPDATE review_event SET status='reviewed' WHERE id=?",[$id]);
        } else {
            review_check_limits($db, $me, $op, $key, !$owner);
        }
        $source=defined('MEMBER_APP_REQUEST')?'app':'web';
        review_query($db, 'INSERT INTO review_event(book,page_no,sub,line_no,actor,kind,body,category,url,parent_id,source,status)
            VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',[...$key,$me,$op,$body,$category,$url?:null,$id?:null,$source,$op==='request'?'pending':'recorded']);
        if ($reference) {
            review_query($db,'INSERT INTO review_reference(event_id,title,edition,published_year,publisher,citation,excerpt,image_url)
                VALUES(?,?,?,?,?,?,?,?)',[$db->lastInsertId(),...$reference]);
        }
        if ($owner) $db->commit();
    } catch (Throwable $e) {
        if ($owner && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return $result;
}

function review_is_admin(PDO $db, string $me): bool
{
    return (int) review_query($db, 'SELECT level_access FROM users WHERE username=? LIMIT 1', [$me])->fetchColumn() === 1;
}

function review_check_limits(PDO $db, string $me, string $op, array $key, bool $outerTransaction): void
{
    // Serialize quota checks through commit, even for an actor with no events yet.
    // The legacy users table is MyISAM and cannot provide a transaction lock.
    if (!$db->inTransaction()) throw new LogicException('Quota check requires a transaction');
    try {
        $enabled = $db->query('SELECT enabled FROM review_settings WHERE id=1 AND ready=1 AND schema_version=2 FOR UPDATE WAIT 3')->fetchColumn();
    } catch (PDOException $e) {
        if (($e->errorInfo[1] ?? null) != 1205) throw $e;
        throw new InvalidArgumentException('กำลังบันทึกรายการอื่น กรุณาลองอีกครั้ง', 0, $e);
    }
    if ((int)$enabled !== 1) throw new InvalidArgumentException('ระบบตรวจชำระยังไม่เปิดให้ใช้งาน');
    // An outer REPEATABLE READ transaction may already have an old snapshot.
    $lock = $outerTransaction ? ' FOR UPDATE' : '';
    $recent = (int) review_query($db, "SELECT COUNT(*) FROM review_event WHERE actor=?
        AND kind IN ('comment','reference','request','withdraw') AND happened > NOW() - INTERVAL 1 HOUR".$lock, [$me])->fetchColumn();
    if ($recent >= REVIEW_HOURLY_POSTS) {
        throw new InvalidArgumentException('ส่งรายการครบ '.REVIEW_HOURLY_POSTS.' รายการในหนึ่งชั่วโมงแล้ว กรุณาลองใหม่ภายหลัง');
    }
    if ($op !== 'request') return;
    if (review_query($db, "SELECT 1 FROM review_event WHERE actor=? AND kind='request' AND status='pending'
        AND hidden_at IS NULL AND book=? AND page_no=? AND sub=? AND line_no=? LIMIT 1".$lock, [$me, ...$key])->fetchColumn()) {
        throw new InvalidArgumentException('มีคำขอตรวจของคุณที่ยังค้างในบรรทัดนี้แล้ว');
    }
    $open = (int) review_query($db, "SELECT COUNT(*) FROM review_event WHERE actor=? AND kind='request'
        AND status='pending' AND hidden_at IS NULL".$lock, [$me])->fetchColumn();
    if ($open >= REVIEW_OPEN_REQUESTS) {
        throw new InvalidArgumentException('มีคำขอตรวจค้างครบ '.REVIEW_OPEN_REQUESTS.' รายการแล้ว ถอนคำขอเดิมหรือรอผลตรวจก่อน');
    }
}

// Other visible pending requests on this line still block bulk apply.
function review_withdraw(PDO $db, string $me, int $id, array $key, array $input, array $result): array
{
    $body = trim(is_string($input['body'] ?? null) ? $input['body'] : '');
    if (mb_strlen($body, 'UTF-8') > 2000) throw new InvalidArgumentException('กรอกข้อความไม่เกิน 2,000 ตัวอักษร');
    $owner = !$db->inTransaction();
    if ($owner) $db->beginTransaction();
    try {
        review_check_limits($db, $me, 'withdraw', $key, !$owner);
        $actor = review_query($db, "SELECT actor FROM review_event WHERE id=? AND kind='request' AND status='pending' AND hidden_at IS NULL FOR UPDATE", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$actor) throw new InvalidArgumentException('คำขอนี้ปิดแล้ว');
        if (!($actor['actor'] !== null && $actor['actor'] === $me) && !review_is_admin($db, $me)) {
            throw new InvalidArgumentException('ถอนได้เฉพาะผู้ขอหรือผู้ดูแล');
        }
        review_query($db, "UPDATE review_event SET status='withdrawn' WHERE id=?", [$id]);
        review_query($db, 'INSERT INTO review_event(book,page_no,sub,line_no,actor,kind,body,parent_id,source,status)
            VALUES(?,?,?,?,?,?,?,?,?,?)', [...$key, $me, 'withdraw', $body === '' ? 'ถอนคำขอตรวจ' : $body, $id,
            defined('MEMBER_APP_REQUEST') ? 'app' : 'web', 'recorded']);
        if ($owner) $db->commit();
    } catch (Throwable $e) {
        if ($owner && $db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return $result;
}
