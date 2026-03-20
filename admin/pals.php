<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

// Load all pals, then enrich per-pal data (earnings, services completed, recent ratings).
$stmt = $pdo->query(
    "SELECT u.id, u.name, u.email, u.status,
            pp.rating_avg, pp.total_visits
     FROM users u
     LEFT JOIN pal_profiles pp ON pp.user_id = u.id
     WHERE u.role = 'pal'
     ORDER BY u.name ASC"
);
$rows = $stmt->fetchAll();

$title = 'Admin Pals — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Pals</h1>
<p class="cn-muted mb-3 small">Overview of all pals and their performance.</p>

<div class="table-responsive">
  <table class="table align-middle table-sm">
    <thead>
      <tr>
        <th>ID</th>
        <th>Name</th>
        <th>Email</th>
        <th>Status</th>
        <th>Avg rating</th>
        <th>Earnings</th>
        <th>Completed services</th>
        <th>Recent rating(s)</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
      <tr><td colspan="8" class="text-center small cn-muted">No pals found.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?></td>
          <td><?= e((string)$r['name']) ?></td>
          <td><?= e((string)$r['email']) ?></td>
          <td><?= e((string)$r['status']) ?></td>
          <td><?= e(number_format((float)($r['rating_avg'] ?? 0), 2)) ?></td>
          <?php
            $palId = (int)$r['id'];
            $earnStmt = $pdo->prepare(
                "SELECT COALESCE(SUM(amount),0)
                 FROM silverpoints_ledger
                 WHERE user_id=:id AND transaction_type='earned'"
            );
            $earnStmt->execute([':id' => $palId]);
            $earnings = (int)$earnStmt->fetchColumn();

            $svcStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM visit_requests
                 WHERE pal_id=:id AND status='completed'"
            );
            $svcStmt->execute([':id' => $palId]);
            $completedServices = (int)$svcStmt->fetchColumn();

            $ratStmt = $pdo->prepare(
                "SELECT stars, comment, created_at
                 FROM ratings
                 WHERE ratee_user_id=:id
                 ORDER BY created_at DESC
                 LIMIT 3"
            );
            $ratStmt->execute([':id' => $palId]);
            $recentRatings = $ratStmt->fetchAll();
          ?>
          <td><?= e((string)$earnings) ?></td>
          <td><?= e((string)$completedServices) ?></td>
          <td>
            <?php if (empty($recentRatings)): ?>
              <span class="cn-muted small">No ratings yet</span>
            <?php else: foreach ($recentRatings as $rr): ?>
              <div class="cn-muted small mb-2">
                <span class="fw-semibold"><?= e((string)($rr['stars'] ?? '')) ?>★</span>
                <?php
                  $c = (string)($rr['comment'] ?? '');
                  $cShort = mb_strlen($c) > 60 ? mb_substr($c, 0, 60) . '…' : $c;
                ?>
                <div><?= e($cShort === '' ? '(no comment)' : $cShort) ?></div>
              </div>
            <?php endforeach; endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

