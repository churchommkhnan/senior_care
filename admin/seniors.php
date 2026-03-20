<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

$stmt = $pdo->query(
    "SELECT u.id, u.name, u.email, u.status,
            COALESCE(SUM(l.amount),0) AS balance
     FROM users u
     LEFT JOIN silverpoints_ledger l ON l.user_id = u.id
     WHERE u.role = 'senior'
     GROUP BY u.id, u.name, u.email, u.status
     ORDER BY u.name ASC"
);
$rows = $stmt->fetchAll();

$title = 'Admin Seniors — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Seniors</h1>
<p class="cn-muted mb-3 small">List of all seniors with their current SilverPoints balance.</p>

<div class="table-responsive">
  <table class="table align-middle table-sm">
    <thead>
      <tr>
        <th>ID</th>
        <th>Name</th>
        <th>Email</th>
        <th>Status</th>
        <th>Points</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center small cn-muted">No seniors found.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= e((string)$r['name']) ?></td>
          <td><?= e((string)$r['email']) ?></td>
          <td><?= e((string)$r['status']) ?></td>
          <td><?= e((string)$r['balance']) ?></td>
          <td>
            <a class="btn btn-outline-primary btn-sm"
               href="/senior_care_system/admin/silverpoints.php?user_id=<?= (int)$r['id'] ?>">
              Adjust points
            </a>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

