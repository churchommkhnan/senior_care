<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed. Please try again.');
    } else {
        $package = (int)($_POST['package'] ?? 0);
        $allowed = [100,300,500,1000];
        if (!in_array($package, $allowed, true)) {
            flash_set('error', 'Invalid package selected.');
        } else {
            // Demo payment only — no real charge.
            $ins = $pdo->prepare(
                'INSERT INTO silverpoints_ledger
                 (user_id, transaction_type, amount, description, created_at)
                 VALUES (:uid, "earned", :amt, :desc, NOW())'
            );
            $ins->execute([
                ':uid' => $userId,
                ':amt' => $package,
                ':desc' => 'Top-up by senior via card',
            ]);
            applyPaymentHealth($pdo, $userId);
            flash_set('success', 'Top-up completed: +' . $package . ' points to your balance.');
            header('Location: /senior_care_system/senior/silverpoints.php');
            exit;
        }
    }
}

$title = 'Top-up SilverPoints — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Top up SilverPoints by Card (Demo)</h1>
<p class="cn-muted mb-4">This is a demo page to simulate a card payment. No real charge is processed.</p>

<form method="post" class="row g-4">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Choose a package</h2>
    <div class="vstack gap-2">
      <?php
      $packages = [
          100 => '$5',
          300 => '$12',
          500 => '$18',
          1000 => '$30',
      ];
      foreach ($packages as $pts => $price): ?>
        <label class="card hover-shadow position-relative">
          <input type="radio" class="position-absolute top-0 end-0 m-2 form-check-input"
                 name="package" value="<?= $pts ?>" required>
          <div class="card-body d-flex justify-content-between align-items-center">
            <div>
              <div class="fw-semibold"><?= $pts ?> points</div>
              <div class="cn-muted small">Added directly to your SilverPoints balance</div>
            </div>
            <div class="fw-semibold"><?= $price ?></div>
          </div>
        </label>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Card details (demo)</h2>
    <div class="vstack gap-2">
      <div>
        <label class="form-label">Cardholder name</label>
        <input type="text" name="card_name" class="form-control" required>
      </div>
      <div>
        <label class="form-label">Card number</label>
        <input type="text" name="card_number" class="form-control" required>
      </div>
      <div class="row g-2">
        <div class="col-6">
          <label class="form-label">Expiry</label>
          <input type="text" name="expiry" class="form-control" placeholder="MM/YY" required>
        </div>
        <div class="col-6">
          <label class="form-label">CVV</label>
          <input type="password" name="cvv" class="form-control" required>
        </div>
      </div>
      <button class="btn btn-primary mt-2" type="submit">Confirm top-up</button>
      <p class="small cn-muted mb-0">Demo only — no real payment is processed.</p>
    </div>
  </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

