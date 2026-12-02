<?php
declare(strict_types=1);
require dirname(__DIR__).'/AdminWorkbench.php';
require dirname(__DIR__).'/Panel.php';
if (!getenv('NRO_RESPONSE_SQLITE') || !getenv('NRO_GAME_ADMIN_KEYFILE')) throw new RuntimeException('Run response_receipts.py');
$db=new PDO('sqlite:'.getenv('NRO_RESPONSE_SQLITE'),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$panel=new Panel($db,'response_test',(int)$argv[1]);$checks=[];
function responseCheck(bool $ok,string $label):void {global $checks;if(!$ok)throw new RuntimeException($label);$checks[]=$label;}
$rid='00000000-0000-4000-8000-000000000101';
$result=$panel->giveItem(['id'=>200,'templateId'=>1001,'quantity'=>1,'bag'=>'items_bag','options'=>[[50,10]],'requestId'=>$rid]);
responseCheck($result['deliveryState']==='applied','timed-out item POST reconciles committed receipt');
responseCheck($panel->grantReceipt($rid,200)['deliveryState']==='applied','receipt remains readable without another grant');
try{$panel->grantReceipt($rid,201);throw new RuntimeException('wrong owner accepted');}catch(PanelError $error){responseCheck($error->status===409,'grant receipt checks recipient');}
$cmd='00000000-0000-4000-8000-000000000102';
try{$panel->operations('maintenance',['requestId'=>$cmd,'minutes'=>1,'reason'=>'test']);throw new RuntimeException('empty response accepted');}
catch(PanelError $error){responseCheck($error->uncertain,'empty mutation response is uncertain rather than failed');}
$receipt=$panel->operationReceipt($cmd);
responseCheck($receipt['commandState']==='completed'&&$receipt['kicked']===3,'maintenance reconciles receipt after empty HTTP response');
responseCheck($panel->operationReceipt('00000000-0000-4000-8000-000000000103')['commandState']==='unconfirmed','missing receipt is not reported as a completed or failed operation');
try{$panel->grantReceipt("' OR 1=1",200);throw new RuntimeException('invalid ID accepted');}catch(PanelError){responseCheck(true,'invalid receipt ID rejected');}
$ban='00000000-0000-4000-8000-000000000104';
try{$panel->editAccount(['requestId'=>$ban,'id'=>100,'ban'=>1,'active'=>1,'password'=>'']);throw new RuntimeException('empty account response accepted');}
catch(PanelError $error){responseCheck($error->uncertain,'empty ban response remains uncertain while the receipt is checked');}
responseCheck($panel->operationReceipt($ban)['commandState']==='completed'&&$panel->operationReceipt($ban)['kicked']===1,'ban recovers its completed receipt after losing the HTTP response');
echo json_encode(['responseReceiptChecks'=>count($checks),'checks'=>$checks]),PHP_EOL;
