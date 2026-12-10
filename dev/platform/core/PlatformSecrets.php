<?php

class PlatformSecrets
{
    private static array $cache = [];

    public static function dir(): string
    {
        return ENGINE_PROJECT_ROOT . '/dev/dependencies/secrets';
    }

    private static function file(): string
    {
        return self::dir() . '/ai.json';
    }

    private static function store(): array
    {
        $data = is_file(self::file()) ? json_decode((string) file_get_contents(self::file()), true) : null;
        return is_array($data) ? $data : [];
    }

    private static function save(array $store): bool
    {
        if (!is_dir(self::dir())) mkdir(self::dir(), 0700, true);
        if (!is_file(self::dir() . '/.gitignore')) file_put_contents(self::dir() . '/.gitignore', "*\n");
        return file_put_contents(self::file(), json_encode($store, JSON_PRETTY_PRINT) . "\n", LOCK_EX) !== false;
    }

    public static function has(string $name): bool
    {
        return isset(self::store()[$name]);
    }

    public static function method(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'Windows DPAPI (your Windows account)' : 'AES-256 with a local key file';
    }

    public static function set(string $name, string $value): bool
    {
        $store = self::store();
        if (trim($value) === '') {
            unset($store[$name], self::$cache[$name]);
            return self::save($store);
        }
        $encrypted = self::encrypt(trim($value));
        if ($encrypted === '') return false;
        $store[$name] = $encrypted;
        self::$cache[$name] = trim($value);
        return self::save($store);
    }

    public static function get(string $name): string
    {
        if (isset(self::$cache[$name])) return self::$cache[$name];
        $value = self::store()[$name] ?? '';
        return self::$cache[$name] = $value === '' ? '' : self::decrypt((string) $value);
    }

    private static function encrypt(string $plain): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $r = PlatformProcess::run(['powershell', '-NoProfile', '-NonInteractive', '-Command', '$in = [Console]::In.ReadToEnd(); ConvertTo-SecureString -String $in -AsPlainText -Force | ConvertFrom-SecureString'], $plain, 30);
            $out = trim($r['stdout']);
            return $out !== '' ? 'dpapi:' . $out : '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $cipher === false ? '' : 'aes:' . base64_encode($iv . $tag . $cipher);
    }

    private static function decrypt(string $value): string
    {
        if (str_starts_with($value, 'dpapi:')) {
            if (PHP_OS_FAMILY !== 'Windows') return '';
            $r = PlatformProcess::run(['powershell', '-NoProfile', '-NonInteractive', '-Command', '$in = [Console]::In.ReadToEnd().Trim(); $s = ConvertTo-SecureString $in; [Runtime.InteropServices.Marshal]::PtrToStringBSTR([Runtime.InteropServices.Marshal]::SecureStringToBSTR($s))'], substr($value, 6), 30);
            return trim($r['stdout']);
        }
        if (str_starts_with($value, 'aes:')) {
            $raw = base64_decode(substr($value, 4));
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
            return $plain === false ? '' : $plain;
        }
        return '';
    }

    private static function key(): string
    {
        $file = self::dir() . '/.key';
        if (!is_file($file)) {
            if (!is_dir(self::dir())) mkdir(self::dir(), 0700, true);
            file_put_contents($file, base64_encode(random_bytes(32)));
            @chmod($file, 0600);
        }
        return base64_decode((string) file_get_contents($file));
    }
}
