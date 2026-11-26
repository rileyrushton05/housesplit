<?php

class HouseAccess
{
    // sends an error and stops if you're not in a house
    public static function requireHouseId(HouseRepository $houses, int $userId): int
    {
        $house = $houses->findByUserId($userId);

        if ($house === null) {
            Response::error('Join a house first', 409);
            exit;
        }

        return $house['id'];
    }
}
