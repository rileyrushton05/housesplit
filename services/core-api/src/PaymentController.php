<?php

class PaymentController
{
    private PaymentRepository $payments;
    private SubscriptionRepository $subscriptions;
    private HouseRepository $houses;
    private UsageRepository $usage;

    public function __construct(
        PaymentRepository $payments,
        SubscriptionRepository $subscriptions,
        HouseRepository $houses,
        UsageRepository $usage
    ) {
        $this->payments = $payments;
        $this->subscriptions = $subscriptions;
        $this->houses = $houses;
        $this->usage = $usage;
    }

    // what you owe and what you're owed
    public function summary(): void
    {
        $userId = Session::requireUserId();
        HouseAccess::requireHouseId($this->houses, $userId);

        Response::json([
            'you_owe'     => $this->payments->owedBy($userId),
            'owed_to_you' => $this->payments->owedTo($userId),
        ]);
    }

    public function markPaid(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);
        $payment = $this->requireChangeablePayment($houseId, $userId);

        if ($payment['status'] === 'paid') {
            Response::error('That is already marked as paid', 409);
            return;
        }

        $this->payments->markPaid($payment['id'], date('Y-m-d H:i:s'));
        InsightsCache::forget($houseId);

        // e.g. "Sam paid Riley $3.33 for Netflix"
        Feed::add($houseId, 'paid', sprintf(
            '%s paid %s %s for %s',
            $payment['payer_nickname'],
            $payment['owner_nickname'],
            Feed::money($payment['amount_cents']),
            $payment['subscription_name']
        ));

        Response::json(['ok' => true]);
    }

    // for mis-taps, goes back to overdue if it's past the due date, otherwise unpaid
    public function undoPaid(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);
        $payment = $this->requireChangeablePayment($houseId, $userId);

        if ($payment['status'] !== 'paid') {
            Response::error('That has not been marked as paid', 409);
            return;
        }

        $status = $payment['due_date'] < date('Y-m-d') ? 'overdue' : 'unpaid';

        $this->payments->markNotPaid($payment['id'], $status);
        InsightsCache::forget($houseId);

        // e.g. "Riley undid Sam's $3.33 payment for Netflix"
        $whose = $userId === $payment['user_id'] ? 'their' : $payment['payer_nickname'] . "'s";

        Feed::add($houseId, 'undo', sprintf(
            '%s undid %s %s payment for %s',
            Session::nickname(),
            $whose,
            Feed::money($payment['amount_cents']),
            $payment['subscription_name']
        ));

        Response::json(['ok' => true]);
    }

    // every cycle of one subscription and who has paid
    public function history(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);

        $subscriptionId = (int) ($_GET['subscription_id'] ?? 0);
        $subscription   = $this->subscriptions->findInHouse($subscriptionId, $houseId);

        if ($subscription === null) {
            Response::error('Subscription not found', 404);
            return;
        }

        $rows   = $this->payments->history($subscriptionId);
        $cycles = $this->groupByCycle($rows, $subscription['owner_id'], $userId);
        $cycles = $this->addUsage($cycles, $subscriptionId, $userId);

        Response::json([
            'cycles'        => array_values($cycles),
            'can_mark_used' => $this->usage->isOnSubscription($subscriptionId, $userId),
        ]);
    }

    // group the payment rows by cycle, keyed by cycle id (history() turns it back into a list)
    private function groupByCycle(array $rows, int $ownerId, int $userId): array
    {
        $cycles = [];

        foreach ($rows as $row) {
            $cycleId = $row['cycle_id'];

            if (!isset($cycles[$cycleId])) {
                $cycles[$cycleId] = [
                    'id'           => $cycleId,
                    'period_start' => $row['period_start'],
                    'period_end'   => $row['period_end'],
                    'due_date'     => $row['due_date'],
                    'cost_cents'   => $row['cost_cents'],
                    'payments'     => [],
                    'used_by'      => [],
                    'used_by_me'   => false,
                ];
            }

            $cycles[$cycleId]['payments'][] = [
                'id'           => $row['id'],
                'nickname'     => $row['nickname'],
                'amount_cents' => $row['amount_cents'],
                'status'       => $row['status'],
                'paid_at'      => $row['paid_at'],
                'can_change'   => $userId === $row['user_id'] || $userId === $ownerId,
            ];
        }

        return $cycles;
    }

    // add each "I used this" mark to its cycle
    private function addUsage(array $cycles, int $subscriptionId, int $userId): array
    {
        foreach ($this->usage->marksForSubscription($subscriptionId) as $mark) {
            $cycleId = $mark['cycle_id'];

            if (!isset($cycles[$cycleId])) {
                continue;
            }

            $cycles[$cycleId]['used_by'][] = ['nickname' => $mark['nickname']];

            if ($mark['id'] === $userId) {
                $cycles[$cycleId]['used_by_me'] = true;
            }
        }

        return $cycles;
    }

    // sends an error and stops unless you owe or are owed this payment
    private function requireChangeablePayment(int $houseId, int $userId): array
    {
        $paymentId = (int) (Request::json()['id'] ?? 0);
        $payment   = $this->payments->findInHouse($paymentId, $houseId);

        if ($payment === null) {
            Response::error('Payment not found', 404);
            exit;
        }

        if ($userId !== $payment['user_id'] && $userId !== $payment['owner_id']) {
            Response::error('Only the person who owes it or the person owed can change it', 403);
            exit;
        }

        return $payment;
    }
}
