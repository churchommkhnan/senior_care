<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $package = (int)($_POST['package'] ?? 0);
        $allowed = [100,300,500,1000];
        if (!in_array($package, $allowed, true)) {
            flash_set('error', 'Invalid package selected.');
        } else {
            // Fake payment success
            $ins = $pdo->prepare(
                'INSERT INTO silverpoints_ledger
                 (user_id,transaction_type,amount,description,created_at)
                 VALUES (:uid,"earned",:amt,:desc,NOW())'
            );
            $ins->execute([
                ':uid' => $seniorId,
                ':amt' => $package,
                ':desc' => 'Top-up by proxy ' . ($_SESSION['name'] ?? ''),
            ]);
            applyPaymentHealth($pdo, $seniorId);
            flash_set('success', 'Purchased ' . $package . ' points for ' . $seniorName . '.');
            header('Location: /senior_care_system/proxy/silverpoints.php');
            exit;
        }
    }
}

$title = 'Top-up SilverPoints — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Top-up points for <?= e($seniorName) ?></h1>
<p class="cn-muted mb-4">This is a simulated checkout. No real payment is processed.</p>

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
              <div class="cn-muted small">For <?= e($seniorName) ?></div>
            </div>
            <div class="fw-semibold"><?= $price ?></div>
          </div>
        </label>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Payment details</h2>
    <div class="vstack gap-2">
      <div>
        <label class="form-label">Name on card</label>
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
      <button class="btn btn-primary mt-2" type="submit">Complete purchase</button>
      <p class="small cn-muted mb-0">For demo only — no charges will be made.</p>
    </div>
  </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

