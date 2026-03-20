<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

// Platform admin (first admin) receives insurance levy + cancellation fees
$platformAdminId = (int) ($pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);

$totalEarnings = 0;
$bySource = [];
$recentTx = [];

if ($platformAdminId > 0) {
    $st = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger
         WHERE user_id=:uid AND transaction_type='admin_award' AND amount>0"
    );
    $st->execute([':uid' => $platformAdminId]);
    $totalEarnings = (int) $st->fetchColumn();

    // Breakdown by description pattern
    $rows = $pdo->prepare(
        "SELECT amount, description, created_at, related_visit_id
         FROM silverpoints_ledger
         WHERE user_id=:uid AND transaction_type='admin_award' AND amount>0
         ORDER BY created_at DESC
         LIMIT 100"
    );
    $rows->execute([':uid' => $platformAdminId]);
    $recentTx = $rows->fetchAll();

    // Full totals by source (all time)
    $insStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger
         WHERE user_id=:uid AND transaction_type='admin_award' AND amount>0 AND description LIKE '%insurance_levy%'"
    );
    $insStmt->execute([':uid' => $platformAdminId]);
    $insuranceTotal = (int) $insStmt->fetchColumn();

    $cancelStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger
         WHERE user_id=:uid AND transaction_type='admin_award' AND amount>0 AND (description LIKE '%cancellation_fee%' OR description LIKE '%cancellation fee%')"
    );
    $cancelStmt->execute([':uid' => $platformAdminId]);
    $cancellationTotal = (int) $cancelStmt->fetchColumn();

    $otherStmt = $pdo->prepare(
        "SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger
         WHERE user_id=:uid AND transaction_type='admin_award' AND amount>0
           AND description NOT LIKE '%insurance_levy%' AND description NOT LIKE '%cancellation%'"
    );
    $otherStmt->execute([':uid' => $platformAdminId]);
    $otherTotal = (int) $otherStmt->fetchColumn();

    $bySource = [
        'Insurance levy (5% from visits)' => $insuranceTotal,
        'Cancellation fees' => $cancellationTotal,
        'Other' => $otherTotal,
    ];
}

$title = 'Platform Earnings — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Platform Earnings</h1>
<p class="cn-muted mb-4">SilverPoints earned by the platform from insurance levy (5% of completed visits) and late cancellation fees.</p>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small">Total earnings</div>
        <div class="h2 mb-0"><?= e((string)$totalEarnings) ?> pts</div>
      </div>
    </div>
  </div>
  <?php foreach ($bySource as $label => $amt): ?>
    <div class="col-12 col-md-4">
      <div class="card border-0">
        <div class="card-body">
          <div class="cn-muted small"><?= e($label) ?></div>
          <div class="h4 mb-0"><?= e((string)$amt) ?> pts</div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<h2 class="h5 mb-2">Recent transactions</h2>
<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Date</th>
        <th>Amount</th>
        <th>Source</th>
        <th>Visit</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($recentTx as $r): ?>
        <tr>
          <td class="cn-muted small"><?= e(formatDate((string)($r['created_at'] ?? ''))) ?></td>
          <td class="text-success fw-semibold">+<?= e((string)($r['amount'] ?? 0)) ?> pts</td>
          <td>
            <?php
              $d = (string)($r['description'] ?? '');
              if (strpos($d, 'insurance_levy') !== false) echo 'Insurance levy';
              elseif (strpos($d, 'cancellation') !== false) echo 'Cancellation fee';
              else echo e(mb_substr($d, 0, 40));
            ?>
          </td>
          <td><?= !empty($r['related_visit_id']) ? '#' . (int)$r['related_visit_id'] : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($recentTx)): ?>
        <tr><td colspan="4" class="cn-muted small">No platform earnings yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<p class="mt-3">
  <a href="/senior_care_system/admin/dashboard.php" class="btn btn-outline-primary btn-sm">← Back to Dashboard</a>
</p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
