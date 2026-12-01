<?php
declare(strict_types=1);

final class PanelPaths {
    public static function serverDirectory(string $panelDirectory = __DIR__, string $deploymentDirectory = 'C:/NROServer/site/NRONG_source/SRC_NRO'): string {
        $override = getenv('NRO_ADMIN_CONFIG');
        if ($override !== false && $override !== '') {
            if (!is_file($override) || !is_readable($override)) throw new RuntimeException('Không đọc được file cấu hình database: ' . $override);
            return dirname(realpath($override) ?: $override);
        }
        $parent = dirname($panelDirectory);
        $candidates = [$deploymentDirectory, $parent . '/SRC_NRO', $parent . '/NRONG_source/SRC_NRO', $parent . '/site/NRONG_source/SRC_NRO'];
        foreach ($candidates as $candidate) {
            if (is_file($candidate . '/Config.properties')) {
                return realpath($candidate) ?: $candidate;
            }
        }
        throw new RuntimeException('Không tìm thấy Config.properties. Đã kiểm tra: ' . implode('; ', array_map(static fn(string $dir): string => $dir . '/Config.properties', $candidates)) . '. Có thể chọn file bằng run.ps1 -ConfigFile <đường dẫn đầy đủ>.');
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
        if ($override !== false && $override !== '') return $override;
        $server = self::serverDirectory();
        $legacy = dirname($server) . '/web/.panel-key';
        return is_file($legacy) ? $legacy : $server . '/.admin-bridge.key';
    }

    public static function iconDirectory(): string {
        return self::serverDirectory() . '/data/icon';
    }
}
