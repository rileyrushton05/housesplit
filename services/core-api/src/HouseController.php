<?php

class HouseController
{
    // no 0, O, 1, I or L so codes are easy to read
    private const CODE_CHARACTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH     = 8;

    private HouseRepository $houses;

    public function __construct(HouseRepository $houses)
    {
        $this->houses = $houses;
    }

    // null if you're not in a house yet
    public function show(): void
    {
        $userId = Session::requireUserId();

        Response::json(['house' => $this->houseFor($userId)]);
    }

    public function create(): void
    {
        $userId = Session::requireUserId();
        $name   = trim((string) (Request::json()['name'] ?? ''));

        if ($name === '' || mb_strlen($name) > 60) {
            Response::error('House name must be 1 to 60 characters', 422);
            return;
        }

        if ($this->houses->findByUserId($userId) !== null) {
            Response::error('You are already in a house', 409);
            return;
        }

        $this->houses->create($name, $this->newJoinCode(), $userId);
        Response::json(['house' => $this->houseFor($userId)], 201);
    }

    public function join(): void
    {
        $userId   = Session::requireUserId();
        $joinCode = strtoupper(trim((string) (Request::json()['join_code'] ?? '')));

        if ($this->houses->findByUserId($userId) !== null) {
            Response::error('You are already in a house', 409);
            return;
        }

        $house = $this->houses->findByJoinCode($joinCode);
        if ($house === null) {
            Response::error('No house has that code', 404);
            return;
        }

        $this->houses->addMember($house['id'], $userId);

        // so the new housemate shows up in balances straight away
        InsightsCache::forget($house['id']);
        Feed::add($house['id'], 'joined', Session::nickname() . ' joined the house');

        Response::json(['house' => $this->houseFor($userId)]);
    }

    private function houseFor(int $userId): ?array
    {
        $house = $this->houses->findByUserId($userId);

        if ($house === null) {
            return null;
        }

        $house['members'] = $this->houses->members($house['id']);

        return $house;
    }

    // keep trying until the code isn't already used
    private function newJoinCode(): string
    {
        do {
            $code = '';

            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)];
            }
        } while ($this->houses->findByJoinCode($code) !== null);

        return $code;
    }
}
