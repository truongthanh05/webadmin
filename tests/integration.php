<?php
declare(strict_types=1);
// Use only a disposable schema created by the test runner. Never use the game's credentials here.
require dirname(__DIR__) . '/AdminWorkbench.php';
require dirname(__DIR__) . '/Panel.php';
$config = getenv('NRO_ADMIN_CONFIG');
if (!$config) throw new RuntimeException('NRO_ADMIN_CONFIG must point to an isolated test configuration.');
$cfg = parse_ini_file($config, false, INI_SCANNER_RAW);
if (!preg_match('/^nro_admin_test[0-9]*$/D', $cfg['database.name'] ?? '') || ($cfg['database.host'] ?? '') !== '127.0.0.1' || ($cfg['database.port'] ?? '') !== '13317') {
    throw new RuntimeException('Refusing to run against a non-test database.');
}
$db = new PDO('mysql:host=127.0.0.1;port=13317;dbname=' . $cfg['database.name'] . ';charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
$panel = Panel::fromGameConfig();
$db->exec('SET FOREIGN_KEY_CHECKS=0');
foreach ($panel->tables() as $table) $db->exec('TRUNCATE TABLE `' . str_replace('`', '``', $table['name']) . '`');
$db->exec('SET FOREIGN_KEY_CHECKS=1');
$passed = [];
function check(bool $condition, string $name): void { global $passed; if (!$condition) throw new RuntimeException($name); $passed[] = $name; }
function reject(callable $fn, string $name): void {
    try { $fn(); } catch (PanelError|PDOException $e) { check(true, $name); return; }
    throw new RuntimeException('Expected rejection: ' . $name);
}
function fixture(PDO $db, Panel $panel, string $table, array $values): void {
    foreach ($panel->schema($table)['columns'] as $col) {
        if (array_key_exists($col['name'], $values) || $col['nullable'] === 'YES' || $col['defaultValue'] !== null || str_contains($col['extra'], 'auto_increment')) continue;
        $values[$col['name']] = in_array($col['type'], ['int','bigint','smallint','tinyint','double','decimal'], true) ? '0' : '[]';
    }
    $names = implode(',', array_map(static fn($v) => '`' . $v . '`', array_keys($values)));
    $stmt = $db->prepare('INSERT INTO `' . $table . '` (' . $names . ') VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')');
    $stmt->execute(array_values($values));
}
fixture($db,$panel,'account',['id'=>'100','username'=>'admin_test','password'=>'test-only','email'=>'','token'=>'','xsrf_token'=>'','newpass'=>'']);
foreach ([1000=>0,1001=>5] as $id=>$type) fixture($db,$panel,'item_template',['id'=>(string)$id,'TYPE'=>(string)$type,'gender'=>'3','NAME'=>'Test item '.$id,'icon_id'=>'100','part'=>'0','is_up_to_up'=>'1','power_require'=>'0']);
fixture($db,$panel,'item_option_template',['id'=>'50','NAME'=>'Test damage']);
fixture($db,$panel,'item_template_option',['template_id'=>'1001','option_id'=>'50','param'=>'10','sort_order'=>'0']);
$empty=json_encode([-1,0,'[]',0]);$bag=json_encode([$empty,$empty,$empty]);
fixture($db,$panel,'player',['id'=>'200','account_id'=>'100','name'=>'AdminTest','gender'=>'2','data_inventory'=>'[100,20,30,0]', 'data_point'=>'[0,50000,10000,100,100,100,100,20,0,5]', 'items_body'=>$bag,'items_bag'=>$bag,'items_box'=>$bag]);
fixture($db,$panel,'settings',['Title'=>'Initial']);
check(count($panel->tables())===65,'all 65 tables discovered');
$dash=$panel->dashboard();check((string)$dash['counts']['player']==='1' && $dash['costumes']==='1','dashboard aggregates real fixtures');
$rows=$panel->records(['table'=>'item_template','field'=>'NAME','q'=>'Test','page'=>'1']);check(count($rows['rows'])===2,'search and pagination');
reject(fn()=>$panel->records(['table'=>'item_template` WHERE 1=1 --']),'table identifier injection blocked');
reject(fn()=>$panel->records(['table'=>'player','field'=>'password; DROP TABLE player']),'column identifier injection blocked');
$record=$panel->record(['table'=>'item_template','key'=>['id'=>'1001']]);
$edit=['table'=>'item_template','key'=>$record['key'],'revision'=>$record['revision'],'confirm'=>'item_template','values'=>['NAME'=>'Updated costume']];
$panel->mutateRecord($edit);
check($panel->record(['table'=>'item_template','key'=>['id'=>'1001']])['values']['NAME']==='Updated costume','full item edit persisted');
reject(fn()=>$panel->mutateRecord($edit),'stale revision rejected');
$record=$panel->record(['table'=>'player','key'=>['id'=>'200']]);
reject(fn()=>$panel->mutateRecord(['table'=>'player','key'=>$record['key'],'revision'=>$record['revision'],'confirm'=>'player','values'=>['items_bag'=>'broken JSON']]),'invalid player JSON rejected');
$record=$panel->record(['table'=>'account','key'=>['id'=>'100']]);
$panel->mutateRecord(['table'=>'account','key'=>$record['key'],'revision'=>$record['revision'],'confirm'=>'account','values'=>['vang'=>'9223372036854775807']]);
check($panel->record(['table'=>'account','key'=>['id'=>'100']])['values']['vang']==='9223372036854775807','signed bigint stays exact');
$record=$panel->record(['table'=>'account','key'=>['id'=>'100']]);
reject(fn()=>$panel->mutateRecord(['table'=>'account','key'=>$record['key'],'revision'=>$record['revision'],'confirm'=>'account','values'=>['vang'=>'9223372036854775808']]),'signed bigint overflow rejected');
$keyless=$panel->records(['table'=>'settings'])['rows'][0];
$panel->mutateRecord(['table'=>'settings','key'=>$keyless['key'],'revision'=>$keyless['revision'],'confirm'=>'settings','values'=>['Title'=>'Edited']]);
check($panel->records(['table'=>'settings'])['rows'][0]['values']['Title']==='Edited','keyless table edit');
$db->exec("INSERT INTO settings(Title) VALUES ('Edited')");
$duplicate=$panel->records(['table'=>'settings'])['rows'][0];
reject(fn()=>$panel->mutateRecord(['table'=>'settings','key'=>$duplicate['key'],'revision'=>$duplicate['revision'],'confirm'=>'settings','values'=>['Title'=>'Ambiguous']]),'duplicate keyless rows rejected');
$db->exec('DELETE FROM settings LIMIT 1');
$composite=$panel->records(['table'=>'item_template_option'])['rows'][0];
$panel->mutateRecord(['table'=>'item_template_option','key'=>$composite['key'],'revision'=>$composite['revision'],'confirm'=>'item_template_option','values'=>['param'=>'25']]);
check($panel->records(['table'=>'item_template_option'])['rows'][0]['values']['param']==='25','composite primary key edit');
$panel->mutateRecord(['table'=>'giftcode','create'=>true,'confirm'=>'giftcode','values'=>['code'=>'ADMIN_TEST','count_left'=>'3','detail'=>'[]']]);
$gift=$panel->records(['table'=>'giftcode'])['rows'][0];
$panel->mutateRecord(['table'=>'giftcode','key'=>$gift['key'],'revision'=>$gift['revision'],'confirm'=>'giftcode'],true);
check($panel->records(['table'=>'giftcode'])['total']==='0','create and delete record');
$panel->mutateRecord(['table'=>'web_orders','create'=>true,'confirm'=>'web_orders','values'=>['id'=>'18446744073709551615','order_code'=>'BIGINT_TEST','game_account_id'=>'100','total_vnd'=>'18446744073709551615','expires_at'=>'2030-01-01 00:00:00']]);
$unsigned=$panel->record(['table'=>'web_orders','key'=>['id'=>'18446744073709551615']]);
check($unsigned['values']['id']==='18446744073709551615' && $unsigned['values']['total_vnd']==='18446744073709551615','unsigned bigint exact through CRUD');
reject(fn()=>$panel->mutateRecord(['table'=>'web_orders','key'=>$unsigned['key'],'revision'=>$unsigned['revision'],'confirm'=>'web_orders','values'=>['total_vnd'=>'18446744073709551616']]),'unsigned bigint overflow rejected');
$panel->mutateRecord(['table'=>'web_orders','key'=>$unsigned['key'],'revision'=>$unsigned['revision'],'confirm'=>'web_orders'],true);
$player=$panel->player(200);
$giftInput=['id'=>200,'templateId'=>1001,'quantity'=>2,'bag'=>'items_bag','revision'=>$player['inventoryRevision']];
$panel->giveItem($giftInput);
$player=$panel->player(200);check(count($player['items'])===1 && $player['items'][0]['quantity']===2 && $player['items'][0]['options']===[[50,25]],'give costume with default options in correct serialization');
reject(fn()=>$panel->giveItem($giftInput),'duplicate give rejected by inventory revision');
$owned=$player['items'][0];
$panel->saveOwnedItem(['id'=>200,'bag'=>'items_bag','slot'=>0,'revision'=>$owned['revision'],'quantity'=>'7','options'=>$owned['options']],false);
check($panel->player(200)['items'][0]['quantity']===7,'owned quantity edit');
$owned=$panel->player(200)['items'][0];
$panel->saveOwnedItem(['id'=>200,'bag'=>'items_bag','slot'=>0,'revision'=>$owned['revision']],true);
check(count($panel->player(200)['items'])===0,'remove owned costume');
$record=$panel->record(['table'=>'item_template','key'=>['id'=>'1001']]);
$guard=stream_socket_server('tcp://127.0.0.1:14449',$errno,$error);
try { reject(fn()=>$panel->mutateRecord(['table'=>'item_template','key'=>$record['key'],'revision'=>$record['revision'],'confirm'=>'item_template','values'=>['NAME'=>'Must not save']]),'game running blocks direct writes'); }
finally { fclose($guard); }
check(count($panel->audit()['events'])>=6,'audit contains committed mutations');
echo json_encode(['passed'=>count($passed),'checks'=>$passed],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),PHP_EOL;
