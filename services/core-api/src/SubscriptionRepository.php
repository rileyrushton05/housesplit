<?php

class SubscriptionRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // transaction so there's never a subscription with no members
    public function create(
        int $houseId,
        int $ownerId,
        string $name,
        int $costCents,
        string $billingCycle,
        string $startDate,
        array $memberIds
    ): int {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO subscriptions (house_id, owner_id, name, cost_cents, billing_cycle, start_date)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([$houseId, $ownerId, $name, $costCents, $billingCycle, $startDate]);
            $subscriptionId = (int) $this->db->lastInsertId();

            $this->addMembers($subscriptionId, $memberIds);

            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }

        return $subscriptionId;
    }

    // replace the member list, in a transaction so it can't end up empty
    public function update(int $subscriptionId, string $name, int $costCents, array $memberIds): void
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'UPDATE subscriptions SET name = ?, cost_cents = ? WHERE id = ?'
            );
            $statement->execute([$name, $costCents, $subscriptionId]);

            $statement = $this->db->prepare(
                'DELETE FROM subscription_members WHERE subscription_id = ?'
            );
            $statement->execute([$subscriptionId]);

            $this->addMembers($subscriptionId, $memberIds);

            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    // keeps the history, the worker just stops making new cycles
    public function cancel(int $subscriptionId): void
    {
        $statement = $this->db->prepare('UPDATE subscriptions SET is_active = 0 WHERE id = ?');
        $statement->execute([$subscriptionId]);
    }

    // house_id check stops people touching other houses' subscriptions
    public function findInHouse(int $subscriptionId, int $houseId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, owner_id, is_active FROM subscriptions WHERE id = ? AND house_id = ?'
        );
        $statement->execute([$subscriptionId, $houseId]);

        return $statement->fetch() ?: null;
    }

    // active ones first, then alphabetical
    public function allInHouse(int $houseId): array
    {
        $statement = $this->db->prepare(
            'SELECT s.id, s.name, s.cost_cents, s.billing_cycle, s.start_date, s.is_active,
                    s.owner_id, u.nickname AS owner_nickname
             FROM subscriptions s
             JOIN users u ON u.id = s.owner_id
             WHERE s.house_id = ?
             ORDER BY s.is_active DESC, s.name'
        );
        $statement->execute([$houseId]);

        return $statement->fetchAll();
    }

    public function members(int $subscriptionId): array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.nickname
             FROM subscription_members sm
             JOIN users u ON u.id = sm.user_id
             WHERE sm.subscription_id = ?
             ORDER BY u.nickname'
        );
        $statement->execute([$subscriptionId]);

        return $statement->fetchAll();
    }

    private function addMembers(int $subscriptionId, array $memberIds): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO subscription_members (subscription_id, user_id) VALUES (?, ?)'
        );

        foreach ($memberIds as $memberId) {
            $statement->execute([$subscriptionId, $memberId]);
        }
    }
}
