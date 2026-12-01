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
for ($n=1;$n<=5;$n++) $panel->createAccount(['username'=>$prefix.$n,'password'=>'test-only','ip'=>$ip]);
try { $panel->createAccount(['username'=>$prefix.'6','password'=>'test-only','ip'=>$ip]); throw new RuntimeException('sixth registration accepted'); }
catch (PanelError $e) {opCheck(str_contains($e->getMessage(),'bị chặn'),'sixth registration blocked while server is stopped');}
$cases = $panel->security(['q'=>$ip]);
opCheck(count($cases['cases'])===1 && $cases['cases'][0]['state']==='new','automatic unreviewed incident visible');
opCheck((int)$cases['ips'][0]['accounts']===5,'weekly IP distinct count');
opCheck(count($panel->security(['ip'=>$ip])['activity'])===5,'per-IP account event drilldown');
$db->exec("UPDATE admin_ip_activity SET last_seen=".((int)(microtime(true)*1000)-8*86400000)." WHERE ip=".$db->quote($ip));
$panel->createAccount(['username'=>$prefix.'6','password'=>'test-only','ip'=>$ip]);
opCheck((int)$panel->security(['q'=>$ip])['ips'][0]['accounts']===1,'events older than seven days expire from registration limit');
$segment=dechex(random_int(1,65535));
$v6='2001:db8:abcd::'.$segment;
for($n=1;$n<=5;$n++)$panel->createAccount(['username'=>$prefix.'v'.$n,'password'=>'test-only','ip'=>$v6]);
try {$panel->createAccount(['username'=>$prefix.'v6','password'=>'test-only','ip'=>'2001:0db8:abcd:0000:0000:0000:0000:'.$segment]);throw new RuntimeException('IPv6 alias bypassed quota');}
catch(PanelError){opCheck(true,'IPv6 spellings share quota');}
$local=['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_FOR'=>'1.2.3.4'];
opCheck(AdminRequest::clientIp($local,['secure'=>false])==='127.0.0.1','local requests cannot spoof registration IP');
$tunnel=['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_FOR'=>'1.2.3.4, 203.0.113.201'];
opCheck(AdminRequest::clientIp($tunnel,['secure'=>true])==='203.0.113.201','tunnel uses appended address rather than attacker prefix');
try{AdminRequest::clientIp(['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_FOR'=>'invalid'],['secure'=>true]);throw new RuntimeException('invalid IP accepted');}
catch(InvalidArgumentException){opCheck(true,'invalid forwarded address rejected');}
try{$panel->operations('unsupported');throw new RuntimeException('unknown operation accepted');}catch(PanelError){opCheck(true,'operation path allowlist');}
echo json_encode(['operationsPhpChecks'=>$checks,'database'=>'isolated nro_admin_test2']),PHP_EOL;
