<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

// Payment Health: keep at-risk flags accurate.
cn_debug_log('H1', 'senior/dashboard.php:before_applyPaymentHealth', 'calling applyPaymentHealth', ['userId' => $userId]);
applyPaymentHealth($pdo, $userId);
cn_debug_log('H1', 'senior/dashboard.php:after_applyPaymentHealth', 'applyPaymentHealth finished');

$stmt = $pdo->prepare('SELECT name FROM users WHERE id=:id');
$stmt->execute([':id' => $userId]);
$name = (string) ($stmt->fetchColumn() ?: ($_SESSION['name'] ?? 'Senior'));

$balance = getPointBalance($pdo, $userId);
$tier = getSilverTier($balance);

$todayVisits = $pdo->prepare(
    'SELECT vr.*, u.name AS pal_name, sc.name AS service_name
     FROM visit_requests vr
     LEFT JOIN users u ON u.id=vr.pal_id
     LEFT JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.senior_id=:sid AND vr.scheduled_date=CURDATE()
     ORDER BY vr.scheduled_time ASC'
);
$todayVisits->execute([':sid' => $userId]);
$today = $todayVisits->fetchAll();

$upcomingStmt = $pdo->prepare(
    'SELECT vr.*, sc.name AS service_name
     FROM visit_requests vr
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.senior_id=:sid AND vr.status IN (\'requested\',\'accepted\',\'active\')
     ORDER BY vr.scheduled_date, vr.scheduled_time
     LIMIT 5'
);
$upcomingStmt->execute([':sid' => $userId]);
$upcoming = $upcomingStmt->fetchAll();

$title = 'Senior Dashboard — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-6">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Welcome back</div>
        <h1 class="h4 mb-2"><?= e($name) ?></h1>
        <div class="cn-muted small">Membership tier: <strong><?= e($tier) ?></strong></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-6">
    <div class="card border-0">
      <div class="card-body d-flex justify-content-between align-items-center">
        <div>
          <div class="cn-muted small mb-1">SilverPoints balance</div>
          <div class="h3 mb-0"><?= e((string)$balance) ?> pts</div>
        </div>
        <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/silverpoints.php">View points</a>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <h2 class="h5 mb-2">Today’s visits</h2>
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
                <?php if (!empty($v['pal_name'])): ?>
                  · Pal: <?= e((string)$v['pal_name']) ?>
                <?php endif; ?>
              </div>
            </div>
            <span class="badge text-bg-light"><?= e((string)$v['status']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h5 mb-2">Quick actions</h2>
    <div class="d-flex flex-wrap gap-2 mb-3">
      <a class="btn btn-primary btn-sm" href="/senior_care_system/senior/request-visit.php">Request Visit</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/services.php">View Services</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/profile.php">My Profile</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/visits.php">My Visits</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/healthy.php">Healthy</a>
      <a class="btn btn-terracotta btn-sm" href="/senior_care_system/senior/emergency.php">Emergency</a>
    </div>

    <h2 class="h5 mb-2">Upcoming appointments</h2>
    <?php if (empty($upcoming)): ?>
      <div class="cn-muted small">No upcoming visits yet. Request one to get started.</div>
    <?php else: ?>
      <ul class="list-group">
        <?php foreach ($upcoming as $v): ?>
          <li class="list-group-item d-flex justify-content-between align-items-start">
            <div>
              <div class="fw-semibold"><?= e((string)($v['service_name'] ?? 'Visit')) ?></div>
              <div class="cn-muted small">
                <?= e((string)($v['scheduled_date'] ?? '')) ?>
                <?php if (!empty($v['scheduled_time'])): ?>
                  · <?= e((string)$v['scheduled_time']) ?>
                <?php endif; ?>
              </div>
            </div>
            <span class="badge text-bg-light"><?= e((string)$v['status']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

