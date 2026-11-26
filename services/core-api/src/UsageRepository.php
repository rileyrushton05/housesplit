<?php

// a row in usage_marks = that person used it that cycle
class UsageRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // house_id check stops marking cycles in other houses
    public function findCycleInHouse(int $cycleId, int $houseId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT c.id, c.subscription_id
             FROM billing_cycles c
             JOIN subscriptions s ON s.id = c.subscription_id
             WHERE c.id = ? AND s.house_id = ?'
        );
        $statement->execute([$cycleId, $houseId]);

        return $statement->fetch() ?: null;
    }

    public function isOnSubscription(int $subscriptionId, int $userId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM subscription_members WHERE subscription_id = ? AND user_id = ?'
        );
        $statement->execute([$subscriptionId, $userId]);

        return $statement->fetch() !== false;
    }

    public function isMarked(int $cycleId, int $userId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM usage_marks WHERE cycle_id = ? AND user_id = ?'
        );
        $statement->execute([$cycleId, $userId]);

        return $statement->fetch() !== false;
    }

    // IGNORE so a double click doesn't cause a duplicate key error
    public function mark(int $cycleId, int $userId): void
    {
        $statement = $this->db->prepare(
            'INSERT IGNORE INTO usage_marks (cycle_id, user_id) VALUES (?, ?)'
        );
        $statement->execute([$cycleId, $userId]);
    }

    public function unmark(int $cycleId, int $userId): void
    {
        $statement = $this->db->prepare(
            'DELETE FROM usage_marks WHERE cycle_id = ? AND user_id = ?'
        );
        $statement->execute([$cycleId, $userId]);
    }

    // cycles are only made once the bill date arrives, so the newest is the current one
    public function latestCycleId(int $subscriptionId): ?int
    {
        $statement = $this->db->prepare(
            'SELECT id FROM billing_cycles
             WHERE subscription_id = ?
             ORDER BY period_start DESC
             LIMIT 1'
        );
        $statement->execute([$subscriptionId]);
        $cycleId = $statement->fetchColumn();

        return $cycleId === false ? null : (int) $cycleId;
    }

    public function usedBy(int $cycleId): array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.nickname
             FROM usage_marks um
             JOIN users u ON u.id = um.user_id
             WHERE um.cycle_id = ?
             ORDER BY u.nickname'
        );
        $statement->execute([$cycleId]);

        return $statement->fetchAll();
    }

    // for the history panel
    public function marksForSubscription(int $subscriptionId): array
    {
        $statement = $this->db->prepare(
            'SELECT um.cycle_id, u.id, u.nickname
             FROM usage_marks um
             JOIN billing_cycles c ON c.id = um.cycle_id
             JOIN users u ON u.id = um.user_id
             WHERE c.subscription_id = ?
             ORDER BY u.nickname'
        );
        $statement->execute([$subscriptionId]);

        return $statement->fetchAll();
    }
}
