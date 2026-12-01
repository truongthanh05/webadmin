<?php
declare(strict_types=1);
require dirname(__DIR__) . '/PanelPaths.php';
$checks = [];
function checkPath(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks[] = $label;
}
$runtime = dirname(__DIR__) . '/.runtime';
if (!is_dir($runtime)) mkdir($runtime, 0700, true);
$root = $runtime . '/path-check-' . bin2hex(random_bytes(6));
$previous = getenv('NRO_ADMIN_CONFIG');
try {
    putenv('NRO_ADMIN_CONFIG');
    mkdir($root . '/webadmin_update',0700,true);
    mkdir($root . '/NRONG_source/SRC_NRO',0700,true);
    file_put_contents($root . '/NRONG_source/SRC_NRO/Config.properties','');
    checkPath(PanelPaths::serverDirectory($root . '/webadmin_update', $root . '/missing-deployment') === realpath($root . '/NRONG_source/SRC_NRO'),'moved panel resolves nested NRONG_source server');
    mkdir($root . '/NRONG_source/webadmin_update',0700,true);
    checkPath(PanelPaths::serverDirectory($root . '/NRONG_source/webadmin_update', $root . '/missing-deployment') === realpath($root . '/NRONG_source/SRC_NRO'),'original panel layout remains supported');
    mkdir($root . '/SRC_NRO'); file_put_contents($root . '/SRC_NRO/Config.properties','');
    checkPath(PanelPaths::serverDirectory($root . '/webadmin_update', $root . '/missing-deployment') === realpath($root . '/SRC_NRO'),'adjacent server takes priority over nested layout');
    mkdir($root . '/vps/site/NRONG_source/SRC_NRO',0700,true);
    file_put_contents($root . '/vps/site/NRONG_source/SRC_NRO/Config.properties','');
    checkPath(PanelPaths::serverDirectory($root . '/webadmin_update', $root . '/vps/site/NRONG_source/SRC_NRO') === realpath($root . '/vps/site/NRONG_source/SRC_NRO'),'VPS deployment path takes priority when present');
    putenv('NRO_ADMIN_CONFIG');
    $actual = realpath(PanelPaths::serverDirectory() . '/Config.properties');
    checkPath($actual !== false && PanelPaths::configFile() === $actual,'configuration follows resolved server');
    checkPath(realpath(PanelPaths::iconDirectory()) === realpath(dirname($actual) . '/data/icon'),'icons follow resolved server directory');
    if (!getenv('NRO_GAME_ADMIN_KEYFILE')) checkPath(realpath(PanelPaths::bridgeKeyFile()) === realpath(dirname(dirname($actual)) . '/web/.panel-key'),'bridge key follows original web directory');
    putenv('NRO_ADMIN_CONFIG=' . $root . '/SRC_NRO/Config.properties');
    checkPath(PanelPaths::configFile() === realpath($root . '/SRC_NRO/Config.properties'),'explicit configuration override preserved');
    checkPath(PanelPaths::serverDirectory() === realpath($root . '/SRC_NRO'),'explicit config also selects server directory for icons and bridge');
    checkPath(PanelPaths::iconDirectory() === realpath($root . '/SRC_NRO') . '/data/icon','icons follow explicitly selected server');
    $oldKeyOverride = getenv('NRO_GAME_ADMIN_KEYFILE');
    putenv('NRO_GAME_ADMIN_KEYFILE');
    checkPath(PanelPaths::bridgeKeyFile() === realpath($root . '/SRC_NRO') . '/.admin-bridge.key','standalone game key follows server when original web key is absent');
    mkdir($root . '/web'); file_put_contents($root . '/web/.panel-key',str_repeat('a',48));
    checkPath(PanelPaths::bridgeKeyFile() === realpath($root) . '/web/.panel-key','original game key keeps priority for legacy launcher');
    putenv($oldKeyOverride === false ? 'NRO_GAME_ADMIN_KEYFILE' : 'NRO_GAME_ADMIN_KEYFILE=' . $oldKeyOverride);
    putenv('NRO_ADMIN_CONFIG=' . $root . '/missing.properties');
    try { PanelPaths::configFile(); throw new LogicException('Missing override unexpectedly accepted'); }
    catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        checkPath(str_contains($error->getMessage(),'missing.properties'),'missing explicit configuration reports the file');
    }
    echo json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT),PHP_EOL;
} finally {
    putenv($previous === false ? 'NRO_ADMIN_CONFIG' : 'NRO_ADMIN_CONFIG=' . $previous);
    // Remove only this test's own known fixture files/directories.
    foreach (['SRC_NRO/Config.properties','NRONG_source/SRC_NRO/Config.properties','vps/site/NRONG_source/SRC_NRO/Config.properties','web/.panel-key'] as $name) if (is_file($root.'/'.$name)) unlink($root.'/'.$name);
    foreach (['vps/site/NRONG_source/SRC_NRO','vps/site/NRONG_source','vps/site','vps','NRONG_source/webadmin_update','NRONG_source/SRC_NRO','NRONG_source','SRC_NRO','webadmin_update','web',''] as $name) if (is_dir($root . ($name === '' ? '' : '/'.$name))) rmdir($root . ($name === '' ? '' : '/'.$name));
}
