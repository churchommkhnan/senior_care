<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();
$adminId = currentUserId();

// Cash-out plumbing tables (created defensively for existing installs)
$pdo->exec("
CREATE TABLE IF NOT EXISTS cashout_destinations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pal_id INT UNSIGNED NOT NULL,
  destination_type ENUM('bank','wallet') NOT NULL,
  provider VARCHAR(120) NULL,
  bank_name VARCHAR(160) NULL,
  account_holder VARCHAR(160) NULL,
  account_number VARCHAR(64) NULL,
  routing_or_iban VARCHAR(64) NULL,
  wallet_address VARCHAR(255) NULL,
  destination_label VARCHAR(200) NULL,
  is_default BOOLEAN NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_cashout_dest_pal (pal_id),
  KEY idx_cashout_dest_default (pal_id, is_default)
) ENGINE=InnoDB
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS cashout_requests (
  cashout_token VARCHAR(40) NOT NULL,
  pal_id INT UNSIGNED NOT NULL,
  destination_id INT UNSIGNED NULL,
  destination_type ENUM('bank','wallet') NOT NULL,
  destination_label VARCHAR(200) NULL,
  destination_value VARCHAR(255) NULL,
  amount_points INT UNSIGNED NOT NULL,
  cash_amount DECIMAL(12,2) NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  admin_id INT UNSIGNED NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (cashout_token),
  KEY idx_cashout_req_pal (pal_id),
  KEY idx_cashout_req_status (status)
) ENGINE=InnoDB
");

$usdPerPoint = 0.05;

// Handle approve/reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (csrf_validate($_POST['_csrf'] ?? null)) {
        $action = (string) ($_POST['action'] ?? '');
        $token = trim((string) ($_POST['token'] ?? ''));
        if ($token !== '' && strlen($token) === 32) {
            try {
                $pm = new PointsManager($pdo);
                if ($action === 'approve') {
                    $pm->adminApproveCashOut($adminId, $token);
                    $pdo->prepare(
                        'UPDATE cashout_requests
                         SET status="approved", admin_id=:aid, resolved_at=NOW()
                         WHERE cashout_token=:t'
                    )->execute([':aid' => $adminId, ':t' => $token]);
                    flash_set('success', 'Cash-out approved.');
                } elseif ($action === 'reject') {
                    $pm->adminRejectCashOut($adminId, $token);
                    $pdo->prepare(
                        'UPDATE cashout_requests
                         SET status="rejected", admin_id=:aid, resolved_at=NOW()
                         WHERE cashout_token=:t'
                    )->execute([':aid' => $adminId, ':t' => $token]);
                    flash_set('success', 'Cash-out rejected and points refunded.');
                }
            } catch (Throwable $e) {
                flash_set('error', $e->getMessage());
            }
        }
    }
    header('Location: /senior_care_system/admin/cashout-requests.php');
    exit;
}

// List pending cash-out requests (not yet resolved)
$stmt = $pdo->query(
    "SELECT sl.id, sl.user_id, sl.amount, sl.description, sl.created_at
     FROM silverpoints_ledger sl
     WHERE sl.transaction_type = 'spent'
       AND sl.amount < 0
       AND sl.description LIKE 'cashout_pending:%'
     ORDER BY sl.created_at DESC"
);
$rows = $stmt->fetchAll();

$ledgerPending = [];
foreach ($rows as $r) {
    $desc = (string) ($r['description'] ?? '');
    if (!preg_match('/cashout_pending:([a-f0-9]{32})/', $desc, $m)) continue;
    $token = $m[1];

    // Check if already resolved
    $chk = $pdo->prepare(
        "SELECT COUNT(*) FROM silverpoints_ledger
         WHERE description LIKE :needle"
    );
    $chk->execute([':needle' => '%cashout_resolved:' . $token . '%']);
    if ((int) $chk->fetchColumn() > 0) continue;

    $ledgerPending[] = [
        'id' => (int) $r['id'],
        'pal_id' => (int) $r['user_id'],
        'amount_points' => (int) abs($r['amount']),
        'token' => $token,
        'created_at' => (string) ($r['created_at'] ?? ''),
    ];
}

