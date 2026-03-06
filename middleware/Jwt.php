<?php

declare(strict_types=1);

function base64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function base64UrlDecode(string $data): string
{
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat('=', 4 - $remainder);
    }
    return base64_decode(strtr($data, '-_', '+/')) ?: '';
}

function jwtEncode(array $payload, string $secret): string
{
    $header = ['typ' => 'JWT', 'alg' => 'HS256'];
    $headerB64 = base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES));
    $payloadB64 = base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES));
    $signature = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $secret, true);
    $signatureB64 = base64UrlEncode($signature);
    return "{$headerB64}.{$payloadB64}.{$signatureB64}";
}

function jwtDecode(string $jwt, string $secret): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) {
        throw new RuntimeException('Invalid token');
    }

    [$headerB64, $payloadB64, $sigB64] = $parts;
    $headerJson = base64UrlDecode($headerB64);
    $payloadJson = base64UrlDecode($payloadB64);

    $header = json_decode($headerJson, true);
    $payload = json_decode($payloadJson, true);

    if (!is_array($header) || ($header['alg'] ?? null) !== 'HS256') {
        throw new RuntimeException('Invalid token');
    }
    if (!is_array($payload)) {
        throw new RuntimeException('Invalid token');
    }

    $expected = hash_hmac('sha256', "{$headerB64}.{$payloadB64}", $secret, true);
    $actual = base64UrlDecode($sigB64);
    if (!hash_equals($expected, $actual)) {
        throw new RuntimeException('Invalid token');
    }

    $exp = $payload['exp'] ?? null;
    if (!is_int($exp) && !is_float($exp) && !is_string($exp)) {
        return $payload;
    }
    $expTs = (int) $exp;
    if ($expTs > 0 && time() >= $expTs) {
        throw new RuntimeException('Token expired');
    }

    return $payload;
}

