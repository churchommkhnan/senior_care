<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

// Handle award/deduct form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $userId = (int)($_POST['user_id'] ?? 0);
        $amount = (int)($_POST['amount'] ?? 0);
        $type = $_POST['type'] ?? 'award';
        $note = trim((string)($_POST['note'] ?? ''));

        $stmt = $pdo->prepare("SELECT id, name, role FROM users WHERE id = :id AND role = 'senior'");
        $stmt->execute([':id' => $userId]);
        $senior = $stmt->fetch();

        if (!$senior) {
            flash_set('error', 'Senior not found.');
        } elseif ($amount <= 0) {
            flash_set('error', 'Amount must be greater than 0.');
        } else {
            $txType = $type === 'deduct' ? 'admin_deduct' : 'admin_award';
            $signedAmount = $type === 'deduct' ? -$amount : $amount;
            $desc = ($type === 'deduct' ? 'Admin adjustment (deduct): ' : 'Admin award: ') .
                ($note !== '' ? $note : 'Manual adjustment');

            $ins = $pdo->prepare(
                'INSERT INTO silverpoints_ledger
                 (user_id, transaction_type, amount, description, created_at)
                 VALUES (:uid, :tt, :amt, :desc, NOW())'
            );
            $ins->execute([
                ':uid' => $userId,
                ':tt' => $txType,
                ':amt' => $signedAmount,
                ':desc' => $desc,
            ]);

            flash_set('success', 'SilverPoints updated for ' . $senior['name'] . '.');
        }
    }
    header('Location: /senior_care_system/admin/silverpoints.php');
    exit;
}

// Optionally filter by senior
$selectedId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

$seniors = $pdo->query("SELECT id, name, email FROM users WHERE role='senior' ORDER BY name ASC")
               ->fetchAll();

$selectedSenior = null;
if ($selectedId > 0) {
    $st = $pdo->prepare("SELECT id, name, email FROM users WHERE id=:id AND role='senior'");
    $st->execute([':id' => $selectedId]);
    $selectedSenior = $st->fetch() ?: null;
}

$ledger = [];
$balance = null;
if ($selectedSenior) {
    $balance = getPointBalance($pdo, (int)$selectedSenior['id']);
    $lg = $pdo->prepare(
        'SELECT * FROM silverpoints_ledger
         WHERE user_id = :id
         ORDER BY created_at DESC, id DESC
         LIMIT 50'
    );
    $lg->execute([':id' => $selectedSenior['id']]);
    $ledger = $lg->fetchAll();
}

function adminSpClass(string $type): string {
    return match ($type) {
        'earned' => 'text-success',
        'spent' => 'text-danger',
        'gifted' => 'text-purple',
        'admin_award' => 'text-success',
        'admin_deduct' => 'text-danger',
        'refund' => 'text-warning',
        default => '',
    };
}

$title = 'Admin SilverPoints — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
  <div>
    <h1 class="h3 mb-1">SilverPoints (Admin)</h1>
    <p class="cn-muted mb-0 small">Award or deduct SilverPoints for seniors, and review their recent transactions.</p>
  </div>
</div>

<form method="get" class="row g-2 align-items-end mb-4">
  <div class="col-12 col-md-6">
    <label class="form-label">Choose Senior</label>
    <select name="user_id" class="form-select" required>
      <option value="">Select a senior…</option>
      <?php foreach ($seniors as $s): ?>
        <option value="<?= (int)$s['id'] ?>" <?= $selectedId === (int)$s['id'] ? 'selected' : '' ?>>
          <?= e((string)$s['name']) ?> (<?= e((string)$s['email']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-12 col-md-3">
    <button type="submit" class="btn btn-primary w-100 mt-3 mt-md-0">Load</button>
  </div>
</form>

<?php if ($selectedSenior): ?>
  <div class="row g-4 mb-4">
    <div class="col-12 col-lg-4">
      <div class="card h-100 border-0">
        <div class="card-body">
          <div class="cn-muted small mb-1">Senior</div>
          <div class="fw-semibold"><?= e((string)$selectedSenior['name']) ?></div>
          <div class="cn-muted small mb-2"><?= e((string)$selectedSenior['email']) ?></div>
          <div class="cn-muted small mb-1">Current balance</div>
          <div class="h3 mb-0"><?= e((string)$balance) ?> pts</div>
        </div>
      </div>
    </div>
    <div class="col-12 col-lg-8">
      <div class="card h-100">
        <div class="card-header bg-transparent">
          <span class="fw-semibold">Adjust SilverPoints</span>
        </div>
        <div class="card-body">
          <form method="post" class="row g-2 align-items-end">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="user_id" value="<?= (int)$selectedSenior['id'] ?>">
            <div class="col-12 col-md-4">
              <label class="form-label">Action</label>
              <select name="type" class="form-select">
                <option value="award">Award points</option>
                <option value="deduct">Deduct points</option>
              </select>
            </div>
            <div class="col-12 col-md-3">
              <label class="form-label">Amount</label>
              <input type="number" name="amount" class="form-control" min="1" required>
            </div>
            <div class="col-12 col-md-5">
              <label class="form-label">Reason (optional)</label>
              <input type="text" name="note" class="form-control" placeholder="e.g. Loyalty bonus, correction…">
            </div>
            <div class="col-12 mt-2">
              <button type="submit" class="btn btn-primary">Apply adjustment</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="card-header bg-transparent">
      <span class="fw-semibold">Recent SilverPoints activity</span>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
          <thead>
            <tr>
              <th>Date</th>
              <th>Type</th>
              <th>Amount</th>
              <th>Description</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($ledger)): ?>
              <tr><td colspan="4" class="text-center small cn-muted">No transactions found.</td></tr>
            <?php else: foreach ($ledger as $row): ?>
              <tr>
                <td><?= e(formatDate((string)($row['created_at'] ?? ''))) ?></td>
                <td><?= e((string)$row['transaction_type']) ?></td>
                <td class="<?= adminSpClass((string)$row['transaction_type']) ?>">
                  <?= $row['amount'] > 0 ? '+' : '' ?><?= e((string)$row['amount']) ?>
                </td>
                <td><?= e((string)($row['description'] ?? '')) ?></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

