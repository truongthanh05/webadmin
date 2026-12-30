<?php
declare(strict_types=1);
require __DIR__.'/../AdminWorkbench.php';
require __DIR__.'/../Panel.php';

// Keep test data in memory. SQLite serializes this single test connection.
$db = new class('sqlite::memory:') extends PDO {
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (str_contains($query,'information_schema.tables')) $query='SELECT 1';
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
};
function verifyWheel(bool $ok): void {
    if (!$ok) throw new RuntimeException('Unexpected wheel response');
}
function rejectWheel(callable $fn, int $status=400): void {
    try { $fn(); } catch (PanelError $e) { verifyWheel($e->status===$status); return; }
    throw new RuntimeException('Invalid change accepted');
}
$db->exec("CREATE TABLE dragon_wheel_config(id INTEGER PRIMARY KEY,revision INTEGER,config TEXT);
CREATE TABLE lucky_round_config(wheel INTEGER PRIMARY KEY,revision INTEGER,config TEXT);
CREATE TABLE item_template(id INTEGER, name TEXT,type INTEGER,gender INTEGER,description TEXT,icon_id INTEGER,part INTEGER,power_require INTEGER);
CREATE TABLE item_option_template(id INTEGER,name TEXT);
INSERT INTO item_template(id,name,type) VALUES (381,'Test',27),(20,'7 sao',27);
INSERT INTO item_option_template VALUES (50,'SD'),(77,'HP');
INSERT INTO dragon_wheel_config VALUES (1,1,'{}');
INSERT INTO lucky_round_config VALUES (0,1,'{}');");
$panel=new Panel($db,'test',0);
$reward=['item'=>381,'weight'=>10,'quantity'=>3,'options'=>[[50,35]]];
$dragon=['revision'=>1,'config'=>['enabled'=>true,'prices'=>array_fill(0,18,50000),'resetPrice'=>100,
    'cells'=>array_fill(0,18,$reward)]];
$result=$panel->dragonWheel($dragon);
verifyWheel($result['revision']===2 && $result['config']==$dragon['config']);
rejectWheel(fn()=>$panel->dragonWheel($dragon),409);
$dragon['revision']=2;
foreach (['weight'=>0,'quantity'=>-1,'options'=>[[50,1],[50,2]],'item'=>999] as $field=>$value) {
    $bad=$dragon;
    $bad['config']['cells'][3][$field]=$value;
    rejectWheel(fn()=>$panel->dragonWheel($bad));
}
array_pop($dragon['config']['prices']);
rejectWheel(fn()=>$panel->dragonWheel($dragon));
$lucky=['wheel'=>0,'revision'=>1,'config'=>['enabled'=>true,'shopEnabled'=>false,'ticketCurrency'=>3,'ticketPrice'=>100,'pity'=>5,
    'vip'=>[],'exchange'=>[['item'=>381,'ticket'=>820,'quantity'=>5,'requiredOptions'=>[[77,3]],'options'=>[[50,12]]]],
    'baseOptions'=>[['item'=>20,'options'=>[[77,10]]]]]];
verifyWheel($panel->luckyRounds($lucky)['wheels'][0]['config']==$lucky['config']);
rejectWheel(fn()=>$panel->luckyRounds($lucky),409);
$sale=$lucky;
$sale['revision']=2;
$sale['config']['shopEnabled']=true;
$sale['config']['shop']=[
    ['item'=>381,'quantity'=>1,'currency'=>3,'price'=>100,'options'=>null],
    ['item'=>381,'quantity'=>2,'currency'=>5,'price'=>17,'options'=>[[50,5]]]
];
foreach (['currency'=>2,'price'=>0] as $field=>$value) {
    $bad=$sale;
    $bad['config']['shop'][1][$field]=$value;
    rejectWheel(fn()=>$panel->luckyRounds($bad));
}
verifyWheel($panel->luckyRounds($sale)['wheels'][0]['config']==$sale['config']);
echo "PASS wheel API round trip, validation and stale saves\n";

// Disposable DB only. No admin login or game connection.
$db->exec("CREATE TABLE lucky_round_player(player_id INTEGER PRIMARY KEY,vip_points INTEGER,normal_points INTEGER,vip_spins INTEGER);
CREATE TABLE lucky_round_history(player_id INTEGER,wheel INTEGER,request_key TEXT UNIQUE,action TEXT,details TEXT);
INSERT INTO lucky_round_config VALUES(1,1,'{}');
INSERT INTO lucky_round_player VALUES(1,167,700,800),(2,32000,800,50000),(3,0,100,0)");
$session=['admin_user'=>1];
function resetStep(string $step, string $token='', string $phrase='RESET VIP',int $wheel=1): array {
    global $panel,$session;
    return $panel->resetVipInsurance(compact('step','token','phrase','wheel'),$session);
}
function confirmedToken(): string {
    $preview=resetStep('preview');
    verifyWheel($preview['count']===2);
    return resetStep('confirm',$preview['token'])['token'];
}
rejectWheel(fn()=>resetStep('preview','','',0));
rejectWheel(fn()=>resetStep('apply',resetStep('preview')['token']),409);
rejectWheel(fn()=>resetStep('apply',confirmedToken(),'RESET'));
$expired=confirmedToken();
$session['vipReset']['expires']=0;
rejectWheel(fn()=>resetStep('apply',$expired),409);
$stale=confirmedToken();
$db->exec('UPDATE lucky_round_player SET vip_points=168 WHERE player_id=1');
rejectWheel(fn()=>resetStep('apply',$stale),409);
$db->exec("CREATE TRIGGER block_reset BEFORE UPDATE ON lucky_round_player BEGIN SELECT RAISE(ABORT,'test'); END");
try {resetStep('apply',confirmedToken());throw new RuntimeException('Expected rollback');}
catch (PDOException $e) {verifyWheel(str_contains($e->getMessage(),'test'));}
verifyWheel(!$db->query('SELECT COUNT(*) FROM lucky_round_history')->fetchColumn());
$db->exec('DROP TRIGGER block_reset');
$key=confirmedToken();
$result=resetStep('apply',$key);
verifyWheel($result['count']===2);
verifyWheel($db->query('SELECT * FROM lucky_round_player ORDER BY player_id')->fetchAll(PDO::FETCH_NUM)
    ===[[1,0,700,800],[2,0,800,50000],[3,0,100,0]]);
$history=$db->query('SELECT details FROM lucky_round_history WHERE wheel=1 ORDER BY player_id')->fetchAll(PDO::FETCH_COLUMN);
verifyWheel(count($history)===2 && json_decode($history[0],true)['before']===168
    && json_decode($history[1],true)['before']===32000 && json_decode($history[1],true)['batch']===$result['auditId']);
verifyWheel(resetStep('preview')===['count'=>0]);
$db->exec('UPDATE lucky_round_player SET vip_points=1 WHERE player_id=1');
rejectWheel(fn()=>resetStep('apply',$key),409);
verifyWheel((int)$db->query('SELECT SUM(vip_points) FROM lucky_round_player')->fetchColumn()===1);
echo "PASS VIP-only reset, two confirmations, expiry, stale preview, rollback, history and replay protection".PHP_EOL;
