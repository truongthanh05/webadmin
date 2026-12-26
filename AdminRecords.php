<?php
declare(strict_types=1);

trait AdminRecords {
    private const WALLET_MAX = 9007199254740991;

    private function recordsPage(string $sql, array $args, array $query): array {
        $page = self::number($query['page'] ?? 1, 1, 10000000);
        $offset = ($page - 1) * 40;
        $items = $this->rows("$sql LIMIT 41 OFFSET $offset", $args);
        return ['items'=>array_slice($items,0,40), 'page'=>$page, 'more'=>count($items)>40];
    }

    private function walletReady(): void {
        $tables = $this->rows("SELECT TABLE_NAME, ENGINE FROM information_schema.tables WHERE table_schema=DATABASE()
            AND table_name IN ('web_coin_accounts','web_coin_ledger','admin_coin_adjustments')");
        if (count($tables)!==3 || count(array_filter($tables,fn($t)=>strcasecmp($t['ENGINE'],'InnoDB')===0))!==3)
            throw new PanelError('Kiểm tra đúng DB game và chạy run.bat server mới. Cần đủ 3 bảng ví, sổ Coin và chỉnh tay dùng InnoDB.',503);
        $this->db->exec("SET time_zone='+07:00'");
    }

    public function wallets(array $query): array {
        $this->walletReady();
        $q=mb_substr(trim((string)($query['q']??'')),0,100);
        $mode=$query['mode']??'top';
        if ($mode==='audit') {
            return $this->recordsPage("SELECT id,account_id,username,actor,reason,balance_before,balance_after,vnd_before,vnd_after,created_at
                FROM admin_coin_adjustments WHERE ?='' OR LOCATE(?,username)>0 OR account_id=? OR LOCATE(?,reason)>0
                ORDER BY id DESC",[$q,$q,ctype_digit($q)?(int)$q:0,$q],$query);
        }
        $top=$mode==='top';
        $base="SELECT a.id,a.username,a.ban,a.active,p.name,p.id player_id,COALESCE(w.balance,0) balance,
                COALESCE(w.total_coin,0) total_coin,COALESCE(w.total_vnd,0) total_vnd
            FROM account a LEFT JOIN web_coin_accounts w ON w.account_id=a.id
            LEFT JOIN player p ON p.id=(SELECT MIN(p2.id) FROM player p2 WHERE p2.account_id=a.id)";
        $filter="(?='' OR LOCATE(?,username)>0 OR id=? OR LOCATE(?,name)>0)";
        $sql=$top ? "SELECT * FROM (SELECT x.*, ROW_NUMBER() OVER(ORDER BY total_vnd DESC,id) position_no
                    FROM ($base WHERE w.total_vnd>0) x) ranked WHERE $filter ORDER BY position_no"
                  : "SELECT * FROM ($base) wallets WHERE $filter ORDER BY username=? DESC,id";
        $args=[$q,$q,ctype_digit($q)?(int)$q:0,$q];
        if (!$top) $args[]=$q;
        return $this->recordsPage($sql,$args,$query);
    }

    public function adjustWallet(array $input,int $actor): array {
        $this->walletReady();
        $id=self::number($input['id']??null,1,2147483647);
        $request=strtolower((string)($input['requestId']??''));
        $reason=trim((string)($input['reason']??''));
        $username=(string)($input['username']??'');
        if (!preg_match('/^[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$request)
            || $actor<1 || $reason==='' || mb_strlen($reason)>300) throw new PanelError('Cần mã yêu cầu hợp lệ và lý do 1–300 ký tự.');
        $before=$after=[];
        foreach (['balance','vnd'] as $field) {
            $before[$field]=self::number($input[$field.'Before']??null,0,self::WALLET_MAX);
            $after[$field]=self::number($input[$field.'After']??null,0,self::WALLET_MAX);
        }
        if ($before===$after) throw new PanelError('Chưa có thay đổi.');
        $hash=hash('sha256',json_encode([$id,$username,$actor,$reason,$before,$after],JSON_THROW_ON_ERROR));
        return $this->transaction(function() use($id,$username,$actor,$reason,$request,$hash,$before,$after) {
            $account=$this->rows('SELECT username FROM account WHERE id=? FOR UPDATE',[$id])[0]??null;
            if (!$account || $account['username']!==$username) throw new PanelError('Tài khoản đã thay đổi. Hãy tra cứu lại.',409);
            $old=$this->rows('SELECT id,fingerprint FROM admin_coin_adjustments WHERE request_id=? FOR UPDATE',[$request])[0]??null;
            if ($old) {
                if (!hash_equals($old['fingerprint'],$hash)) throw new PanelError('Mã yêu cầu đã dùng cho thao tác khác.',409);
                return ['receipt'=>$old['id'],'replayed'=>true];
            }
            $this->rows('INSERT INTO web_coin_accounts(account_id) VALUES(?) ON DUPLICATE KEY UPDATE account_id=account_id',[$id]);
            $w=$this->rows('SELECT balance,total_vnd FROM web_coin_accounts WHERE account_id=? FOR UPDATE',[$id])[0];
            if ((int)$w['balance']!==$before['balance'] || (int)$w['total_vnd']!==$before['vnd'])
                throw new PanelError('Số dư hoặc tổng nạp đã thay đổi. Đóng cửa sổ, làm mới và kiểm tra lại.',409);
            $this->rows('UPDATE web_coin_accounts SET balance=?,total_vnd=? WHERE account_id=?',[$after['balance'],$after['vnd'],$id]);
            $this->rows('INSERT INTO admin_coin_adjustments(request_id,fingerprint,account_id,username,actor,reason,balance_before,balance_after,vnd_before,vnd_after,created_at)
                VALUES(?,?,?,?,?,?,?,?,?,?,NOW())',[$request,$hash,$id,$username,$actor,$reason,$before['balance'],$after['balance'],$before['vnd'],$after['vnd']]);
            $receipt=$this->db->lastInsertId();
            $delta=$after['balance']-$before['balance'];
            if ($delta!==0) $this->rows("INSERT INTO web_coin_ledger(account_id,entry_key,order_id,delta,balance_after,kind,created_at)
                VALUES(?,?,0,?,?,'admin_adjust',NOW())",[$id,'admin-'.$request,$delta,$after['balance']]);
            return ['receipt'=>$receipt,'replayed'=>false];
        });
    }

    public function trades(array $query): array {
        $this->db->exec("SET time_zone='+07:00'");
        $args=[]; $where=[]; $joins=''; $fields='h.id,h.time_tran,h.item_player_1,h.item_player_2';
        // Older receipts contain only "character (player_id)". Never guess an owner by character name.
        foreach ([1,2] as $i) {
            $label="SUBSTRING_INDEX(h.player_$i,' | #',1)";
            $joins.=" LEFT JOIN player p$i ON p$i.id=CAST(SUBSTRING_INDEX(SUBSTRING_INDEX($label,'(',-1),')',1) AS UNSIGNED)
                AND $label REGEXP '[(][0-9]+[)]$' LEFT JOIN account a$i ON a$i.id=p$i.account_id";
            $fields.=", $label player_$i, IF(LOCATE(' | #',h.player_$i)>0,SUBSTRING_INDEX(h.player_$i,' | ',-1),
                CONCAT('#',a$i.id,' ',a$i.username)) account_$i, LOCATE(' | #',h.player_$i)>0 snapshot_$i";
        }
        $partner=mb_substr(trim((string)($query['partner']??'')),0,100);
        $person=mb_substr(trim((string)($query['q']??'')),0,100);
        if ($partner!=='' && $person!=='') {
            $a="CONCAT_WS(' ',player_1,account_1)";
            $b="CONCAT_WS(' ',player_2,account_2)";
            $where[]="((LOCATE(?,$a)>0 AND LOCATE(?,$b)>0) OR (LOCATE(?,$b)>0 AND LOCATE(?,$a)>0))";
            $args=[$person,$partner,$person,$partner];
        }
        foreach (['q','partner','item'] as $key) {
            if ($partner!=='' && $person!=='' && $key!=='item') continue;
            $v=mb_substr(trim((string)($query[$key]??'')),0,100);
            if ($v==='') continue;
            $expr=$key==='item'?"LOCATE(?,CONCAT_WS(' ',item_player_1,item_player_2))>0"
                :"LOCATE(?,CONCAT_WS(' ',player_1,account_1,player_2,account_2))>0";
            if ($key==='q' && preg_match('/^GD-([0-9]+)$/iD',$v,$m)) { $expr='id=?'; $args[]=(int)$m[1]; }
            else $args[]=$v;
            $where[]="($expr)";
        }
        foreach (['from','to'] as $key) {
            $date=(string)($query[$key]??'');
            if ($date==='') continue;
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date) throw new PanelError('Ngày không hợp lệ.');
            $where[]=$key==='from'?'time_tran>=?':'time_tran<DATE_ADD(?,INTERVAL 1 DAY)';
            $args[]=$date;
        }
        if (!empty($query['from']) && !empty($query['to']) && $query['from']>$query['to']) throw new PanelError('Ngày kết thúc phải từ ngày bắt đầu.');
        $filter=$where?' WHERE '.implode(' AND ',$where):'';
        return $this->recordsPage("SELECT * FROM (SELECT $fields FROM history_transaction h $joins) trades $filter ORDER BY id DESC",$args,$query);
    }
}
