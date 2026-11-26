<?php

// insights-api only reads, core-api and the worker do the writes
class InsightsRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // null if they aren't in a house
    public function houseIdFor(int $userId): ?int
    {
        $statement = $this->db->prepare('SELECT house_id FROM house_members WHERE user_id = ?');
        $statement->execute([$userId]);
        $houseId = $statement->fetchColumn();

        return $houseId === false ? null : (int) $houseId;
    }

    public function activeSubscriptionIds(int $houseId): array
    {
        $statement = $this->db->prepare(
            'SELECT id FROM subscriptions WHERE house_id = ? AND is_active = 1'
        );
        $statement->execute([$houseId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    // newest finished cycles with how many people used each one (LEFT JOIN so unused ones count as 0)
    public function recentFinishedCycles(int $subscriptionId, string $today, int $howMany): array
    {
        $statement = $this->db->prepare(
            'SELECT c.id, COUNT(um.user_id) AS times_used
             FROM billing_cycles c
             LEFT JOIN usage_marks um ON um.cycle_id = c.id
             WHERE c.subscription_id = ? AND c.period_end < ?
             GROUP BY c.id
             ORDER BY c.period_start DESC
             LIMIT ?'
        );

        // LIMIT has to be bound as an int
        $statement->bindValue(1, $subscriptionId, PDO::PARAM_INT);
        $statement->bindValue(2, $today);
        $statement->bindValue(3, $howMany, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    // unpaid shares owed to each owner, [user id => cents]
    public function owedToEachOwner(int $houseId): array
    {
        $statement = $this->db->prepare(
            "SELECT s.owner_id, SUM(p.amount_cents)
             FROM payments p
             JOIN billing_cycles c ON c.id = p.cycle_id
             JOIN subscriptions s ON s.id = c.subscription_id
             WHERE s.house_id = ? AND p.status <> 'paid'
             GROUP BY s.owner_id"
        );
        $statement->execute([$houseId]);

        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    // unpaid shares each person owes, [user id => cents]
    public function owedByEachPerson(int $houseId): array
    {
        $statement = $this->db->prepare(
            "SELECT p.user_id, SUM(p.amount_cents)
             FROM payments p
             JOIN billing_cycles c ON c.id = p.cycle_id
             JOIN subscriptions s ON s.id = c.subscription_id
             WHERE s.house_id = ? AND p.status <> 'paid'
             GROUP BY p.user_id"
        );
        $statement->execute([$houseId]);

        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    // average days from bill to paying, unpaid bills count up to today
    public function averageDaysToPay(int $houseId, string $today): array
    {
        $statement = $this->db->prepare(
            'SELECT p.user_id,
                    AVG(DATEDIFF(COALESCE(DATE(p.paid_at), ?), c.period_start)) AS average_days
             FROM payments p
             JOIN billing_cycles c ON c.id = p.cycle_id
             JOIN subscriptions s ON s.id = c.subscription_id
             WHERE s.house_id = ?
             GROUP BY p.user_id'
        );
        $statement->execute([$today, $houseId]);

        return $statement->fetchAll();
    }

    public function members(int $houseId): array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.nickname
             FROM house_members hm
             JOIN users u ON u.id = hm.user_id
             WHERE hm.house_id = ?
             ORDER BY u.nickname'
        );
        $statement->execute([$houseId]);

        return $statement->fetchAll();
    }

    // total billed per month from $fromDate, e.g. '2026-10' => 3499
    public function monthlyTotals(int $houseId, string $fromDate): array
    {
        $statement = $this->db->prepare(
            "SELECT DATE_FORMAT(c.period_start, '%Y-%m') AS month, SUM(c.cost_cents) AS total_cents
             FROM billing_cycles c
             JOIN subscriptions s ON s.id = c.subscription_id
             WHERE s.house_id = ? AND c.period_start >= ?
             GROUP BY month"
        );
        $statement->execute([$houseId, $fromDate]);

        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
