<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

$stmt = $pdo->prepare('SELECT name FROM users WHERE id=:id');
$stmt->execute([':id' => $userId]);
$name = (string) ($stmt->fetchColumn() ?: ($_SESSION['name'] ?? 'Pal'));

$earned = getPointBalance($pdo, $userId);

$visitsTotal = (int) $pdo->prepare('SELECT COUNT(*) FROM visit_requests WHERE pal_id=:id')
    ->execute([':id' => $userId]) ?: 0;
$visitsTotal = (int) $pdo->query("SELECT COUNT(*) FROM visit_requests WHERE pal_id={$userId}")->fetchColumn();

$todayStmt = $pdo->prepare(
    'SELECT vr.*, u.name AS senior_name, sc.name AS service_name
     FROM visit_requests vr
     JOIN users u ON u.id=vr.senior_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.pal_id=:pid AND vr.scheduled_date=CURDATE()
     ORDER BY vr.scheduled_time ASC'
);
$todayStmt->execute([':pid' => $userId]);
$today = $todayStmt->fetchAll();

$ratingStmt = $pdo->prepare('SELECT AVG(stars) FROM ratings WHERE ratee_user_id=:id');
$ratingStmt->execute([':id' => $userId]);
$rating = (float) ($ratingStmt->fetchColumn() ?: 0);

$title = 'Pal Dashboard — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-6">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Welcome back</div>
        <h1 class="h4 mb-2"><?= e($name) ?></h1>
        <div class="cn-muted small">Average rating: <strong><?= $rating > 0 ? e(number_format($rating, 1)) . '/5' : 'N/A' ?></strong></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-6">
    <div class="card border-0">
      <div class="card-body d-flex justify-content-between align-items-center">
        <div>
          <div class="cn-muted small mb-1">Total SilverPoints earned</div>
          <div class="h3 mb-0"><?= e((string)$earned) ?> pts</div>
        </div>
        <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/pal/silverpoints.php">View points</a>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <h2 class="h5 mb-2">Today’s schedule</h2>
    <?php if (empty($today)): ?>
      <div class="cn-muted small">No visits scheduled for today.</div>
    <?php else: ?>
      <ul class="list-group">
        <?php foreach ($today as $v): ?>
          <li class="list-group-item d-flex justify-content-between align-items-start">
            <div>
              <div class="fw-semibold"><?= e((string)($v['service_name'] ?? 'Visit')) ?></div>
              <div class="cn-muted small">
                <?= e((string)($v['scheduled_time'] ?? '')) ?>
                · Senior: <?= e((string)($v['senior_name'] ?? '')) ?>
              </div>
            </div>
            <div class="d-flex align-items-center gap-2">
              <a class="btn btn-outline-secondary btn-sm" href="/senior_care_system/pal/visit-detail.php?id=<?= (int)$v['id'] ?>">Message</a>
              <span class="badge text-bg-light"><?= e((string)$v['status']) ?></span>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h5 mb-2">Quick actions</h2>
    <div class="d-flex flex-wrap gap-2 mb-3">
      <a class="btn btn-primary btn-sm" href="/senior_care_system/pal/requests.php">View Requests</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/pal/schedule.php">My Schedule</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/pal/visits.php">Visit History</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/pal/profile.php">My Profile</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/pal/silverpoints.php">Cash Out Points</a>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

