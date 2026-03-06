<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

function paypalBaseUrl(string $mode): string
{
    return $mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
}

function httpStatusCodeFromHeaders(array $headers): int
{
    if (!$headers) {
        return 0;
    }
    if (preg_match('/^HTTP\/\S+\s+(\d{3})\b/', (string) $headers[0], $m) === 1) {
        return (int) $m[1];
    }
    return 0;
}

function httpRequest(string $method, string $url, array $headers, ?string $body = null): array
{
    $opts = [
        'method' => strtoupper($method),
        'header' => implode("\r\n", $headers),
        'ignore_errors' => true,
        'timeout' => 30,
    ];
    if ($body !== null) {
        $opts['content'] = $body;
    }
    $ctx = stream_context_create(['http' => $opts]);
    $raw = file_get_contents($url, false, $ctx);
    if ($raw === false) {
        throw new RuntimeException('PayPal no disponible');
    }
    $respHeaders = $http_response_header ?? [];
    $code = httpStatusCodeFromHeaders(is_array($respHeaders) ? $respHeaders : []);
    return ['code' => $code, 'raw' => $raw, 'headers' => $respHeaders];
}

function paypalAccessToken(string $mode, string $clientId, string $clientSecret): string
{
    $url = paypalBaseUrl($mode) . '/v1/oauth2/token';
    $auth = base64_encode($clientId . ':' . $clientSecret);
    $resp = httpRequest('POST', $url, [
        'Accept: application/json',
        'Accept-Language: en_US',
        'Content-Type: application/x-www-form-urlencoded',
        'Authorization: Basic ' . $auth,
    ], 'grant_type=client_credentials');

    $code = (int) ($resp['code'] ?? 0);
    $json = json_decode((string) ($resp['raw'] ?? ''), true);
    if ($code < 200 || $code >= 300 || !is_array($json) || !isset($json['access_token'])) {
        throw new RuntimeException('PayPal no disponible');
    }
    return (string) $json['access_token'];
}

function paypalRequest(string $mode, string $method, string $path, string $accessToken, ?array $body = null, array $extraHeaders = []): array
{
    $url = paypalBaseUrl($mode) . $path;
    $headers = array_merge([
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Bearer ' . $accessToken,
    ], $extraHeaders);
    $payload = $body !== null ? json_encode($body, JSON_UNESCAPED_SLASHES) : null;
    $resp = httpRequest($method, $url, $headers, $payload);
    $code = (int) ($resp['code'] ?? 0);
    $json = json_decode((string) ($resp['raw'] ?? ''), true);
    if (!is_array($json)) {
        $json = ['raw' => (string) ($resp['raw'] ?? '')];
    }

    return ['code' => $code, 'json' => $json];
}

function currentBaseUrl(): string
{
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';

    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $basePath = '';
    $pos = strpos($script, '/ajax/');
    if ($pos !== false) {
        $basePath = substr($script, 0, $pos);
    } elseif ($script !== '') {
        $basePath = rtrim(str_replace('\\', '/', dirname($script)), '/');
    }

    return $proto . '://' . $host . $basePath;
}
