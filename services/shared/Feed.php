<?php

// activity feed in redis
//   house:<id>:feed      list of the latest items, newest first
//   house:<id>:feed:seq  counter that goes up with each new item, for polling
class Feed
{
    private const MAX_ITEMS   = 20;
    private const TTL_SECONDS = 604800;  // a week with no activity and the feed is cleared

    public static function listKey(int $houseId): string
    {
        return "house:$houseId:feed";
    }

    public static function counterKey(int $houseId): string
    {
        return "house:$houseId:feed:seq";
    }

    // $kind is paid, undo, added, cancelled, joined or settings (used for the dot colour)
    public static function add(int $houseId, string $kind, string $text): void
    {
        $redis   = RedisClient::connect();
        $listKey = self::listKey($houseId);
        $item    = json_encode(['kind' => $kind, 'text' => $text, 'at' => date('c')]);

        // keep the newest 20
        $redis->lPush($listKey, $item);
        $redis->lTrim($listKey, 0, self::MAX_ITEMS - 1);
        $redis->incr(self::counterKey($houseId));

        $redis->expire($listKey, self::TTL_SECONDS);
        $redis->expire(self::counterKey($houseId), self::TTL_SECONDS);
    }

    // 333 becomes "$3.33"
    public static function money(int $cents): string
    {
        return '$' . number_format($cents / 100, 2);
    }
}
