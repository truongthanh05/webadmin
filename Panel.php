<?php
declare(strict_types=1);

require_once __DIR__ . '/PanelPaths.php';
require_once __DIR__ . '/AdminOperations.php';
require_once __DIR__ . '/AdminRecords.php';

final class PanelError extends RuntimeException {
    public function __construct(string $message, public readonly int $status = 400, public readonly bool $uncertain = false) {
        parent::__construct($message);
    }
}

final class Panel {
    use AdminWorkbench;
    use AdminOperations;
    use AdminRecords;
    public const STATS = [
        'gold' => ['Vàng', 'data_inventory', 0, 0, 10_000_000_000_000],
        'gem' => ['Ngọc xanh', 'data_inventory', 1, 0, 2_147_483_647],
        'ruby' => ['Hồng ngọc', 'data_inventory', 2, 0, 2_147_483_647],
        'coupon' => ['Coupon', 'data_inventory', 3, 0, 2_147_483_647],
        'limit' => ['Mức mở giới hạn', 'data_point', 0, 0, 8],
        'power' => ['Sức mạnh đang tích', 'data_point', 1, 0, PHP_INT_MAX],
        'potential' => ['Tiềm năng', 'data_point', 2, 0, PHP_INT_MAX],
        'hp' => ['HP gốc', 'data_point', 5, 1, 2_000_000_000],
        'mp' => ['KI gốc', 'data_point', 6, 1, 2_000_000_000],
        'damage' => ['Sức đánh gốc', 'data_point', 7, 1, 2_000_000_000],
        'defense' => ['Giáp gốc', 'data_point', 8, 0, 32_767],
        'crit' => ['Chí mạng gốc (%)', 'data_point', 9, 0, 100],
    ];
    public const EFFECTS = [
        105 => 'Vô hình khi không đánh quái/boss',
        106 => 'Không ảnh hưởng bởi cái lạnh',
        116 => 'Kháng Thái Dương Hạ San',
    ];
    private const BAGS = ['items_body', 'items_bag', 'items_box'];

    public function __construct(private PDO $db, public readonly string $database, public readonly int $gamePort) {}

    public static function fromGameConfig(): self {
        try { $configFile = PanelPaths::configFile(); }
        catch (RuntimeException $error) { throw new PanelError($error->getMessage(), 503); }
        $cfg = @parse_ini_file($configFile, false, INI_SCANNER_RAW);
        if ($cfg === false) throw new PanelError('Không phân tích được file cấu hình database: ' . $configFile, 503);
        $name = $cfg['database.name'] ?? '';
        $host = $cfg['database.host'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $name) || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            throw new PanelError('Panel yêu cầu database local trong SRC_NRO/Config.properties.', 503);
        }
        $port = self::number($cfg['database.port'] ?? null, 1, 65535);
        $gamePort = self::number($cfg['server.port'] ?? null, 1, 65535);
        $db = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $cfg['database.user'] ?? '', $cfg['database.pass'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        return new self($db, $name, $gamePort);
    }

    public function payments(string $action,array $input,array $query,string $actor): array {
        return AdminPayments::dispatch($this->db,$action,$input,$query,$actor);
    }

    public function gameRunning(): bool {
        foreach (['127.0.0.1', '[::1]'] as $host) {
            $socket = @stream_socket_client("tcp://{$host}:{$this->gamePort}", $errno, $error, 0.15);
            if ($socket !== false) {
                fclose($socket);
                return true;
            }
        }
        return false;
    }

