<?php
declare(strict_types=1);

final class AdminRequest {
    public static function publicOrigin(string $url): string {
        if ($url === '') return '';
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || !isset($parts['host'])
            || isset($parts['user'], $parts['pass']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)
            || !preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/iD', $parts['host'])) {
            throw new InvalidArgumentException('PublicUrl cần là URL HTTPS gốc, không kèm đường dẫn hoặc tham số.');
        }
        return 'https://' . strtolower($parts['host']) . (isset($parts['port']) && $parts['port'] !== 443 ? ':' . $parts['port'] : '');
    }

    private static function lastHeader(string $value): string {
        $parts = explode(',', $value);
        return strtolower(trim((string) end($parts)));
    }

    public static function context(array $server, string $port, string $publicUrl): array {
        if (!in_array($server['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) throw new InvalidArgumentException('Panel chỉ nhận kết nối từ local hoặc tunnel local.');
        $publicOrigin = self::publicOrigin($publicUrl);
        $publicHost = $publicOrigin === '' ? '' : substr($publicOrigin, strlen('https://'));
        $host = strtolower($server['HTTP_HOST'] ?? '');
        if ($publicHost !== '' && $host === $publicHost) return ['origin' => $publicOrigin, 'secure' => true];
        if (!in_array($host, ['127.0.0.1:' . $port, 'localhost:' . $port, '[::1]:' . $port], true)) {
            throw new InvalidArgumentException('Host chưa được cho phép. Khởi chạy panel với -PublicUrl đúng link ngrok.');
        }
        $forwardedHost = self::lastHeader($server['HTTP_X_FORWARDED_HOST'] ?? '');
        if ($forwardedHost !== '') {
            $proto = self::lastHeader($server['HTTP_X_FORWARDED_PROTO'] ?? '');
            if ($publicHost === '' || $forwardedHost !== $publicHost || $proto !== 'https') throw new InvalidArgumentException('Tunnel chưa được cấu hình đúng PublicUrl/HTTPS.');
            return ['origin' => $publicOrigin, 'secure' => true];
        }
        return ['origin' => 'http://' . $host, 'secure' => false];
    }

    public static function requireOrigin(array $server, string $expected): void {
        if (($server['HTTP_ORIGIN'] ?? $expected) !== $expected || ($server['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
            throw new InvalidArgumentException('Yêu cầu khác nguồn bị từ chối.');
        }
    }

    public static function clientIp(array $server, array $context): string {
        $ip = $server['REMOTE_ADDR'] ?? '';
        if (($context['secure'] ?? false) && isset($server['HTTP_X_FORWARDED_FOR'])) {
            // ngrok appends the address it observed; a client-supplied first value is untrusted.
            $parts = explode(',', $server['HTTP_X_FORWARDED_FOR']);
            $ip = trim((string) end($parts));
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP)) throw new InvalidArgumentException('IP của yêu cầu không hợp lệ.');
        return $ip;
    }
}