// Load snapshots from cashout_requests (if available)
$snapByToken = [];
$tokens = array_values(array_unique(array_column($ledgerPending, 'token')));
if (!empty($tokens)) {
    $placeholders = implode(',', array_fill(0, count($tokens), '?'));
    $snapStmt = $pdo->prepare(
        "SELECT cashout_token, destination_label, destination_value, destination_type, amount_points, cash_amount, requested_at
         FROM cashout_requests
         WHERE cashout_token IN ($placeholders)"
    );
    $snapStmt->execute($tokens);
    foreach ($snapStmt->fetchAll() as $s) {
        $t = (string)($s['cashout_token'] ?? '');
        if ($t !== '') {
            $snapByToken[$t] = $s;
        }
    }
}

// Prepare output list
$pending = [];
foreach ($ledgerPending as $lp) {
    $token = (string)$lp['token'];
    $snap = $snapByToken[$token] ?? null;
    $amountPoints = (int)($snap['amount_points'] ?? $lp['amount_points']);
    $cashAmount = (float)($snap['cash_amount'] ?? ($lp['amount_points'] * $usdPerPoint));
    $destinationLabel = (string)($snap['destination_label'] ?? '');
    $destinationValue = (string)($snap['destination_value'] ?? '');
    $requestedAt = (string)($snap['requested_at'] ?? $lp['created_at']);

    $pending[] = [
        'pal_id' => $lp['pal_id'],
        'amount_points' => $amountPoints,
        'cash_amount' => $cashAmount,
        'destination_label' => $destinationLabel,
        'destination_value' => $destinationValue,
        'requested_at' => $requestedAt,
        'token' => $token,
    ];
}

// Get pal names
$palIds = array_unique(array_column($pending, 'pal_id'));
$palNames = [];
if (!empty($palIds)) {
    $placeholders = implode(',', array_fill(0, count($palIds), '?'));
    $nameStmt = $pdo->prepare("SELECT id, name FROM users WHERE id IN ($placeholders)");
    $nameStmt->execute(array_values($palIds));
    foreach ($nameStmt->fetchAll() as $n) {
        $palNames[(int) $n['id']] = (string) ($n['name'] ?? 'Unknown');
    }
}

$title = 'Cash-out Requests — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Cash-out Requests</h1>
<p class="cn-muted mb-4">Pals request to convert earned points into rewards. Approve or reject within 24 hours.</p>

<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Pal</th>
        <th>Points</th>
        <th>Estimated cash</th>
        <th>Destination</th>
        <th>Requested</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($pending as $p): ?>
        <tr>
          <td><?= e($palNames[$p['pal_id']] ?? 'Pal #' . $p['pal_id']) ?></td>
          <td class="fw-semibold"><?= e((string)$p['amount_points']) ?> pts</td>
          <td class="fw-semibold text-success"><?= '$' . e(number_format((float)$p['cash_amount'], 2)) ?></td>
          <td class="cn-muted small">
            <?= e((string)($p['destination_label'] ?: ($p['destination_value'] ?: '—')) ) ?>
            <?php if (!empty($p['destination_value'])): ?>
              <div><?= e($p['destination_value']) ?></div>
            <?php endif; ?>
          </td>
          <td class="cn-muted small"><?= e(formatDate($p['requested_at'])) ?></td>
          <td class="d-flex gap-2">
            <form method="post" class="d-inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="approve">
              <input type="hidden" name="token" value="<?= e($p['token']) ?>">
              <button class="btn btn-primary btn-sm" type="submit">Approve</button>
            </form>
            <form method="post" class="d-inline">
              <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="reject">
              <input type="hidden" name="token" value="<?= e($p['token']) ?>">
              <button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Reject and refund points?">Reject</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($pending)): ?>
        <tr><td colspan="6" class="cn-muted small">No pending cash-out requests.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<p class="cn-muted small">
  <a href="/senior_care_system/admin/dashboard.php">← Back to Dashboard</a>
</p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
