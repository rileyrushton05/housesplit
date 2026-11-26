<?php

class UserRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // returns the new user's id
    public function create(string $username, string $passwordHash, string $nickname): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO users (username, password_hash, nickname) VALUES (?, ?, ?)'
        );
        $statement->execute([$username, $passwordHash, $nickname]);

        return (int) $this->db->lastInsertId();
    }

    // includes password_hash, only for checking logins
    public function findByUsername(string $username): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, username, password_hash, nickname FROM users WHERE username = ?'
        );
        $statement->execute([$username]);

        return $statement->fetch() ?: null;
    }

    // no password hash, safe to send to the browser
    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, username, nickname FROM users WHERE id = ?'
        );
        $statement->execute([$id]);

        return $statement->fetch() ?: null;
    }

    public function updateNickname(int $id, string $nickname): void
    {
        $statement = $this->db->prepare('UPDATE users SET nickname = ? WHERE id = ?');
        $statement->execute([$nickname, $id]);
    }
}
