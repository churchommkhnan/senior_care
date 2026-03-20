<?php
declare(strict_types=1);

/**
 * SkillBadgeModel provides CRUD for:
 * - skill_badges
 * - user_skill_badges (mapping users <-> badges)
 */
final class SkillBadgeModel
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int,array<string,mixed>> */
    public function allBadges(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM skill_badges ORDER BY name ASC');
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findBadgeById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM skill_badges WHERE id=:id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createBadge(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO skill_badges (name, description) VALUES (:name, :description)'
        );
        $stmt->execute([
            ':name' => (string) ($data['name'] ?? ''),
            ':description' => (string) ($data['description'] ?? null),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateBadge(int $id, array $data): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE skill_badges SET name=:name, description=:description WHERE id=:id'
        );
        $stmt->execute([
            ':id' => $id,
            ':name' => (string) ($data['name'] ?? ''),
            ':description' => (string) ($data['description'] ?? null),
        ]);
    }

    public function deleteBadge(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM skill_badges WHERE id=:id');
        $stmt->execute([':id' => $id]);
    }

    /**
     * Assign a badge to a user.
     *
     * @param int $userId
     * @param int $badgeId
     * @param string $level basic|intermediate|advanced
     */
    public function assignToUser(int $userId, int $badgeId, string $level = 'basic'): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO user_skill_badges (user_id, badge_id, level)
             VALUES (:user_id, :badge_id, :level)
             ON DUPLICATE KEY UPDATE level=VALUES(level)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':badge_id' => $badgeId,
            ':level' => $level,
        ]);
    }

    public function removeFromUser(int $userId, int $badgeId): void
    {
        $stmt = $this->pdo->prepare(
            'DELETE FROM user_skill_badges WHERE user_id=:user_id AND badge_id=:badge_id'
        );
        $stmt->execute([':user_id' => $userId, ':badge_id' => $badgeId]);
    }

    /** @return array<int,array{badge_id:int,name:string,level:string,description:?string}> */
    public function badgesForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT usb.badge_id, sb.name, usb.level, sb.description
             FROM user_skill_badges usb
             JOIN skill_badges sb ON sb.id = usb.badge_id
             WHERE usb.user_id=:user_id
             ORDER BY sb.name ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Computes overlap score between a Senior's skills and a Pal's skills.
     * For the scaffold we use a simple weighted overlap:
     * - match in badge => adds weight basic(1), intermediate(2), advanced(3)
     * - total score normalized into a percent.
     */
    public function affinityScore(int $seniorUserId, int $palUserId): int
    {
        $senior = $this->badgesForUser($seniorUserId);
        $pal = $this->badgesForUser($palUserId);

        $palMap = [];
        foreach ($pal as $b) {
            $palMap[(int)$b['badge_id']] = $b['level'];
        }

        $weights = ['basic' => 1, 'intermediate' => 2, 'advanced' => 3];
        $seniorSum = 0;
        $overlapSum = 0;

        foreach ($senior as $b) {
            $w = $weights[(string)$b['level']] ?? 1;
            $seniorSum += $w;
            $bid = (int)$b['badge_id'];
            if (isset($palMap[$bid])) {
                $overlapSum += $w;
            }
        }

        if ($seniorSum <= 0) {
            return 0;
        }

        return (int) round(($overlapSum / $seniorSum) * 100);
    }
}

