<?php

require_once __DIR__ . '/../lib/customerSession.php';

function apiRequestBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $body = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
        throw createHttpError(400, 'Nội dung yêu cầu không hợp lệ.');
    }

    return $body;
}

function apiJsonResponse(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function apiErrorResponse(Throwable $error, ?int $status = null): void
{
    $payload = ['error' => $error->getMessage()];
    if ($error instanceof CustomerHttpException && $error->errorCode) {
        $payload['code'] = $error->errorCode;
    }
    apiJsonResponse($status ?? statusFor($error), $payload);
}

function apiMethodNotAllowed(string $allowed): void
{
    header('Allow: ' . $allowed);
    apiJsonResponse(405, ['error' => 'Method Not Allowed']);
}
