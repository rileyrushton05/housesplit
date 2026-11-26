<?php

class Request
{
    // empty array if there's no body
    public static function json(): array
    {
        $data = json_decode(file_get_contents('php://input'), true);

        return is_array($data) ? $data : [];
    }
}
