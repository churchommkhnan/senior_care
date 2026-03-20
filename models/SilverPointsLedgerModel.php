<?php
declare(strict_types=1);

/**
 * SilverPoints ledger is append-only: every transaction is an immutable record.
 * This supports an auditable "transaction history" requirement.
 */
final class SilverPointsLedgerModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function createEntry(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO silver_points_ledger
              (user_id, related_visit_id, points_delta, entry_type, reason, complexity, subscription_tier)
             VALUES (:user_id, :related_visit_id, :points_delta, :entry_type, :reason, :complexity, :subscription_tier)'
        );

        $stmt->execute([
            ':user_id' => (int) ($data['user_id'] ?? 0),
            ':related_visit_id' => $data['related_visit_id'] ?? null,
            ':points_delta' => (int) ($data['points_delta'] ?? 0),
            ':entry_type' => (string) ($data['entry_type'] ?? 'deduction'),
            ':reason' => (string) ($data['reason'] ?? 'SilverPoints transaction'),
            ':complexity' => $data['complexity'] ?? null,
            ':subscription_tier' => $data['subscription_tier'] ?? null,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /** @return array<int,array<string,mixed>> */
    public function entriesByUser(int $userId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM silver_points_ledger
             WHERE user_id=:uid
             ORDER BY id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM silver_points_ledger WHERE id=:id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * CRUD compliance (course scaffold): update/edit an existing ledger record.
     * In real systems, ledgers are usually append-only.
     */
    public function updateEntry(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE silver_points_ledger
             SET user_id=:user_id,
                 related_visit_id=:related_visit_id,
                 points_delta=:points_delta,
                 entry_type=:entry_type,
                 reason=:reason,
                 complexity=:complexity,
                 subscription_tier=:subscription_tier
             WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $id,
            ':user_id' => (int) ($data['user_id'] ?? 0),
            ':related_visit_id' => $data['related_visit_id'] ?? null,
            ':points_delta' => (int) ($data['points_delta'] ?? 0),
            ':entry_type' => (string) ($data['entry_type'] ?? 'deduction'),
            ':reason' => (string) ($data['reason'] ?? 'SilverPoints transaction'),
            ':complexity' => $data['complexity'] ?? null,
            ':subscription_tier' => $data['subscription_tier'] ?? null,
        ]);
    }

    public function deleteEntry(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM silver_points_ledger WHERE id=:id');
        $stmt->execute([':id' => $id]);
    }

    public function countAll(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM silver_points_ledger')->fetchColumn();
    }
}

