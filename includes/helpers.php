<?php
// includes/helpers.php — Shared PHP Utility Helpers

function is_json_body(): bool
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    return stripos($contentType, 'application/json') !== false;
}

function is_api_request(): bool
{
    return is_json_body() || (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
}

function read_json_input(): array
{
    $decoded = json_decode(file_get_contents('php://input') ?: '', true);
    return is_array($decoded) ? $decoded : [];
}

function send_json(array $payload, int $statusCode = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

function format_ticket_code(int $ticketId): string
{
    return 'INC-' . str_pad((string)$ticketId, 4, '0', STR_PAD_LEFT);
}

function badge_slug(string $value): string
{
    return strtolower(str_replace(' ', '-', $value));
}

function validate_password_strength(string $password): ?string
{
    if (strlen($password) < 8 || strlen($password) > 12) {
        return 'Password must be 8–12 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must contain at least one uppercase letter (A–Z).';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must contain at least one lowercase letter (a–z).';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must contain at least one number (0–9).';
    }
    if (!preg_match('/[\W_]/', $password)) {
        return 'Password must contain at least one special character (e.g. @, #, $, !).';
    }
    return null;
}
