<?php
declare(strict_types=1);

/**
 * CareNest helpers: flash + CSRF + formatting + points.
 */

function e(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

// #region debug logger
function cn_debug_log(string $hypothesisId, string $location, string $message, array $data = []): void
{
    $logPath = __DIR__ . '/../debug-50b8ec.log';
    $payload = [
        // sessionId is fixed for this debug session
        'sessionId' => '50b8ec',
        'runId' => 'debug-pre',
        'hypothesisId' => $hypothesisId,
        'location' => $location,
        'message' => $message,
        'data' => $data,
        'timestamp' => (int) (microtime(true) * 1000),
    ];
    @file_put_contents($logPath, json_encode($payload, JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND);
}
// #endregion

function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int,array{type:string,message:string}> */
function flash_get_all(): array
{
    $all = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($all) ? $all : [];
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }
    return (string) $_SESSION['_csrf'];
}

function csrf_validate(?string $token): bool
{
    $expected = (string) ($_SESSION['_csrf'] ?? '');
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

function formatDate(?string $dt): string
{
    if (!$dt) return '';
    return date('M j, Y', strtotime($dt));
}

function formatDuration(?string $hrs): string
{
    if ($hrs === null || $hrs === '') return '';
    $h = (float) $hrs;
    if ($h === 1.0) return '1 hour';
    return rtrim(rtrim(number_format($h, 1), '0'), '.') . ' hours';
}

function getPointBalance(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger WHERE user_id=:id');
    $stmt->execute([':id' => $userId]);
    return (int) $stmt->fetchColumn();
}

function getSilverTier(int $balance): string
{
    if ($balance >= 2000) return 'Gold';
    if ($balance >= 500) return 'Silver';
    return 'Bronze';
}

function paymentHealthColumnsAvailable(PDO $pdo): bool
{
    $needCols = ['points_locked', 'grace_until', 'at_risk'];
    foreach ($needCols as $col) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'visit_requests'
               AND COLUMN_NAME = :c"
        );
        $stmt->execute([':c' => $col]);
        if ((int) $stmt->fetchColumn() === 0) return false;
    }
    return true;
}

/**
 * Payment Health:
 * - If the senior has enough balance (balance >= 0 because we escrow full cost),
 *   clear at-risk flags.
 * - If grace period expired and the visit is still "requested", cancel it and refund escrow.
 */
function applyPaymentHealth(PDO $pdo, int $seniorId): void
{
    // Defensive: if Payment Health columns are not migrated yet,
    // we must not break pages (otherwise it becomes a 500 error).
    static $ready = null;
    cn_debug_log('H1', 'includes/functions.php:applyPaymentHealth:start', 'start', ['seniorId' => $seniorId]);
    if ($ready === null) {
        $needCols = ['points_locked', 'grace_until', 'at_risk'];
        $allOk = true;
        $counts = [];
        foreach ($needCols as $col) {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'visit_requests'
                   AND COLUMN_NAME = :c"
            );
            $stmt->execute([':c' => $col]);
            $cnt = (int) $stmt->fetchColumn();
            $counts[$col] = $cnt;
            if ($cnt === 0) {
                $allOk = false;
                break;
            }
        }
        $ready = $allOk;
        cn_debug_log('H1', 'includes/functions.php:applyPaymentHealth:columns_checked', 'columns check', [
            'ready' => $ready,
            'counts' => $counts,
        ]);
    }

    if ($ready !== true) {
        return;
    }

    // NOTE: This assumes the migration already added columns:
    // points_required, points_locked, grace_until, at_risk.
    try {
        $balance = getPointBalance($pdo, $seniorId);
    } catch (Throwable $e) {
        cn_debug_log('H1', 'includes/functions.php:applyPaymentHealth:balance_error', 'getPointBalance failed', [
            'errorClass' => get_class($e),
            'errorMessage' => $e->getMessage(),
        ]);
        return;
    }

    // If balance is sufficient, secure all at-risk visits.
    if ($balance >= 0) {
        $upd = $pdo->prepare(
            'UPDATE visit_requests
             SET at_risk=0, grace_until=NULL, updated_at=NOW()
             WHERE senior_id=:sid AND at_risk=1'
        );
        $upd->execute([':sid' => $seniorId]);
        return;
    }

    // Cancel expired at-risk visits that are still pending a pal.
    $expiredStmt = $pdo->prepare(
        "SELECT id, points_locked
         FROM visit_requests
         WHERE senior_id=:sid
           AND at_risk=1
           AND grace_until IS NOT NULL
           AND grace_until < NOW()
           AND status='requested'"
    );
    $expiredStmt->execute([':sid' => $seniorId]);
    $expired = $expiredStmt->fetchAll();

    if (empty($expired)) return;

    $pdo->beginTransaction();
    try {
        $cancel = $pdo->prepare(
            'UPDATE visit_requests
             SET status="cancelled", at_risk=0, grace_until=NULL, updated_at=NOW()
             WHERE id=:id AND senior_id=:sid'
        );
        $refund = $pdo->prepare(
            'INSERT INTO silverpoints_ledger
             (user_id, transaction_type, amount, description, related_visit_id, created_at)
             VALUES (:uid, "refund", :amt, :desc, :vid, NOW())'
        );

        foreach ($expired as $v) {
            $visitId = (int)$v['id'];
            $locked = (int)$v['points_locked'];
            $cancel->execute([':id' => $visitId, ':sid' => $seniorId]);

            if ($locked > 0) {
                $refund->execute([
                    ':uid' => $seniorId,
                    ':amt' => $locked,
                    ':desc' => 'Escrow refund for cancelled visit #' . $visitId,
                    ':vid' => $visitId,
                ]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        cn_debug_log('H1', 'includes/functions.php:applyPaymentHealth:exception', 'exception while cancelling/refunding', [
            'errorClass' => get_class($e),
            'errorMessage' => $e->getMessage(),
        ]);
        $pdo->rollBack();
        throw $e;
    }

    // If the refunds made the balance sufficient, secure any remaining at-risk visits.
    $newBalance = getPointBalance($pdo, $seniorId);
    if ($newBalance >= 0) {
        $upd2 = $pdo->prepare(
            'UPDATE visit_requests
             SET at_risk=0, grace_until=NULL, updated_at=NOW()
             WHERE senior_id=:sid AND at_risk=1'
        );
        $upd2->execute([':sid' => $seniorId]);
    }
}

