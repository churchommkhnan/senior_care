<?php
declare(strict_types=1);

/**
 * UsersModel handles CRUD operations and helper methods related to personas.
 *
 * Course goals:
 * - Pure PHP OOP (no framework magic).
 * - SQL via PDO prepared statements.
 */
final class UserModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(array $data): int
    {
        $role = (string) ($data['role'] ?? 'senior');
        $kyc = (string) ($data['kyc_status'] ?? 'pending');
        $tier = (string) ($data['subscription_tier'] ?? 'none');

        $passwordHash = (string) ($data['password_hash'] ?? $data['password'] ?? '');
        if ($passwordHash !== '' && !str_starts_with($passwordHash, '$2y$') && !str_starts_with($passwordHash, '$2a$') && !str_starts_with($passwordHash, '$argon2')) {
            $passwordHash = password_hash($passwordHash, PASSWORD_DEFAULT);
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO users (role, kyc_status, display_name, email, password_hash, subscription_tier)
             VALUES (:role, :kyc_status, :display_name, :email, :password_hash, :subscription_tier)'
        );
        $stmt->execute([
            ':role' => $role,
            ':kyc_status' => $kyc,
            ':display_name' => (string) ($data['display_name'] ?? ''),
            ':email' => (string) ($data['email'] ?? ''),
            ':password_hash' => $passwordHash,
            ':subscription_tier' => $tier,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $fields = [
            'role' => (string) ($data['role'] ?? ''),
            'kyc_status' => (string) ($data['kyc_status'] ?? ''),
            'display_name' => (string) ($data['display_name'] ?? ''),
            'email' => (string) ($data['email'] ?? ''),
            'subscription_tier' => (string) ($data['subscription_tier'] ?? 'none'),
        ];

        $password = (string) ($data['password'] ?? '');
        $set = 'role=:role, kyc_status=:kyc_status, display_name=:display_name, email=:email, subscription_tier=:subscription_tier';
        $params = [
            ':role' => $fields['role'],
            ':kyc_status' => $fields['kyc_status'],
            ':display_name' => $fields['display_name'],
            ':email' => $fields['email'],
            ':subscription_tier' => $fields['subscription_tier'],
            ':id' => $id,
        ];

        if ($password !== '') {
            $set .= ', password_hash=:password_hash';
            $params[':password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $stmt = $this->pdo->prepare("UPDATE users SET {$set}, updated_at=NOW() WHERE id=:id");
        $stmt->execute($params);
    }

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM users WHERE id=:id');
        $stmt->execute([':id' => $id]);
    }

    /** @return array<int,array<string,mixed>> */
    public function all(): array
    {
        $stmt = $this->pdo->query('SELECT * FROM users ORDER BY id DESC');
        return $stmt->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM users WHERE id=:id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Checks whether user is a "Verified Pal".
     * Verified Pal definition in scaffold:
     * - role='pal'
     * - users.kyc_status='verified'
     * - latest background_checks.status='passed'
     */
    public function isVerifiedPal(int $userId): bool
    {
        $u = $this->findById($userId);
        if (!$u || ($u['role'] ?? '') !== 'pal' || ($u['kyc_status'] ?? '') !== 'verified') {
            return false;
        }

        $stmt = $this->pdo->prepare(
            "SELECT status
             FROM background_checks
             WHERE user_id=:uid
             ORDER BY completed_at DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([':uid' => $userId]);
        $status = $stmt->fetchColumn();
        return $status === 'passed';
    }

    /** @return array<int,array<string,mixed>> */
    public function pendingUsers(): array
    {
        $stmt = $this->pdo->query(
            "SELECT
                id,
                display_name,
                email,
                role,
                kyc_status,
                subscription_tier,
                created_at
             FROM users
             WHERE kyc_status='pending'
             ORDER BY created_at DESC, id DESC"
        );
        return $stmt->fetchAll();
    }

    public function setKycStatus(int $id, string $status): void
    {
        $allowed = ['pending', 'verified', 'rejected'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Invalid kyc status');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users SET kyc_status=:status, updated_at=NOW() WHERE id=:id'
        );
        $stmt->execute([':status' => $status, ':id' => $id]);
    }
}

