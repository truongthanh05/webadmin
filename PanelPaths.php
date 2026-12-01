<?php
declare(strict_types=1);

final class PanelPaths {
    public static function serverDirectory(string $panelDirectory = __DIR__): string {
        $parent = dirname($panelDirectory);
        foreach ([$parent . '/SRC_NRO', $parent . '/NRONG_source/SRC_NRO'] as $candidate) {
            if (is_file($candidate . '/Config.properties')) {
                return realpath($candidate) ?: $candidate;
            }
        }
        throw new RuntimeException('Không tìm thấy SRC_NRO/Config.properties cạnh webadmin_update hoặc trong NRONG_source.');
    }

    public static function configFile(): string {
        $override = getenv('NRO_ADMIN_CONFIG');
        $file = $override !== false && $override !== '' ? $override : self::serverDirectory() . '/Config.properties';
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Không đọc được file cấu hình database: ' . $file);
        }
        return realpath($file) ?: $file;
    }

    public static function bridgeKeyFile(): string {
        $override = getenv('NRO_GAME_ADMIN_KEYFILE');
        return $override !== false && $override !== '' ? $override : dirname(self::serverDirectory()) . '/web/.panel-key';
    }

    public static function iconDirectory(): string {
        return self::serverDirectory() . '/data/icon';
    }
}
