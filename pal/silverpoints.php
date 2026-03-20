<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

// Cash-out plumbing: destination (bank/wallet) + requests snapshot.
// Money transfer is still "simulated" unless you wire a real payment provider.
// Conversion used for display: 1 point = $0.05 (based on existing top-up mapping).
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
$cashOutMin = 200;

$cnMask = static function (string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    // Keep last 4 chars, mask the rest.
    if (mb_strlen($v) <= 4) return str_repeat('*', max(0, mb_strlen($v) - 1)) . mb_substr($v, -1);
    return str_repeat('*', mb_strlen($v) - 4) . mb_substr($v, -4);
};

$earnedStmt = $pdo->prepare(
    "SELECT COALESCE(SUM(amount),0)
     FROM silverpoints_ledger
     WHERE user_id=:uid AND transaction_type='earned'"
);

$earnedStmt->execute([':uid' => $userId]);
$earnedBalance = (int) $earnedStmt->fetchColumn();

$destStmt = $pdo->prepare(
    'SELECT * FROM cashout_destinations
     WHERE pal_id=:pid AND status="active"
     ORDER BY is_default DESC, updated_at DESC, created_at DESC
     LIMIT 1'
);
$destStmt->execute([':pid' => $userId]);
$defaultDest = $destStmt->fetch();

