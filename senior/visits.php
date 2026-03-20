<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

// Handle cancel
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_validate($_POST['_csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    $visitId = (int) ($_POST['visit_id'] ?? 0);
    if ($action === 'cancel' && $visitId > 0) {
        $chk = $pdo->prepare('SELECT * FROM visit_requests WHERE id=:id AND senior_id=:sid');
        $chk->execute([':id' => $visitId, ':sid' => $userId]);
        $v = $chk->fetch();
        if ($v && in_array((string)$v['status'], ['requested', 'accepted'], true)) {
            $pdo->beginTransaction();
            try {
                $paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
                $up = $pdo->prepare(
                    'UPDATE visit_requests SET status="cancelled"' .
                    ($paymentHealthEnabled ? ', at_risk=0, grace_until=NULL' : '') .
                    ', updated_at=NOW() WHERE id=:id AND senior_id=:sid'
                );
                $up->execute([':id' => $visitId, ':sid' => $userId]);
                $pm = new PointsManager($pdo);
                $pm->reconcileCancellation($visitId, $userId, (int)($v['pal_id'] ?? 0), 'senior');
                $pdo->commit();
                flash_set('success', 'Visit cancelled and points processed.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Could not cancel. Please try again.');
            }
        }
    }
    header('Location: /senior_care_system/senior/visits.php');
    exit;
}

// Keep Payment Health flags/cancellations up to date before showing the list.
applyPaymentHealth($pdo, $userId);

$status = isset($_GET['status']) && $_GET['status'] !== '' ? (string) $_GET['status'] : null;
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$where = ['vr.senior_id = :sid'];
$params = [':sid' => $userId];
if ($status) {
    $where[] = 'vr.status = :status';
    $params[':status'] = $status;
}
if ($from !== '') {
    $where[] = 'vr.scheduled_date >= :from';
    $params[':from'] = $from;
}
if ($to !== '') {
    $where[] = 'vr.scheduled_date <= :to';
    $params[':to'] = $to;
}

$sql =
    'SELECT vr.*, u.name AS pal_name, sc.name AS service_name
     FROM visit_requests vr
     LEFT JOIN users u ON u.id=vr.pal_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY vr.scheduled_date DESC, vr.scheduled_time DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$visits = $stmt->fetchAll();

$title = 'My Visits — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">My Visits</h1>

<form method="get" class="row g-3 align-items-end mb-4">
  <div class="col-12 col-md-3">
    <label class="form-label">Status</label>
    <select class="form-select" name="status">
      <?php
        $statuses = ['' => 'All', 'requested' => 'Requested', 'accepted' => 'Accepted', 'active' => 'Active', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
        foreach ($statuses as $k => $label) {
            $sel = ($status === $k) ? 'selected' : '';
            echo '<option value="'.e($k).'" '.$sel.'>'.e($label).'</option>';
        }
      ?>
    </select>
  </div>
  <div class="col-12 col-md-3">
    <label class="form-label">From date</label>
    <input class="form-control" type="date" name="from" value="<?= e($from) ?>">
  </div>
  <div class="col-12 col-md-3">
    <label class="form-label">To date</label>
    <input class="form-control" type="date" name="to" value="<?= e($to) ?>">
  </div>
  <div class="col-12 col-md-3">
    <button class="btn btn-primary w-100" type="submit">Filter</button>
  </div>
  <div class="col-12">
    <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/request-visit.php">Request new visit</a>
  </div>
</form>

<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Date</th>
        <th>Service</th>
        <th>Pal</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($visits as $v): ?>
        <tr>
          <td class="cn-muted small">
            <?= e(formatDate((string)($v['scheduled_date'] ?? ''))) ?>
          </td>
          <td>
            <div class="fw-semibold"><?= e((string)($v['service_name'] ?? '')) ?></div>
            <div class="cn-muted small"><?= e((string)($v['description'] ?? '')) ?></div>
          </td>
          <td><?= e((string)($v['pal_name'] ?? 'Not assigned yet')) ?></td>
          <td>
            <div class="fw-semibold"><?= e((string)$v['status']) ?></div>
            <?php if (!empty($v['at_risk']) && (int)$v['at_risk'] === 1): ?>
              <div class="cn-muted small">
                Payment at risk · Due: <?= !empty($v['grace_until']) ? e(date('l, F j, Y', strtotime((string)$v['grace_until']))) : '' ?>
              </div>
            <?php endif; ?>
          </td>
          <td>
            <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/visit-detail.php?id=<?= e((string)$v['id']) ?>">View</a>
            <?php if (in_array((string)$v['status'], ['requested', 'accepted'], true)): ?>
              <form method="post" class="d-inline ms-1">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="cancel">
                <input type="hidden" name="visit_id" value="<?= e((string)$v['id']) ?>">
                <button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Cancel this visit? Points will be refunded.">Cancel</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($visits)): ?>
        <tr><td colspan="5" class="cn-muted small">No visits yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

