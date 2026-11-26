<?php

class UsageController
{
    private UsageRepository $usage;
    private HouseRepository $houses;

    public function __construct(UsageRepository $usage, HouseRepository $houses)
    {
        $this->usage = $usage;
        $this->houses = $houses;
    }

    // tick or untick "I used this" for a cycle
    public function toggle(): void
    {
        $userId  = Session::requireUserId();
        $houseId = HouseAccess::requireHouseId($this->houses, $userId);

        $cycleId = (int) (Request::json()['cycle_id'] ?? 0);
        $cycle   = $this->usage->findCycleInHouse($cycleId, $houseId);

        if ($cycle === null) {
            Response::error('Bill not found', 404);
            return;
        }

        // only people on the subscription (including the owner)
        if (!$this->usage->isOnSubscription($cycle['subscription_id'], $userId)) {
            Response::error("You're not on this subscription", 403);
            return;
        }

        if ($this->usage->isMarked($cycleId, $userId)) {
            $this->usage->unmark($cycleId, $userId);
            Response::json(['used' => false]);
        } else {
            $this->usage->mark($cycleId, $userId);
            Response::json(['used' => true]);
        }
    }
}
