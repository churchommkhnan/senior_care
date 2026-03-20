<?php
declare(strict_types=1);

/**
 * Data access for escrow_holds.
 */
final class EscrowModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function findByVisitId(int $visitId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM escrow_holds WHERE visit_id=:visit_id LIMIT 1'
        );
        $stmt->execute([':visit_id' => $visitId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM escrow_holds WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createHold(array $data): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO escrow_holds
              (visit_id, senior_user_id, pal_user_id, hold_points, hold_hours, status)
             VALUES
              (:visit_id, :senior_user_id, :pal_user_id, :hold_points, :hold_hours, :status)'
        );
        $stmt->execute([
            ':visit_id' => (int) ($data['visit_id'] ?? 0),
            ':senior_user_id' => (int) ($data['senior_user_id'] ?? 0),
            ':pal_user_id' => $data['pal_user_id'] ?? null,
            ':hold_points' => (int) ($data['hold_points'] ?? 0),
            ':hold_hours' => $data['hold_hours'] ?? 0,
            ':status' => (string) ($data['status'] ?? 'holding'),
        ]);
    }

    public function release(int $visitId, int $palUserId): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE escrow_holds
             SET status="released", pal_user_id=:pal_user_id, released_at=NOW()
             WHERE visit_id=:visit_id'
        );
        $stmt->execute([
            ':visit_id' => $visitId,
            ':pal_user_id' => $palUserId,
        ]);
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE escrow_holds
             SET visit_id=:visit_id,
                 senior_user_id=:senior_user_id,
                 pal_user_id=:pal_user_id,
                 hold_points=:hold_points,
                 hold_hours=:hold_hours,
                 status=:status
             WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $id,
            ':visit_id' => (int) ($data['visit_id'] ?? 0),
            ':senior_user_id' => (int) ($data['senior_user_id'] ?? 0),
            ':pal_user_id' => $data['pal_user_id'] ?? null,
            ':hold_points' => (int) ($data['hold_points'] ?? 0),
            ':hold_hours' => (float) ($data['hold_hours'] ?? 0),
            ':status' => (string) ($data['status'] ?? 'holding'),
        ]);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM escrow_holds WHERE id=:id');
        $stmt->execute([':id' => $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function allWithNames(int $limit = 50): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT eh.*,
                    s.display_name AS senior_name,
                    p.display_name AS pal_name
             FROM escrow_holds eh
             JOIN users s ON s.id=eh.senior_user_id
             LEFT JOIN users p ON p.id=eh.pal_user_id
             ORDER BY eh.id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}

