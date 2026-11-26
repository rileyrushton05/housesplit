<?php

class Response
{
    public static function json(array $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($body);
    }

    public static function error(string $message, int $status): void
    {
        self::json(['error' => $message], $status);
    }
}
