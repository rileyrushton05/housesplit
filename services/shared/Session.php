<?php

// php sessions stored in redis
class Session
{
    private const COOKIE_NAME      = 'housesplit_sid';
    private const LIFETIME_SECONDS = 86400;  // a login lasts one day

    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        // keys look like session:<id>
        ini_set('session.save_handler', 'redis');
        ini_set('session.save_path', sprintf(
            'tcp://%s:%s?prefix=session:',
            Config::get('REDIS_HOST'),
            Config::get('REDIS_PORT')
        ));
        ini_set('session.gc_maxlifetime', (string) self::LIFETIME_SECONDS);

        session_name(self::COOKIE_NAME);
        session_set_cookie_params([
            'lifetime' => self::LIFETIME_SECONDS,
            'path'     => '/',
            'httponly' => true,   // javascript on the page can't read the cookie
            'samesite' => 'Lax',  // not sent on posts from other websites (CSRF)
        ]);

        session_start();
    }

    // nickname is kept for the activity feed
    public static function login(int $userId, string $nickname): void
    {
        self::start();

        // new id at login to stop session fixation
        session_regenerate_id(true);

        $_SESSION['user_id']  = $userId;
        $_SESSION['nickname'] = $nickname;
    }

    // null if nobody is logged in
    public static function userId(): ?int
    {
        // no cookie = not logged in, don't start a session
        if (!isset($_COOKIE[self::COOKIE_NAME])) {
            return null;
        }

        self::start();

        return $_SESSION['user_id'] ?? null;
    }

    public static function setNickname(string $nickname): void
    {
        $_SESSION['nickname'] = $nickname;
    }

    // call after requireUserId. older sessions have no nickname so show "Someone"
    public static function nickname(): string
    {
        return $_SESSION['nickname'] ?? 'Someone';
    }

    // sends a 401 and stops if nobody is logged in
    public static function requireUserId(): int
    {
        $userId = self::userId();

        if ($userId === null) {
            Response::error('Not logged in', 401);
            exit;
        }

        return $userId;
    }

    public static function logout(): void
    {
        if (!isset($_COOKIE[self::COOKIE_NAME])) {
            return;
        }

        self::start();
        session_destroy();  // deletes the session from Redis

        // delete the cookie
        setcookie(self::COOKIE_NAME, '', time() - 3600, '/');
    }
}
