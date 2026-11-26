<?php

class HouseRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // transaction so there's never a house with nobody in it
    public function create(string $name, string $joinCode, int $userId): int
    {
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO houses (name, join_code, created_by) VALUES (?, ?, ?)'
            );
            $statement->execute([$name, $joinCode, $userId]);
            $houseId = (int) $this->db->lastInsertId();

            $this->addMember($houseId, $userId);

            $this->db->commit();
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }

        return $houseId;
    }

    public function addMember(int $houseId, int $userId): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO house_members (house_id, user_id) VALUES (?, ?)'
        );
        $statement->execute([$houseId, $userId]);
    }

    // null if they're not in a house
    public function findByUserId(int $userId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT h.id, h.name, h.join_code
             FROM houses h
             JOIN house_members hm ON hm.house_id = h.id
             WHERE hm.user_id = ?'
        );
        $statement->execute([$userId]);

        return $statement->fetch() ?: null;
    }

    public function findByJoinCode(string $joinCode): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, join_code FROM houses WHERE join_code = ?'
        );
        $statement->execute([$joinCode]);

        return $statement->fetch() ?: null;
    }

    // oldest member first
    public function members(int $houseId): array
    {
        $statement = $this->db->prepare(
            'SELECT u.id, u.nickname
             FROM house_members hm
             JOIN users u ON u.id = hm.user_id
             WHERE hm.house_id = ?
             ORDER BY hm.joined_at, u.id'
        );
        $statement->execute([$houseId]);

        return $statement->fetchAll();
    }
}