// Handle destination save and cash-out request.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $action = (string) ($_POST['action'] ?? 'request_cashout');

        if ($action === 'save_destination') {
            $destinationType = (string) ($_POST['destination_type'] ?? 'bank');
            $destinationType = $destinationType === 'wallet' ? 'wallet' : 'bank';

            $destinationLabel = trim((string) ($_POST['destination_label'] ?? ''));
            $isDefault = isset($_POST['is_default']) ? 1 : 0;

            $provider = trim((string) ($_POST['provider'] ?? ''));
            $walletAddress = trim((string) ($_POST['wallet_address'] ?? ''));

            $bankName = trim((string) ($_POST['bank_name'] ?? ''));
            $accountHolder = trim((string) ($_POST['account_holder'] ?? ''));
            $accountNumber = trim((string) ($_POST['account_number'] ?? ''));
            $routingOrIban = trim((string) ($_POST['routing_or_iban'] ?? ''));

            // Server-side validation based on type.
            if ($destinationType === 'bank') {
                if ($bankName === '' || $accountHolder === '' || $accountNumber === '') {
                    flash_set('error', 'Bank destination requires bank name, account holder, and account number.');
                } else {
                    $pdo->beginTransaction();
                    try {
                        if ($isDefault === 1) {
                            $pdo->prepare('UPDATE cashout_destinations SET is_default=0, updated_at=NOW() WHERE pal_id=:pid')
                                ->execute([':pid' => $userId]);
                        }
                        $ins = $pdo->prepare(
                            'INSERT INTO cashout_destinations
                             (pal_id, destination_type, provider, bank_name, account_holder, account_number, routing_or_iban, wallet_address, destination_label, is_default, status, created_at, updated_at)
                             VALUES
                             (:pid, :type, :provider, :bank_name, :holder, :acct_no, :routing, NULL, :label, :is_default, "active", NOW(), NOW())'
                        );
                        $ins->execute([
                            ':pid' => $userId,
                            ':type' => $destinationType,
                            ':provider' => null,
                            ':bank_name' => $bankName,
                            ':holder' => $accountHolder,
                            ':acct_no' => $accountNumber,
                            ':routing' => $routingOrIban !== '' ? $routingOrIban : null,
                            ':label' => $destinationLabel !== '' ? $destinationLabel : ($bankName . ' - ' . $accountHolder),
                            ':is_default' => $isDefault,
                        ]);
                        $pdo->commit();
                        flash_set('success', 'Cash-out destination saved.');
                        header('Location: /senior_care_system/pal/silverpoints.php');
                        exit;
                    } catch (Throwable $e) {
                        $pdo->rollBack();
                        flash_set('error', 'Could not save destination: ' . $e->getMessage());
                    }
                }
            } else { // wallet
                if ($provider === '' || $walletAddress === '') {
                    flash_set('error', 'Wallet destination requires provider and wallet address.');
                } else {
                    $pdo->beginTransaction();
                    try {
                        if ($isDefault === 1) {
                            $pdo->prepare('UPDATE cashout_destinations SET is_default=0, updated_at=NOW() WHERE pal_id=:pid')
                                ->execute([':pid' => $userId]);
                        }
                        $ins = $pdo->prepare(
                            'INSERT INTO cashout_destinations
                             (pal_id, destination_type, provider, bank_name, account_holder, account_number, routing_or_iban, wallet_address, destination_label, is_default, status, created_at, updated_at)
                             VALUES
                             (:pid, :type, :provider, NULL, NULL, NULL, NULL, :wallet_address, :label, :is_default, "active", NOW(), NOW())'
                        );
                        $ins->execute([
                            ':pid' => $userId,
                            ':type' => $destinationType,
                            ':provider' => $provider,
                            ':wallet_address' => $walletAddress,
                            ':label' => $destinationLabel !== '' ? $destinationLabel : ($provider . ' - ' . $walletAddress),
                            ':is_default' => $isDefault,
                        ]);
                        $pdo->commit();
                        flash_set('success', 'Cash-out destination saved.');
                        header('Location: /senior_care_system/pal/silverpoints.php');
                        exit;
                    } catch (Throwable $e) {
                        $pdo->rollBack();
                        flash_set('error', 'Could not save destination: ' . $e->getMessage());
                    }
                }
            }
        }

        if ($action === 'request_cashout') {
            $amount = (int) ($_POST['amount'] ?? 0);
            if ($amount <= 0) {
                flash_set('error', 'Enter a valid amount.');
            } elseif ($amount < $cashOutMin) {
                flash_set('error', 'Cash-out minimum is ' . $cashOutMin . ' points.');
            } elseif ($amount > $earnedBalance) {
                flash_set('error', 'Insufficient earned points for this cash-out.');
            } else {
                // Must have a default destination.
                if (empty($defaultDest) || empty((int)($defaultDest['id'] ?? 0))) {
                    flash_set('error', 'Please add a bank/wallet destination first, then request cash-out.');
                } else {
                    $cashAmount = (float) round($amount * $usdPerPoint, 2);
                    try {
                        $pm = new PointsManager($pdo);
                        $token = $pm->requestCashOut($userId, $amount);

                        // Snapshot (masked destination value).
                        $destType = (string)$defaultDest['destination_type'];
                        $destLabel = (string)($defaultDest['destination_label'] ?? '');
                        $destValue = '';
                        if ($destType === 'bank') {
                            $destValue = 'Account ' . $cnMask((string)($defaultDest['account_number'] ?? ''));
                        } else {
                            $destValue = (string)($defaultDest['provider'] ?? '') . ' ' . $cnMask((string)($defaultDest['wallet_address'] ?? ''));
                        }

                        $insReq = $pdo->prepare(
                            'INSERT INTO cashout_requests
                             (cashout_token, pal_id, destination_id, destination_type, destination_label, destination_value, amount_points, cash_amount, status, requested_at)
                             VALUES
                             (:token, :pid, :did, :dtype, :dlabel, :dvalue, :points, :cash, "pending", NOW())'
                        );
                        $insReq->execute([
                            ':token' => $token,
                            ':pid' => $userId,
                            ':did' => (int)$defaultDest['id'],
                            ':dtype' => $destType,
                            ':dlabel' => $destLabel !== '' ? $destLabel : null,
                            ':dvalue' => $destValue !== '' ? $destValue : null,
                            ':points' => $amount,
                            ':cash' => $cashAmount,
                        ]);

                        flash_set(
                            'success',
                            'Cash-out request submitted for ' . $amount . ' pts (~$' . number_format($cashAmount, 2) . '). Admin will review within 24 hours.'
                        );
                    } catch (Throwable $e) {
                        flash_set('error', $e->getMessage());
                    }
                }
            }
        }
    }
    header('Location: /senior_care_system/pal/silverpoints.php');
    exit;
}

$balance = getPointBalance($pdo, $userId);
$tier = getSilverTier($balance);

$stmt = $pdo->prepare(
    'SELECT * FROM silverpoints_ledger WHERE user_id=:id ORDER BY created_at DESC LIMIT 100'
);
$stmt->execute([':id' => $userId]);
$entries = $stmt->fetchAll();

