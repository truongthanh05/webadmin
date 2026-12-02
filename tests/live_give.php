<?php
declare(strict_types=1);
require dirname(__DIR__) . '/AdminWorkbench.php';
require dirname(__DIR__) . '/Panel.php';
if (!getenv('NRO_GAME_ADMIN_PORT') || !getenv('NRO_GAME_ADMIN_KEYFILE')) throw new RuntimeException('Use live_bridge_checks.py to run this test.');
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE item_template(id INTEGER PRIMARY KEY,TYPE INTEGER,NAME TEXT,description TEXT,gender INTEGER,icon_id INTEGER,part INTEGER,power_require INTEGER)');
$db->exec("INSERT INTO item_template VALUES(1001,5,'Test costume','',3,10,0,0)");
$db->exec('CREATE TABLE item_template_option(template_id INTEGER,option_id INTEGER,param INTEGER,sort_order INTEGER)');
$db->exec('INSERT INTO item_template_option VALUES(1001,50,25,0)');
$db->exec('CREATE TABLE item_option_template(id INTEGER,name TEXT)');
$db->exec("INSERT INTO item_option_template VALUES(50,'SD'),(77,'HP')");
$panel=new Panel($db,'bridge_test',(int)$argv[1]);$checks=[];
function checkLive(bool $condition,string $label):void {global $checks;if(!$condition)throw new RuntimeException($label);$checks[]=$label;}
function rejectedLive(callable $action,int $status,string $label):void {try{$action();}catch(PanelError $e){checkLive($e->status===$status,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
$base=['id'=>200,'templateId'=>1001,'quantity'=>'2','bag'=>'items_bag','options'=>[[50,10],[77,5]]];
$id=static fn(int $n):string=>'00000000-0000-4000-8000-'.str_pad((string)$n,12,'0',STR_PAD_LEFT);
checkLive($panel->gameRunning(),'game-running state detected');
rejectedLive(fn()=>$panel->giveItem($base),400,'live grant requires a request ID');
$body=$base+['requestId'=>$id(1)];$result=$panel->giveItem($body);
checkLive($result['deliveryState']==='applied'&&$result['auditId']===$id(1),'live response and request ID forwarded');
checkLive($panel->giveItem($body)['requestId']===$id(1),'retry preserves request ID');
$conflict=$body;$conflict['quantity']='3';rejectedLive(fn()=>$panel->giveItem($conflict),409,'conflicting replay propagated');
rejectedLive(fn()=>$panel->giveItem($base+['requestId'=>$id(3)]),409,'missing API does not fall back to SQL');
checkLive($panel->giveItem($base+['requestId'=>$id(4)])['deliveryState']==='queued','offline queue status retained');
checkLive($panel->giveItem($base+['requestId'=>$id(5)])['deliveryState']==='unconfirmed','bridge server error preserves uncertainty without direct SQL fallback');
checkLive($panel->giveItem($base+['requestId'=>$id(6)])['deliveryState']==='failed','definite delivery failure retained');
$defaults=$base;unset($defaults['options']);$defaults['requestId']=$id(7);
checkLive($panel->giveItem($defaults)['deliveryState']==='applied','default item options supported');
$bad=$base+['requestId'=>$id(8)];$bad['options']=[[50,32768]];
rejectedLive(fn()=>$panel->giveItem($bad),400,'invalid new option rejected before bridge call');
// There is deliberately no player table: a stale direct-SQL fallback would fail these tests.
echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),PHP_EOL;
