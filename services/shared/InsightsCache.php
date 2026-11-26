<?php

// cache keys used by insights-api, core-api and the worker delete them when payments change
class InsightsCache
{
    // 5 minutes
    public const TTL_SECONDS = 300;

    public static function balancesKey(int $houseId): string
    {
        return "house:$houseId:balances";
    }

    public static function shameKey(int $houseId): string
    {
        return "house:$houseId:shame";
    }

    // call after anything that changes what people owe
    public static function forget(int $houseId): void
    {
        RedisClient::connect()->del(self::balancesKey($houseId), self::shameKey($houseId));
    }
}
