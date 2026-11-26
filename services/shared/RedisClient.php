<?php

class RedisClient
{
    public static function connect(): Redis
    {
        $redis = new Redis();

        // 2 second timeout
        $redis->connect(Config::get('REDIS_HOST'), (int) Config::get('REDIS_PORT'), 2.0);

        return $redis;
    }
}
