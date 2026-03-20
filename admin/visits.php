<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

// Basic filter by status
$status = $_GET['status'] ?? '';
$where = '1=1';
$params = [];
if ($status !== '') {
    $where .= ' AND vr.status = :st';
    $params[':st'] = $status;
}

$stmt = $pdo->prepare(
    "SELECT vr.*, s.name AS senior_name, p.name AS pal_name, sc.name AS service_name
     FROM visit_requests vr
     JOIN users s ON s.id = vr.senior_id
     LEFT JOIN users p ON p.id = vr.pal_id
     JOIN service_categories sc ON sc.id = vr.service_category_id
     WHERE $where
     ORDER BY vr.created_at DESC
     LIMIT 100"
);
$stmt->execute($params);
$visits = $stmt->fetchAll();

$title = 'Admin Visits — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
  <div>
    <h1 class="h3 mb-1">All Visits</h1>
    <p class="cn-muted mb-0 small">Overview of recent visit requests across the platform.</p>
  </div>
</div>

<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-12 col-md-4">
    <label class="form-label">Status</label>
    <select name="status" class="form-select">
      <option value="">All</option>
      <?php foreach (['requested','accepted','active','completed','cancelled'] as $st): ?>
        <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-12 col-md-3">
    <button class="btn btn-primary w-100 mt-3 mt-md-0" type="submit">Filter</button>
  </div>
</form>

<div class="table-responsive">
  <table class="table align-middle table-sm">
    <thead>
      <tr>
        <th>ID</th>
        <th>Senior</th>
        <th>Pal</th>
        <th>Service</th>
        <th>Date</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($visits)): ?>
        <tr><td colspan="6" class="text-center small cn-muted">No visits found.</td></tr>
      <?php else: foreach ($visits as $v): ?>
        <tr>
          <td><?= (int)$v['id'] ?></td>
          <td><?= e((string)$v['senior_name']) ?></td>
          <td><?= e((string)($v['pal_name'] ?? '—')) ?></td>
          <td><?= e((string)$v['service_name']) ?></td>
          <td><?= e(formatDate((string)($v['scheduled_date'] ?? ''))) ?></td>
          <td><?= e((string)$v['status']) ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

