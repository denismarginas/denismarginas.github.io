<?php

class PlatformHttp
{
    public static function json(string $method, string $url, array $headers = [], $body = null, int $timeout = 120): array
    {
        if (!function_exists('curl_init')) return ['status' => 0, 'data' => null, 'raw' => '', 'error' => 'The PHP curl extension is not enabled.'];
        $ch = curl_init($url);
        $list = ['Accept: application/json'];
        foreach ($headers as $k => $v) $list[] = $k . ': ' . $v;
        if ($body !== null) $list[] = 'Content-Type: application/json';
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $list,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        self::certificates($ch);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $raw = curl_exec($ch);
        $error = $raw === false ? curl_error($ch) : '';
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($error === '' && ($status < 200 || $status >= 300)) {
            $message = is_array($data) ? ($data['error']['message'] ?? $data['error']['type'] ?? $data['message'] ?? (is_string($data['error'] ?? null) ? $data['error'] : '')) : '';
            $error = 'HTTP ' . $status . ($message !== '' ? ': ' . $message : ($raw ? ': ' . mb_substr(strip_tags((string) $raw), 0, 300) : ''));
        }
        return ['status' => $status, 'data' => $data, 'raw' => is_string($raw) ? $raw : '', 'error' => $error];
    }

    public static function get(string $url, array $headers = [], int $timeout = 30, int $max = 5000000): array
    {
        if (!function_exists('curl_init')) return ['status' => 0, 'body' => '', 'url' => $url, 'type' => '', 'error' => 'The PHP curl extension is not enabled.'];
        $ch = curl_init($url);
        $list = [];
        foreach ($headers as $k => $v) $list[] = $k . ': ' . $v;
        $body = '';
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 6,
            CURLOPT_HTTPHEADER => $list,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => static function ($ch, $chunk) use (&$body, $max) {
                $body .= $chunk;
                return strlen($body) > $max ? 0 : strlen($chunk);
            },
        ]);
        self::certificates($ch);
        $ok = curl_exec($ch);
        $error = $ok === false && strlen($body) <= $max ? curl_error($ch) : '';
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($error === '' && ($status < 200 || $status >= 300)) $error = 'HTTP ' . $status;
        return ['status' => $status, 'body' => $body, 'url' => $final ?: $url, 'type' => $type, 'error' => $error];
    }

    private static function certificates($ch): void
    {
        $bundle = ENGINE_PROJECT_ROOT . '/dev/dependencies/cacert.pem';
        if (is_file($bundle)) {
            curl_setopt($ch, CURLOPT_CAINFO, $bundle);
            return;
        }
        if ((string) ini_get('curl.cainfo') === '' && (string) ini_get('openssl.cafile') === '' && defined('CURLSSLOPT_NATIVE_CA')) {
            curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
        }
    }
}
