<?php
declare(strict_types=1);

trait AdminWorkbench {
    private ?array $tableCache = null;

    private static function validJson(string $value): bool {
        json_decode($value);
        return json_last_error() === JSON_ERROR_NONE;
    }

    public function tables(): array {
        return $this->tableCache ??= $this->rows("SELECT TABLE_NAME AS name, ENGINE AS engine,
            TABLE_ROWS AS estimatedRows, COALESCE(DATA_LENGTH,0)+COALESCE(INDEX_LENGTH,0) AS bytes
            FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME");
    }

    private function tableMeta(string $table): array {
        foreach ($this->tables() as $entry) if ($entry['name'] === $table) return $entry;
        throw new PanelError('Bảng không tồn tại trong database đang chọn.', 404);
    }

    private static function identifier(string $value): string {
        return '`' . str_replace('`', '``', $value) . '`';
    }

    public function schema(string $table): array {
        $meta = $this->tableMeta($table);
        $columns = $this->rows("SELECT COLUMN_NAME AS name, DATA_TYPE AS type, COLUMN_TYPE AS definition,
            IS_NULLABLE AS nullable, COLUMN_DEFAULT AS defaultValue, COLUMN_KEY AS columnKey,
            EXTRA AS extra, CHARACTER_MAXIMUM_LENGTH AS maxLength, NUMERIC_PRECISION AS numericPrecision,
            NUMERIC_SCALE AS numericScale FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION", [$table]);
        $primary = array_column($this->rows("SELECT COLUMN_NAME AS name FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME='PRIMARY' ORDER BY ORDINAL_POSITION", [$table]), 'name');
        $references = $this->rows("SELECT COLUMN_NAME AS name, REFERENCED_TABLE_NAME AS targetTable, REFERENCED_COLUMN_NAME AS targetColumn
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND REFERENCED_TABLE_NAME IS NOT NULL", [$table]);
        return ['table' => $table, 'columns' => $columns, 'primary' => $primary, 'references' => $references,
            'engine' => $meta['engine'], 'writable' => strcasecmp((string) $meta['engine'], 'InnoDB') === 0
                && !in_array(strtolower($table), ['admin_coin_adjustments','web_coin_ledger','web_coin_accounts'], true),
            'restartRequired' => true];
    }

    private static function stringRow(array $row): array {
        return array_map(static fn($v) => $v === null ? null : (string) $v, $row);
    }

    private static function rowRevision(array $row): string {
        ksort($row);
        return hash('sha256', json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function locator(array $schema, array $row): array {
        return $schema['primary'] ? array_intersect_key($row, array_flip($schema['primary'])) : $row;
    }

    private function selector(array $schema, mixed $key): array {
        $expected = $schema['primary'] ?: array_column($schema['columns'], 'name');
        if (!is_array($key) || count($key) !== count($expected) || array_diff($expected, array_keys($key))) {
            throw new PanelError('Khóa bản ghi không đầy đủ. Hãy tải lại bảng.');
        }
        $clauses = []; $args = [];
        foreach ($expected as $name) {
            if ($key[$name] !== null && !is_scalar($key[$name])) throw new PanelError('Khóa bản ghi không hợp lệ.');
            $clauses[] = self::identifier($name) . ' <=> ?';
            $args[] = $key[$name];
        }
        return [implode(' AND ', $clauses), $args];
    }

    public function records(array $query): array {
        $table = is_string($query['table'] ?? null) ? $query['table'] : '';
        $schema = $this->schema($table);
        $names = array_column($schema['columns'], 'name');
        $field = $query['field'] ?? ($schema['primary'][0] ?? $names[0]);
        $sort = $query['sort'] ?? ($schema['primary'][0] ?? $names[0]);
        if (!in_array($field, $names, true) || !in_array($sort, $names, true)) throw new PanelError('Cột lọc/sắp xếp không tồn tại.');
        $q = is_string($query['q'] ?? null) ? mb_substr($query['q'], 0, 300) : '';
        $exact = ($query['mode'] ?? '') === 'exact';
        $where = $q === '' ? '1=1' : ($exact ? self::identifier($field) . ' = ?' : 'LOCATE(?,CAST(' . self::identifier($field) . ' AS CHAR))>0');
        $args = $q === '' ? [] : [$q];
        $page = self::number($query['page'] ?? '1', 1, 1000000);
        $limit = self::number($query['limit'] ?? '30', 1, 100);
        $offset = ($page - 1) * $limit;
        $direction = ($query['direction'] ?? '') === 'desc' ? 'DESC' : 'ASC';
        $order = [self::identifier($sort) . ' ' . $direction];
        foreach ($schema['primary'] as $pk) if ($pk !== $sort) $order[] = self::identifier($pk) . ' ASC';
        $name = self::identifier($table);
        $total = (string) $this->rows("SELECT COUNT(*) AS n FROM {$name} WHERE {$where}", $args)[0]['n'];
        $data = $this->rows("SELECT * FROM {$name} WHERE {$where} ORDER BY " . implode(',', $order) . " LIMIT {$limit} OFFSET {$offset}", $args);
        $entries = [];
        foreach ($data as $row) {
            $row = self::stringRow($row);
            $entries[] = ['values' => $row, 'key' => $this->locator($schema, $row), 'revision' => self::rowRevision($row)];
        }
        return ['schema' => $schema, 'rows' => $entries, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    public function record(array $input): array {
        $schema = $this->schema((string) ($input['table'] ?? ''));
        [$where, $args] = $this->selector($schema, $input['key'] ?? null);
        $found = $this->rows('SELECT * FROM ' . self::identifier($schema['table']) . " WHERE {$where} LIMIT 2", $args);
        if (count($found) !== 1) throw new PanelError('Không xác định duy nhất bản ghi. Có thể dữ liệu đã đổi hoặc bị trùng.', 409);
        $row = self::stringRow($found[0]);
        return ['schema' => $schema, 'values' => $row, 'key' => $this->locator($schema, $row), 'revision' => self::rowRevision($row)];
    }

    private function validateCell(array $column, mixed $value, mixed $before = null): mixed {
        $label = $column['name'];
        if ($value === null) {
            if ($column['nullable'] !== 'YES') throw new PanelError("{$label} không nhận NULL.");
            return null;
        }
        if (!is_string($value) && !is_int($value)) throw new PanelError("{$label} cần là chuỗi hoặc số nguyên.");
        $value = (string) $value;
        if (str_contains($value, "\0")) throw new PanelError("{$label} chứa ký tự không hợp lệ.");
        $type = strtolower($column['type']);
        $widths = ['tinyint' => 8, 'smallint' => 16, 'mediumint' => 24, 'int' => 32, 'bigint' => 64];
        if (isset($widths[$type])) {
            if (!preg_match('/^-?(?:0|[1-9][0-9]*)$/D', $value)) throw new PanelError("{$label} cần là số nguyên, không dùng dấu chấm hoặc dấu phẩy.");
            $unsigned = str_contains(strtolower($column['definition']), 'unsigned');
            $bits = $widths[$type];
            $max = $bits === 64 ? ($unsigned ? '18446744073709551615' : '9223372036854775807') : (string) (2 ** ($bits - ($unsigned ? 0 : 1)) - 1);
            $minMagnitude = $bits === 64 ? '9223372036854775808' : (string) (2 ** ($bits - 1));
            $negative = str_starts_with($value, '-'); $digits = ltrim($value, '-');
            $bound = $negative ? $minMagnitude : $max;
            if (($negative && $unsigned) || strlen($digits) > strlen($bound) || (strlen($digits) === strlen($bound) && strcmp($digits, $bound) > 0)) {
                throw new PanelError("{$label} vượt giới hạn {$column['definition']}.");
            }
        } elseif (in_array($type, ['decimal', 'numeric', 'float', 'double'], true)) {
            if (!is_numeric($value) || !is_finite((float) $value)) throw new PanelError("{$label} cần là số hữu hạn.");
        }
        if ($column['maxLength'] !== null && mb_strlen($value) > (int) $column['maxLength']) throw new PanelError("{$label} dài quá {$column['maxLength']} ký tự.");
        $oldJson = is_string($before) && in_array(substr(ltrim($before), 0, 1), ['[', '{'], true) && self::validJson($before);
        $isJson = $type === 'json' || str_ends_with($label, '_json') || $oldJson;
        if ($isJson && !self::validJson($value)) throw new PanelError("{$label}: JSON không hợp lệ.");
        if ($oldJson) {
            $old = json_decode($before, true, 512, JSON_BIGINT_AS_STRING); $new = json_decode($value, true, 512, JSON_BIGINT_AS_STRING);
            if (is_array($old) && array_is_list($old) && (!is_array($new) || !array_is_list($new))) throw new PanelError("{$label} cần giữ định dạng mảng JSON.");
        }
        return $value;
    }

    public static function auditEvent(array $event): void {
        $folder = getenv('NRO_ADMIN_RUNTIME') ?: __DIR__ . '/.runtime';
        if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) throw new PanelError('Không tạo được thư mục lịch sử.', 503);
        $event = ['time' => gmdate('c'), 'adminUser' => (int) ($_SESSION['admin_user'] ?? 0)] + $event;
        $line = json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        if (file_put_contents($folder . '/audit.jsonl', $line, FILE_APPEND | LOCK_EX) !== strlen($line)) throw new PanelError('Không ghi được lịch sử thao tác.', 503);
    }

    public function mutateRecord(array $input, bool $delete = false): array {
        $table = is_string($input['table'] ?? null) ? $input['table'] : '';
        $schema = $this->schema($table);
        if (!$schema['writable']) throw new PanelError('Bảng chỉ đọc. Với ví web, hãy dùng Quản lý Coin để lưu lịch sử.', 409);
        $creating = !$delete && ($input['create'] ?? false) === true;
        if (($input['confirm'] ?? '') !== $table) throw new PanelError('Nhập đúng tên bảng để xác nhận thao tác.');
        $values = $input['values'] ?? [];
        if (!is_array($values)) throw new PanelError('Các trường cần là một đối tượng dữ liệu.');
        $columns = array_column($schema['columns'], null, 'name');
        if (array_diff_key($values, $columns)) throw new PanelError('Có cột không tồn tại trong bảng.');
        $operation = $creating ? 'create' : ($delete ? 'delete' : 'update');
        $eventId = bin2hex(random_bytes(12));
        $result = $this->whileGameStopped(function () use ($schema, $table, $columns, $creating, $delete, $input, $values, $operation, $eventId): array {
            return $this->transaction(function () use ($schema, $table, $columns, $creating, $delete, $input, $values, $operation, $eventId): array {
                $before = null; $where = ''; $keyArgs = [];
                if (!$creating) {
                    [$where, $keyArgs] = $this->selector($schema, $input['key'] ?? null);
                    $found = $this->rows('SELECT * FROM ' . self::identifier($table) . " WHERE {$where} LIMIT 2 FOR UPDATE", $keyArgs);
                    if (count($found) !== 1) throw new PanelError('Bản ghi đã đổi, bị xóa hoặc không có khóa duy nhất. Hãy tải lại.', 409);
                    $before = self::stringRow($found[0]);
                    if (!is_string($input['revision'] ?? null) || !hash_equals(self::rowRevision($before), $input['revision'])) throw new PanelError('Người khác hoặc server đã sửa bản ghi. Hãy tải lại trước khi lưu.', 409);
                }
                $clean = [];
                foreach ($values as $name => $value) {
                    if (preg_match('/(?:VIRTUAL|STORED) GENERATED/i', $columns[$name]['extra'])) throw new PanelError("{$name} là cột tự tính.");
                    $clean[$name] = $this->validateCell($columns[$name], $value, $before[$name] ?? null);
                }
                if (!$delete && !$clean) throw new PanelError('Chưa có trường nào để ghi.');
                if ($table === 'item_template' && !$delete) {
                    $merged = $clean + ($before ?? []);
                    foreach (['id', 'icon_id'] as $field) if (isset($merged[$field])) self::number($merged[$field], 0, 32767, $field);
                    foreach (['head', 'body', 'leg'] as $field) if (isset($merged[$field])) self::number($merged[$field], -1, 32767, $field);
                }
                self::auditEvent(['id' => $eventId, 'state' => 'intent', 'operation' => $operation, 'table' => $table,
                    'key' => $input['key'] ?? null, 'before' => $before, 'changes' => $delete ? null : $clean]);
                $name = self::identifier($table);
                if ($delete) {
                    $this->rows("DELETE FROM {$name} WHERE {$where} LIMIT 1", $keyArgs);
                } elseif ($creating) {
                    $names = implode(',', array_map(self::identifier(...), array_keys($clean)));
                    $params = implode(',', array_fill(0, count($clean), '?'));
                    $this->rows("INSERT INTO {$name} ({$names}) VALUES ({$params})", array_values($clean));
                } else {
                    $set = implode(',', array_map(static fn($col) => self::identifier($col) . '=?', array_keys($clean)));
                    $this->rows("UPDATE {$name} SET {$set} WHERE {$where} LIMIT 1", [...array_values($clean), ...$keyArgs]);
                }
                return ['message' => 'Đã ' . ($delete ? 'xóa' : ($creating ? 'tạo' : 'lưu')) . ' bản ghi. Khởi động lại server để nạp dữ liệu game đã sửa.', 'auditId' => $eventId];
            });
        });
        try { self::auditEvent(['id' => $eventId, 'state' => 'committed', 'operation' => $operation, 'table' => $table]); }
        catch (Throwable) { $result['message'] .= ' Bản sao trước sửa đã lưu; chưa ghi được dấu xác nhận lịch sử.'; }
        return $result;
    }

    public function audit(): array {
        $path = (getenv('NRO_ADMIN_RUNTIME') ?: __DIR__ . '/.runtime') . '/audit.jsonl';
        if (!is_file($path)) return ['events' => []];
        $file = fopen($path, 'rb');
        if (!$file) throw new PanelError('Không đọc được lịch sử.', 503);
        try {
            // Read a bounded tail, including a complete first line only.
            $size = filesize($path); $offset = max(0, $size - 4 * 1024 * 1024);
            fseek($file, $offset); if ($offset > 0) fgets($file);
            $events = [];
            while (($line = fgets($file)) !== false) {
                $event = json_decode($line, true);
                if (!is_array($event) || !in_array($event['state'] ?? '', ['committed', 'legacy'], true)) continue;
                $events[] = array_intersect_key($event, array_flip(['time', 'id', 'state', 'operation', 'table', 'path', 'adminUser']));
                if (count($events) > 150) array_shift($events);
            }
            return ['events' => array_reverse($events)];
        } finally { fclose($file); }
    }

    public function dashboard(): array {
        $tables = $this->tables(); $names = array_column($tables, 'name');
        $has = static fn($name) => in_array($name, $names, true);
        $counts = [];
        foreach (['account', 'player', 'item_template', 'clan', 'giftcode', 'web_orders', 'web_products', 'web_users'] as $table) {
            $counts[$table] = $has($table) ? (string) $this->rows('SELECT COUNT(*) AS n FROM ' . self::identifier($table))[0]['n'] : null;
        }
        $accounts = $has('account') ? $this->rows('SELECT SUM(ban<>0) AS banned,SUM(is_admin<>0) AS admins,SUM(active<>0) AS active,COALESCE(SUM(vnd),0) AS balance,COALESCE(SUM(tongnap),0) AS totalTopup FROM account')[0] : [];
        $races = $has('player') ? $this->rows('SELECT gender,COUNT(*) AS n FROM player GROUP BY gender ORDER BY gender') : [];
        $costumes = $has('item_template') ? (string) $this->rows('SELECT COUNT(*) AS n FROM item_template WHERE TYPE=5')[0]['n'] : null;
        $leaders = $has('player') ? $this->rows("SELECT id,name,gender,CASE WHEN JSON_VALID(data_point) THEN JSON_UNQUOTE(JSON_EXTRACT(data_point,'$[1]')) ELSE power END AS power FROM player ORDER BY CAST(CASE WHEN JSON_VALID(data_point) THEN JSON_UNQUOTE(JSON_EXTRACT(data_point,'$[1]')) ELSE power END AS DECIMAL(65,0)) DESC LIMIT 10") : [];
        $days = [];
        for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-{$i} days"))] = ['accounts' => '0', 'players' => '0'];
        foreach (['account' => 'accounts', 'player' => 'players'] as $table => $key) if ($has($table)) {
            foreach ($this->rows('SELECT DATE(create_time) AS day,COUNT(*) AS n FROM ' . self::identifier($table) . ' WHERE create_time>=? GROUP BY DATE(create_time)', [array_key_first($days)]) as $entry) {
                if (isset($days[$entry['day']])) $days[$entry['day']][$key] = (string) $entry['n'];
            }
        }
        $orders = $has('web_orders') ? $this->rows('SELECT status,COUNT(*) AS n,CAST(SUM(total_vnd) AS CHAR) AS total FROM web_orders GROUP BY status') : [];
        return ['database' => $this->database, 'gameRunning' => $this->gameRunning(), 'counts' => $counts, 'accounts' => $accounts,
            'races' => $races, 'costumes' => $costumes, 'leaders' => $leaders, 'days' => $days, 'orders' => $orders,
            'tableCount' => count($tables), 'bytes' => (string) array_sum(array_column($tables, 'bytes')), 'generatedAt' => date(DATE_ATOM)];
    }

    public function giveItem(array $input): array {
        $id = self::number($input['id'] ?? null, 1, 2147483647);
        $tempId = self::number($input['templateId'] ?? null, 0, 32767);
        $quantity = self::number($input['quantity'] ?? null, 1, 2147483647);
        $bag = $input['bag'] ?? '';
        if (!in_array($bag, ['items_bag', 'items_box'], true)) throw new PanelError('Chỉ cấp đồ vào túi hoặc rương.');
        if ($this->gameRunning()) {
            $requestId = $input['requestId'] ?? '';
            if (!is_string($requestId) || !preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $requestId)) throw new PanelError('Thiếu mã lượt cấp. Hãy mở lại hộp cấp đồ.');
            if (!$this->template($tempId)) throw new PanelError('Không tìm thấy mẫu vật phẩm.', 404);
            $defaults = $this->templateOptions($tempId);
            $options = $this->validateOptions($input['options'] ?? $defaults, $defaults);
            self::auditEvent(['id' => $requestId, 'state' => 'intent', 'operation' => 'give-item-live', 'table' => 'player', 'key' => ['id' => $id],
                'templateId' => $tempId, 'quantity' => $quantity, 'bag' => $bag, 'options' => $options]);
            try {
                $result = $this->bridge('items/give', ['requestId' => $requestId, 'id' => $id, 'templateId' => $tempId,
                    'quantity' => $quantity, 'bag' => $bag, 'options' => $options], true);
            } catch (PanelError $error) {
                if (!$error->uncertain) throw $error;
                // Read only the durable receipt. Never write a live player's inventory from PHP.
                $result = $this->grantReceipt($requestId, $id);
            }
            return $result + ['auditId' => $requestId];
        }
        return $this->whileGameStopped(fn() => $this->transaction(function () use ($id, $tempId, $quantity, $bag, $input): array {
            $row = $this->playerRow($id, true);
            if (($input['revision'] ?? '') !== self::revision([$row['items_body'], $row['items_bag'], $row['items_box']])) throw new PanelError('Kho đã đổi. Mở lại nhân vật trước khi cấp đồ.', 409);
            $template = $this->template($tempId);
            if (!$template) throw new PanelError('Không tìm thấy mẫu vật phẩm.', 404);
            $list = self::jsonList($row[$bag]); $slot = null;
            foreach ($list as $i => $entry) if ((int) self::jsonList($entry, 4)[0] < 0) { $slot = $i; break; }
            if ($slot === null) throw new PanelError('Túi/rương không còn ô trống.', 409);
            $defaultOptions = $this->templateOptions($tempId);
            $options = $this->validateOptions($input['options'] ?? $defaultOptions, $defaultOptions);
            $value = self::encode([$tempId, $quantity, self::encode(array_map(self::encode(...), $options)), (int) (microtime(true) * 1000)]);
            $eventId = bin2hex(random_bytes(12));
            self::auditEvent(['id' => $eventId, 'state' => 'intent', 'table' => 'player', 'operation' => 'give-item', 'key' => ['id' => $id], 'before' => [$bag => $row[$bag]]]);
            $list[$slot] = $value;
            $this->rows('UPDATE player SET ' . self::identifier($bag) . '=? WHERE id=?', [self::encode($list), $id]);
            return ['message' => 'Đã cấp ' . $template['name'] . ' × ' . $quantity . ' vào ô ' . $slot . '. Đăng nhập lại để nhận.', 'auditId' => $eventId];
        }));
    }
}
