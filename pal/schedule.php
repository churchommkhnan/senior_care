<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$palId = currentUserId();
$paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (csrf_validate($_POST['_csrf'] ?? null)) {
        $action = (string) ($_POST['action'] ?? '');
        $visitId = (int) ($_POST['visit_id'] ?? 0);
        if ($visitId > 0) {
            if ($action === 'cancel') {
                // Pal releases the visit after accepting (before starting) — goes back to pool for other Pals
                $up = $pdo->prepare(
                    'UPDATE visit_requests SET status="requested", pal_id=NULL, updated_at=NOW()
                     WHERE id=:id AND pal_id=:pid AND status="accepted"'
                );
                $up->execute([':id' => $visitId, ':pid' => $palId]);
                if ($up->rowCount() > 0) {
                    flash_set('success', 'Visit released. Another Pal can accept it.');
                }
            } elseif ($action === 'start') {
                $stmt = $pdo->prepare(
                    'UPDATE visit_requests
                     SET status="active", checkin_time=NOW(), updated_at=NOW()
                     WHERE id=:id AND pal_id=:pid AND status="accepted"'
                );
                $stmt->execute([':id' => $visitId, ':pid' => $palId]);
            } elseif ($action === 'complete') {
                $stmt = $pdo->prepare(
                    'UPDATE visit_requests
                     SET status="completed", checkout_time=NOW(), updated_at=NOW()
                     WHERE id=:id AND pal_id=:pid AND status="active"'
                );
                $stmt->execute([':id' => $visitId, ':pid' => $palId]);
                cn_debug_log('H4', 'pal/schedule.php:complete:update', 'update executed', [
                    'visitId' => $visitId,
                    'palId' => $palId,
                    'paymentHealthEnabled' => $paymentHealthEnabled,
                    'rowCount' => $stmt->rowCount(),
                ]);

                if ($paymentHealthEnabled) {
                    // Payment Health model: senior escrow already locked full service cost on request.
                    // On completion we transfer the cost to the pal.
                    $costStmt = $pdo->prepare(
                        'SELECT sc.base_points_cost
                         FROM visit_requests vr
                         JOIN service_categories sc ON sc.id=vr.service_category_id
                         WHERE vr.id=:id'
                    );
                    $costStmt->execute([':id' => $visitId]);
                    $cost = (int)($costStmt->fetchColumn() ?: 0);
                    cn_debug_log('H4', 'pal/schedule.php:complete:cost', 'cost fetched', [
                        'visitId' => $visitId,
                        'cost' => $cost,
                    ]);

                    $senStmt = $pdo->prepare('SELECT senior_id FROM visit_requests WHERE id=:id LIMIT 1');
                    $senStmt->execute([':id' => $visitId]);
                    $seniorId = (int)($senStmt->fetchColumn() ?: 0);
                    cn_debug_log('H4', 'pal/schedule.php:complete:seniorId', 'seniorId fetched', [
                        'visitId' => $visitId,
                        'seniorId' => $seniorId,
                    ]);

                    if ($cost > 0 && $seniorId > 0) {
                        // Use PointsManager to apply 5% insurance levy and log it separately.
                        // Never break visit completion if bonus logic fails.
                        try {
                            $pm = new PointsManager($pdo);
                            cn_debug_log('H4', 'pal/schedule.php:complete:checkoutEscrow', 'calling PointsManager checkoutEscrowToPal', [
                                'visitId' => $visitId,
                                'seniorId' => $seniorId,
                                'palId' => $palId,
                                'pointsToTransfer' => $cost,
                            ]);
                            $pm->checkoutEscrowToPal($visitId, $seniorId, $palId, $cost);
                            cn_debug_log('H4', 'pal/schedule.php:complete:checkoutEscrow', 'checkoutEscrowToPal done');
                        } catch (Throwable $e) {
                            cn_debug_log('H4', 'pal/schedule.php:complete:checkoutEscrow:exception', 'checkoutEscrowToPal exception', [
                                'errorClass' => get_class($e),
                                'errorMessage' => $e->getMessage(),
                            ]);
                            // Fallback to legacy payment transfer for safety.
                            $ledger = $pdo->prepare(
                                'INSERT INTO silverpoints_ledger
                                 (user_id, transaction_type, amount, description, related_visit_id, created_at)
                                 VALUES (:uid, "earned", :amt, :desc, :vid, NOW())'
                            );
                            $ledger->execute([
                                ':uid' => $palId,
                                ':amt' => $cost,
                                ':desc' => 'Visit completed (fallback: insurance levy failed)',
                                ':vid' => $visitId,
                            ]);
                            cn_debug_log('H4', 'pal/schedule.php:complete:fallbackLedger', 'fallback ledger inserted', [
                                'palId' => $palId,
                                'amount' => $cost,
                                'visitId' => $visitId,
                            ]);
                        }
                    }
                } else {
                    // Legacy model: still behave like escrow checkout (insurance levy + correct ledger flow).
                    $vr = $pdo->prepare('SELECT senior_id FROM visit_requests WHERE id=:id');
                    $vr->execute([':id' => $visitId]);
                    $seniorId = (int) ($vr->fetchColumn() ?: 0);
                    cn_debug_log('H4', 'pal/schedule.php:complete:legacy:seniorId', 'legacy branch seniorId', [
                        'visitId' => $visitId,
                        'seniorId' => $seniorId,
                    ]);

                    if ($seniorId > 0) {
                        // Transfer points based on service cost.
                        $costStmt = $pdo->prepare(
                            'SELECT sc.base_points_cost
                             FROM visit_requests vr
                             JOIN service_categories sc ON sc.id=vr.service_category_id
                             WHERE vr.id=:id'
                        );
                        $costStmt->execute([':id' => $visitId]);
                        $cost = (int)($costStmt->fetchColumn() ?: 0);
                        cn_debug_log('H4', 'pal/schedule.php:complete:legacy:cost', 'legacy branch cost fetched', [
                            'visitId' => $visitId,
                            'cost' => $cost,
                        ]);

                        if ($cost <= 0) {
                            cn_debug_log('H4', 'pal/schedule.php:complete:legacy:skip', 'legacy skip due to cost<=0');
                        } else {
                            // If legacy visits were created before escrow locking existed,
                            // deduct Senior points now to keep balances consistent.
                            $lockedStmt = $pdo->prepare(
                                "SELECT COALESCE(SUM(-amount),0)
                                 FROM silverpoints_ledger
                                 WHERE related_visit_id=:vid
                                   AND user_id=:sid
                                   AND transaction_type='spent'
                                   AND amount<0"
                            );
                            $lockedStmt->execute([':vid' => $visitId, ':sid' => $seniorId]);
                            $locked = (int)$lockedStmt->fetchColumn();

                            if ($locked <= 0) {
                                $ledger = $pdo->prepare(
                                    'INSERT INTO silverpoints_ledger
                                     (user_id, transaction_type, amount, description, related_visit_id, created_at)
                                     VALUES (:uid, "spent", :amt, :desc, :vid, NOW())'
                                );
                                $ledger->execute([
                                    ':uid' => $seniorId,
                                    ':amt' => -$cost,
                                    ':desc' => 'Escrow lock for visit #' . $visitId . ' (legacy: created_at_completion)',
                                    ':vid' => $visitId,
                                ]);
                            }

                            try {
                                $pm = new PointsManager($pdo);
                                $pm->checkoutEscrowToPal($visitId, $seniorId, $palId, $cost);
                            } catch (Throwable $e) {
                                // Final safety net: manual levy transfer (no senior deduction here unless escrow was missing above).
                                cn_debug_log('H4', 'pal/schedule.php:complete:legacy:checkout:exception', 'checkoutEscrowToPal failed', [
                                    'errorClass' => get_class($e),
                                    'errorMessage' => $e->getMessage(),
                                ]);
                                $levy = (int)floor($cost * 0.05);
                                $palNet = $cost - $levy;
                                if ($palNet < 0) $palNet = 0;

                                $platformId = (int)$pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1")->fetchColumn();
                                if ($platformId <= 0) {
                                    throw $e; // cannot safely log levy
                                }

                                $ledger = $pdo->prepare(
                                    'INSERT INTO silverpoints_ledger
                                     (user_id, transaction_type, amount, description, related_visit_id, created_at)
                                     VALUES (:uid, :tt, :amt, :desc, :vid, NOW())'
                                );
                                // Pal earned net.
                                $ledger->execute([
                                    ':uid' => $palId,
                                    ':tt' => 'earned',
                                    ':amt' => $palNet,
                                    ':desc' => 'Visit completed (legacy: checkout failed, manual transfer)',
                                    ':vid' => $visitId,
                                ]);
                                // Platform insurance levy.
                                if ($levy > 0) {
                                    $ledger->execute([
                                        ':uid' => $platformId,
                                        ':tt' => 'admin_award',
                                        ':amt' => $levy,
                                        ':desc' => 'insurance_levy for visit #' . $visitId . ' (legacy: manual)',
                                        ':vid' => $visitId,
                                    ]);
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    header('Location: /senior_care_system/pal/schedule.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT vr.*, u.name AS senior_name, sc.name AS service_name
     FROM visit_requests vr
     JOIN users u ON u.id=vr.senior_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.pal_id=:pid AND vr.status IN ("accepted","active")
     ORDER BY vr.scheduled_date, vr.scheduled_time'
);
$stmt->execute([':pid' => $palId]);
$visits = $stmt->fetchAll();

$title = 'My Schedule — Pal — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">My Schedule</h1>

<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Date</th>
        <th>Senior</th>
        <th>Service</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($visits as $v): ?>
        <tr>
          <td class="cn-muted small">
            <?= e(formatDate((string)($v['scheduled_date'] ?? ''))) ?>
            <?php if (!empty($v['scheduled_time'])): ?>
              · <?= e((string)$v['scheduled_time']) ?>
            <?php endif; ?>
          </td>
          <td><?= e((string)($v['senior_name'] ?? '')) ?></td>
          <td><?= e((string)($v['service_name'] ?? '')) ?></td>
          <td><?= e((string)$v['status']) ?></td>
          <td>
            <a class="btn btn-outline-secondary btn-sm" href="/senior_care_system/pal/visit-detail.php?id=<?= e((string)$v['id']) ?>">Message</a>
            <form method="post" class="d-inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="visit_id" value="<?= e((string)$v['id']) ?>">
              <?php if ($v['status'] === 'accepted'): ?>
                <button class="btn btn-outline-primary btn-sm" name="action" value="start" type="submit">Start Visit</button>
                <button class="btn btn-outline-danger btn-sm ms-1" name="action" value="cancel" type="submit" data-confirm="Release this visit? It will go back for other Pals to accept.">Cancel</button>
              <?php elseif ($v['status'] === 'active'): ?>
                <button class="btn btn-primary btn-sm" name="action" value="complete" type="submit">Complete Visit</button>
              <?php else: ?>
                <span class="cn-muted small">No actions</span>
              <?php endif; ?>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($visits)): ?>
        <tr><td colspan="5" class="cn-muted small">No upcoming visits yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

