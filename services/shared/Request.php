<?php

class Request
{
    // empty array if there's no body
    public static function json(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);

        return is_array($data) ? $data : [];
    }

    // stops other websites making changes as the logged-in user (CSRF).
    // a form on another site can't send a JSON content type, and fetch from
    // another site would need CORS, which this app never allows
    public static function requireJsonForChanges(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            return;
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (!str_starts_with($contentType, 'application/json')) {
            Response::error('Send changes as JSON', 415);
            exit;
        }
    }
}
