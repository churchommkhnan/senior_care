<?php
declare(strict_types=1);

final class User
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE email=:email LIMIT 1');
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name,email,password_hash,role,status,phone,address,profile_photo)
             VALUES (:name,:email,:password_hash,:role,:status,:phone,:address,:profile_photo)'
        );
        $stmt->execute([
            ':name' => (string) ($data['name'] ?? ''),
            ':email' => (string) ($data['email'] ?? ''),
            ':password_hash' => (string) ($data['password_hash'] ?? ''),
            ':role' => (string) ($data['role'] ?? 'senior'),
            ':status' => (string) ($data['status'] ?? 'pending'),
            ':phone' => $data['phone'] ?? null,
            ':address' => $data['address'] ?? null,
            ':profile_photo' => $data['profile_photo'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function listAll(?string $role = null, ?string $status = null): array
    {
        $where = [];
        $params = [];
        if ($role) { $where[] = 'role=:role'; $params[':role'] = $role; }
        if ($status) { $where[] = 'status=:status'; $params[':status'] = $status; }
        $sql = 'SELECT id,name,email,role,status,created_at FROM users';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY created_at DESC, id DESC';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function setStatus(int $id, string $status): void
    {
        $allowed = ['pending','active','rejected','suspended'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid status');
        }
        $stmt = $this->pdo->prepare('UPDATE users SET status=:s, updated_at=NOW() WHERE id=:id');
        $stmt->execute([':s' => $status, ':id' => $id]);
    }

    public function updateProfile(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET name=:name, email=:email, phone=:phone, address=:address, updated_at=NOW()
             WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $id,
            ':name' => (string) ($data['name'] ?? ''),
            ':email' => (string) ($data['email'] ?? ''),
            ':phone' => $data['phone'] ?? null,
            ':address' => $data['address'] ?? null,
        ]);
    }

    public function setPassword(int $id, string $passwordHash): void
    {
        $stmt = $this->pdo->prepare('UPDATE users SET password_hash=:h, updated_at=NOW() WHERE id=:id');
        $stmt->execute([':h' => $passwordHash, ':id' => $id]);
    }
}