    public function accounts(string $query): array {
        return $this->rows('SELECT a.id,a.username,a.ban,a.active,a.is_admin,a.ip_address,a.last_time_login,a.create_time,p.id AS player_id,p.name,p.gender
            FROM account a LEFT JOIN player p ON p.account_id=a.id
            WHERE LOCATE(?, a.username)>0 OR LOCATE(?, p.name)>0 OR CAST(a.id AS CHAR)=?
            ORDER BY a.id DESC LIMIT 100', [$query, $query, $query]);
    }

    public function createAccount(array $input): array {
        return $this->trackedAccount($input + ['ip' => '127.0.0.1']);
    }

    public function editAccount(array $input): array {
        $id = self::number($input['id'] ?? null, 1, 2_147_483_647);
        $active = self::number($input['active'] ?? null, 0, 1);
        $ban = self::number($input['ban'] ?? null, 0, 1);
        if ($this->gameRunning()) {
            $body = ['id' => $id, 'ban' => $ban, 'active' => $active, 'password' => ($input['password'] ?? '') === '' ? '' : self::password($input)];
            if (isset($input['requestId'])) $body['requestId'] = $input['requestId'];
            return $this->operations('account', $body);
        }
        return $this->transaction(function () use ($id, $active, $ban, $input): array {
            if (!$this->rows('SELECT id FROM account WHERE id=? FOR UPDATE', [$id])) {
                throw new PanelError('Tài khoản không tồn tại.', 404);
            }
            if (($input['password'] ?? '') !== '') {
                $this->rows('UPDATE account SET active=?,ban=?,password=?,update_time=NOW() WHERE id=?',
                    [$active, $ban, self::password($input), $id]);
            } else {
                $this->rows('UPDATE account SET active=?,ban=?,update_time=NOW() WHERE id=?', [$active, $ban, $id]);
            }
            return ['message' => 'Đã lưu tài khoản. Trạng thái và mật khẩu áp dụng cho lần đăng nhập tiếp theo.'];
        });
    }

    public function player(int $id): array {
        $row = $this->playerRow($id);
        $live = $this->bridge('state?id=' . $id);
        $grantHistory = $this->gameRunning() ? $this->bridge('item-grants?id=' . $id) : null;
        $itemsLive = isset($live['items']) && is_array($live['items']);
        $stats = $live['stats'] ?? [];
        if ($live === null) {
            foreach (self::STATS as $key => [$label, $column, $index]) {
                $list = self::jsonList($row[$column], $index + 1);
                $stats[$key] = (string) $list[$index];
            }
        }
        return ['id' => $id, 'accountId' => (int) $row['account_id'], 'name' => $row['name'], 'gender' => (int) $row['gender'], 'stats' => $stats,
            'grants' => $grantHistory['grants'] ?? [],
            'inventoryRevision' => self::revision([$row['items_body'], $row['items_bag'], $row['items_box']]),
            'items' => $itemsLive ? $live['items'] : $this->savedItems($row), 'itemsLive' => $itemsLive, 'live' => $live !== null,
            'revision' => $live['revision'] ?? self::revision([$row['data_inventory'], $row['data_point']])];
    }

    public function deletePlayer(array $input): array {
        $id = self::number($input['id'] ?? null, 1, 2_147_483_647);
        $accountId = self::number($input['accountId'] ?? null, 1, 2_147_483_647);
        return $this->whileGameStopped(fn() => $this->transaction(function () use ($id, $accountId, $input): array {
            $row = $this->rows('SELECT p.name FROM player p JOIN account a ON a.id=p.account_id
                WHERE p.id=? AND p.account_id=? FOR UPDATE', [$id, $accountId])[0] ?? null;
            if ($row === null || ($input['name'] ?? null) !== $row['name']) {
                throw new PanelError('Nhân vật hiện tại đã thay đổi. Hãy tải lại danh sách trước khi xóa.', 409);
            }

            $this->removeClanMemberships($id);
            $this->removeContactReferences($id);
            $this->rows('DELETE FROM shop_ky_gui WHERE player_id=?', [$id]);
            // Older SQL exports can be used in the panel before the game's startup migration.
            if ($this->rows("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='player_power_path'")) {
                $this->rows('DELETE FROM player_power_path WHERE player_id=?', [$id]);
            }
            $ranks = $this->rows('SELECT rank FROM super_rank WHERE player_id=? AND rank>0 ORDER BY rank DESC', [$id]);
            $this->rows('DELETE FROM super_rank WHERE player_id=?', [$id]);
            foreach ($ranks as $rank) {
                $this->rows('UPDATE super_rank SET rank=rank-1 WHERE rank>?', [$rank['rank']]);
            }
            // Trade entries end in the player ID, which also matches entries written before a rename.
            $tradeLabel = '% (' . $id . ')';
            $this->rows('DELETE FROM history_transaction WHERE player_1 LIKE ? OR player_2 LIKE ?', [$tradeLabel, $tradeLabel]);
            $this->rows('DELETE FROM player WHERE id=? AND account_id=?', [$id, $accountId]);
            return ['message' => 'Đã xóa nhân vật. Đăng nhập bằng tài khoản và mật khẩu cũ để tạo nhân vật mới.'];
        }));
    }

    private function removeClanMemberships(int $id): void {
        foreach ($this->rows('SELECT id,members FROM clan WHERE members LIKE ? FOR UPDATE', ['%' . $id . '%']) as $clan) {
            $members = self::jsonList($clan['members']);
            $remaining = [];
            $successor = null;
            $removedLeader = false;
            $hasLeader = false;
            foreach ($members as $entry) {
                $member = is_string($entry) ? json_decode($entry, true) : $entry;
                if (!is_array($member) || !isset($member['id'], $member['role'])) {
                    throw new PanelError('Dữ liệu thành viên bang hội không hợp lệ. Chưa xóa nhân vật.', 409);
                }
                $role = (int) $member['role'];
                if ((int) $member['id'] === $id) {
                    $removedLeader = $removedLeader || $role === 0;
                    continue;
                }
                $hasLeader = $hasLeader || $role === 0;
                if ($successor === null || $role < $successor['role']) {
                    $successor = ['index' => count($remaining), 'role' => $role, 'member' => $member];
                }
                $remaining[] = $entry;
            }
            if (count($remaining) === count($members)) {
                continue;
            }
            if (!$remaining) {
                $this->rows('UPDATE player SET clan_id=-1 WHERE clan_id=?', [$clan['id']]);
                $this->rows('DELETE FROM clan WHERE id=?', [$clan['id']]);
            } else {
                if ($removedLeader && !$hasLeader) {
                    $index = $successor['index'];
                    $member = $successor['member'];
                    $member['role'] = 0;
                    $remaining[$index] = is_string($remaining[$index]) ? self::encode($member) : $member;
                }
                $this->rows('UPDATE clan SET members=? WHERE id=?', [self::encode($remaining), $clan['id']]);
            }
        }
    }

    private function removeContactReferences(int $id): void {
        $candidate = '%' . $id . '%';
        foreach ($this->rows('SELECT id,friends,enemies FROM player WHERE id<>? AND (friends LIKE ? OR enemies LIKE ?) FOR UPDATE',
            [$id, $candidate, $candidate]) as $row) {
            foreach (['friends', 'enemies'] as $column) {
                $contacts = self::jsonList($row[$column]);
                $remaining = array_values(array_filter($contacts, static function (mixed $entry) use ($id): bool {
                    $contact = self::jsonList($entry, 1);
                    return (int) $contact[0] !== $id;
                }));
                if (count($remaining) !== count($contacts)) {
                    $this->rows("UPDATE player SET {$column}=? WHERE id=?", [self::encode($remaining), $row['id']]);
                }
            }
        }
    }

    private function savedItems(array $row): array {
        $items = [];
        $templates = [];
        foreach (self::BAGS as $bag) {
            foreach (self::jsonList($row[$bag]) as $slot => $value) {
                $item = self::jsonList($value, 4);
                $tempId = (int) $item[0];
                if ($tempId < 0) {
                    continue;
                }
                $templates[$tempId] ??= $this->template($tempId) ?? [];
                $template = $templates[$tempId];
                $items[] = ['bag' => $bag, 'slot' => $slot, 'id' => $tempId, 'name' => $template['name'] ?? 'Mẫu thiếu',
                    'type' => $template['type'] ?? null, 'icon_id' => $template['icon_id'] ?? null,
                    'quantity' => (int) $item[1], 'options' => self::readOptions($item[2]),
                    'revision' => self::revision($value)];
            }
        }
        return $items;
    }

    public function saveStats(array $input): array {
        $id = self::number($input['id'] ?? null, 1, 2_147_483_647);
        $values = $input['stats'] ?? null;
        $refill = ($input['refill'] ?? false) === true;
        if (!is_array($values) || (!$values && !$refill) || array_diff_key($values, self::STATS)) {
            throw new PanelError('Danh sách chỉ số không hợp lệ.');
        }
        foreach ($values as $key => &$value) {
            [$label, , , $min, $max] = self::STATS[$key];
            $value = self::number($value, $min, $max, $label);
        }
        unset($value);
        if (($input['live'] ?? false) === true) {
            return $this->bridge('stats', ['id' => $id, 'stats' => (object) $values, 'refill' => $refill,
                'revision' => $input['revision'] ?? ''])
                ?? throw new PanelError('Phiên live đã đóng. Hãy tải lại nhân vật.', 409);
        }
        return $this->whileGameStopped(fn() => $this->transaction(function () use ($id, $values, $input): array {
            $row = $this->playerRow($id, true);
            self::checkRevision($input, [$row['data_inventory'], $row['data_point']]);
            $data = ['data_inventory' => self::jsonList($row['data_inventory'], 4),
                'data_point' => self::jsonList($row['data_point'], 14)];
            foreach ($values as $key => $value) {
                [, $column, $index] = self::STATS[$key];
                $data[$column][$index] = $value;
            }
            $point = &$data['data_point'];
            if (($input['refill'] ?? false) === true) {
                $point[12] = (int) $point[5];
                $point[13] = (int) $point[6];
            }
            $this->rows('UPDATE player SET data_inventory=?,data_point=? WHERE id=?',
                [self::encode($data['data_inventory']), self::encode($point), $id]);
            return ['message' => 'Đã lưu chỉ số. Game đọc dữ liệu mới khi nhân vật đăng nhập.'];
        }));
    }

    public function saveOwnedItem(array $input, bool $delete): array {
        $id = self::number($input['id'] ?? null, 1, 2_147_483_647);
        $bag = $input['bag'] ?? '';
        $slot = self::number($input['slot'] ?? null, 0, 255);
        if (!in_array($bag, self::BAGS, true)) {
            throw new PanelError('Kho vật phẩm không hợp lệ.');
        }
        return $this->whileGameStopped(fn() => $this->transaction(function () use ($id, $bag, $slot, $delete, $input): array {
            $row = $this->playerRow($id, true);
            $list = self::jsonList($row[$bag]);
            if (!isset($list[$slot])) {
                throw new PanelError('Ô vật phẩm không tồn tại.', 404);
            }
            self::checkRevision($input, $list[$slot]);
            $item = self::jsonList($list[$slot], 4);
            $template = (int) $item[0] >= 0 ? $this->template((int) $item[0]) : null;
            if (!$template) {
                throw new PanelError('Ô trống hoặc không còn mẫu vật phẩm.', 409);
            }
            $item = $delete ? [-1, 0, '[]', 0] : $item;
            if (!$delete) {
                if (array_key_exists('quantity', $input)) $item[1] = self::number($input['quantity'], 1, 2_147_483_647, 'Số lượng');
                $options = $this->validateOptions($input['options'] ?? null, self::readOptions($item[2]));
                $item[2] = self::encode(array_map(self::encode(...), $options));
            }
            $list[$slot] = self::encode($item);
            $this->rows("UPDATE player SET {$bag}=? WHERE id=?", [self::encode($list), $id]);
            return ['message' => $delete ? 'Đã bỏ món khỏi ô. Mẫu item vẫn còn.' : 'Đã lưu option của món này.'];
        }));
    }

    public function catalog(string $query, string $kind, int $page): array {
        $filter = match ($kind) { 'costume' => ' AND t.TYPE=5', 'item' => ' AND t.TYPE<>5', default => '' };
        $condition = ctype_digit($query) ? 't.id=?' : 'LOCATE(?,t.NAME)>0';
        $offset = ($page - 1) * 50;
        $rows = $this->rows("SELECT t.id,t.TYPE AS type,t.NAME AS name,t.gender,t.icon_id,t.power_require
            FROM item_template t WHERE t.TYPE>=0 AND {$condition}{$filter} ORDER BY t.id LIMIT 51 OFFSET {$offset}", [$query]);
        return ['items' => array_slice($rows, 0, 50), 'more' => count($rows) > 50, 'page' => $page];
    }

    public function item(int $id): array {
        $template = $this->template($id);
        if (!$template) {
            throw new PanelError('Mẫu vật phẩm không tồn tại.', 404);
        }
        $template['options'] = $this->templateOptions($id);
        $template['revision'] = self::revision($template['options']);
        $shops = $this->rows('SELECT i.id,i.tab_id,i.is_sell,i.cost,s.name AS tab
            FROM item_shop i LEFT JOIN tab_shop s ON s.id=i.tab_id WHERE i.temp_id=? ORDER BY i.id', [$id]);
        foreach ($shops as &$shop) {
            $shop['options'] = $this->shopOptions((int) $shop['id']);
            $shop['revision'] = self::revision($shop['options']);
        }
        return ['template' => $template, 'shops' => $shops];
    }

    public function shops(): array {
        return $this->rows('SELECT s.id, s.npc_id, COALESCE(n.name,s.tag_name) AS npc, s.tag_name AS tag,
            t.id AS tab_id, REPLACE(t.name, "<>", " ") AS tab
            FROM shop s JOIN tab_shop t ON t.shop_id=s.id LEFT JOIN npc_template n ON n.id=s.npc_id
            ORDER BY s.npc_id,s.id,t.id');
    }

    public function shopTab(int $tabId): array {
        $tab = $this->shopTabContext($tabId);
        $items = $this->rows('SELECT i.id,i.temp_id,i.cost,i.type_sell,i.icon_spec,i.is_sell,i.sale_quantity,
            t.name,t.TYPE AS type,t.icon_id
            FROM item_shop i LEFT JOIN item_template t ON t.id=i.temp_id
            WHERE i.tab_id=? ORDER BY i.is_sell DESC,i.create_time DESC,i.id DESC', [$tab['storage']]);
        foreach ($items as &$item) {
            $item['revision'] = self::revision($item);
            $item['quantity'] = (int) ($item['sale_quantity'] ?? self::shopDefaultQuantity((int) $item['temp_id']));
            $item['quantityLocked'] = self::fixedShopQuantity($tab, (int) $item['temp_id'], (int) $item['type']);
            $item['priceLocked'] = $tab['priceKind'] === 'potential' || (int) $item['temp_id'] === 1627;
        }
        return ['tab' => $tab, 'items' => $items];
    }

    public function saveShopListing(array $input, bool $delete = false): array {
        $tabId = self::number($input['tab'] ?? null, 1, 2_147_483_647, 'Tab shop');
        $id = $delete || isset($input['id']) ? self::number($input['id'] ?? null, 1, 2_147_483_647, 'Mã dòng bán') : null;
        $tab = $this->shopTabContext($tabId);
        if ($tab['readOnly']) {
            throw new PanelError('Tab này dùng cho chức năng danh hiệu hoặc giao diện riêng.', 409);
        }
        $storage = $tab['storage'];
        $rowId = $this->transaction(function () use ($tab, $storage, $input, $id, $delete): array {
            $this->rows('SELECT s.id FROM shop s JOIN tab_shop t ON t.shop_id=s.id WHERE t.id=? FOR UPDATE', [$storage]);
            $current = null;
            if ($id !== null) {
                $current = $this->rows('SELECT i.id,i.temp_id,i.cost,i.type_sell,i.icon_spec,i.is_sell,i.sale_quantity,
                    t.name,t.TYPE AS type,t.icon_id FROM item_shop i LEFT JOIN item_template t ON t.id=i.temp_id
                    WHERE i.id=? AND i.tab_id=? FOR UPDATE', [$id, $storage])[0] ?? null;
                if ($current === null) throw new PanelError('Dòng bán đã bị xóa hoặc nằm ở tab khác.', 404);
                self::checkRevision($input, $current);
            }
            if ($delete) {
                $this->rows('DELETE FROM item_shop_option WHERE item_shop_id=?', [$id]);
                $this->rows('DELETE FROM item_shop WHERE id=?', [$id]);
                return ['id' => $id];
            }

            $tempId = $id === null ? self::number($input['item'] ?? null, 0, 32767, 'ID vật phẩm') : (int) $current['temp_id'];
            $tempId = match ($tempId) { 1628 => 2220, 2218 => 2221, 2219 => 2222, default => $tempId };
            $template = $this->rows('SELECT TYPE AS type, name, head, is_up_to_up FROM item_template WHERE id=? AND TYPE>=0', [$tempId])[0] ?? null;
            if ($template === null || (int) $template['type'] === 22 || !trim($template['name'])) {
                throw new PanelError('Mẫu vật phẩm này không dùng được trong shop.');
            }
            $type = (int) $template['type'];
            $selling = self::number($input['selling'] ?? null, 0, 1, 'Trạng thái');
            $priceKind = $tab['priceKind'];
            if ($priceKind === 'potential' && ($type !== 7 || !preg_match('/[1-7]$/u', $template['name']))) {
                throw new PanelError('Tab học kỹ năng chỉ nhận sách kỹ năng hỗ trợ.');
            }
            if (str_starts_with($tab['tag'], 'BUA_') && ($type !== 13 || !(($tempId >= 213 && $tempId <= 219)
                    || in_array($tempId, [522, 671, 672], true)))) {
                throw new PanelError('Tab bùa chỉ nhận các bùa có thể sử dụng.');
            }
            if ($tab['tag'] === 'SANTA_HEAD' && ($type !== 5 || (int) $template['head'] < 0 || (int) $template['head'] > 32767)) {
                throw new PanelError('Tiệm hớt tóc cần vật phẩm có kiểu đầu hợp lệ.');
            }

            $quantityLocked = self::fixedShopQuantity($tab, $tempId, $type);
            $quantity = $quantityLocked ? 1 : self::number($input['quantity'] ?? null, 1,
                (int) $template['is_up_to_up'] || in_array($type, [9, 10, 34], true) ? 65535 : 80, 'Số lượng mỗi lần mua');
            $fixedPrice = $priceKind === 'potential' || $tempId === 1627;
            $cost = $fixedPrice ? (int) ($current['cost'] ?? 0)
                : self::number($input['cost'] ?? null, $priceKind === 'material' ? 1 : 0, 2_147_483_647, 'Giá');
            $icon = (int) ($current['icon_spec'] ?? 0);
            $currency = match ($priceKind) {
                'material', 'potential' => (int) ($current['type_sell'] ?? 0),
                'voucher' => 1,
                default => self::number($input['currency'] ?? null, 0, 5, 'Đơn vị thanh toán'),
            };
            if ($currency === 2) throw new PanelError('Đơn vị thanh toán không hợp lệ.');
            if ($priceKind === 'material') {
                $icon = self::number($input['icon'] ?? null, 0, 32767, 'Icon thanh toán');
                if (!$this->rows('SELECT id FROM item_template WHERE icon_id=? AND TYPE>=0 LIMIT 1', [$icon])) {
                    throw new PanelError('Icon thanh toán không thuộc vật phẩm nào.');
                }
            }
            if ($selling) {
                if ($this->rows('SELECT i.id FROM item_shop i JOIN tab_shop t ON t.id=i.tab_id
                    JOIN tab_shop source ON source.id=? AND source.shop_id=t.shop_id
                    WHERE i.temp_id=? AND i.is_sell=1 AND i.id<>? LIMIT 1', [$storage, $tempId, $id ?? 0])) {
                    throw new PanelError('Món này đã được bán trong một tab của cùng cửa hàng. Hãy chỉnh dòng đang có.', 409);
                }
                if (count($this->rows('SELECT id FROM item_shop WHERE tab_id=? AND is_sell=1 AND id<>? LIMIT 255', [$storage, $id ?? 0])) >= 255) {
                    throw new PanelError('Một tab chỉ hiển thị tối đa 255 dòng bán.', 409);
                }
            }

            if ($id !== null) {
                $this->rows('UPDATE item_shop SET temp_id=?,cost=?,type_sell=?,icon_spec=?,sale_quantity=?,is_sell=? WHERE id=?',
                    [$tempId, $cost, $currency, $icon, $quantity, $selling, $id]);
            } else {
                $this->rows('INSERT INTO item_shop (tab_id,temp_id,is_new,is_sell,type_sell,cost,icon_spec,sale_quantity)
                    VALUES (?,?,0,?,?,?,?,?)', [$storage, $tempId, $selling, $currency, $cost, $icon, $quantity]);
                $id = (int) $this->db->lastInsertId();
                $reference = $this->rows('SELECT i.id FROM item_shop i WHERE i.temp_id=? AND i.id<>?
                    AND EXISTS (SELECT 1 FROM item_shop_option o WHERE o.item_shop_id=i.id)
                    ORDER BY i.is_sell DESC,i.id LIMIT 1', [$tempId, $id])[0]['id'] ?? null;
                if ($reference !== null) {
                    $this->rows('INSERT INTO item_shop_option (item_shop_id,option_id,param)
                        SELECT ?,option_id,param FROM item_shop_option WHERE item_shop_id=? ORDER BY id', [$id, $reference]);
                }
            }
            return ['id' => $id];
        });
        try {
            $live = $this->bridge('shop/tab', ['tab' => $storage]);
        } catch (PanelError) {
            $live = null;
        }
        $action = $delete ? 'Đã xóa dòng bán.' : 'Đã lưu dòng bán.';
        $rowId['message'] = $action . ($live === null
            ? ' Game sẽ nạp khi khởi động lại.' : ' Mở lại cửa hàng trong game để xem thay đổi.');
        return $rowId;
    }

    private function shopTabContext(int $id): array {
        if (!$this->rows("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME='item_shop' AND COLUMN_NAME='sale_quantity'")) {
            throw new PanelError('Hãy chạy game bằng run-power-v2.bat để cập nhật dữ liệu shop lần đầu.', 503);
        }
        $tab = $this->rows('SELECT t.id, REPLACE(t.name,"<>"," ") AS name, s.tag_name AS tag, s.type_shop
            FROM tab_shop t JOIN shop s ON s.id=t.shop_id WHERE t.id=?', [$id])[0] ?? null;
        if ($tab === null) throw new PanelError('Tab shop không tồn tại.', 404);
        $type = (int) $tab['type_shop'];
        $tab['tag'] = (string) $tab['tag'];
        $tab['storage'] = $id >= 41 && $id <= 43 ? $id - 31 : $id;
        $tab['readOnly'] = in_array($id, [44, 45], true) || !in_array($type, [0, 1, 3], true);
        $tab['priceKind'] = match (true) {
            $type === 1 => 'potential', $type === 3 => 'material', $id === 50 => 'voucher', default => 'money',
        };
        return $tab;
    }

    private static function fixedShopQuantity(array $tab, int $id, int $type): bool {
        return $tab['readOnly'] || $tab['priceKind'] === 'potential' || str_starts_with($tab['tag'], 'BUA_')
            || $tab['tag'] === 'SANTA_HEAD' || in_array($id, [74, 453, 517, 518, 521, 1523, 1524, 1627], true)
            || ($id >= 353 && $id <= 360) || $id === 362 || ($id >= 372 && $id <= 378)
            || in_array($type, [12, 13], true);
    }

    private static function shopDefaultQuantity(int $id): int {
        return (($id >= 293 && $id <= 299) || $id === 596 || $id === 597) ? 30 : 1;
    }

    private function wheelOptions(mixed $pairs): ?array {
        if ($pairs === null) return null;
        $options = $this->validateOptions($pairs, []);
        if (count(array_unique(array_column($options, 0))) !== count($options)) {
            throw new PanelError('Mỗi mã option chỉ được xuất hiện một lần.');
        }
        return $options;
    }

    public function dragonWheel(?array $input = null): array {
        if (!$this->rows("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='dragon_wheel_config'")) {
            throw new PanelError('Hãy cập nhật server và chạy run.bat để tạo cấu hình Hắc Long.');
        }
        if ($input !== null) {
            $cfg = $input['config'] ?? null;
            if (!is_bool($cfg['enabled'] ?? null)) throw new PanelError('Thiếu trạng thái vòng quay.');
            foreach (['cells','prices'] as $key) {
                if (!is_array($cfg[$key] ?? null) || !array_is_list($cfg[$key]) || count($cfg[$key]) !== 18)
                    throw new PanelError('Cần đủ 18 ô quà và giá của 18 lượt.');
            }
            $next = ['enabled'=>$cfg['enabled'], 'resetPrice'=>self::number($cfg['resetPrice']??null,0,2147483647,'Phí mở vòng mới')];
            foreach ($cfg['prices'] as $i=>$price) {
                $next['prices'][] = self::number($price,1,2147483647,'Giá lượt '.($i+1));
            }
            foreach ($cfg['cells'] as $i=>$cell) {
                $id = self::number($cell['item']??null,0,32767,'ID vật phẩm');
                if (!$this->template($id)) throw new PanelError("Vật phẩm #$id không tồn tại.");
                $next['cells'][] = ['item'=>$id, 'quantity'=>self::number($cell['quantity']??null,1,99999,'Số lượng'),
                    'weight'=>self::number($cell['weight']??null,1,1000000,'Trọng số'),
                    'options'=>$this->wheelOptions($cell['options']??null)];
            }
            $revision = self::number($input['revision']??null,1,PHP_INT_MAX,'Phiên bản');
            $this->transaction(function() use ($next,$revision): array {
                $q=$this->db->prepare('UPDATE dragon_wheel_config SET config=?,revision=revision+1 WHERE id=1 AND revision=?');
                $q->execute([self::encode($next),$revision]);
                if ($q->rowCount()!==1) throw new PanelError('Hắc Long đã thay đổi. Hãy làm mới trước khi lưu.',409);
                return [];
            });
        }
        $row=$this->rows('SELECT revision,config FROM dragon_wheel_config WHERE id=1')[0]??null;
        if (!$row) throw new PanelError('Chưa tạo cấu hình Hắc Long. Hãy chạy run.bat trên server.');
        $config=json_decode($row['config'],true,512,JSON_THROW_ON_ERROR);
        $ids=array_unique(array_column($config['cells'],'item'));
        $items=$this->rows('SELECT id,name FROM item_template WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')',array_values($ids));
        return ['revision'=>(int)$row['revision'],'config'=>$config,'items'=>$items];
    }

    // Keep the PHP session locked through both token transitions, including consumption.
    public function resetVipInsurance(array $input, array &$session): array {
        $step = $input['step'] ?? '';
        $pending = $session['vipReset'] ?? null;
        unset($session['vipReset']);
        $actor = (int)($session['admin_user'] ?? 0);
        if (!$actor || ($input['wheel'] ?? null) !== 1) throw new PanelError('Chỉ áp dụng cho vòng cao cấp.');
        if ($step === 'preview') {
            $snapshot = $this->vipSnapshot(false);
            if (!$snapshot['count']) return ['count'=>0];
            $pending = ['actor'=>$actor,'database'=>$this->database,'expires'=>time()+120,
                'snapshot'=>$snapshot,'step'=>'confirm','token'=>bin2hex(random_bytes(24))];
            $session['vipReset'] = $pending;
            return ['count'=>$snapshot['count'],'token'=>$pending['token']];
        }
        if (!$pending || $pending['step'] !== $step || $pending['expires'] <= time()
            || $pending['actor'] !== $actor || $pending['database'] !== $this->database
            || !is_string($input['token'] ?? null) || !hash_equals($pending['token'],$input['token'])) {
            throw new PanelError('Xác nhận không còn hợp lệ. Hãy xem lại số nhân vật và xác nhận từ đầu.',409);
        }
        if ($step === 'confirm') {
            $pending['step'] = 'apply';
            $pending['token'] = bin2hex(random_bytes(24));
            $session['vipReset'] = $pending;
            return ['token'=>$pending['token']];
        }
        if ($step !== 'apply' || ($input['phrase'] ?? '') !== 'RESET VIP') {
            throw new PanelError('Cần nhập chính xác RESET VIP.');
        }
        if ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $tables = $this->rows("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE()
                AND TABLE_NAME IN ('lucky_round_config','lucky_round_player','lucky_round_history') AND ENGINE='InnoDB'");
            if (count($tables) !== 3) throw new PanelError('Cần đủ ba bảng vòng quay dùng InnoDB để reset an toàn.',409);
        }
        return $this->transaction(function () use ($pending,$actor): array {
            // LuckyRound.transaction locks the config before player stats, including new players.
            if (!$this->rows('SELECT wheel FROM lucky_round_config WHERE wheel=1 FOR UPDATE')) {
                throw new PanelError('Chưa có cấu hình vòng cao cấp.',409);
            }
            $current = $this->vipSnapshot(true);
            if ($current !== $pending['snapshot']) {
                throw new PanelError('Điểm đã thay đổi trong lúc xác nhận. Chưa reset. Vui lòng kiểm tra lại.',409);
            }
            $id = bin2hex(random_bytes(12));
            $log = $this->db->prepare("INSERT INTO lucky_round_history(player_id,wheel,request_key,action,details)
                SELECT player_id,1,REPLACE(?, '#', CAST(player_id AS CHAR)), 'reset_vip_points',
                    JSON_OBJECT('batch', ?, 'admin', ?, 'before', vip_points, 'after', 0)
                FROM lucky_round_player WHERE vip_points <> 0");
            $log->execute(['reset-'.$id.'-#',$id,$actor]);
            if ($log->rowCount() !== $current['count'] ||
                $this->db->exec('UPDATE lucky_round_player SET vip_points=0 WHERE vip_points <> 0') !== $current['count']) {
                throw new PanelError('Số bản ghi không khớp. Đã hủy reset.',409);
            }
            return ['auditId'=>$id,'count'=>$current['count']];
        });
    }

    private function vipSnapshot(bool $lock): array {
        $stmt = $this->db->prepare('SELECT player_id,vip_points FROM lucky_round_player WHERE vip_points <> 0 ORDER BY player_id'
            . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute();
        $hash = hash_init('sha256');
        $count = 0;
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            hash_update($hash, $row[0].':'.$row[1].';');
            ++$count;
        }
        return ['count'=>$count,'digest'=>hash_final($hash)];
    }

    /** Independent wheel configs, guarded by a DB row lock and optimistic revision. */
    public function luckyRounds(?array $input = null): array {
        $load = fn() => $this->rows('SELECT wheel,config,revision FROM lucky_round_config ORDER BY wheel');
        if ($input !== null) {
            $wheel = self::number($input['wheel'] ?? null, 0, 1, 'Vòng quay');
            $cfg = $input['config'] ?? null;
            if (!is_array($cfg)) throw new PanelError('Thiếu cấu hình vòng quay.');
            foreach (['enabled','shopEnabled'] as $key) if (!isset($cfg[$key]) || !is_bool($cfg[$key])) throw new PanelError('Trạng thái không hợp lệ.');
            $cfg['pity'] = self::number($cfg['pity'] ?? null, 1, 1_000_000_000, 'Mốc bảo hiểm');
            $cfg['ticketCurrency'] = self::number($cfg['ticketCurrency'] ?? null, 0, 5, 'Loại tiền');
            if (!in_array($cfg['ticketCurrency'], [0,1,3,4,5], true)) throw new PanelError('Loại tiền Shop vé không hợp lệ.');
            $cfg['ticketPrice'] = self::number($cfg['ticketPrice'] ?? null, 0, $cfg['ticketCurrency'] === 5 ? 2147483647 : 10_000_000_000_000, 'Giá vé');
            if (!array_key_exists('shop',$cfg) && $cfg['shopEnabled'] && $cfg['ticketPrice'] < 1) throw new PanelError('Hãy đặt giá vé trước khi mở bán.');
            $template = function (mixed $value): int {
                $id = self::number($value, 0, 32767, 'ID vật phẩm');
                if (!$this->rows('SELECT id FROM item_template WHERE id=? AND type>=0', [$id])) throw new PanelError("Vật phẩm #{$id} không tồn tại.");
                return $id;
            };
            $rates = 0; $vip = [];
            foreach (self::jsonList($cfg['vip'] ?? []) as $entry) {
                if (!is_array($entry)) throw new PanelError('Vật phẩm VIP không hợp lệ.');
                $rate = self::number($entry['rate'] ?? null, 1, 210000, 'Tỷ lệ VIP'); $rates += $rate;
                $options = [];
                foreach (self::jsonList($entry['options'] ?? []) as $pair) {
                    if (!is_array($pair) || count($pair)!==2) throw new PanelError('Option cần cặp ID và giá trị.');
                    $id = self::number($pair[0], 0, 255, 'ID option'); $param = self::number($pair[1], 0, 32767, 'Giá trị option');
                    if (!$this->rows('SELECT id FROM item_option_template WHERE id=?', [$id])) throw new PanelError('Option không tồn tại.');
                    $options[] = [$id,$param];
                }
                if (count($options)>100 || count(array_unique(array_column($options,0)))!==count($options)) throw new PanelError('Option tối đa 100 dòng, không trùng mã.');
                $vip[] = ['item'=>$template($entry['item'] ?? null), 'quantity'=>self::number($entry['quantity'] ?? null,1,99999,'Số lượng thưởng'),
                    'rate'=>$rate, 'pity'=>($entry['pity'] ?? false) === true, 'options'=>$options, 'customOptions'=>($entry['customOptions'] ?? false) === true];
            }
            if ($rates > 210000) throw new PanelError('Tổng tỷ lệ VIP vượt 21%. Không thể giảm Ngọc Rồng 7 sao xuống dưới 0%.');
            $base = [];
            foreach (self::jsonList($cfg['baseOptions'] ?? []) as $entry) {
                $id = $template($entry['item'] ?? null);
                if (!in_array($id,[2227,16,17,18,19,20,381,384,382,383,2006,1150,1153,1152,1151],true)
                        || isset($base[$id]) || !isset($entry['options'])) throw new PanelError('Quà cơ bản không hợp lệ hoặc bị trùng.');
                $base[$id]=['item'=>$id,'options'=>$this->wheelOptions($entry['options'])];
            }
            $exchange = [];
            foreach (self::jsonList($cfg['exchange'] ?? []) as $entry) {
                $id=$template($entry['item'] ?? null); $ticket=self::number($entry['ticket'] ?? null,820,821,'Vé nhận');
                if (in_array($id,[820,821],true)) throw new PanelError('Không dùng vé quay làm vật phẩm đổi vé.');
                $exchange[]=['item'=>$id,'ticket'=>$ticket,'quantity'=>self::number($entry['quantity'] ?? null,1,99999,'Số vé nhận'),
                    'requiredOptions'=>$this->wheelOptions($entry['requiredOptions']??null),
                    'options'=>$this->wheelOptions($entry['options']??null)];
            }
            $shop = null;
            if (array_key_exists('shop',$cfg)) {
                if (!is_array($cfg['shop']) || !array_is_list($cfg['shop']) || count($cfg['shop'])>50) throw new PanelError('Shop vé tối đa 50 dòng mỗi vòng.');
                $shop=[];
                foreach ($cfg['shop'] as $entry) {
                    if (!is_array($entry)) throw new PanelError('Dòng Shop vé không hợp lệ.');
                    $currency=self::number($entry['currency']??null,0,5,'Loại tiền');
                    if (!in_array($currency,[0,1,3,4,5],true)) throw new PanelError('Loại tiền Shop vé không hợp lệ.');
                    $options=array_key_exists('options',$entry) && $entry['options']!==null ? $this->validateOptions($entry['options'],[]) : null;
                    if ($options!==null && count(array_unique(array_column($options,0)))!==count($options)) throw new PanelError('Mã option không được trùng.');
                    $shop[]=['item'=>$template($entry['item']??null),'quantity'=>self::number($entry['quantity']??null,1,32767,'Số lượng mỗi lượt'),
                        'currency'=>$currency,'price'=>self::number($entry['price']??null,$cfg['shopEnabled']?1:0,2147483647,'Giá mỗi lượt'),'options'=>$options];
                }
            }
            $hasBase = array_key_exists('baseOptions',$cfg);
            $cfg = ['enabled'=>$cfg['enabled'],'pity'=>$cfg['pity'],'shopEnabled'=>$cfg['shopEnabled'],
                'ticketCurrency'=>$cfg['ticketCurrency'],'ticketPrice'=>$cfg['ticketPrice'],'vip'=>$vip,'exchange'=>$exchange];
            if ($hasBase) $cfg['baseOptions']=array_values($base);
            if ($shop!==null) $cfg['shop']=$shop;
            $this->transaction(function () use ($input,$wheel,$cfg): array {
                $row=$this->rows('SELECT config,revision FROM lucky_round_config WHERE wheel=? FOR UPDATE',[$wheel])[0] ?? null;
                if ($row===null || (int)$row['revision'] !== self::number($input['revision'] ?? null,1,PHP_INT_MAX,'Phiên bản')) throw new PanelError('Cấu hình đã thay đổi. Hãy tải lại trước khi lưu.',409);
                $next=$cfg;
                $previous=json_decode($row['config'],true,512,JSON_THROW_ON_ERROR);
                if (!isset($next['baseOptions']) && isset($previous['baseOptions'])) $next['baseOptions']=$previous['baseOptions'];
                if (!array_key_exists('shop',$next) && array_key_exists('shop',$previous)) $next['shop']=$previous['shop'];
                $this->rows('UPDATE lucky_round_config SET config=?,revision=revision+1 WHERE wheel=?',[self::encode($next),$wheel]); return [];
            });
        }
        $wheels=[]; $ids=[2227,16,17,18,19,20,381,384,382,383,2006,1150,1153,1152,1151,820,821];
        foreach ($load() as $row) {
            $cfg=json_decode($row['config'],true,512,JSON_THROW_ON_ERROR);
            foreach ($cfg['vip'] as $entry) $ids[]=(int)$entry['item'];
            foreach ($cfg['shop']??[] as $entry) $ids[]=(int)$entry['item'];
            foreach ($cfg['exchange'] as $entry) $ids[]=(int)$entry['item'];
            $wheels[]=['wheel'=>(int)$row['wheel'],'revision'=>(int)$row['revision'],'config'=>$cfg];
        }
        $ids=array_values(array_unique($ids));$items=$this->rows('SELECT id,name,icon_id FROM item_template WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')',$ids);
        return ['wheels'=>$wheels,'items'=>$items];
    }

    public function bosses(?array $changes = null): array {
        $result = $this->bridge('bosses', $changes);
        if ($result === null) {
            throw new PanelError('Hãy chạy game bằng run-power-v2.bat để đọc và sửa cấu hình boss.', 503);
        }
        return $result;
    }

    public function respawnBoss(array $input): array {
        $id = self::number($input['id'] ?? null, -2_147_483_648, 2_147_483_647);
        $result = $this->bridge('bosses/respawn', ['id' => $id]);
        if ($result === null) {
            throw new PanelError('Hãy chạy game bằng run-power-v2.bat để hồi sinh boss.', 503);
        }
        return $result;
    }

    public function saveShopOptions(array $input): array {
        $id = self::number($input['id'] ?? null, 1, 2_147_483_647);
        $this->transaction(function () use ($id, $input): array {
            if (!$this->rows('SELECT id FROM item_shop WHERE id=? FOR UPDATE', [$id])) {
                throw new PanelError('Dòng bán đã bị xóa.', 404);
            }
            $current = $this->shopOptions($id);
            self::checkRevision($input, $current);
            $options = $this->validateOptions($input['options'] ?? null, $current);
            $this->rows('DELETE FROM item_shop_option WHERE item_shop_id=?', [$id]);
            foreach ($options as [$option, $param]) {
                $this->rows('INSERT INTO item_shop_option (item_shop_id,option_id,param) VALUES (?,?,?)', [$id, $option, $param]);
            }
            return [];
        });
        try {
            $live = $this->bridge('shop', ['id' => $id]);
        } catch (PanelError) {
            $live = null;
        }
        return $live ?? ['message' => 'Đã lưu option shop. Server nạp các option này khi khởi động lại.'];
    }

    public function saveTemplateOptions(array $input): array {
        $id = self::number($input['id'] ?? null, 0, 32767);
        $this->transaction(function () use ($id, $input): array {
            if (!$this->rows('SELECT id FROM item_template WHERE id=? AND TYPE>=0 FOR UPDATE', [$id])) {
                throw new PanelError('Mẫu vật phẩm không tồn tại.', 404);
            }
            $current = $this->templateOptions($id);
            self::checkRevision($input, $current);
            $options = $this->validateOptions($input['options'] ?? null, $current);
            if (count(array_unique(array_column($options, 0))) !== count($options)) {
                throw new PanelError('Mỗi mã option mặc định chỉ được dùng một lần.');
            }
            $this->rows('DELETE FROM item_template_option WHERE template_id=?', [$id]);
            foreach ($options as $position => [$option, $value]) {
                $this->rows('INSERT INTO item_template_option (template_id,option_id,param,sort_order) VALUES (?,?,?,?)',
                    [$id, $option, $value, $position]);
            }
            return [];
        });
        try {
            $live = $this->bridge('item/options', ['id' => $id]);
        } catch (PanelError) {
            $live = null;
        }
        return $live ?? ['message' => 'Đã lưu chỉ số mặc định. Game sẽ nạp khi server khởi động lại.'];
    }

    public function options(): array {
        return $this->rows('SELECT id,name FROM item_option_template WHERE id BETWEEN 0 AND 254 ORDER BY id');
    }

    private function shopOptions(int $id): array {
        return array_map(static fn(array $row): array => [(int) $row['option_id'], (int) $row['param']],
            $this->rows('SELECT option_id,param FROM item_shop_option WHERE item_shop_id=? ORDER BY id', [$id]));
    }

    private function templateOptions(int $id): array {
        return array_map(static fn(array $row): array => [(int) $row['option_id'], (int) $row['param']],
            $this->rows('SELECT option_id,param FROM item_template_option WHERE template_id=? ORDER BY sort_order,option_id', [$id]));
    }

    private function validateOptions(mixed $options, array $old): array {
        if (!is_array($options) || !array_is_list($options) || count($options) > 100) {
            throw new PanelError('Danh sách option không hợp lệ hoặc vượt 100 dòng.');
        }
        $known = array_column($this->options(), 'id', 'id');
        $keep = [];
        foreach ($old as [$id, $param]) {
            $key = "{$id}:{$param}";
            $keep[$key] = ($keep[$key] ?? 0) + 1;
        }
        foreach ($options as &$option) {
            if (!is_array($option) || !array_is_list($option) || count($option) !== 2) {
                throw new PanelError('Mỗi option cần mã và giá trị.');
            }
            $id = self::number($option[0], 0, 255, 'Mã option');
            $param = self::number($option[1], -2_147_483_648, 2_147_483_647, 'Giá trị option');
            $key = "{$id}:{$param}";
            if (($keep[$key] ?? 0) > 0) {
                $keep[$key]--;
            } elseif (!isset($known[$id]) || $param < 0 || $param > 32_767) {
                throw new PanelError("Option #{$id} mới hoặc đã sửa phải có trong danh mục và trong khoảng 0–32.767.");
            }
            $option = [$id, $param];
        }
        return $options;
    }

    private function template(int $id): ?array {
        return $this->rows('SELECT id,TYPE AS type,NAME AS name,description,gender,icon_id,part,power_require
            FROM item_template WHERE id=? AND TYPE>=0', [$id])[0] ?? null;
    }

    private function playerRow(int $id, bool $lock = false): array {
        $query = 'SELECT account_id,name,gender,data_inventory,data_point,items_body,items_bag,items_box FROM player WHERE id=?';
        return $this->rows($query . ($lock ? ' FOR UPDATE' : ''), [$id])[0]
            ?? throw new PanelError('Nhân vật không tồn tại.', 404);
    }

    private function whileGameStopped(callable $callback): array {
        if ($this->gameRunning()) {
            throw new PanelError('Server game đang chạy. Hãy dừng server trước khi ghi hồ sơ nhân vật.', 409);
        }
        $guards = [];
        try {
            foreach (['[::]', '0.0.0.0'] as $host) {
                $guard = @stream_socket_server("tcp://{$host}:{$this->gamePort}", $errno, $error, STREAM_SERVER_BIND);
                if ($guard === false) {
                    throw new PanelError('Không xác nhận được cổng game đã rảnh. Kiểm tra server rồi thử lại.', 409);
                }
                $guards[] = $guard;
            }
            return $callback();
        } finally {
            foreach ($guards as $guard) {
                fclose($guard);
            }
        }
    }

    private function bridge(string $path, ?array $body = null, bool $required = false): ?array {
        $keyFile = PanelPaths::bridgeKeyFile();
        $key = trim((string) (@file_get_contents($keyFile) ?: ''));
        if (!preg_match('/^[0-9a-f]{48}$/D', $key)) {
            if ($required) throw new PanelError($key === ''
                ? 'Chưa đọc được khóa API nội bộ. Cập nhật SRC_NRO rồi chạy lại run-power-v2.bat để tự bật API và tạo khóa dùng chung. Đây không phải hai mã đăng nhập web.'
                : 'File khóa API nội bộ không hợp lệ. Kiểm tra NRO_GAME_ADMIN_KEYFILE; không dùng hai mã đăng nhập web thay khóa game.', 503);
            return null;
        }
        $quickReceipt = in_array($path, ['items/give', 'admin/maintenance', 'admin/notice', 'admin/account', 'admin/security/review', 'admin/security/policy'], true);
        $http = ['timeout' => $quickReceipt ? 5.0 : (str_starts_with($path, 'admin/') ? 30.0 : 3.0), 'ignore_errors' => true, 'follow_location' => 0,
            'header' => "X-Nro-Panel-Key: {$key}\r\nX-Nro-Database: {$this->database}\r\nX-Nro-Game-Port: {$this->gamePort}\r\n"];
        if ($body !== null) {
            $http += ['method' => 'POST', 'content' => self::encode($body)];
            $http['header'] .= "Content-Type: application/json\r\n";
        }
        $port = self::number(getenv('NRO_GAME_ADMIN_PORT') ?: '8788', 1024, 65535);
        $result = @file_get_contents("http://127.0.0.1:{$port}/{$path}", false, stream_context_create(['http' => $http]));
        if ($result === false || !preg_match('/^HTTP\/\S+ (\d+)/', $http_response_header[0] ?? '', $match)) {
            if ($required && $body !== null) throw new PanelError('Chưa nhận được phản hồi đầy đủ từ game. Yêu cầu có thể đã được ghi nhận; đang kiểm tra bằng mã yêu cầu cũ.', 503, true);
            if ($required) throw new PanelError("Không kết nối được API game tại 127.0.0.1:{$port}. Cập nhật SRC_NRO rồi chạy run-power-v2.bat; kiểm tra console có dòng 'NRO admin bridge listening'.", 503);
            return null;
        }
        if ((int) $match[1] === 404) {
            if ($required) throw new PanelError('API đang chạy chưa có chức năng mới. Cần cập nhật đầy đủ source trong đúng SRC_NRO rồi chạy lại run-power-v2.bat. File BAT sẽ tự build và bật API mới.', 409);
            return null;
        }
        $decoded = json_decode($result, true);
        if (!is_array($decoded) && $required && $body !== null) throw new PanelError('Phản hồi game chưa đầy đủ. Kiểm tra biên nhận trước khi tạo yêu cầu mới.', 503, true);
        if ($required && $body !== null && (int) $match[1] >= 500) throw new PanelError('Server chưa xác nhận đầy đủ kết quả. Đang kiểm tra biên nhận trước khi gửi lượt khác.', 503, true);
        if (!is_array($decoded) || (int) $match[1] !== 200) {
            if ($required && (int) $match[1] === 403) throw new PanelError('API game từ chối xác thực: khóa nội bộ, tên database hoặc cổng game của web chưa khớp tiến trình server. Chạy check-api.ps1 để kiểm tra; giữ ConfigFile trỏ đúng server đang chạy.', 409);
            throw new PanelError($decoded['error'] ?? 'Game server chưa trả lời thao tác live.', 409);
        }
        return $decoded;
    }

    private function rows(string $query, array $args = []): array {
        $stmt = $this->db->prepare($query);
        $stmt->execute($args);
        return $stmt->columnCount() ? $stmt->fetchAll() : [];
    }

    private function transaction(callable $callback): array {
        $this->db->beginTransaction();
        try {
            $result = $callback();
            $this->db->commit();
            return $result;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    private static function password(array $input): string {
        $value = $input['password'] ?? '';
        if (!is_string($value) || strlen($value) < 4 || strlen($value) > 64 || preg_match('/[\x00-\x1f]/', $value)) {
            throw new PanelError('Mật khẩu game cần 4–64 byte, không chứa ký tự điều khiển.');
        }
        return $value;
    }

    private static function readOptions(mixed $value): array {
        return array_map(static function (mixed $option): array {
            $pair = self::jsonList($option, 2);
            return [(int) $pair[0], (int) $pair[1]];
        }, self::jsonList($value));
    }

    private static function jsonList(mixed $data, int $min = 0): array {
        $list = is_string($data) ? json_decode($data, true) : $data;
        if (!is_array($list) || !array_is_list($list) || count($list) < $min) {
            throw new PanelError('Dữ liệu hiện tại khác định dạng source. Hãy kiểm tra hồ sơ trước khi sửa.', 409);
        }
        return $list;
    }

    private static function encode(mixed $data): string {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    private static function revision(mixed $data): string {
        return hash('sha256', self::encode($data));
    }

    private static function checkRevision(array $input, mixed $data): void {
        if (($input['revision'] ?? '') !== self::revision($data)) {
            throw new PanelError('Dữ liệu đã thay đổi. Hãy mở lại mục này rồi lưu.', 409);
        }
    }

    public static function number(mixed $value, int $min, int $max, string $name = 'Số'): int {
        if (is_string($value) && preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $value)
            && (string) (int) $value === $value) {
            $value = (int) $value;
        }
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new PanelError("{$name} cần là số nguyên trong khoảng {$min}–{$max}.");
        }
        return $value;
    }
}
