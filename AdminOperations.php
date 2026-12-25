<?php
declare(strict_types=1);

trait AdminOperations {
    private static function receiptId(string $id): string {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $id)) throw new PanelError('Mã yêu cầu không hợp lệ.');
        return $id;
    }

    private function receiptRow(string $table, string $id): ?array {
        if (!in_array($table, ['admin_operation_receipts', 'admin_item_grants'], true)) throw new LogicException('Unknown receipt table');
        try { return $this->rows("SELECT * FROM `{$table}` WHERE request_id=?", [self::receiptId($id)])[0] ?? null; }
        catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1146 || ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && str_contains($error->getMessage(),'no such table'))) return null;
            throw $error;
        }
    }

    public function operationReceipt(string $id): array {
        $row = $this->receiptRow('admin_operation_receipts', $id);
        if (!$row) return ['requestId' => $id, 'commandState' => 'unconfirmed', 'message' => 'Chưa có biên nhận; đang kiểm tra yêu cầu, chưa kết luận thất bại.'];
        $result = json_decode($row['result'] ?? 'null', true);
        $result = is_array($result) ? $result : [];
        $result['requestId'] = $id; $result['commandState'] = $row['status']; $result['kind'] = $row['kind'];
        if ($row['error']) $result['message'] = $row['error'];
        elseif ($row['status'] !== 'completed') $result['message'] = 'Server đã ghi nhận yêu cầu và đang xử lý.';
        return $result;
    }

    public function grantReceipt(string $id, int $playerId): array {
        $row = $this->receiptRow('admin_item_grants', $id);
        if (!$row) return ['requestId' => $id, 'id' => $playerId, 'deliveryState' => 'unconfirmed', 'message' => 'Chưa nhận được xác nhận cấp đồ. Đang kiểm tra cùng mã lượt cấp, chưa tạo lượt mới.'];
        if ((int) $row['player_id'] !== $playerId) throw new PanelError('Biên nhận không thuộc nhân vật đang chọn.', 409);
        $payload = json_decode($row['payload'], true);
        return ['requestId' => $id, 'id' => $playerId, 'deliveryState' => $row['status'], 'templateId' => $payload['templateId'] ?? null,
            'quantity' => $payload['quantity'] ?? null, 'bag' => $payload['bag'] ?? null, 'message' => match ($row['status']) {
                'applied' => 'Đã cấp vật phẩm và lưu dữ liệu. Nhân vật nhận trực tiếp trong game.',
                'failed' => $row['error'] ?: 'Lượt cấp chưa thực hiện được. Chưa cấp vật phẩm.',
                default => 'Đã ghi nhận quà chờ. Server đang cấp khi nhân vật sẵn sàng; không cần gửi thêm lượt.',
            }];
    }

    public function operations(string $action, ?array $input = null): array {
        $allowed = ['control','maintenance','notice','account','mobs','giftcodes','quest-rewards','security/review','security/policy','accounts/create'];
        if (!in_array($action, $allowed, true)) throw new PanelError('Thao tác quản trị không hợp lệ.');
        if ($input !== null) $input['admin'] = 'Quản trị ' . (int) ($_SESSION['admin_user'] ?? 0);
        $result = $this->bridge('admin/' . $action, $input, true);
        return $result;
    }

    private function ipTables(): void {
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_ip_activity (ip VARCHAR(45) NOT NULL, account_id INT NOT NULL, kind VARCHAR(12) NOT NULL, first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL, attempts BIGINT NOT NULL DEFAULT 1, source VARCHAR(24) NOT NULL, PRIMARY KEY(ip,account_id,kind), KEY recent(last_seen,ip)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_security_cases (id BIGINT AUTO_INCREMENT PRIMARY KEY, open_key CHAR(64) NULL UNIQUE, ip VARCHAR(45) NOT NULL, account_id INT NULL, username VARCHAR(20) NOT NULL, reason VARCHAR(24) NOT NULL, attempts INT NOT NULL DEFAULT 1, first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL, state VARCHAR(12) NOT NULL DEFAULT 'new', note VARCHAR(1000) NOT NULL DEFAULT '', action VARCHAR(24) NOT NULL DEFAULT '', reviewed_by VARCHAR(30) NOT NULL DEFAULT '', reviewed_at BIGINT NULL, KEY review(state,last_seen)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_ip_exceptions (ip VARCHAR(45) NOT NULL, account_id INT NOT NULL, until_time BIGINT NOT NULL, PRIMARY KEY(ip,account_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_ip_policies (ip VARCHAR(45) PRIMARY KEY,max_accounts INT NOT NULL,max_registrations INT NOT NULL DEFAULT 3,max_online INT NOT NULL,mode VARCHAR(12) NOT NULL DEFAULT 'custom',origin VARCHAR(12) NOT NULL DEFAULT 'admin',reason VARCHAR(32) NOT NULL DEFAULT '',until_time BIGINT NOT NULL DEFAULT 0,note VARCHAR(1000) NOT NULL DEFAULT '',updated_by VARCHAR(30) NOT NULL DEFAULT '',updated_at BIGINT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $columns = array_column($this->rows('SHOW COLUMNS FROM admin_ip_policies'), 'Field');
        foreach (['max_registrations'=>"INT NOT NULL DEFAULT 3",'mode'=>"VARCHAR(12) NOT NULL DEFAULT 'custom'",'origin'=>"VARCHAR(12) NOT NULL DEFAULT 'admin'",'reason'=>"VARCHAR(32) NOT NULL DEFAULT ''"] as $column=>$definition) {
            if (!in_array($column,$columns,true)) try { $this->db->exec("ALTER TABLE admin_ip_policies ADD `$column` $definition"); }
            catch (PDOException $error) { if ((int)($error->errorInfo[1] ?? 0) !== 1060) throw $error; }
        }
    }

    private static function normalizedIp(string $ip): string {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) throw new PanelError('IP không hợp lệ.');
        $packed = inet_pton($ip);
        if (strlen($packed) === 16 && substr($packed,0,12) === str_repeat("\0",10) . "\xff\xff") $packed = substr($packed,12);
        return strlen($packed) === 16 ? implode(':', array_map(dechex(...), array_values(unpack('n8', $packed)))) : inet_ntop($packed);
    }

    private static function ipPolicyView(?array $row, int $now): array {
        $active = $row !== null && ((int)$row['until_time'] === 0 || (int)$row['until_time'] > $now);
        $mode = $active ? $row['mode'] : 'default';
        return ['maxAccounts'=>$active?(int)$row['max_accounts']:5,'maxRegistrations'=>$active?(int)$row['max_registrations']:3,
            'maxOnline'=>$active?(int)$row['max_online']:5,'until'=>$row?(int)$row['until_time']:0,'custom'=>$active,
            'expired'=>$row !== null && !$active,'mode'=>$mode,'origin'=>$active?$row['origin']:'default','reason'=>$active?$row['reason']:''];
    }

    public function security(array $query): array {
        $this->ipTables();
        $now = (int) floor(microtime(true) * 1000);
        $since = $now - 7 * 86400000;
        $state = ($query['state'] ?? 'new') === 'resolved' ? 'resolved' : 'new';
        $q = mb_substr(trim((string) ($query['q'] ?? '')), 0, 100);
        $ip = trim((string) ($query['ip'] ?? ''));
        if ($ip !== '') $ip = self::normalizedIp($ip);
        $policyRows = $this->rows('SELECT * FROM admin_ip_policies ORDER BY updated_at DESC');
        $policies = []; foreach ($policyRows as $rule) $policies[$rule['ip']] = $rule;
        $accountName=mb_substr(trim((string)($query['account']??'')),0,100);
        $ipPage=self::number($query['ipPage']??1,1,10000000);
        $offset=($ipPage-1)*50;
        $filter="(?='' OR LOCATE(?,t.ip)>0 OR EXISTS (SELECT 1 FROM admin_ip_activity x JOIN account u ON u.id=x.account_id
                    WHERE x.ip=t.ip AND LOCATE(?,u.username)>0))";
        $args=[$q,$q,$q];
        if ($accountName!=='') {
            $filter.=" AND EXISTS (SELECT 1 FROM admin_ip_activity x JOIN account u ON u.id=x.account_id
                WHERE x.ip=t.ip AND u.username=? AND x.kind IN ('login','register'))";
            $args[]=$accountName;
        }
        $ips = $this->rows("SELECT t.ip,COUNT(*) OVER() ip_total,
            MAX(CASE WHEN a.username=? AND t.kind='login' THEN t.last_seen END) matched_login,
            MAX(CASE WHEN a.username=? AND t.kind='register' THEN t.last_seen END) matched_register,
            COUNT(DISTINCT CASE WHEN t.last_seen>=? THEN t.account_id END) recent_accounts,COUNT(DISTINCT t.account_id) accounts,COUNT(DISTINCT CASE WHEN t.kind='register' THEN t.account_id END) registrations,MAX(t.last_seen) last_seen, SUM(t.attempts) events,COUNT(DISTINCT CASE WHEN t.source='snapshot' THEN t.account_id END) snapshots,
            (SELECT COUNT(*) FROM admin_security_cases cs WHERE cs.ip=t.ip AND cs.state='new') open_cases
            FROM admin_ip_activity t LEFT JOIN account a ON a.id=t.account_id WHERE $filter
            GROUP BY t.ip ORDER BY matched_login DESC,matched_register DESC,last_seen DESC,t.ip LIMIT 50 OFFSET $offset",
            [$accountName,$accountName,$since,...$args]);
        $cases = $this->rows("SELECT cs.*,a.ban,(SELECT COUNT(DISTINCT t.account_id) FROM admin_ip_activity t WHERE t.ip=cs.ip AND t.last_seen>=?) accounts,
            (SELECT until_time FROM admin_ip_exceptions ex WHERE ex.ip=cs.ip AND ex.account_id=cs.account_id) exception_until
            FROM admin_security_cases cs LEFT JOIN account a ON a.id=cs.account_id
            WHERE cs.state=? AND (LOCATE(?,cs.ip)>0 OR LOCATE(?,cs.username)>0) ORDER BY cs.last_seen DESC LIMIT 500", [$since, $state, $q, $q]);
        $activity = $ip === '' ? [] : $this->rows("SELECT t.*,a.username,a.ban,a.active,a.last_time_login,a.create_time FROM admin_ip_activity t LEFT JOIN account a ON a.id=t.account_id WHERE t.ip=? ORDER BY t.last_seen DESC,t.account_id,t.kind", [$ip]);
        $summary = $this->rows("SELECT state,COUNT(*) count FROM admin_security_cases GROUP BY state");
        foreach ($ips as &$entry) {
            $entry['limits'] = self::ipPolicyView($policies[$entry['ip']] ?? null, $now);
            $entry['note'] = $policies[$entry['ip']]['note'] ?? '';
        }
        unset($entry);
        foreach ($cases as &$entry) $entry['limits'] = self::ipPolicyView($policies[$entry['ip']] ?? null, $now); unset($entry);
        $policyList = [];
        foreach ($policyRows as $rule) if ($q === '' || stripos($rule['ip'], $q) !== false) {
            $policyList[] = ['ip'=>$rule['ip'],'note'=>$rule['note'],'updatedBy'=>$rule['updated_by'],'updatedAt'=>(int)$rule['updated_at'],
                'limits'=>self::ipPolicyView($rule,$now)];
            if (count($policyList) >= 300) break;
        }
        return ['ipPage'=>$ipPage,'ipTotal'=>(int)($ips[0]['ip_total']??0),'ips' => $ips, 'cases' => $cases, 'activity' => $activity, 'summary' => $summary, 'state' => $state,
            'policies' => $policyList, 'ip' => $ip, 'policy' => self::ipPolicyView($policies[$ip] ?? null,$now),
            'serverTime' => $now, 'since' => $since, 'limits' => ['accounts' => 5, 'registrations' => 3, 'days' => 7, 'online' => 5],
            'coverage' => 'Đăng nhập game và đăng ký qua webadmin_update được ghi từ bản cập nhật. Snapshot chỉ chứng minh lần đăng nhập gần nhất; dữ liệu cũ không có lịch sử IP đầy đủ. Đây là cảnh báo lạm dụng tài khoản theo IP, không phải kết luận DDoS.'];
    }

    private function offlineIpBlock(string $ip,string $username,int $account,string $reason,array $limits,array $registered,int $now): array {
        $this->rows("INSERT INTO admin_ip_policies(ip,max_accounts,max_registrations,max_online,mode,origin,reason,until_time,note,updated_by,updated_at) VALUES(?,?,?,?,'black','automatic',?,0,'Tự động chặn theo hoạt động 7 ngày','Hệ thống',?) ON DUPLICATE KEY UPDATE mode='black',origin='automatic',reason=VALUES(reason),until_time=0,note=VALUES(note),updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)",[$ip,$limits['maxAccounts'],$limits['maxRegistrations'],$limits['maxOnline'],$reason,$now]);
        if ($registered) $this->rows('UPDATE account SET ban=1,update_time=NOW() WHERE id IN ('.implode(',',array_fill(0,count($registered),'?')).')',array_values($registered));
        $key=hash('sha256',$ip.':'.$account.':'.$reason);
        $this->rows("INSERT INTO admin_security_cases(open_key,ip,account_id,username,reason,first_seen,last_seen) VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE attempts=attempts+1,last_seen=VALUES(last_seen),username=VALUES(username)",[$key,$ip,$account?:null,$username,$reason,$now,$now]);
        return ['blocked'=>'IP đã vào danh sách đen do vượt giới hạn 7 ngày. Các tài khoản đăng ký từ IP đã bị khóa; quản trị có thể xem và xử lý.'];
    }

    public function trackedAccount(array $input): array {
        $ip=self::normalizedIp((string)($input['ip']??''));$input['ip']=$ip;
        if($this->gameRunning())return $this->operations('accounts/create',$input);
        $this->ipTables();$username=trim((string)($input['username']??''));
        if(!preg_match('/^[a-zA-Z0-9_]{3,20}$/D',$username))throw new PanelError('Tên tài khoản cần 3–20 ký tự chữ, số hoặc dấu gạch dưới.');
        $password=self::password($input);$now=(int)floor(microtime(true)*1000);
        $lock='nro-signup-'.substr(hash('sha256',$this->database.':'.$ip),0,48);
        if((int)($this->rows('SELECT GET_LOCK(?,5) locked',[$lock])[0]['locked']??0)!==1)throw new PanelError('IP đang có yêu cầu khác. Thử lại sau.',409);
        try {
            if($this->gameRunning())return $this->operations('accounts/create',$input);
            $result=$this->transaction(function()use($ip,$username,$password,$now):array {
                $rule=$this->rows('SELECT * FROM admin_ip_policies WHERE ip=?',[$ip])[0]??null;
                $limits=self::ipPolicyView($rule,$now);
                if($limits['mode']==='black')throw new PanelError('IP đang ở danh sách đen, không được đăng nhập hoặc đăng ký.',409);
                if($this->rows('SELECT id FROM account WHERE username=?',[$username]))throw new PanelError('Tên tài khoản đã tồn tại.',409);
                $events=$this->rows('SELECT account_id,kind FROM admin_ip_activity WHERE ip=? AND last_seen>=?',[$ip,$now-7*86400000]);
                $registered=[];$accounts=[];
                foreach($events as $event){$id=(int)$event['account_id'];$accounts[$id]=$id;if($event['kind']==='register')$registered[$id]=$id;}
                if($limits['mode']!=='white'&&$limits['maxRegistrations']>0&&count($registered)>=$limits['maxRegistrations'])return $this->offlineIpBlock($ip,$username,0,'registration_limit',$limits,$registered,$now);
                $this->rows("INSERT INTO account(username,password,email,token,xsrf_token,newpass,active,is_admin,ip_address) VALUES(?,?,'','','','',1,0,?)",[$username,$password,$ip]);
                $id=(int)$this->db->lastInsertId();
                $this->rows("INSERT INTO admin_ip_activity(ip,account_id,kind,first_seen,last_seen,source) VALUES(?,?,'register',?,?,'webadmin')",[$ip,$id,$now,$now]);
                $accounts[$id]=$registered[$id]=$id;
                if($limits['mode']!=='white'&&$limits['maxAccounts']>0&&count($accounts)>$limits['maxAccounts'])return $this->offlineIpBlock($ip,$username,$id,'mixed_limit',$limits,$registered,$now);
                return ['id'=>$id,'message'=>'Đã tạo tài khoản và ghi nhận IP đăng ký.'];
            });
            if(isset($result['blocked']))throw new PanelError($result['blocked'],409);
            return $result;
        } finally {$this->rows('SELECT RELEASE_LOCK(?)',[$lock]);}
    }
}
