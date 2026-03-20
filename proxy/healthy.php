<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Update at-risk flags/cancellations for the linked senior.
applyPaymentHealth($pdo, $seniorId);

$paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
$riskCount = 0;
$nextDeadline = null;
$riskList = [];

if ($paymentHealthEnabled) {
    $riskCountStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM visit_requests
         WHERE senior_id=:sid AND at_risk=1"
    );
    $riskCountStmt->execute([':sid' => $seniorId]);
    $riskCount = (int)$riskCountStmt->fetchColumn();

    $nextDeadlineStmt = $pdo->prepare(
        "SELECT MIN(grace_until) FROM visit_requests
         WHERE senior_id=:sid AND at_risk=1 AND grace_until IS NOT NULL"
    );
    $nextDeadlineStmt->execute([':sid' => $seniorId]);
    $nextDeadline = $nextDeadlineStmt->fetchColumn();

    $riskListStmt = $pdo->prepare(
        "SELECT vr.id, vr.grace_until, sc.name AS service_name
         FROM visit_requests vr
         JOIN service_categories sc ON sc.id=vr.service_category_id
         WHERE vr.senior_id=:sid AND vr.at_risk=1
         ORDER BY vr.grace_until ASC
         LIMIT 5"
    );
    $riskListStmt->execute([':sid' => $seniorId]);
    $riskList = $riskListStmt->fetchAll();
}

$title = 'Payment Health — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Payment Health</h1>
<p class="cn-muted mb-4">
  Managing care for <strong><?= e($seniorName) ?></strong>. Here are any visits needing points within a deadline.
</p>

<?php if (!$paymentHealthEnabled): ?>
  <div class="alert alert-warning">
    Payment Health is not available because your database schema is missing some columns.
    Please run the migration once as Admin.
  </div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
      <div class="card border-0 h-100">
        <div class="card-body">
          <div class="cn-muted small mb-1">At-risk visits</div>
          <div class="h3 mb-0"><?= e((string)$riskCount) ?></div>
        </div>
      </div>
    </div>
    <div class="col-12 col-md-8">
      <div class="card border-0 h-100">
        <div class="card-body">
          <div class="cn-muted small mb-1">Next deadline</div>
          <div class="h5 mb-0">
            <?php if (!empty($nextDeadline)): ?>
              <?= e(date('l, F j, Y', strtotime((string)$nextDeadline))) ?>
            <?php else: ?>
              None
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

  <?php if ($riskCount <= 0): ?>
    <div class="alert alert-success">No visits are currently at risk.</div>
  <?php else: ?>
    <div class="alert alert-warning">
      Action needed: gift/top-up points before the deadline to keep the visits secured.
    </div>

    <div class="table-responsive">
      <table class="table table-sm align-middle">
        <thead>
          <tr>
            <th>Service</th>
            <th>Due</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($riskList as $v): ?>
            <tr>
              <td class="fw-semibold"><?= e((string)($v['service_name'] ?? 'Visit')) ?></td>
              <td class="cn-muted small">
                <?= !empty($v['grace_until']) ? e(date('l, F j, Y', strtotime((string)$v['grace_until']))) : '' ?>
              </td>
              <td class="text-nowrap">
                <a class="btn btn-outline-primary btn-sm"
                   href="/senior_care_system/proxy/visit-detail.php?id=<?= (int)$v['id'] ?>">
                  View
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <div class="row g-2 mt-3">
    <div class="col-12 col-md-6">
      <a class="btn btn-primary w-100" href="/senior_care_system/proxy/silverpoints.php">Gift points</a>
    </div>
    <div class="col-12 col-md-6">
      <a class="btn btn-outline-primary w-100" href="/senior_care_system/proxy/topup.php">Top-up points</a>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

