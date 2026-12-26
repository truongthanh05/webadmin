<?php
declare(strict_types=1);
require __DIR__.'/../AdminWorkbench.php';
require __DIR__.'/../Panel.php';
require __DIR__.'/../../nrovipxyz-web/payments/bootstrap.php';
function checkRecord(bool $ok,string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function rejectChange(callable $f): bool {
    try { $f(); } catch (PanelError $e) { return true; }
    return false;
}
$name='qa_records_'.bin2hex(random_bytes(8));
$db=new PDO('mysql:host=127.0.0.1;charset=utf8mb4','root',getenv('QA_MYSQL_PASSWORD')?:'',[
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$migration=file_get_contents(__DIR__.'/../../NRONG_source/SRC_NRO/database/migrations/20261231_admin_wallet_trades.up.sql');
$db->exec("CREATE DATABASE $name CHARACTER SET utf8mb4");
try {
    $db->exec("USE $name");
    $db->exec("CREATE TABLE account(id INT PRIMARY KEY, username VARCHAR(30),ban INT DEFAULT 0,active INT DEFAULT 1,last_time_login datetime,create_time datetime) ENGINE=InnoDB");
    $db->exec("CREATE TABLE player(id INT PRIMARY KEY,name VARCHAR(30),account_id INT)");
    $db->exec("INSERT INTO account(id,username) VALUES (1,'alice'),(2,'bob'),(3,'carol'),(4,'dave')");
    $db->exec("INSERT INTO player VALUES(11,'Lua',1),(22,'Gio',2)");
    $p=new Panel($db,$name,10000);
    checkRecord(rejectChange(fn()=>$p->wallets([])),'missing migration fails closed');
    $db->exec($migration);
    checkRecord(!$p->schema('web_coin_accounts')['writable'] && !$p->schema('web_coin_ledger')['writable']
        && !$p->schema('admin_coin_adjustments')['writable'],'generic table editor cannot bypass wallet trail');
    $service=new NroPayments\PaymentService($db,[]);
    $db->exec("INSERT INTO web_coin_accounts(account_id,balance,total_coin,total_vnd,streak) VALUES(2,3000,500,600000,3)");
    checkRecord(count($p->wallets([])['items'])===1 && count($p->wallets(['mode'=>'all'])['items'])===4,'top excludes zero, lookup includes new users');
    $edit=['id'=>1,'username'=>'alice','requestId'=>'00000000-1000-4000-8000-000000000001','balanceBefore'=>0,'balanceAfter'=>1000000,'vndBefore'=>0,'vndAfter'=>500000,'reason'=>'QA'];
    $receipt=$p->adjustWallet($edit,1);
    checkRecord($p->adjustWallet($edit,1)['replayed'] && rejectChange(fn()=>$p->adjustWallet(['vndAfter'=>123]+$edit,1)),'exact replay and changed replay');
    $db->exec($migration);
    $rank=$p->wallets(['q'=>'Lua'])['items'][0];
    checkRecord((int)$rank['position_no']===2 && $rank['balance']==1000000 && $service->top()[1]['total_vnd']==500000,'global filtered rank and actual web top after migration rerun');
    checkRecord($db->query("SELECT count(*) FROM web_coin_ledger WHERE delta=1000000")->fetchColumn()==1 && $db->query('SELECT streak FROM web_coin_accounts WHERE account_id=2')->fetchColumn()==3,'one ledger entry and other wallet preserved');
    $edit['requestId']='00000000-1000-4000-8000-000000000002';
    checkRecord(rejectChange(fn()=>$p->adjustWallet($edit,1)) && rejectChange(fn()=>$p->adjustWallet(['balanceAfter'=>-1]+$edit,1)),'reject stale and negative');
    $edit=['balanceBefore'=>1000000,'balanceAfter'=>200000,'vndBefore'=>500000,'vndAfter'=>0]+$edit;
    $db->exec("CREATE TRIGGER deny_entry BEFORE INSERT ON web_coin_ledger FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='qa'");
    try {$p->adjustWallet($edit,2);throw new RuntimeException('expected failure');} catch(PDOException $e) {if($e->getCode()!='45000') throw $e;}
    $db->exec('DROP TRIGGER deny_entry');
    checkRecord(count($p->wallets(['mode'=>'audit'])['items'])===1 && count($service->top())===2,'ledger failure rolls back audit and wallet');
    $p->adjustWallet($edit,2);
    checkRecord(count($service->top())===1 && $p->wallets(['mode'=>'audit','q'=>'alice'])['items'][0]['actor']==2,'reduce balance, zero deposit and actor history');
    $db->exec("INSERT INTO history_transaction(player_1,player_2,item_player_1,item_player_2,bag_1_before_tran,bag_2_before_tran,bag_1_after_tran,bag_2_after_tran,time_tran)
        VALUES('Lua (11)','Gio (22)','Gold: 100, Đá (x1),','Gold: 0','','','','','2026-01-01 23:59:59'),
        ('X (77) | #5 old_user','Gio (22) | #2 bob','Gold: 0','Gold: 20','','','','','2026-01-02 10:00:00')");
    checkRecord(count($p->trades(['q'=>'GD-1'])['items'])===1,'exact trade ID');
    checkRecord(count($p->trades(['q'=>'bob','partner'=>'alice','item'=>'Đá','to'=>'2026-01-01'])['items'])===1,'legacy lookup, reversed pair, date and item');
    checkRecord(count($p->trades(['q'=>'old_user','from'=>'2026-01-02'])['items'])===1 && !$p->trades(['q'=>'Gio','partner'=>'bob'])['items'],'snapshot after removal, distinct partners');
    $edit=['requestId'=>'00000000-1000-4000-8000-000000000003','balanceBefore'=>200000,'balanceAfter'=>200000,'vndBefore'=>0,'vndAfter'=>800000]+$edit;
    $p->adjustWallet($edit,1);
    checkRecord($service->top()[0]['name']==='Lua' && $db->query('SELECT count(*) FROM web_coin_ledger')->fetchColumn()==2,
        'VND only updates ranking without coin movement');
    $edit=['requestId'=>'00000000-1000-4000-8000-000000000004','balanceAfter'=>500000,'vndBefore'=>800000]+$edit;
    $p->adjustWallet($edit,1);
    checkRecord($service->top()[0]['total_vnd']==800000 && $db->query('SELECT balance FROM web_coin_accounts WHERE account_id=1')->fetchColumn()==500000,
        'coin only preserves ranking');
    $p->security([]);
    $now=time()*1000;$old=$now-10*86400000;
    $db->exec("INSERT INTO admin_ip_activity(ip,account_id,kind,first_seen,last_seen,source) VALUES
        ('1.2.3.4',1,'login',$old,$old,'game'),('1.2.3.4',2,'login',$now,$now,'game'),('1.2.3.4',3,'register',$now,$now,'game'),
        ('1.2.3.4',4,'login',$now,$now,'game'),('2.3.4.5',1,'login',$old,$old,'game'),('3.4.5.6',1,'login_block',$now,$now,'game')");
    $r=$p->security(['account'=>'alice','ip'=>'1.2.3.4']);
    checkRecord($r['ipTotal']===2 && count($r['activity'])===4 && $r['ips'][0]['recent_accounts']==3 && $r['ips'][0]['matched_login']<$r['since'],'old IP, shared IP, all users, failed login excluded');
    for($i=1;$i<=55;$i++)$db->exec("INSERT INTO admin_ip_activity(ip,account_id,kind,first_seen,last_seen,source) VALUES('10.0.0.$i',1,'login',$old,$old,'game')");
    checkRecord(count($p->security(['account'=>'alice','ipPage'=>2])['ips'])===7,'IP pagination');
} finally { $db->exec("DROP DATABASE $name"); }
