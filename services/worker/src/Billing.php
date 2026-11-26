<?php

// makes billing cycles when bills are due, then marks late payments overdue
class Billing
{
    // days to pay before it's overdue
    private const GRACE_DAYS = 3;

    private BillingRepository $billing;

    public function __construct(BillingRepository $billing)
    {
        $this->billing = $billing;
    }

    // returns [cycles made, payments that just became overdue]
    public function run(string $today): array
    {
        $cyclesMade = 0;

        foreach ($this->billing->activeSubscriptions() as $subscription) {
            $newCycles = $this->makeDueCycles($subscription, $today);

            // new bills change the balances
            if ($newCycles > 0) {
                InsightsCache::forget($subscription['house_id']);
            }

            $cyclesMade += $newCycles;
        }

        // after making cycles so backdated ones go straight to overdue
        $nowOverdue = $this->billing->markOverdue($today);

        return [$cyclesMade, $nowOverdue];
    }

    // cycles are numbered from 0, so the count made so far is the next number
    private function makeDueCycles(array $subscription, string $today): int
    {
        $made        = 0;
        $cycleNumber = $this->billing->cycleCount($subscription['id']);
        $periodStart = $this->billing->billDate($subscription, $cycleNumber);

        while ($periodStart <= $today) {
            $nextStart = $this->billing->billDate($subscription, $cycleNumber + 1);
            $periodEnd = $this->addDays($nextStart, -1);
            $dueDate   = $this->addDays($periodStart, self::GRACE_DAYS);

            if (!$this->billing->createCycle($subscription, $periodStart, $periodEnd, $dueDate)) {
                break;  // another worker got there first, it will carry on from here
            }

            $made++;
            $cycleNumber++;
            $periodStart = $nextStart;
        }

        return $made;
    }

    private function addDays(string $date, int $days): string
    {
        return (new DateTime($date))->modify("$days days")->format('Y-m-d');
    }
}
