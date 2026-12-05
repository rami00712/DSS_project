<?php
namespace DSS;

/**
 * JSON response helper.
 *
 * The frontend (js/services/api.js) accepts three response envelopes:
 *   1. { "data": ... }
 *   2. { "success": true, "data": ..., "message": "OK" }
 *   3. A raw array.
 *
 * Every successful response is wrapped in shape #2. Errors return a 4xx/5xx
 * status with { "message": "...", "errors": { ... } } as documented in
 * `docs/API_INTEGRATION.md`.
 */
final class Response
{
    public static function json($data, int $status = 200, ?string $message = null): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        $payload = [
            'success' => $status >= 200 && $status < 300,
            'data'    => $data,
        ];
        if ($message !== null) {
            $payload['message'] = $message;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function error(string $message, int $status = 400, array $errors = []): void
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array_filter([
            'success' => false,
            'message' => $message,
            'errors'  => $errors ?: null,
        ], fn($v) => $v !== null), JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function noContent(): void
    {
        if (!headers_sent()) {
            http_response_code(204);
        }
        exit;
    }
}
