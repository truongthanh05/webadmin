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
echo "PASS wheel API round trip, validation and stale saves\n";
