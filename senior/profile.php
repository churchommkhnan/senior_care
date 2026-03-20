<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
        header('Location: /senior_care_system/senior/profile.php');
        exit;
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $address = trim((string) ($_POST['address'] ?? ''));

    $pdo->prepare(
        'UPDATE users SET name=:n, phone=:p, address=:a, updated_at=NOW() WHERE id=:id'
    )->execute([
        ':n' => $name,
        ':p' => $phone !== '' ? $phone : null,
        ':a' => $address !== '' ? $address : null,
        ':id' => $userId,
    ]);

    $pdo->prepare(
        'UPDATE senior_profiles
         SET comfort_preferences=:cp, allergies=:al, mobility_notes=:mn,
             vitals_bp=:bp, vitals_hr=:hr
         WHERE user_id=:id'
    )->execute([
        ':cp' => $_POST['comfort_preferences'] ?? null,
        ':al' => $_POST['allergies'] ?? null,
        ':mn' => $_POST['mobility_notes'] ?? null,
        ':bp' => $_POST['vitals_bp'] ?? null,
        ':hr' => $_POST['vitals_hr'] !== '' ? (int)$_POST['vitals_hr'] : null,
        ':id' => $userId,
    ]);

    flash_set('success', 'Profile updated.');
    header('Location: /senior_care_system/senior/profile.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id');
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch() ?: [];

$sp = $pdo->prepare('SELECT * FROM senior_profiles WHERE user_id=:id');
$sp->execute([':id' => $userId]);
$profile = $sp->fetch() ?: [];

// Payment Health: update at-risk flags/cancellations and show the current status.
applyPaymentHealth($pdo, $userId);

// Payment Health UI: only query when columns exist.
$paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
$paymentHealthEnabled = (bool)$paymentHealthEnabled;
cn_debug_log('H3', 'senior/profile.php:paymentHealthEnabled', 'payment health columns available', [
    'enabled' => $paymentHealthEnabled,
]);
$riskCount = 0;
$nextDeadline = null;
$riskList = [];
if ($paymentHealthEnabled) {
    $riskCountStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM visit_requests
         WHERE senior_id=:sid AND at_risk=1"
    );
    $riskCountStmt->execute([':sid' => $userId]);
    $riskCount = (int)$riskCountStmt->fetchColumn();

    $nextDeadlineStmt = $pdo->prepare(
        "SELECT MIN(grace_until) FROM visit_requests
         WHERE senior_id=:sid AND at_risk=1 AND grace_until IS NOT NULL"
    );
    $nextDeadlineStmt->execute([':sid' => $userId]);
    $nextDeadline = $nextDeadlineStmt->fetchColumn();

    $riskListStmt = $pdo->prepare(
        "SELECT vr.id, vr.grace_until, sc.name AS service_name
         FROM visit_requests vr
         JOIN service_categories sc ON sc.id=vr.service_category_id
         WHERE vr.senior_id=:sid AND vr.at_risk=1
         ORDER BY vr.grace_until ASC
         LIMIT 3"
    );
    $riskListStmt->execute([':sid' => $userId]);
    $riskList = $riskListStmt->fetchAll();
}

$title = 'My Profile — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">My Profile</h1>

<form method="post" class="row g-4">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Contact</h2>
    <div class="mb-2">
      <label class="form-label">Name</label>
      <input class="form-control" name="name" required value="<?= e((string)($user['name'] ?? '')) ?>">
    </div>
    <div class="mb-2">
      <label class="form-label">Phone</label>
      <input class="form-control" name="phone" value="<?= e((string)($user['phone'] ?? '')) ?>">
    </div>
    <div class="mb-2">
      <label class="form-label">Address</label>
      <textarea class="form-control" name="address" rows="2"><?= e((string)($user['address'] ?? '')) ?></textarea>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Comfort & Vitals</h2>
    <div class="mb-2">
      <label class="form-label">Comfort preferences</label>
      <textarea class="form-control" name="comfort_preferences" rows="2"><?= e((string)($profile['comfort_preferences'] ?? '')) ?></textarea>
    </div>
    <div class="mb-2">
      <label class="form-label">Allergies</label>
      <textarea class="form-control" name="allergies" rows="2"><?= e((string)($profile['allergies'] ?? '')) ?></textarea>
    </div>
    <div class="mb-2">
      <label class="form-label">Mobility notes</label>
      <textarea class="form-control" name="mobility_notes" rows="2"><?= e((string)($profile['mobility_notes'] ?? '')) ?></textarea>
    </div>
    <div class="row g-2">
      <div class="col-6">
        <label class="form-label">Blood pressure</label>
        <input class="form-control" name="vitals_bp" value="<?= e((string)($profile['vitals_bp'] ?? '')) ?>">
      </div>
      <div class="col-6">
        <label class="form-label">Heart rate</label>
        <input class="form-control" name="vitals_hr" type="number" min="0" value="<?= e((string)($profile['vitals_hr'] ?? '')) ?>">
      </div>
    </div>
  </div>

  <div class="col-12">
    <h2 class="h6 mb-2">Payment Health</h2>
    <?php if (!$paymentHealthEnabled): ?>
      <div class="cn-muted small mb-3">
        Payment Health is currently disabled because your database schema is missing some columns.
        Please run the admin migration to enable this feature.
      </div>
      <a class="btn btn-outline-primary btn-sm w-100" href="/senior_care_system/senior/silverpoints.php">View SilverPoints</a>
    <?php elseif ($riskCount <= 0): ?>
      <div class="cn-muted small mb-3">You are all set. No visits are currently at risk.</div>
      <a class="btn btn-outline-primary btn-sm w-100" href="/senior_care_system/senior/silverpoints.php">View SilverPoints</a>
    <?php else: ?>
      <div class="alert alert-warning small mb-3">
        <strong>Action needed.</strong>
        Some visits are at risk if the deadline passes.
      </div>
      <div class="cn-muted small mb-2">
        Visits at risk: <strong><?= e((string)$riskCount) ?></strong>
        <?php if (!empty($nextDeadline)): ?>
          · Next deadline: <strong><?= e(date('l, F j, Y', strtotime((string)$nextDeadline))) ?></strong>
        <?php endif; ?>
      </div>
      <div class="vstack gap-2 mb-3">
        <?php foreach ($riskList as $v): ?>
          <div class="d-flex justify-content-between align-items-center">
            <div class="small fw-semibold"><?= e((string)($v['service_name'] ?? 'Visit')) ?></div>
            <div class="small cn-muted"><?= !empty($v['grace_until']) ? e(date('l, F j, Y', strtotime((string)$v['grace_until']))) : '' ?></div>
          </div>
        <?php endforeach; ?>
      </div>
      <a class="btn btn-primary w-100" href="/senior_care_system/senior/topup.php">Top up SilverPoints</a>
    <?php endif; ?>
  </div>

  <div class="col-12">
    <button class="btn btn-primary" type="submit">Save changes</button>
  </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

