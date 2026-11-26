<?php

class AuthController
{
    private UserRepository $users;

    public function __construct(UserRepository $users)
    {
        $this->users = $users;
    }

    public function register(): void
    {
        $input    = Request::json();
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');
        $nickname = trim((string) ($input['nickname'] ?? ''));

        $problem = $this->registrationProblem($username, $password, $nickname);
        if ($problem !== null) {
            Response::error($problem, 422);
            return;
        }

        if ($this->users->findByUsername($username) !== null) {
            Response::error('That username is taken', 409);
            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $userId = $this->users->create($username, $passwordHash, $nickname);

        Session::login($userId, $nickname);
        Response::json(['user' => $this->users->findById($userId)], 201);
    }

    public function login(): void
    {
        $input    = Request::json();
        $username = strtolower(trim((string) ($input['username'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        $user = $this->users->findByUsername($username);

        // same message for wrong username or password
        if ($user === null || !password_verify($password, $user['password_hash'])) {
            Response::error('Invalid username or password', 401);
            return;
        }

        Session::login($user['id'], $user['nickname']);
        Response::json(['user' => $this->users->findById($user['id'])]);
    }

    public function logout(): void
    {
        Session::logout();
        Response::json(['ok' => true]);
    }

    // tells the page who is logged in
    public function me(): void
    {
        $user = $this->users->findById(Session::requireUserId());

        if ($user === null) {
            Response::error('Not logged in', 401);
            return;
        }

        Response::json(['user' => $user]);
    }

    // returns what's wrong, or null if it's fine
    private function registrationProblem(string $username, string $password, string $nickname): ?string
    {
        if (!preg_match('/^[a-z0-9_]{3,20}$/', $username)) {
            return 'Username must be 3 to 20 letters, numbers or underscores';
        }

        if (strlen($password) < 8) {
            return 'Password must be at least 8 characters';
        }

        return self::nicknameProblem($nickname);
    }

    // also used by SettingsController
    public static function nicknameProblem(string $nickname): ?string
    {
        if ($nickname === '' || mb_strlen($nickname) > 40) {
            return 'Nickname must be 1 to 40 characters';
        }

        return null;
    }
}
