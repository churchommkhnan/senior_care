<?php
declare(strict_types=1);

/**
 * Services CRUD.
 */
final class ServiceModel
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function allActive(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM services WHERE is_active=1 ORDER BY name ASC');
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM services ORDER BY id DESC');
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM services WHERE id=:id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO services (name, description, is_active)
             VALUES (:name, :description, :is_active)'
        );
        $stmt->execute([
            ':name' => (string) ($data['name'] ?? ''),
            ':description' => $data['description'] ?? null,
            ':is_active' => (int) ($data['is_active'] ?? 1),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE services
             SET name=:name,
                 description=:description,
                 is_active=:is_active
             WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $id,
            ':name' => (string) ($data['name'] ?? ''),
            ':description' => $data['description'] ?? null,
            ':is_active' => (int) ($data['is_active'] ?? 1),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM services WHERE id=:id');
        $stmt->execute([':id' => $id]);
    }
}

