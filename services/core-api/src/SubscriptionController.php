<?php

class SubscriptionController
{
    private const BILLING_CYCLES = ['weekly', 'monthly', 'yearly'];

    // $10,000, mainly to catch typos
    private const MAX_COST_CENTS = 1000000;

    private SubscriptionRepository $subscriptions;
    private HouseRepository $houses;
    private UsageRepository $usage;

    public function __construct(
        SubscriptionRepository $subscriptions,
        HouseRepository $houses,
        UsageRepository $usage
    ) {
        $this->subscriptions = $subscriptions;
        $this->houses = $houses;
        $this->usage = $usage;
    }

    public function list(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);

        Response::json(['subscriptions' => $this->listFor($houseId, $userId)]);
    }

    public function create(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);

        $input        = Request::json();
        $name         = trim((string) ($input['name'] ?? ''));
        $costCents    = $input['cost_cents'] ?? null;
        $billingCycle = (string) ($input['billing_cycle'] ?? '');
        $startDate    = (string) ($input['start_date'] ?? '');
        $memberIds    = $this->memberIdsFrom($input, $userId);

        $problem = $this->detailsProblem($name, $costCents, $memberIds, $houseId)
            ?? $this->scheduleProblem($billingCycle, $startDate);

        if ($problem !== null) {
            Response::error($problem, 422);
            return;
        }

        $subscriptionId = $this->subscriptions->create(
            $houseId, $userId, $name, $costCents, $billingCycle, $startDate, $memberIds
        );

        // so the worker makes the first cycle now instead of on its next run
        Queue::pushRecalc("subscription:$subscriptionId");

        Feed::add($houseId, 'added', sprintf(
            '%s added %s (%s %s)', Session::nickname(), $name, Feed::money($costCents), $billingCycle
        ));

        Response::json(['subscriptions' => $this->listFor($houseId, $userId)], 201);
    }

    // billing cycle and start date can't change since cycles are already made from them
    public function edit(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);

        $input        = Request::json();
        $subscription = $this->requireEditableSubscription((int) ($input['id'] ?? 0), $houseId, $userId);

        $name      = trim((string) ($input['name'] ?? ''));
        $costCents = $input['cost_cents'] ?? null;
        $memberIds = $this->memberIdsFrom($input, $userId);

        $problem = $this->detailsProblem($name, $costCents, $memberIds, $houseId);
        if ($problem !== null) {
            Response::error($problem, 422);
            return;
        }

        $this->subscriptions->update($subscription['id'], $name, $costCents, $memberIds);
        Feed::add($houseId, 'added', sprintf(
            '%s updated %s (%s)', Session::nickname(), $name, Feed::money($costCents)
        ));

        Response::json(['subscriptions' => $this->listFor($houseId, $userId)]);
    }

    public function cancel(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);

        $input        = Request::json();
        $subscription = $this->requireEditableSubscription((int) ($input['id'] ?? 0), $houseId, $userId);

        $this->subscriptions->cancel($subscription['id']);
        Feed::add($houseId, 'cancelled', sprintf('%s cancelled %s', Session::nickname(), $subscription['name']));

        Response::json(['subscriptions' => $this->listFor($houseId, $userId)]);
    }

    // each subscription with its members and even split
    private function listFor(int $houseId, int $userId): array
    {
        $list = [];

        foreach ($this->subscriptions->allInHouse($houseId) as $subscription) {
            $members = $this->subscriptions->members($subscription['id']);

            // rounds down, the owner covers the leftover cents
            $subscription['share_cents']   = intdiv($subscription['cost_cents'], count($members));
            $subscription['members']       = $members;
            $subscription['is_active']     = (bool) $subscription['is_active'];
            $subscription['is_owner']      = $subscription['owner_id'] === $userId;
            $subscription['is_member']     = in_array($userId, array_column($members, 'id'), true);
            $subscription['current_cycle'] = $this->currentCycle($subscription['id'], $userId);

            $list[] = $subscription;
        }

        return $list;
    }

    // null before the first bill
    private function currentCycle(int $subscriptionId, int $userId): ?array
    {
        $cycleId = $this->usage->latestCycleId($subscriptionId);

        if ($cycleId === null) {
            return null;
        }

        $usedBy = $this->usage->usedBy($cycleId);

        return [
            'id'         => $cycleId,
            'used_by'    => $usedBy,
            'used_by_me' => in_array($userId, array_column($usedBy, 'id'), true),
        ];
    }

    // sends an error and stops unless it's yours and not cancelled
    private function requireEditableSubscription(int $subscriptionId, int $houseId, int $userId): array
    {
        $subscription = $this->subscriptions->findInHouse($subscriptionId, $houseId);

        if ($subscription === null) {
            Response::error('Subscription not found', 404);
            exit;
        }

        if ($subscription['owner_id'] !== $userId) {
            Response::error('Only the person who pays for it can change it', 403);
            exit;
        }

        if (!$subscription['is_active']) {
            Response::error('That subscription has been cancelled', 409);
            exit;
        }

        return $subscription;
    }

    // ticked members plus the owner
    private function memberIdsFrom(array $input, int $ownerId): array
    {
        $memberIds   = is_array($input['member_ids'] ?? null) ? $input['member_ids'] : [];
        $memberIds   = array_map('intval', $memberIds);
        $memberIds[] = $ownerId;

        return array_values(array_unique($memberIds));
    }

    // used by add and edit, returns what's wrong or null
    private function detailsProblem(string $name, $costCents, array $memberIds, int $houseId): ?string
    {
        if ($name === '' || mb_strlen($name) > 60) {
            return 'Name must be 1 to 60 characters';
        }

        if (!is_int($costCents) || $costCents < 1 || $costCents > self::MAX_COST_CENTS) {
            return 'Cost must be between $0.01 and $10,000';
        }

        // owner + at least one other person
        if (count($memberIds) < 2) {
            return 'Pick at least one housemate to split it with';
        }

        $houseMemberIds = array_column($this->houses->members($houseId), 'id');
        if (array_diff($memberIds, $houseMemberIds) !== []) {
            return 'Everyone on a subscription has to be in your house';
        }

        return null;
    }

    // only checked when adding
    private function scheduleProblem(string $billingCycle, string $startDate): ?string
    {
        if (!in_array($billingCycle, self::BILLING_CYCLES, true)) {
            return 'Billing cycle must be weekly, monthly or yearly';
        }

        // createFromFormat turns 2026-02-31 into 3 March, so check it round trips
        $date = DateTime::createFromFormat('!Y-m-d', $startDate);
        if ($date === false || $date->format('Y-m-d') !== $startDate) {
            return 'Start date must be a real date';
        }

        if ($date < new DateTime('-1 year') || $date > new DateTime('+1 year')) {
            return 'Start date must be within a year of today';
        }

        return null;
    }
}
