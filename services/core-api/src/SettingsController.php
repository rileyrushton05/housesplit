<?php

class SettingsController
{
    private UserRepository $users;
    private HouseRepository $houses;

    public function __construct(UserRepository $users, HouseRepository $houses)
    {
        $this->users = $users;
        $this->houses = $houses;
    }

    public function changeNickname(): void
    {
        $userId   = Session::requireUserId();
        $nickname = trim((string) (Request::json()['nickname'] ?? ''));

        $problem = AuthController::nicknameProblem($nickname);
        if ($problem !== null) {
            Response::error($problem, 422);
            return;
        }

        $oldNickname = $this->users->findById($userId)['nickname'];

        // nothing to tell the house if it didn't change
        if ($nickname === $oldNickname) {
            Response::json(['user' => $this->users->findById($userId)]);
            return;
        }

        $this->users->updateNickname($userId, $nickname);
        Session::setNickname($nickname);

        // cached balances have the old name in them
        $house = $this->houses->findByUserId($userId);
        if ($house !== null) {
            InsightsCache::forget($house['id']);
            Feed::add($house['id'], 'settings', "$oldNickname changed their nickname to $nickname");
        }

        Response::json(['user' => $this->users->findById($userId)]);
    }
}
