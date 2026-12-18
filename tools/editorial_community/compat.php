<?php
// CLI only in the network-disabled test lab. No production secrets file is mounted.
if (PHP_SAPI!=='cli' || !is_file('/.dockerenv') || glob('/sys/class/net/*')!==['/sys/class/net/lo']) exit(2);
$schema=$argv[1]??'';
if (!preg_match('/^trial[0-9]_fixture$/D',$schema)) exit(2);
$settings=['db_host'=>'127.0.0.1','db_name'=>$schema,'db_charset'=>'utf8mb4',
    'db_user'=>'root','db_pass'=>'','app_token'=>'local-fixture-only','speech_api_key'=>'',
    'openai_api_key'=>'','speech_api_azure_key'=>''];
$file=tempnam('/tmp','review');
file_put_contents($file,'<?php return '.var_export($settings,true).';');
putenv("TRI91_SECRETS_FILE=$file");
register_shutdown_function(static fn()=>unlink($file));
chdir(__DIR__.'/../../public_site/workspace');
$db=new PDO("mysql:host=127.0.0.1;dbname=$schema;charset=utf8mb4",'root','');
$db->exec('CREATE TABLE IF NOT EXISTS users(username VARCHAR(150) PRIMARY KEY,password VARCHAR(255),email VARCHAR(255),level_access INT,active INT,google_sub VARCHAR(150)) ENGINE=MyISAM');
$db->exec("INSERT IGNORE INTO users VALUES('bob','dummy-test-hash','',0,1,NULL)");
$pos=['book'=>1,'page'=>2,'page_sub'=>'ก','line'=>3];
$_SERVER['REQUEST_METHOD']='POST';
$_POST=$pos+['action'=>'community','op'=>'line','username'=>'bob','token'=>'local-fixture-only','password_hash'=>'dummy-test-hash'];
$mode=$argv[2];
$entry='app_member_api.php';
if ($mode==='legacy') {
    $entry='update_logedit.php';
    $db->exec("INSERT INTO log_edit(tripitaka91_book,tripitaka91_page,tripitaka91_page_sub,tripitaka91_line,tripitaka91_user,book_suscess)
        VALUES(1,2,'ก',4,'first',0)");
    unset($_POST['action']);
    $_POST+=['bookid'=>1,'bookpage'=>2,'pagesub'=>'ก','bookline'=>4,'bookdetail'=>'เสนอข้อความแบบเดิม'];
} elseif ($mode==='web' || $mode==='badcsrf') {
    $entry='member_api.php';
    session_start();
    $_SESSION=['member'=>['username'=>'bob'],'csrf_token'=>'sample'];
    $_POST['csrf_token']=$mode==='web'?'sample':'bad';
} elseif ($mode==='disabled') {
    $db->exec('UPDATE review_settings SET enabled=0');
} elseif ($mode==='app') {
    $db->exec('UPDATE review_settings SET enabled=1');
} else exit(2);
$_REQUEST=$_POST;
ob_start();
require $entry;
$raw=ob_get_clean();
$json=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
if ($json['success']!==!in_array($mode,['disabled','badcsrf'],true)) throw new Exception($mode.' unexpected result: '.$raw);
if (in_array($mode,['web','app'],true) && ($json['text']!=='ทดสอบ'||empty($json['events']))) throw new Exception('line mismatch');
if ($mode==='disabled' && ($json['enabled']??true)) throw new Exception('flag not enforced');
echo "PASS $mode\n";
