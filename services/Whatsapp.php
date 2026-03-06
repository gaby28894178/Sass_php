<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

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
        throw new RuntimeException('WhatsApp no disponible');
    }
    $respHeaders = $http_response_header ?? [];
    $code = httpStatusCodeFromHeaders(is_array($respHeaders) ? $respHeaders : []);
    return ['code' => $code, 'raw' => $raw];
}

function whatsappSendText(string $token, string $phoneNumberId, string $to, string $text): void
{
    $url = 'https://graph.facebook.com/v20.0/' . rawurlencode($phoneNumberId) . '/messages';
    $body = [
        'messaging_product' => 'whatsapp',
        'to' => $to,
        'type' => 'text',
        'text' => ['body' => $text],
    ];

    $resp = httpRequest('POST', $url, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json',
    ], json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $code = (int) ($resp['code'] ?? 0);
    if ($code < 200 || $code >= 300) {
        throw new RuntimeException('WhatsApp no disponible');
    }
}
