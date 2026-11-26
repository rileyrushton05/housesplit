<?php

// env var settings, throws if one is missing
class Config
{
    public static function get(string $name): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            throw new RuntimeException("Missing environment variable: $name");
        }

        return $value;
    }
}
