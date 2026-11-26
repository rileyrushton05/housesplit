<?php

// job queue from core-api to the worker (LPUSH here, BRPOP in the worker)
class Queue
{
    public const RECALC = 'queue:recalc';

    public static function pushRecalc(string $job): void
    {
        RedisClient::connect()->lPush(self::RECALC, $job);
    }
}
