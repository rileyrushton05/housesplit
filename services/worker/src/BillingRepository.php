<?php

class BillingRepository
{
    // mariadb duplicate key error
    private const DUPLICATE_KEY_ERROR = 1062;

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function activeSubscriptions(): array
    {
        $statement = $this->db->query(
            'SELECT id, house_id, owner_id, cost_cents, billing_cycle, start_date
             FROM subscriptions
             WHERE is_active = 1'
        );

        return $statement->fetchAll();
    }

    public function cycleCount(int $subscriptionId): int
    {
        $statement = $this->db->prepare(
            'SELECT COUNT(*) FROM billing_cycles WHERE subscription_id = ?'
        );
        $statement->execute([$subscriptionId]);

        return (int) $statement->fetchColumn();
    }

    // done in sql because DATE_ADD gives 31 Jan + 1 month = 28 Feb (php gives 3 March).
    // counting from the start date each time means it goes back to the 31st in March
    public function billDate(array $subscription, int $cycleNumber): string
    {
        if ($subscription['billing_cycle'] === 'weekly') {
            $sql    = 'SELECT DATE_ADD(?, INTERVAL ? DAY)';
            $amount = 7 * $cycleNumber;
        } elseif ($subscription['billing_cycle'] === 'monthly') {
            $sql    = 'SELECT DATE_ADD(?, INTERVAL ? MONTH)';
            $amount = $cycleNumber;
        } else {
            $sql    = 'SELECT DATE_ADD(?, INTERVAL ? MONTH)';
            $amount = 12 * $cycleNumber;
        }

        $statement = $this->db->prepare($sql);
        $statement->execute([$subscription['start_date'], $amount]);

        return $statement->fetchColumn();
    }

    // cycle + a payment for each non-owner in one transaction.
    // returns false if another worker already made it
    public function createCycle(
        array $subscription,
        string $periodStart,
        string $periodEnd,
        string $dueDate
    ): bool {
        $memberIds = $this->memberIds($subscription['id']);

        // same split as core-api, owner covers the leftover cents
        $shareCents = intdiv($subscription['cost_cents'], count($memberIds));

        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO billing_cycles (subscription_id, period_start, period_end, due_date, cost_cents)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $subscription['id'], $periodStart, $periodEnd, $dueDate, $subscription['cost_cents'],
            ]);
            $cycleId = (int) $this->db->lastInsertId();

            $statement = $this->db->prepare(
                'INSERT INTO payments (cycle_id, user_id, amount_cents) VALUES (?, ?, ?)'
            );

            foreach ($memberIds as $memberId) {
                if ($memberId !== $subscription['owner_id']) {
                    $statement->execute([$cycleId, $memberId, $shareCents]);
                }
            }

            $this->db->commit();
        } catch (PDOException $error) {
            $this->db->rollBack();

            // unique key stopped a second worker making the same cycle
            if ($error->errorInfo[1] === self::DUPLICATE_KEY_ERROR) {
                return false;
            }

            throw $error;
        }

        return true;
    }

    // returns how many became overdue
    public function markOverdue(string $today): int
    {
        $statement = $this->db->prepare(
            "UPDATE payments
             SET status = 'overdue'
             WHERE status = 'unpaid'
               AND cycle_id IN (SELECT id FROM billing_cycles WHERE due_date < ?)"
        );
        $statement->execute([$today]);

        return $statement->rowCount();
    }

    private function memberIds(int $subscriptionId): array
    {
        $statement = $this->db->prepare(
            'SELECT user_id FROM subscription_members WHERE subscription_id = ?'
        );
        $statement->execute([$subscriptionId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }
}
