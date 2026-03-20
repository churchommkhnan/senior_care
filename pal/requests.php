<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$palId = currentUserId();

// Ensure pal_passed_requests table exists (for existing installs)
$pdo->exec("CREATE TABLE IF NOT EXISTS pal_passed_requests (
  pal_id INT UNSIGNED NOT NULL,
  visit_request_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (pal_id, visit_request_id)
)");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $action = (string) ($_POST['action'] ?? 'accept');
        $visitId = (int) ($_POST['visit_id'] ?? 0);
        if ($visitId > 0) {
            if ($action === 'accept') {
                $stmt = $pdo->prepare(
                    'UPDATE visit_requests
                     SET pal_id=:pid, status="accepted", updated_at=NOW()
                     WHERE id=:id AND status="requested" AND pal_id IS NULL'
                );
                $stmt->execute([':pid' => $palId, ':id' => $visitId]);
                if ($stmt->rowCount() > 0) {
                    flash_set('success', 'Request accepted.');
                } else {
                    flash_set('error', 'Request could not be accepted (maybe already taken).');
                }
            } elseif ($action === 'reject') {
                try {
                    $ins = $pdo->prepare('INSERT IGNORE INTO pal_passed_requests (pal_id, visit_request_id) VALUES (:pid, :vid)');
                    $ins->execute([':pid' => $palId, ':vid' => $visitId]);
                    flash_set('success', 'You passed on this request. It will no longer appear in your list.');
                } catch (Throwable $e) {
                    flash_set('error', 'Could not record your choice.');
                }
            }
        }
    }
    header('Location: /senior_care_system/pal/requests.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT vr.*, u.name AS senior_name, sc.name AS service_name, sc.base_points_cost AS service_cost
     FROM visit_requests vr
     JOIN users u ON u.id=vr.senior_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.status="requested" AND vr.pal_id IS NULL
       AND NOT EXISTS (SELECT 1 FROM pal_passed_requests ppr WHERE ppr.pal_id=:pid AND ppr.visit_request_id=vr.id)
     ORDER BY vr.scheduled_date, vr.scheduled_time'
);
$stmt->execute([':pid' => $palId]);
$requests = $stmt->fetchAll();

$title = 'Open Requests — Pal — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Open Visit Requests</h1>
<p class="cn-muted mb-4">Choose a request you can fulfill and accept it.</p>

<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Date</th>
        <th>Senior</th>
        <th>Service</th>
        <th>Urgency</th>
        <th>Reward</th>
        <th>Action</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($requests as $r): ?>
        <tr>
          <td class="cn-muted small">
            <?= e(formatDate((string)($r['scheduled_date'] ?? ''))) ?>
            <?php if (!empty($r['scheduled_time'])): ?>
              · <?= e((string)$r['scheduled_time']) ?>
            <?php endif; ?>
          </td>
          <td><?= e((string)($r['senior_name'] ?? '')) ?></td>
          <td>
            <div class="fw-semibold"><?= e((string)($r['service_name'] ?? '')) ?></div>
            <div class="cn-muted small"><?= e((string)($r['description'] ?? '')) ?></div>
          </td>
          <td><span class="badge text-bg-light"><?= e((string)$r['urgency']) ?></span></td>
          <td class="cn-muted small">
            <?= e((string)($r['service_cost'] ?? 0)) ?> pts (service cost)
          </td>
          <td class="d-flex gap-2">
            <form method="post" class="d-inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="accept">
              <input type="hidden" name="visit_id" value="<?= e((string)$r['id']) ?>">
              <button class="btn btn-primary btn-sm" type="submit">Accept</button>
            </form>
            <form method="post" class="d-inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="reject">
              <input type="hidden" name="visit_id" value="<?= e((string)$r['id']) ?>">
              <button class="btn btn-outline-secondary btn-sm" type="submit">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($requests)): ?>
        <tr><td colspan="6" class="cn-muted small">No open requests right now.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

