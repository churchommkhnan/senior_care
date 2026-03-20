<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$palId = currentUserId();

$month = $_GET['month'] ?? '';

$where = ['vr.pal_id = :pid'];
$params = [':pid' => $palId];
if ($month !== '') {
    $where[] = 'DATE_FORMAT(vr.scheduled_date, "%Y-%m") = :m';
    $params[':m'] = $month;
}

$sql =
    'SELECT vr.*, u.name AS senior_name, sc.name AS service_name
     FROM visit_requests vr
     JOIN users u ON u.id=vr.senior_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY vr.scheduled_date DESC, vr.scheduled_time DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$visits = $stmt->fetchAll();

$title = 'Visit History — Pal — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Visit History</h1>

<form method="get" class="row g-3 align-items-end mb-4">
  <div class="col-12 col-md-4">
    <label class="form-label">Month</label>
    <input class="form-control" type="month" name="month" value="<?= e($month) ?>">
  </div>
  <div class="col-12 col-md-4">
    <button class="btn btn-primary w-100" type="submit">Filter</button>
  </div>
</form>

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
          </td>
          <td><?= e((string)($v['senior_name'] ?? '')) ?></td>
          <td><?= e((string)($v['service_name'] ?? '')) ?></td>
          <td><?= e((string)$v['status']) ?></td>
          <td>
            <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/pal/visit-detail.php?id=<?= e((string)$v['id']) ?>">View</a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($visits)): ?>
        <tr><td colspan="5" class="cn-muted small">No visits for this period.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

