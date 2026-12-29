<?php
declare(strict_types=1);

require __DIR__ . '/AdminAuth.php';
require __DIR__ . '/AdminRequest.php';
require __DIR__ . '/AdminWorkbench.php';
require __DIR__ . '/Panel.php';
require __DIR__ . '/AdminPayments.php';
date_default_timezone_set('Asia/Ho_Chi_Minh');

$port = getenv('NRO_PANEL_PORT') ?: '8790';
try {
    if (PHP_SAPI !== 'cli-server') throw new InvalidArgumentException('Cần chạy panel bằng run.ps1.');
    $requestContext = AdminRequest::context($_SERVER, $port, getenv('NRO_ADMIN_PUBLIC_URL') ?: '');
} catch (InvalidArgumentException $error) {
    http_response_code(403);
    exit(htmlspecialchars($error->getMessage(), ENT_QUOTES, 'UTF-8'));
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('Cache-Control: no-store');

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
$GLOBALS['nro_json_sent'] = false;
register_shutdown_function(static function () use ($path, $method): void {
    $error = error_get_last();
    if ($GLOBALS['nro_json_sent'] || !str_starts_with((string) $path, '/api/') || !$error
        || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) || headers_sent()) return;
    http_response_code(504); header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Web chưa nhận được xác nhận đầy đủ. Kiểm tra biên nhận trước khi gửi lượt mới.', 'uncertain' => $method === 'POST'], JSON_UNESCAPED_UNICODE);
});
if ($method === 'GET' && in_array($path, ['/panel.css', '/panel.js', '/workbench.css', '/workbench.js', '/operations.css', '/operations.js', '/payments.js', '/payments.css', '/quests.js', '/records.js', '/records.css', '/dragon.js'], true)) {
    header('Content-Type: ' . (str_ends_with($path, '.css') ? 'text/css' : 'text/javascript') . '; charset=utf-8');
    readfile(__DIR__ . '/public' . $path);
    return;
}

session_name('nro_admin_update');
$sessionFolder = AdminAuth::directory() . '/sessions';
if (!is_dir($sessionFolder) && !mkdir($sessionFolder, 0700, true) && !is_dir($sessionFolder)) {
    http_response_code(503);
    exit('Không tạo được thư mục phiên đăng nhập trong webadmin_update/.runtime.');
}
session_save_path($sessionFolder);
session_start(['use_strict_mode' => 1, 'cookie_httponly' => 1, 'cookie_samesite' => 'Strict', 'cookie_secure' => $requestContext['secure']]);
try { $loggedIn = !empty($_SESSION['admin']) && AdminAuth::validate($_SESSION); }
catch (Throwable) { http_response_code(503); exit('Không đọc được trạng thái phiên đăng nhập. Kiểm tra thư mục .runtime.'); }
if (!$loggedIn) unset($_SESSION['admin']);

function jsonResponse(array $data, int $status = 200): never {
    $encoded = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $GLOBALS['nro_json_sent'] = true;
    echo $encoded;
    exit;
}

