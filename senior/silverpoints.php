<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

$balance = getPointBalance($pdo, $userId);
$tier = getSilverTier($balance);

$stmt = $pdo->prepare(
    'SELECT * FROM silverpoints_ledger WHERE user_id=:id ORDER BY created_at DESC, id DESC LIMIT 100'
);
$stmt->execute([':id' => $userId]);
$entries = $stmt->fetchAll();

$title = 'SilverPoints — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">My SilverPoints</h1>
<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Balance</div>
        <div class="h3 mb-0"><?= e((string)$balance) ?> pts</div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Tier</div>
        <div class="h3 mb-0"><?= e($tier) ?></div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="card border-0 h-100">
      <div class="card-body d-flex flex-column justify-content-between">
        <div>
          <div class="cn-muted small mb-1">Need more points?</div>
          <p class="small mb-2">You can top up your SilverPoints using a card (demo).</p>
        </div>
        <a class="btn btn-primary btn-sm" href="/senior_care_system/senior/topup.php">Top up by Card</a>
      </div>
    </div>
  </div>
</div>

<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Date</th>
        <th>Type</th>
        <th>Amount</th>
        <th>Description</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($entries as $e): ?>
        <tr>
          <td class="cn-muted small"><?= e(formatDate((string)($e['created_at'] ?? ''))) ?></td>
          <td><?= e((string)$e['transaction_type']) ?></td>
          <td class="<?= ((int)($e['amount'] ?? 0) < 0) ? 'text-danger fw-semibold' : 'text-success fw-semibold' ?>">
            <?= e((string)$e['amount']) ?>
          </td>
          <td><?= e((string)($e['description'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($entries)): ?>
        <tr><td colspan="4" class="cn-muted small">No transactions yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

