<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function currentUserId(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function currentUserRole(): string
{
    return (string) ($_SESSION['role'] ?? 'guest');
}

function currentUserStatus(): string
{
    return (string) ($_SESSION['status'] ?? 'pending');
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: /senior_care_system/login.php');
        exit;
    }

    // Defensive check: session must map to a real user record.
    $uid = currentUserId();
    if ($uid <= 0) {
        session_unset();
        session_destroy();
        header('Location: /senior_care_system/login.php');
        exit;
    }

    try {
        $pdo = DB::conn();
        $stmt = $pdo->prepare('SELECT id, role, status FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $uid]);
        $row = $stmt->fetch();
        if (!$row) {
            session_unset();
            session_destroy();
            header('Location: /senior_care_system/login.php');
            exit;
        }

        // Keep session aligned with DB (prevents stale/tampered session role/status).
        $_SESSION['role'] = (string) ($row['role'] ?? 'guest');
        $_SESSION['status'] = (string) ($row['status'] ?? 'pending');
    } catch (Throwable $e) {
        session_unset();
        session_destroy();
        header('Location: /senior_care_system/login.php');
        exit;
    }
}

function requireRole(string $role): void
{
    requireLogin();
    if (currentUserRole() !== $role) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
}

function redirectIfNotActive(): void
{
    if (!isLoggedIn()) return;
    $st = currentUserStatus();
    if ($st !== 'active') {
        header('Location: /senior_care_system/pending.php');
        exit;
    }
}

