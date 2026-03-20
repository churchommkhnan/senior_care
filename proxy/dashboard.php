<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Payment Health: keep at-risk flags accurate for this senior.
applyPaymentHealth($pdo, $seniorId);

// Metric: senior SilverPoints balance
$seniorBalance = getPointBalance($pdo, $seniorId);

// Metric: upcoming visits
$upcomingCountStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM visit_requests
     WHERE senior_id=:sid AND status IN ("requested","accepted","active")'
);
$upcomingCountStmt->execute([':sid' => $seniorId]);
$upcomingCount = (int) $upcomingCountStmt->fetchColumn();

// Metric: completed visits this month
$completedMonthStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM visit_requests
     WHERE senior_id=:sid AND status="completed"
       AND DATE_FORMAT(scheduled_date, "%Y-%m") = DATE_FORMAT(CURDATE(), "%Y-%m")'
);
$completedMonthStmt->execute([':sid' => $seniorId]);
$completedMonth = (int) $completedMonthStmt->fetchColumn();

// Metric: active pals count (distinct pal_id)
$activePalsStmt = $pdo->prepare(
    'SELECT COUNT(DISTINCT pal_id) FROM visit_requests
     WHERE senior_id=:sid AND pal_id IS NOT NULL'
);
$activePalsStmt->execute([':sid' => $seniorId]);
$activePals = (int) $activePalsStmt->fetchColumn();

// Upcoming visits list (next 3)
$upcomingStmt = $pdo->prepare(
    'SELECT vr.*, p.name AS pal_name, sc.name AS service_name
     FROM visit_requests vr
     LEFT JOIN users p ON p.id=vr.pal_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.senior_id=:sid AND vr.status IN ("requested","accepted","active")
     ORDER BY vr.scheduled_date, vr.scheduled_time
     LIMIT 3'
);
$upcomingStmt->execute([':sid' => $seniorId]);
$upcoming = $upcomingStmt->fetchAll();

// Recent activity (last 5)
$activityStmt = $pdo->prepare(
    'SELECT vr.*, sc.name AS service_name
     FROM visit_requests vr
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.senior_id=:sid
     ORDER BY vr.updated_at DESC, vr.created_at DESC
     LIMIT 5'
);
$activityStmt->execute([':sid' => $seniorId]);
$activity = $activityStmt->fetchAll();

$title = 'Proxy Dashboard — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-4 p-3 rounded-4" style="background:#FDEDE5;">
  <div class="fw-semibold mb-1" style="color:#C4714A;">Managing care for <?= e($seniorName) ?></div>
  <div class="cn-muted small">All views and actions here apply to this senior.</div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Senior SilverPoints</div>
        <div class="h4 mb-0"><?= e((string)$seniorBalance) ?> pts</div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Upcoming visits</div>
        <div class="h4 mb-0"><?= e((string)$upcomingCount) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Completed this month</div>
        <div class="h4 mb-0"><?= e((string)$completedMonth) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Active pals</div>
        <div class="h4 mb-0"><?= e((string)$activePals) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <h2 class="h5 mb-2">Upcoming visits</h2>
    <?php if (empty($upcoming)): ?>
      <div class="cn-muted small">No upcoming visits scheduled.</div>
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
    <h2 class="h5 mb-2">Recent activity</h2>
    <?php if (empty($activity)): ?>
      <div class="cn-muted small">No activity yet.</div>
    <?php else: ?>
      <ul class="list-group">
        <?php foreach ($activity as $a): ?>
          <li class="list-group-item">
            <div class="fw-semibold"><?= e((string)($a['service_name'] ?? 'Visit')) ?></div>
            <div class="cn-muted small">
              <?= e((string)$a['status']) ?> · <?= e(formatDate((string)($a['updated_at'] ?? $a['created_at'] ?? ''))) ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <h2 class="h5 mt-4 mb-2">Quick actions</h2>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-primary btn-sm" href="/senior_care_system/proxy/request-visit.php">Request Visit</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/proxy/senior-profile.php">View Senior Profile</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/proxy/healthy.php">Healthy</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/proxy/silverpoints.php">Manage Points</a>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/proxy/notifications.php">Notifications</a>
      <a class="btn btn-terracotta btn-sm" href="/senior_care_system/proxy/emergency.php">Emergency</a>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

