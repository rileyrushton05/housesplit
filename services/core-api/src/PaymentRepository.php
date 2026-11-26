<?php

// the worker creates payment rows, core-api only changes their status
class PaymentRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // oldest bill first
    public function owedBy(int $userId): array
    {
        $statement = $this->db->prepare(
            "SELECT p.id, p.amount_cents, p.status, c.period_start, c.due_date,
                    s.name AS subscription_name, u.nickname
             FROM payments p
             JOIN billing_cycles c ON c.id = p.cycle_id
             JOIN subscriptions s ON s.id = c.subscription_id
             JOIN users u ON u.id = s.owner_id
             WHERE p.user_id = ? AND p.status <> 'paid'
             ORDER BY c.period_start, s.name"
        );
        $statement->execute([$userId]);

        return $statement->fetchAll();
    }

    public function owedTo(int $userId): array
    {
        $statement = $this->db->prepare(
            "SELECT p.id, p.amount_cents, p.status, c.period_start, c.due_date,
                    s.name AS subscription_name, u.nickname
             FROM payments p
             JOIN billing_cycles c ON c.id = p.cycle_id
             JOIN subscriptions s ON s.id = c.subscription_id
             JOIN users u ON u.id = p.user_id
             WHERE s.owner_id = ? AND p.status <> 'paid'
             ORDER BY c.period_start, s.name"
        );
        $statement->execute([$userId]);

        return $statement->fetchAll();
    }

    // house_id check stops people changing payments in other houses
    public function findInHouse(int $paymentId, int $houseId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT p.id, p.user_id, p.status, p.amount_cents, c.due_date, s.owner_id,
                    s.name AS subscription_name,
                    payer.nickname AS payer_nickname, owner.nickname AS owner_nickname
             FROM payments p
             JOIN billing_cycles c ON c.id = p.cycle_id
             JOIN subscriptions s ON s.id = c.subscription_id
             JOIN users payer ON payer.id = p.user_id
             JOIN users owner ON owner.id = s.owner_id
             WHERE p.id = ? AND s.house_id = ?'
        );
        $statement->execute([$paymentId, $houseId]);

        return $statement->fetch() ?: null;
    }

    // paid_at comes from php so it uses APP_TIMEZONE
    public function markPaid(int $paymentId, string $paidAt): void
    {
        $statement = $this->db->prepare(
            "UPDATE payments SET status = 'paid', paid_at = ? WHERE id = ?"
        );
        $statement->execute([$paidAt, $paymentId]);
    }

    // paid_at has to be cleared too (CHECK constraint)
    public function markNotPaid(int $paymentId, string $status): void
    {
        $statement = $this->db->prepare(
            'UPDATE payments SET status = ?, paid_at = NULL WHERE id = ?'
        );
        $statement->execute([$status, $paymentId]);
    }

    // newest cycle first, the controller groups them by cycle
    public function history(int $subscriptionId): array
    {
        $statement = $this->db->prepare(
            'SELECT c.id AS cycle_id, c.period_start, c.period_end, c.due_date, c.cost_cents,
                    p.id, p.user_id, p.amount_cents, p.status, p.paid_at, u.nickname
             FROM billing_cycles c
             JOIN payments p ON p.cycle_id = c.id
             JOIN users u ON u.id = p.user_id
             WHERE c.subscription_id = ?
             ORDER BY c.period_start DESC, u.nickname'
        );
        $statement->execute([$subscriptionId]);

        return $statement->fetchAll();
    }
}
