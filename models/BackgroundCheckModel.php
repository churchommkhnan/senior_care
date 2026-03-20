<?php
declare(strict_types=1);

/**
 * Background checks are used to determine Verified Pal status.
 */
final class BackgroundCheckModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO background_checks (user_id, status, provider_reference, completed_at)
             VALUES (:user_id, :status, :provider_reference, :completed_at)'
        );
        $stmt->execute([
            ':user_id' => (int) ($data['user_id'] ?? 0),
            ':status' => (string) ($data['status'] ?? 'pending'),
            ':provider_reference' => (string) ($data['provider_reference'] ?? null),
            ':completed_at' => $data['completed_at'] ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        $stmt = $this->pdo->query(
            'SELECT bc.*, u.display_name
             FROM background_checks bc
             JOIN users u ON u.id = bc.user_id
             ORDER BY bc.id DESC'
        );
        return $stmt->fetchAll();
    }

    /** @return array<int,array<string,mixed>> */
    public function byUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT bc.*, u.display_name
             FROM background_checks bc
             JOIN users u ON u.id = bc.user_id
             WHERE bc.user_id=:uid
             ORDER BY bc.id DESC'
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM background_checks WHERE id=:id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE background_checks
             SET status=:status, provider_reference=:provider_reference, completed_at=:completed_at, updated_at=NOW()
             WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $id,
            ':status' => (string) ($data['status'] ?? 'pending'),
            ':provider_reference' => (string) ($data['provider_reference'] ?? null),
            ':completed_at' => $data['completed_at'] ?? null,
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM background_checks WHERE id=:id');
        $stmt->execute([':id' => $id]);
    }
}