$title = 'SilverPoints — Pal — CareNest';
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
    <div class="card border-0">
      <div class="card-body">
        <div class="cn-muted small mb-1">Cash out (min <?= e((string)$cashOutMin) ?> pts)</div>
        <div class="cn-muted small mb-2">Earned: <?= e((string)$earnedBalance) ?> pts</div>
        <?php $disabled = $earnedBalance < $cashOutMin || empty($defaultDest); ?>
        <form method="post" class="d-flex gap-2">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="request_cashout">
          <input class="form-control" type="number" name="amount" min="<?= e((string)$cashOutMin) ?>" max="<?= e((string)$earnedBalance) ?>" placeholder="Points" step="1">
          <button class="btn btn-primary btn-sm" type="submit" <?= $disabled ? 'disabled' : '' ?>>Request</button>
        </form>
        <div class="cn-muted small mt-1">
          1 point = $<?= e((string)$usdPerPoint) ?> · 200 points ~= $10.00
        </div>
        <?php if ($earnedBalance < $cashOutMin): ?>
          <div class="cn-muted small mt-1">Earn at least <?= e((string)$cashOutMin) ?> points from completed visits to cash out.</div>
        <?php elseif (empty($defaultDest)): ?>
          <div class="cn-muted small mt-1">Add a bank/wallet destination before requesting cash-out.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 mb-4">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
      <div>
        <h2 class="h5 mb-1">Cash-out destination</h2>
        <div class="cn-muted small">This is where the approved money will be sent (real payout requires external integration).</div>
      </div>
      <div class="cn-muted small">
        <?php if (!empty($defaultDest)): ?>
          Default: <?= e((string)($defaultDest['destination_label'] ?? ($defaultDest['destination_type'] ?? 'Destination'))) ?>
        <?php else: ?>
          No default destination yet.
        <?php endif; ?>
      </div>
    </div>

    <form method="post" class="row g-3" id="cashout-destination-form">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="save_destination">

      <div class="col-12 col-md-6">
        <label class="form-label">Destination type</label>
        <select class="form-select" name="destination_type" id="destination_type">
          <option value="bank">Bank transfer</option>
          <option value="wallet">Wallet / provider</option>
        </select>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Destination label (optional)</label>
        <input class="form-control" type="text" name="destination_label" placeholder="e.g., My Bank / My Wallet" />
      </div>

      <div class="col-12">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="is_default" value="1" id="is_default" checked>
          <label class="form-check-label" for="is_default">Set as default</label>
        </div>
      </div>

      <div class="col-12 col-md-6 bank-field">
        <label class="form-label">Bank name</label>
        <input class="form-control" type="text" name="bank_name" placeholder="e.g., Banque XYZ">
      </div>
      <div class="col-12 col-md-6 bank-field">
        <label class="form-label">Account holder</label>
        <input class="form-control" type="text" name="account_holder" placeholder="Account holder name">
      </div>
      <div class="col-12 col-md-6 bank-field">
        <label class="form-label">Account number</label>
        <input class="form-control" type="text" name="account_number" placeholder="Your account number">
      </div>
      <div class="col-12 col-md-6 bank-field">
        <label class="form-label">Routing / IBAN (optional)</label>
        <input class="form-control" type="text" name="routing_or_iban" placeholder="Routing number or IBAN">
      </div>

      <div class="col-12 col-md-6 wallet-field">
        <label class="form-label">Provider</label>
        <input class="form-control" type="text" name="provider" placeholder="e.g., PayPal / Vodafone Cash">
      </div>
      <div class="col-12 col-md-6 wallet-field">
        <label class="form-label">Wallet address</label>
        <input class="form-control" type="text" name="wallet_address" placeholder="Wallet address / phone / email">
      </div>

      <div class="col-12">
        <button class="btn btn-outline-primary" type="submit">Save destination</button>
      </div>
    </form>
  </div>
</div>

<script>
  (function(){
    const sel = document.getElementById('destination_type');
    const bankFields = document.querySelectorAll('.bank-field');
    const walletFields = document.querySelectorAll('.wallet-field');
    function sync(){
      const v = sel ? sel.value : 'bank';
      const showBank = v === 'bank';
      bankFields.forEach(el => el.style.display = showBank ? '' : 'none');
      walletFields.forEach(el => el.style.display = showBank ? 'none' : '');
    }
    if (sel) sel.addEventListener('change', sync);
    sync();
  })();
</script>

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

