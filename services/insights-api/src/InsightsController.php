<?php

class InsightsController
{
    // flag a subscription if nobody used it for this many finished cycles
    private const UNUSED_CYCLES_BEFORE_FLAG = 2;

    // months shown on the spending chart
    private const TREND_MONTHS = 6;

    private InsightsRepository $insights;

    public function __construct(InsightsRepository $insights)
    {
        $this->insights = $insights;
    }

    // subscriptions that should get the "maybe cancel this?" flag
    public function cancelFlags(): void
    {
        $houseId = $this->requireHouseId(Session::requireUserId());
        $flagged = [];

        foreach ($this->insights->activeSubscriptionIds($houseId) as $subscriptionId) {
            if ($this->looksUnused($subscriptionId)) {
                $flagged[] = $subscriptionId;
            }
        }

        Response::json(['flagged' => $flagged]);
    }

    // balances and settle up suggestions, cached in redis (cache-aside)
    public function balances(): void
    {
        $houseId = $this->requireHouseId(Session::requireUserId());
        $redis   = RedisClient::connect();
        $key     = InsightsCache::balancesKey($houseId);

        $cached = $redis->get($key);

        if ($cached !== false) {
            $balances  = json_decode($cached, true);
            $fromCache = true;
        } else {
            $balances = $this->workOutBalances($houseId);
            $redis->setex($key, InsightsCache::TTL_SECONDS, json_encode($balances));
            $fromCache = false;
        }

        // from_cache is only there to show the cache working in the demo
        Response::json([
            'balances'    => $balances,
            'settlements' => Settlement::suggest($balances),
            'from_cache'  => $fromCache,
        ]);
    }

    // slowest payers first, cached in a redis sorted set of user id => average days
    public function shameBoard(): void
    {
        $houseId = $this->requireHouseId(Session::requireUserId());
        $redis   = RedisClient::connect();
        $key     = InsightsCache::shameKey($houseId);

        $fromCache = $redis->exists($key) > 0;

        if (!$fromCache) {
            $this->fillShameBoard($redis, $key, $houseId);
        }

        // highest first, true = include the scores
        $scores  = $redis->zRevRange($key, 0, -1, true);
        $members = array_column($this->insights->members($houseId), null, 'id');
        $board   = [];

        foreach ($scores as $userId => $averageDays) {
            $board[] = [
                'nickname'     => $members[$userId]['nickname'],
                'average_days' => round($averageDays, 1),
            ];
        }

        Response::json(['board' => $board, 'from_cache' => $fromCache]);
    }

    // this month's total and the chart come from the same numbers so they always match
    public function spending(): void
    {
        $houseId = $this->requireHouseId(Session::requireUserId());
        $months  = $this->lastMonths(self::TREND_MONTHS);
        $totals  = $this->insights->monthlyTotals($houseId, $months[0] . '-01');
        $trend   = [];

        // months with no bills get 0
        foreach ($months as $month) {
            $trend[] = ['month' => $month, 'total_cents' => (int) ($totals[$month] ?? 0)];
        }

        Response::json([
            'this_month_cents' => $trend[count($trend) - 1]['total_cents'],
            'months'           => $trend,
        ]);
    }

    // only sends the whole feed if the counter has moved since the page last checked
    public function feed(): void
    {
        $houseId = $this->requireHouseId(Session::requireUserId());
        $redis   = RedisClient::connect();

        // since = -1 on first load so the list always gets sent
        $counter = (int) $redis->get(Feed::counterKey($houseId));
        $since   = (int) ($_GET['since'] ?? -1);

        if ($counter === $since) {
            Response::json(['seq' => $counter, 'changed' => false]);
            return;
        }

        $items = [];
        foreach ($redis->lRange(Feed::listKey($houseId), 0, -1) as $item) {
            $items[] = json_decode($item, true);
        }

        Response::json(['seq' => $counter, 'changed' => true, 'items' => $items]);
    }

    // needs enough finished cycles first so new subscriptions aren't flagged
    private function looksUnused(int $subscriptionId): bool
    {
        $cycles = $this->insights->recentFinishedCycles(
            $subscriptionId, date('Y-m-d'), self::UNUSED_CYCLES_BEFORE_FLAG
        );

        if (count($cycles) < self::UNUSED_CYCLES_BEFORE_FLAG) {
            return false;
        }

        foreach ($cycles as $cycle) {
            if ($cycle['times_used'] > 0) {
                return false;
            }
        }

        return true;
    }

    // balance = owed to you - what you owe, so positive means you get money back
    private function workOutBalances(int $houseId): array
    {
        $owedTo   = $this->insights->owedToEachOwner($houseId);
        $owedBy   = $this->insights->owedByEachPerson($houseId);
        $balances = [];

        foreach ($this->insights->members($houseId) as $member) {
            $id = $member['id'];

            // SUM comes back as a string, and people with nothing owed aren't in the lists
            $balances[] = [
                'nickname'      => $member['nickname'],
                'balance_cents' => (int) ($owedTo[$id] ?? 0) - (int) ($owedBy[$id] ?? 0),
            ];
        }

        return $balances;
    }

    private function fillShameBoard(Redis $redis, string $key, int $houseId): void
    {
        foreach ($this->insights->averageDaysToPay($houseId, date('Y-m-d')) as $row) {
            $redis->zAdd($key, (float) $row['average_days'], $row['user_id']);
        }

        $redis->expire($key, InsightsCache::TTL_SECONDS);
    }

    // last $count months as YYYY-MM, oldest first. starting from the 1st stops
    // '-1 months' skipping short months
    private function lastMonths(int $count): array
    {
        $months = [];

        for ($monthsAgo = $count - 1; $monthsAgo >= 0; $monthsAgo--) {
            $months[] = (new DateTime('first day of this month'))
                ->modify("-$monthsAgo months")
                ->format('Y-m');
        }

        return $months;
    }

    // sends an error and stops if you're not in a house
    private function requireHouseId(int $userId): int
    {
        $houseId = $this->insights->houseIdFor($userId);

        if ($houseId === null) {
            Response::error('Join a house first', 409);
            exit;
        }

        return $houseId;
    }
}
