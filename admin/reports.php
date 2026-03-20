<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

// Simple high-level stats for now
$totalVisits = (int)$pdo->query('SELECT COUNT(*) FROM visit_requests')->fetchColumn();
$completedVisits = (int)$pdo->query("SELECT COUNT(*) FROM visit_requests WHERE status='completed'")->fetchColumn();
$totalPointsEarned = (int)$pdo->query("SELECT COALESCE(SUM(CASE WHEN amount>0 THEN amount END),0) FROM silverpoints_ledger")->fetchColumn();
$totalPointsSpent = (int)$pdo->query("SELECT COALESCE(SUM(CASE WHEN amount<0 THEN amount END),0) FROM silverpoints_ledger")->fetchColumn();

$title = 'Admin Reports — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Reports</h1>
<p class="cn-muted mb-4 small">High-level overview of visits and SilverPoints usage. You can expand this page later with more detailed charts.</p>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small">Total visits</div>
        <div class="h3 mb-0"><?= e((string)$totalVisits) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small">Completed visits</div>
        <div class="h3 mb-0"><?= e((string)$completedVisits) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small">Points earned</div>
        <div class="h3 mb-0"><?= e((string)$totalPointsEarned) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small">Points spent</div>
        <div class="h3 mb-0"><?= e((string)$totalPointsSpent) ?></div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