try {
    if ($method === 'POST') {
        try { AdminRequest::requireOrigin($_SERVER, $requestContext['origin']); }
        catch (InvalidArgumentException $error) { throw new PanelError($error->getMessage(), 403); }
    }
    if ($path === '/login' && $method === 'POST') {
        $identity = AdminAuth::identity($_POST['key'] ?? null);
        if ((int) ($_SESSION['retry_after'] ?? 0) > time() || $identity === null) {
            $_SESSION['failures'] = (int) ($_SESSION['failures'] ?? 0) + 1;
            if ($_SESSION['failures'] >= 5) $_SESSION['retry_after'] = time() + 15;
            $_SESSION['login_error'] = 'Mã không đúng. Mỗi người dùng một mã trong cửa sổ webadmin_update/run. Nếu nhập sai nhiều lần, chờ 15 giây.';
            header('Location: /', true, 303);
            exit;
        }
        if ($loggedIn) { header('Location: /', true, 303); exit; }
        $owner = bin2hex(random_bytes(32));
        if (!AdminAuth::claim($identity, $owner)) {
            $_SESSION['login_error'] = 'Mã này đang được dùng ở một phiên khác. Hãy dùng mã được cấp riêng hoặc đợi người đang dùng đăng xuất. Nếu họ đã đóng trình duyệt, chờ tối đa 3 phút.';
            header('Location: /', true, 303); exit;
        }
        if (!session_regenerate_id(true)) {
            AdminAuth::release(['admin_user' => $identity['user'], 'lease_owner' => $owner]);
            throw new PanelError('Không tạo được phiên đăng nhập.', 503);
        }
        $_SESSION = ['admin' => true, 'admin_user' => $identity['user'], 'lease_owner' => $owner,
            'csrf' => bin2hex(random_bytes(32)), 'key_fingerprint' => $identity['fingerprint'], 'expires' => time() + AdminAuth::SESSION_SECONDS];
        header('Location: /', true, 303);
        exit;
    }
    if ($path === '/' && $method === 'GET') {
        header('Content-Type: text/html; charset=utf-8');
        require __DIR__ . '/public/page.php';
        return;
    }
    if (!str_starts_with((string) $path, '/api/')) {
        throw new PanelError('Không tìm thấy trang.', 404);
    }
    if (!$loggedIn) {
        throw new PanelError('Hãy đăng nhập lại panel.', 401);
    }
    if ($method === 'GET' && $path === '/api/icon') {
        session_write_close();
        $id = Panel::number($_GET['id'] ?? null, 0, 32767);
        $root = PanelPaths::iconDirectory();
        foreach ([2, 3, 4, 1] as $zoom) {
            $file = "{$root}/x{$zoom}/{$id}.png";
            if (is_readable($file) && is_file($file)) {
                header('Content-Type: image/png');
                readfile($file);
                return;
            }
        }
        throw new PanelError('Chưa có icon cho vật phẩm này.', 404);
    }
    $body = [];
    if ($method === 'POST') {
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_PANEL_CSRF'] ?? '')) {
            throw new PanelError('Phiên thao tác không hợp lệ. Hãy tải lại trang.', 403);
        }
        if ($path === '/api/logout') {
            AdminAuth::release($_SESSION);
            $_SESSION = [];
            session_destroy();
            jsonResponse(['message' => 'Đã khóa panel.']);
        }
        if ($path === '/api/auth/heartbeat') jsonResponse(['user' => $_SESSION['admin_user'], 'leaseSeconds' => AdminAuth::LEASE_SECONDS]);
        if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            throw new PanelError('Yêu cầu cần dữ liệu JSON.', 415);
        }
        $raw = file_get_contents('php://input', false, null, 0, 2097153);
        if ($raw === false || strlen($raw) > 2097152) {
            throw new PanelError('Yêu cầu quá lớn.', 413);
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            throw new PanelError('Yêu cầu JSON không hợp lệ.');
        }
    }
    $vipReset = $method === 'POST' && $path === '/api/lucky-round/reset-vip';
    if (!$vipReset) session_write_close();
    $panel = Panel::fromGameConfig();
    $query = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 100);
    $mutation = $method === 'POST' && $path !== '/api/record';
    if ($mutation) Panel::auditEvent(['state' => 'request', 'path' => $path]);
    if (str_starts_with((string)$path, '/api/payments/')) {
        $action=substr($path,strlen('/api/payments/'));
        if (($action==='report' && $method!=='GET') || ($action!=='report' && $method!=='POST')) throw new PanelError('Method not allowed',405);
        jsonResponse($panel->payments($action,$body,$_GET,'Quản trị '.(int)$_SESSION['admin_user']));
    }
    $result = match ([$method, $path]) {
        ['GET', '/api/operations/receipt'] => $panel->operationReceipt((string) ($_GET['requestId'] ?? '')),
        ['GET', '/api/player/grant'] => $panel->grantReceipt((string) ($_GET['requestId'] ?? ''), Panel::number($_GET['id'] ?? null, 1, 2147483647)),
        ['GET', '/api/operations/control'] => $panel->operations('control'),
        ['POST', '/api/operations/maintenance'] => $panel->operations('maintenance', $body),
        ['POST', '/api/operations/notice'] => $panel->operations('notice', $body),
        ['GET', '/api/operations/mobs'] => $panel->operations('mobs'),
        ['POST', '/api/operations/mobs'] => $panel->operations('mobs', $body),
        ['GET', '/api/operations/giftcodes'] => $panel->operations('giftcodes'),
        ['POST', '/api/operations/giftcodes'] => $panel->operations('giftcodes', $body),
        ['GET', '/api/operations/quest-rewards'] => $panel->operations('quest-rewards'),
        ['POST', '/api/operations/quest-rewards'] => $panel->operations('quest-rewards', $body),
        ['GET', '/api/wallets'] => $panel->wallets($_GET),
        ['POST', '/api/wallets/adjust'] => $panel->adjustWallet($body,(int)$_SESSION['admin_user']),
        ['GET', '/api/trades'] => $panel->trades($_GET),
        ['GET', '/api/operations/security'] => $panel->security($_GET),
        ['POST', '/api/operations/security/review'] => $panel->operations('security/review', $body),
        ['POST', '/api/operations/security/policy'] => $panel->operations('security/policy', $body),
        ['GET', '/api/dashboard'] => $panel->dashboard(),
        ['GET', '/api/tables'] => ['tables' => $panel->tables()],
        ['GET', '/api/records'] => $panel->records($_GET),
        ['POST', '/api/record'] => $panel->record($body),
        ['POST', '/api/record/save'] => $panel->mutateRecord($body),
        ['POST', '/api/record/delete'] => $panel->mutateRecord($body, true),
        ['GET', '/api/audit'] => $panel->audit(),
        ['POST', '/api/player/give'] => $panel->giveItem($body),
        ['GET', '/api/status'] => ['database' => $panel->database, 'gameRunning' => $panel->gameRunning(), 'port' => $panel->gamePort],
        ['GET', '/api/accounts'] => ['accounts' => $panel->accounts($query)],
        ['GET', '/api/player'] => $panel->player(Panel::number($_GET['id'] ?? null, 1, 2_147_483_647)),
        ['GET', '/api/catalog'] => $panel->catalog($query, is_string($_GET['kind'] ?? null) ? $_GET['kind'] : '',
            Panel::number($_GET['page'] ?? '1', 1, 10000)),
        ['GET', '/api/item'] => $panel->item(Panel::number($_GET['id'] ?? null, 0, 32767)),
        ['GET', '/api/options'] => ['options' => $panel->options(), 'effects' => Panel::EFFECTS],
        ['GET', '/api/shops'] => ['shops' => $panel->shops()],
        ['GET', '/api/shop/tab'] => $panel->shopTab(Panel::number($_GET['id'] ?? null, 1, 2_147_483_647)),
        ['GET', '/api/dragon-wheel'] => $panel->dragonWheel(),
        ['POST', '/api/dragon-wheel'] => $panel->dragonWheel($body),
        ['POST', '/api/lucky-round/reset-vip'] => $panel->resetVipInsurance($body,$_SESSION),
        ['GET', '/api/lucky-round'] => $panel->luckyRounds(),
        ['POST', '/api/lucky-round'] => $panel->luckyRounds($body),
        ['GET', '/api/bosses'] => $panel->bosses(),
        ['POST', '/api/bosses'] => $panel->bosses($body),
        ['POST', '/api/bosses/respawn'] => $panel->respawnBoss($body),
        ['POST', '/api/accounts/create'] => $panel->createAccount(array_merge($body, ['ip' => AdminRequest::clientIp($_SERVER, $requestContext)])),
        ['POST', '/api/accounts/edit'] => $panel->editAccount($body),
        ['POST', '/api/player/stats'] => $panel->saveStats($body),
        ['POST', '/api/player/delete'] => $panel->deletePlayer($body),
        ['POST', '/api/player/item'] => $panel->saveOwnedItem($body, false),
        ['POST', '/api/player/item/remove'] => $panel->saveOwnedItem($body, true),
        ['POST', '/api/shop/options'] => $panel->saveShopOptions($body),
        ['POST', '/api/item/options'] => $panel->saveTemplateOptions($body),
        ['POST', '/api/shop/listing'] => $panel->saveShopListing($body),
        ['POST', '/api/shop/listing/delete'] => $panel->saveShopListing($body, true),
        default => throw new PanelError('Không tìm thấy thao tác.', 404),
    };
    if ($vipReset) session_write_close();
    if ($mutation && (!$vipReset || isset($result['auditId'])) && !in_array($path, ['/api/record/save', '/api/record/delete'], true)) {
        $delivery = $result['deliveryState'] ?? '';
        try { Panel::auditEvent(['state' => isset($result['auditId']) && !in_array($delivery, ['queued','failed','unconfirmed'], true) ? 'committed' : 'legacy',
            'id' => $result['auditId'] ?? bin2hex(random_bytes(12)), 'path' => $path, 'table' => $vipReset ? 'lucky_round_player' : ($path === '/api/player/give' ? 'player' : ''),
            'operation' => $delivery === 'queued' ? 'queue-item' : ($delivery === 'failed' ? 'give-item-failed' : $path)]); }
        catch (Throwable) { $result['auditWarning'] = 'Thao tác đã thành công nhưng chưa ghi được xác nhận lịch sử.'; }
    }
    jsonResponse($result);
} catch (PanelError $e) {
    jsonResponse(['error' => $e->getMessage(), 'uncertain' => $e->uncertain], $e->status);
} catch (PDOException $e) {
    $code = (int) ($e->errorInfo[1] ?? 0);
    $message = match ($code) {
        1062 => 'Trùng khóa hoặc giá trị duy nhất. Hãy chọn ID/giá trị khác.',
        1451, 1452 => 'Bản ghi đang có liên kết hoặc thiếu bản ghi tham chiếu. Kiểm tra mục Liên kết trước khi lưu/xóa.',
        1048, 1364 => 'Thiếu trường bắt buộc. Hãy điền các cột không nhận NULL và không có mặc định.',
        1264, 1265, 1292, 1406, 3819, 4025 => 'Giá trị vượt giới hạn, sai định dạng hoặc vi phạm điều kiện của database.',
        default => 'Không thể đọc/ghi database. Kiểm tra MySQL và SRC_NRO/Config.properties.',
    };
    error_log('NRO admin database code ' . $code);
    jsonResponse(['error' => $message], in_array($code, [1062,1451,1452], true) ? 409 : 503);
} catch (Throwable $e) {
    error_log('NRO panel ' . get_class($e) . ' ' . $e->getCode() . ' at ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['error' => 'Không thể đọc hoặc ghi database. Kiểm tra MySQL và cấu hình server.'], 503);
}
