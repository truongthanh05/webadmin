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
        $allowed = ['control','maintenance','notice','account','mobs','giftcodes','security/review','accounts/create'];
        if (!in_array($action, $allowed, true)) throw new PanelError('Thao tác quản trị không hợp lệ.');
        if ($input !== null) $input['admin'] = 'Quản trị ' . (int) ($_SESSION['admin_user'] ?? 0);
        $result = $this->bridge('admin/' . $action, $input, true);
        return $result;
    }

    private function ipTables(): void {
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_ip_activity (ip VARCHAR(45) NOT NULL, account_id INT NOT NULL, kind VARCHAR(12) NOT NULL, first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL, attempts BIGINT NOT NULL DEFAULT 1, source VARCHAR(24) NOT NULL, PRIMARY KEY(ip,account_id,kind), KEY recent(last_seen,ip)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_security_cases (id BIGINT AUTO_INCREMENT PRIMARY KEY, open_key CHAR(64) NULL UNIQUE, ip VARCHAR(45) NOT NULL, account_id INT NULL, username VARCHAR(20) NOT NULL, reason VARCHAR(24) NOT NULL, attempts INT NOT NULL DEFAULT 1, first_seen BIGINT NOT NULL, last_seen BIGINT NOT NULL, state VARCHAR(12) NOT NULL DEFAULT 'new', note VARCHAR(1000) NOT NULL DEFAULT '', action VARCHAR(24) NOT NULL DEFAULT '', reviewed_by VARCHAR(30) NOT NULL DEFAULT '', reviewed_at BIGINT NULL, KEY review(state,last_seen)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->exec("CREATE TABLE IF NOT EXISTS admin_ip_exceptions (ip VARCHAR(45) NOT NULL, account_id INT NOT NULL, until_time BIGINT NOT NULL, PRIMARY KEY(ip,account_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function security(array $query): array {
        $this->ipTables();
        $now = (int) floor(microtime(true) * 1000);
        $since = $now - 7 * 86400000;
        $state = ($query['state'] ?? 'new') === 'resolved' ? 'resolved' : 'new';
        $q = mb_substr(trim((string) ($query['q'] ?? '')), 0, 100);
        $ip = trim((string) ($query['ip'] ?? ''));
        if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP)) throw new PanelError('IP không hợp lệ.');
        $ips = $this->rows("SELECT t.ip,COUNT(DISTINCT t.account_id) accounts,COUNT(DISTINCT CASE WHEN t.kind='register' THEN t.account_id END) registrations,MAX(t.last_seen) last_seen, SUM(t.attempts) events,COUNT(DISTINCT CASE WHEN t.source='snapshot' THEN t.account_id END) snapshots,
            (SELECT COUNT(*) FROM admin_security_cases cs WHERE cs.ip=t.ip AND cs.state='new') open_cases
            FROM admin_ip_activity t WHERE t.last_seen>=? AND LOCATE(?,t.ip)>0 GROUP BY t.ip ORDER BY open_cases DESC,accounts DESC,last_seen DESC LIMIT 300", [$since, $q]);
        $cases = $this->rows("SELECT cs.*,a.ban,(SELECT COUNT(DISTINCT t.account_id) FROM admin_ip_activity t WHERE t.ip=cs.ip AND t.last_seen>=?) accounts,
            (SELECT until_time FROM admin_ip_exceptions ex WHERE ex.ip=cs.ip AND ex.account_id=cs.account_id) exception_until
            FROM admin_security_cases cs LEFT JOIN account a ON a.id=cs.account_id
            WHERE cs.state=? AND (LOCATE(?,cs.ip)>0 OR LOCATE(?,cs.username)>0) ORDER BY cs.last_seen DESC LIMIT 500", [$since, $state, $q, $q]);
        $activity = $ip === '' ? [] : $this->rows("SELECT t.*,a.username,a.ban,a.last_time_login,a.create_time FROM admin_ip_activity t LEFT JOIN account a ON a.id=t.account_id WHERE t.ip=? AND t.last_seen>=? ORDER BY t.last_seen DESC LIMIT 500", [$ip, $since]);
        $summary = $this->rows("SELECT state,COUNT(*) count FROM admin_security_cases GROUP BY state");
        return ['ips' => $ips, 'cases' => $cases, 'activity' => $activity, 'summary' => $summary, 'state' => $state,
            'serverTime' => $now, 'since' => $since, 'limits' => ['accounts' => 5, 'days' => 7, 'online' => 5],
            'coverage' => 'Đăng nhập game và đăng ký qua webadmin_update được ghi từ bản cập nhật. Snapshot chỉ chứng minh lần đăng nhập gần nhất; dữ liệu cũ không có lịch sử IP đầy đủ. Đây là cảnh báo lạm dụng tài khoản theo IP, không phải kết luận DDoS.'];
    }

    public function trackedAccount(array $input): array {
        $ip = (string) ($input['ip'] ?? '');
        if (!filter_var($ip, FILTER_VALIDATE_IP)) throw new PanelError('Không xác định được IP tạo tài khoản.');
        // inet_pton/ntop keeps IPv6 spellings consistent with the game-side canonical address.
        $packed = inet_pton($ip);
        if (strlen($packed) === 16 && substr($packed,0,12) === str_repeat("\0",10) . "\xff\xff") $packed = substr($packed,12);
        $ip = strlen($packed) === 16 ? implode(':', array_map(dechex(...), array_values(unpack('n8', $packed)))) : inet_ntop($packed);
        $input['ip'] = $ip;
        if ($this->gameRunning()) return $this->operations('accounts/create', $input);
        $this->ipTables();
        $username = trim((string) ($input['username'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/D', $username)) throw new PanelError('Tên đăng nhập cần 3–20 ký tự chữ, số hoặc dấu gạch dưới.');
        $password = self::password($input);
        $now = (int) floor(microtime(true) * 1000);
        $lock = 'nro-signup-' . substr(hash('sha256', $this->database . ':' . $ip), 0, 48);
        if ((int) ($this->rows('SELECT GET_LOCK(?,5) locked', [$lock])[0]['locked'] ?? 0) !== 1) throw new PanelError('Đang có đăng ký khác từ IP này. Thử lại sau.', 409);
        try {
            // Recheck after the lock so a newly started game owns admission instead of racing this path.
            if ($this->gameRunning()) return $this->operations('accounts/create', $input + ['ip' => $ip]);
            $count = (int) $this->rows('SELECT COUNT(DISTINCT t.account_id) total FROM admin_ip_activity t WHERE t.ip=? AND t.last_seen>=? AND NOT EXISTS(SELECT 1 FROM admin_ip_exceptions ex WHERE ex.ip=t.ip AND ex.account_id=t.account_id AND ex.until_time>?)', [$ip, $now - 7 * 86400000, $now])[0]['total'];
            if ($count >= 5) {
                $key = hash('sha256', $ip . ':0:registration_limit');
                $this->rows("INSERT INTO admin_security_cases(open_key,ip,username,reason,first_seen,last_seen) VALUES(?,?,?,'registration_limit',?,?) ON DUPLICATE KEY UPDATE attempts=attempts+1,last_seen=VALUES(last_seen),username=VALUES(username)", [$key,$ip,$username,$now,$now]);
                throw new PanelError('IP này đã dùng đủ 5 tài khoản trong 7 ngày. Đăng ký bị chặn và đã báo quản trị.', 409);
            }
            return $this->transaction(function () use ($username,$password,$ip,$now): array {
                $this->rows("INSERT INTO account(username,password,email,token,xsrf_token,newpass,active,is_admin,ip_address) VALUES(?,?,'','','','',1,0,?)", [$username,$password,$ip]);
                $id = (int) $this->db->lastInsertId();
                $this->rows("INSERT INTO admin_ip_activity(ip,account_id,kind,first_seen,last_seen,source) VALUES(?,?,'register',?,?,'webadmin')", [$ip,$id,$now,$now]);
                return ['id' => $id, 'message' => 'Đã tạo tài khoản và ghi nhận IP đăng ký.'];
            });
        } finally { $this->rows('SELECT RELEASE_LOCK(?)', [$lock]); }
    }
}
