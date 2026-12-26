<?php
declare(strict_types=1);
require dirname(__DIR__) . '/AdminWorkbench.php';
require dirname(__DIR__) . '/Panel.php';
require dirname(__DIR__) . '/AdminRequest.php';
$cfg = parse_ini_file(getenv('NRO_ADMIN_CONFIG') ?: '', false, INI_SCANNER_RAW);
if (($cfg['database.name'] ?? '') !== 'nro_admin_test2' || ($cfg['database.port'] ?? '') !== '13317' || ($cfg['database.host'] ?? '') !== '127.0.0.1') throw new RuntimeException('Disposable fixture database required');
$db = new PDO('mysql:host=127.0.0.1;port=13317;dbname=nro_admin_test2;charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$panel = Panel::fromGameConfig();
if ($panel->gameRunning()) throw new RuntimeException('Run offline checks before the browser fixture.');
$checks = 0;
function opCheck(bool $ok, string $label): void {global $checks; $checks++; if (!$ok) throw new RuntimeException($label);}
$ip = '198.18.' . random_int(0,255) . '.' . random_int(1,254);
$prefix = 'op' . substr(bin2hex(random_bytes(4)),0,8);
for ($n=1;$n<=3;$n++) $panel->createAccount(['username'=>$prefix.$n,'password'=>'test-only','ip'=>$ip]);
try { $panel->createAccount(['username'=>$prefix.'4','password'=>'test-only','ip'=>$ip]); throw new RuntimeException('fourth registration accepted'); }
catch (PanelError $e) {opCheck(str_contains($e->getMessage(),'danh sách đen'),'fourth registration blocked while server is stopped');}
$cases = $panel->security(['q'=>$ip]);
opCheck(count($cases['cases'])===1 && $cases['cases'][0]['state']==='new','automatic unreviewed incident visible');
opCheck((int)$cases['ips'][0]['accounts']===3,'weekly IP distinct count');
opCheck(count($panel->security(['ip'=>$ip])['activity'])===3,'per-IP account event drilldown');
opCheck($cases['cases'][0]['limits']['mode']==='black','automatic blacklist is returned to the web');
opCheck((int)$db->query("SELECT COUNT(*) FROM account WHERE ip_address=".$db->quote($ip)." AND ban=1")->fetchColumn()===3,'registration violation bans the three registered accounts');
$db->exec("UPDATE admin_ip_policies SET mode='custom',max_accounts=10,max_registrations=9,max_online=10 WHERE ip=".$db->quote($ip));
$panel->createAccount(['username'=>$prefix.'4','password'=>'test-only','ip'=>$ip]);
opCheck((int)$db->query("SELECT COUNT(*) FROM account WHERE ip_address=".$db->quote($ip)." AND ban=1")->fetchColumn()===3,'unblocking IP preserves the independent account ban flags');
$db->exec("UPDATE admin_ip_activity SET last_seen=".((int)(microtime(true)*1000)-8*86400000)." WHERE ip=".$db->quote($ip));
$panel->createAccount(['username'=>$prefix.'5','password'=>'test-only','ip'=>$ip]);
$ipSummary=$panel->security(['q'=>$ip])['ips'][0];
opCheck((int)$ipSummary['recent_accounts']===1,'events older than seven days expire from registration limit');
opCheck((int)$ipSummary['accounts']===5,'old registrations stay visible in historical IP search');
$segment=dechex(random_int(1,65535));
$v6='2001:db8:abcd::'.$segment;
for($n=1;$n<=3;$n++)$panel->createAccount(['username'=>$prefix.'v'.$n,'password'=>'test-only','ip'=>$v6]);
try {$panel->createAccount(['username'=>$prefix.'v4','password'=>'test-only','ip'=>'2001:0db8:abcd:0000:0000:0000:0000:'.$segment]);throw new RuntimeException('IPv6 alias bypassed quota');}
catch(PanelError){opCheck(true,'IPv6 spellings share quota');}
$trusted='198.19.'.random_int(0,255).'.'.random_int(1,254);
$insert=$db->prepare("INSERT INTO admin_ip_policies(ip,max_accounts,max_registrations,max_online,mode,origin,reason,until_time,note,updated_by,updated_at) VALUES(?,0,0,0,'white','admin','',0,'PHP fixture','Test',?)");$insert->execute([$trusted,(int)(microtime(true)*1000)]);
$loginIds=[];for($n=0;$n<8;$n++){$created=$panel->createAccount(['username'=>$prefix.'w'.$n,'password'=>'test-only','ip'=>$trusted]);$loginIds[]=$created['id'];}
opCheck($panel->security(['ip'=>$trusted])['policy']['mode']==='white','offline registration honors whitelist');
$mixed='198.20.'.random_int(0,255).'.'.random_int(1,254);$now=(int)(microtime(true)*1000);
$event=$db->prepare("INSERT INTO admin_ip_activity(ip,account_id,kind,first_seen,last_seen,source) VALUES(?,?,'login',?,?,'game')");
foreach(array_slice($loginIds,0,4) as $id)$event->execute([$mixed,$id,$now,$now]);
$panel->createAccount(['username'=>$prefix.'mix1','password'=>'test-only','ip'=>$mixed]);
try{$panel->createAccount(['username'=>$prefix.'mix2','password'=>'test-only','ip'=>$mixed]);throw new RuntimeException('mixed sixth identity allowed');}catch(PanelError){opCheck(true,'mixed signup and login violation blocked');}
opCheck((int)$db->query("SELECT COUNT(*) FROM account WHERE ip_address=".$db->quote($mixed)." AND ban=1")->fetchColumn()===2,'mixed example locks both registered accounts');
opCheck((int)$db->query('SELECT COUNT(*) FROM account WHERE ban=1 AND id IN ('.implode(',',array_slice($loginIds,0,4)).')')->fetchColumn()===0,'mixed example leaves login-only accounts unbanned');
$local=['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_FOR'=>'1.2.3.4'];
opCheck(AdminRequest::clientIp($local,['secure'=>false])==='127.0.0.1','local requests cannot spoof registration IP');
$tunnel=['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_FOR'=>'1.2.3.4, 203.0.113.201'];
opCheck(AdminRequest::clientIp($tunnel,['secure'=>true])==='203.0.113.201','tunnel uses appended address rather than attacker prefix');
try{AdminRequest::clientIp(['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_FOR'=>'invalid'],['secure'=>true]);throw new RuntimeException('invalid IP accepted');}
catch(InvalidArgumentException){opCheck(true,'invalid forwarded address rejected');}
try{$panel->operations('unsupported');throw new RuntimeException('unknown operation accepted');}catch(PanelError){opCheck(true,'operation path allowlist');}
echo json_encode(['operationsPhpChecks'=>$checks,'database'=>'isolated nro_admin_test2']),PHP_EOL;
