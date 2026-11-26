<?php

class Health
{
    // returns [body, status]. host is the pod name so we can see which replica answered
    public static function check(string $service): array
    {
        $dbUp    = self::databaseIsUp();
        $redisUp = self::redisIsUp();
        $allUp   = $dbUp && $redisUp;

        $body = [
            'status'  => $allUp ? 'ok' : 'degraded',
            'service' => $service,
            'version' => Config::get('APP_VERSION'),
            'host'    => gethostname(),
            'db'      => $dbUp ? 'up' : 'down',
            'redis'   => $redisUp ? 'up' : 'down',
        ];

        return [$body, $allUp ? 200 : 503];
    }

    private static function databaseIsUp(): bool
    {
        try {
            Database::connect()->query('SELECT 1');
            return true;
        } catch (Throwable $error) {
            return false;
        }
    }

    private static function redisIsUp(): bool
    {
        try {
            RedisClient::connect()->ping();
            return true;
        } catch (Throwable $error) {
            return false;
        }
    }
}
