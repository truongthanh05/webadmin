<?php
declare(strict_types=1);
require dirname(__DIR__) . '/AdminWorkbench.php';
require dirname(__DIR__) . '/Panel.php';
$panel = new Panel(new PDO('sqlite::memory:'), 'bridge_diagnostics', 14449);
$expected = $argv[1];
try {
    $result = $panel->operations('mobs');
    if ($expected !== 'success' || !isset($result['maps'])) throw new RuntimeException('Unexpected result.');
} catch (PanelError $error) {
    $labels = ['missing' => 'Chưa đọc được khóa', 'invalid' => 'khóa API nội bộ không hợp lệ',
        'unreachable' => 'Không kết nối được API', 'old' => 'API đang chạy chưa có chức năng mới',
        'auth' => 'API game từ chối xác thực', 'server' => 'fixture failure'];
    if (!isset($labels[$expected]) || !str_contains($error->getMessage(),$labels[$expected])) throw new RuntimeException('Wrong diagnostic for '.$expected.': '.$error->getMessage());
}
echo 'bridge diagnostic: ' . $expected . ' passed',PHP_EOL;
