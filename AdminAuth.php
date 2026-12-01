<?php
declare(strict_types=1);

final class AdminAuth {
    public const LEASE_SECONDS = 180;
    public const SESSION_SECONDS = 43200;

    public static function directory(): string {
        return getenv('NRO_ADMIN_RUNTIME') ?: __DIR__ . '/.runtime';
    }

    public static function files(): array {
        $folder = getenv('NRO_ADMIN_KEY_DIR') ?: __DIR__;
        return [$folder . '/.panel-key-1', $folder . '/.panel-key-2'];
    }

    private static function keys(): array {
        $keys = array_map(static fn(string $file): string => trim((string) @file_get_contents($file)), self::files());
        if (!preg_match('/^[0-9a-f]{48}$/D', $keys[0]) || !preg_match('/^[0-9a-f]{48}$/D', $keys[1]) || hash_equals($keys[0], $keys[1])) return [];
        return $keys;
    }

    public static function identity(mixed $guess): ?array {
        if (!is_string($guess)) return null;
        foreach (self::keys() as $index => $key) {
            if (hash_equals($key, trim($guess))) return ['user' => $index + 1, 'fingerprint' => hash('sha256', $key)];
        }
        return null;
    }

    private static function locked(callable $callback): mixed {
        $folder = self::directory();
        if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) throw new RuntimeException('Cannot create auth runtime directory.');
        $file = fopen($folder . '/key-leases.json', 'c+');
        if ($file === false) throw new RuntimeException('Cannot open key leases.');
        try {
            if (!flock($file, LOCK_EX)) throw new RuntimeException('Cannot lock key leases.');
            $raw = stream_get_contents($file);
            $leases = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($leases)) throw new RuntimeException('Invalid key lease data.');
            $result = $callback($leases);
            $encoded = json_encode($leases, JSON_THROW_ON_ERROR);
            rewind($file);
            if (!ftruncate($file, 0) || fwrite($file, $encoded) !== strlen($encoded) || !fflush($file)) throw new RuntimeException('Cannot save key leases.');
            return $result;
        } finally { flock($file, LOCK_UN); fclose($file); }
    }

    public static function claim(array $identity, string $owner): bool {
        return self::locked(static function (array &$leases) use ($identity, $owner): bool {
            $slot = (string) $identity['user'];
            $lease = $leases[$slot] ?? null;
            if (is_array($lease) && ($lease['expires'] ?? 0) > time()
                && ($lease['fingerprint'] ?? '') === $identity['fingerprint'] && ($lease['owner'] ?? '') !== $owner) return false;
            $leases[$slot] = ['owner' => $owner, 'fingerprint' => $identity['fingerprint'], 'expires' => time() + self::LEASE_SECONDS];
            return true;
        });
    }

    public static function validate(array $session): bool {
        $slot = $session['admin_user'] ?? 0;
        $keys = self::keys();
        if (!in_array($slot, [1, 2], true) || !$keys || empty($session['lease_owner']) || ($session['expires'] ?? 0) <= time()) return false;
        $fingerprint = hash('sha256', $keys[$slot - 1]);
        if (!hash_equals($fingerprint, (string) ($session['key_fingerprint'] ?? ''))) return false;
        return self::locked(static function (array &$leases) use ($slot, $session, $fingerprint): bool {
            $lease = $leases[(string) $slot] ?? null;
            if (!is_array($lease) || ($lease['expires'] ?? 0) <= time() || ($lease['owner'] ?? '') !== $session['lease_owner'] || ($lease['fingerprint'] ?? '') !== $fingerprint) return false;
            $leases[(string) $slot]['expires'] = time() + self::LEASE_SECONDS;
            return true;
        });
    }

    public static function release(array $session): void {
        self::locked(static function (array &$leases) use ($session): void {
            $slot = (string) ($session['admin_user'] ?? '');
            if (($leases[$slot]['owner'] ?? null) === ($session['lease_owner'] ?? false)) unset($leases[$slot]);
        });
    }
}
