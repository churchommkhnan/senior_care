<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Gift points to senior (PointsManager: transfer + notifications to senior & proxies)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'gift') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $amount = max(1, (int)($_POST['amount'] ?? 0));
        $senderId = currentUserId();
        try {
            $pm = new PointsManager($pdo);
            $pm->giftPointsToSenior($senderId, $seniorId, $amount, 'Gift from ' . ($_SESSION['name'] ?? 'Family proxy'));
            applyPaymentHealth($pdo, $seniorId);
            flash_set('success', 'Gifted ' . $amount . ' points to ' . $seniorName . '.');
        } catch (Throwable $e) {
            flash_set('error', $e->getMessage());
        }
    }
    header('Location: /senior_care_system/proxy/silverpoints.php');
    exit;
}

$balance = getPointBalance($pdo, $seniorId);
$tier = getSilverTier($balance);

// Next tier calculation
$nextTierAt = $tier === 'Bronze' ? 500 : ($tier === 'Silver' ? 2000 : null);
$toNext = $nextTierAt ? max(0, $nextTierAt - $balance) : 0;
$progress = $nextTierAt ? min(100, (int)round(($balance / $nextTierAt) * 100)) : 100;

// Ledger
$stmt = $pdo->prepare(
    'SELECT * FROM silverpoints_ledger
     WHERE user_id=:id
     ORDER BY created_at DESC, id DESC
     LIMIT 100'
);
$stmt->execute([':id' => $seniorId]);
$rows = $stmt->fetchAll();

function spRowClass(string $type): string {
    return match ($type) {
        'earned' => 'text-success',
        'spent' => 'text-danger',
        'gifted' => 'text-purple',
        'admin' => 'text-warning',
        default => '',
    };
}

$title = 'SilverPoints — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">SilverPoints for <?= e($seniorName) ?></h1>

<div class="row g-4 mb-4">
  <div class="col-12 col-md-4">
    <div class="card border-0 h-100">
      <div class="card-body">
        <div class="cn-muted small mb-1">Current balance</div>
        <div class="display-6 mb-1"><?= e((string)$balance) ?></div>
        <span class="badge text-bg-light border"><?= e($tier) ?> tier</span>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-5">
    <div class="card border-0 h-100">
      <div class="card-body">
        <div class="cn-muted small mb-1">Progress to next tier</div>
        <div class="progress mb-1" style="height: 8px;">
          <div class="progress-bar" style="width: <?= $progress ?>%;"></div>
        </div>
        <?php if ($nextTierAt): ?>
          <div class="small cn-muted"><?= e((string)$toNext) ?> pts to <?= $tier === 'Bronze' ? 'Silver' : 'Gold' ?></div>
        <?php else: ?>
          <div class="small cn-muted">You’ve reached the highest tier.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-3">
    <div class="card border-0 h-100">
      <div class="card-body d-flex flex-column justify-content-between">
        <div>
          <div class="cn-muted small mb-1">Need more points?</div>
          <p class="small mb-2">You can top up points directly for <?= e($seniorName) ?>.</p>
        </div>
        <a class="btn btn-primary btn-sm" href="/senior_care_system/proxy/topup.php">Top-up points</a>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <div class="col-12 col-lg-5">
    <div class="card h-100">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Gift points to <?= e($seniorName) ?></span>
      </div>
      <div class="card-body">
        <p class="small cn-muted">Points will move from your proxy balance to your senior’s balance.</p>
        <form method="post" class="vstack gap-2">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="gift">
          <div>
            <label class="form-label">Amount</label>
            <input type="number" name="amount" class="form-control" min="1" required>
          </div>
          <button class="btn btn-primary" type="submit">Gift points</button>
          <div class="small cn-muted">Your current proxy balance: <?= e((string)getPointBalance($pdo, currentUserId())) ?> pts</div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-7">
    <div class="card h-100">
      <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Recent transactions</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0 align-middle table-sm">
            <thead>
              <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Amount</th>
                <th>Description</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($rows)): ?>
                <tr><td colspan="4" class="text-center small cn-muted">No transactions yet.</td></tr>
              <?php else: foreach ($rows as $r): ?>
                <tr>
                  <td><?= e(formatDate((string)($r['created_at'] ?? ''))) ?></td>
                  <td><?= e((string)($r['transaction_type'] ?? $r['type'] ?? '')) ?></td>
                  <td class="<?= spRowClass((string)($r['transaction_type'] ?? $r['type'] ?? '')) ?>">
                    <?= $r['amount'] > 0 ? '+' : '' ?><?= e((string)$r['amount']) ?>
                  </td>
                  <td><?= e((string)($r['description'] ?? '')) ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

