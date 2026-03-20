<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $stmt = $pdo->prepare(
            'UPDATE senior_profiles
             SET comfort_preferences=:cp, allergies=:al, mobility_notes=:mn,
                 emergency_contact_1_name=:c1n, emergency_contact_1_phone=:c1p,
                 emergency_contact_2_name=:c2n, emergency_contact_2_phone=:c2p
             WHERE user_id=:sid'
        );
        $stmt->execute([
            ':cp' => $_POST['comfort_preferences'] ?? null,
            ':al' => $_POST['allergies'] ?? null,
            ':mn' => $_POST['mobility_notes'] ?? null,
            ':c1n' => $_POST['ec1_name'] ?? null,
            ':c1p' => $_POST['ec1_phone'] ?? null,
            ':c2n' => $_POST['ec2_name'] ?? null,
            ':c2p' => $_POST['ec2_phone'] ?? null,
            ':sid' => $seniorId,
        ]);
        flash_set('success', 'Senior comfort and emergency info updated.');
    }
    header('Location: /senior_care_system/proxy/senior-profile.php');
    exit;
}

$uStmt = $pdo->prepare('SELECT * FROM users WHERE id=:id');
$uStmt->execute([':id' => $seniorId]);
$seniorUser = $uStmt->fetch() ?: [];

$pStmt = $pdo->prepare('SELECT * FROM senior_profiles WHERE user_id=:id');
$pStmt->execute([':id' => $seniorId]);
$profile = $pStmt->fetch() ?: [];

// Payment Health: update at-risk flags/cancellations and show the current status.
applyPaymentHealth($pdo, $seniorId);

// Payment Health UI: only query when columns exist.
$paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
$paymentHealthEnabled = (bool)$paymentHealthEnabled;
$riskCount = 0;
$nextDeadline = null;
$riskList = [];
cn_debug_log('H3', 'proxy/senior-profile.php:paymentHealthEnabled', 'payment health columns available', [
    'enabled' => $paymentHealthEnabled,
]);
if ($paymentHealthEnabled) {
    $riskCountStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM visit_requests
         WHERE senior_id=:sid AND at_risk=1"
    );
    $riskCountStmt->execute([':sid' => $seniorId]);
    $riskCount = (int)$riskCountStmt->fetchColumn();

    $nextDeadlineStmt = $pdo->prepare(
        "SELECT MIN(grace_until) FROM visit_requests
         WHERE senior_id=:sid AND at_risk=1 AND grace_until IS NOT NULL"
    );
    $nextDeadlineStmt->execute([':sid' => $seniorId]);
    $nextDeadline = $nextDeadlineStmt->fetchColumn();

    $riskListStmt = $pdo->prepare(
        "SELECT vr.id, vr.grace_until, sc.name AS service_name
         FROM visit_requests vr
         JOIN service_categories sc ON sc.id=vr.service_category_id
         WHERE vr.senior_id=:sid AND vr.at_risk=1
         ORDER BY vr.grace_until ASC
         LIMIT 3"
    );
    $riskListStmt->execute([':sid' => $seniorId]);
    $riskList = $riskListStmt->fetchAll();
}

$balance = getPointBalance($pdo, $seniorId);
$tier = getSilverTier($balance);

$title = 'Senior Profile — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Senior Profile</h1>
<p class="cn-muted mb-3">Viewing details for <?= e($seniorName) ?> (<?= e($seniorEmail) ?>).</p>

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Personal Info</h2>
    <dl class="row">
      <dt class="col-sm-4">Name</dt>
      <dd class="col-sm-8"><?= e((string)($seniorUser['name'] ?? '')) ?></dd>
      <dt class="col-sm-4">Email</dt>
      <dd class="col-sm-8"><?= e((string)($seniorUser['email'] ?? '')) ?></dd>
      <dt class="col-sm-4">Phone</dt>
      <dd class="col-sm-8"><?= e((string)($seniorUser['phone'] ?? '')) ?></dd>
      <dt class="col-sm-4">Address</dt>
      <dd class="col-sm-8"><?= e((string)($seniorUser['address'] ?? '')) ?></dd>
    </dl>

    <h2 class="h6 mb-2 mt-4">Membership Tier</h2>
    <div class="d-flex align-items-center gap-2">
      <span class="badge text-bg-light border"><?= e($tier) ?></span>
      <span class="cn-muted small"><?= e((string)$balance) ?> pts</span>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Health & Comfort</h2>
    <form method="post" class="vstack gap-2">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

      <div>
        <label class="form-label">Comfort preferences</label>
        <textarea class="form-control" name="comfort_preferences" rows="2"><?= e((string)($profile['comfort_preferences'] ?? '')) ?></textarea>
      </div>
      <div>
        <label class="form-label">Allergies</label>
        <textarea class="form-control" name="allergies" rows="2"><?= e((string)($profile['allergies'] ?? '')) ?></textarea>
      </div>
      <div>
        <label class="form-label">Mobility notes</label>
        <textarea class="form-control" name="mobility_notes" rows="2"><?= e((string)($profile['mobility_notes'] ?? '')) ?></textarea>
      </div>

      <h2 class="h6 mt-3 mb-2">Emergency contacts</h2>
      <div class="row g-2">
        <div class="col-6">
          <label class="form-label">Contact 1 name</label>
          <input class="form-control" name="ec1_name" value="<?= e((string)($profile['emergency_contact_1_name'] ?? '')) ?>">
        </div>
        <div class="col-6">
          <label class="form-label">Contact 1 phone</label>
          <input class="form-control" name="ec1_phone" value="<?= e((string)($profile['emergency_contact_1_phone'] ?? '')) ?>">
        </div>
        <div class="col-6">
          <label class="form-label">Contact 2 name</label>
          <input class="form-control" name="ec2_name" value="<?= e((string)($profile['emergency_contact_2_name'] ?? '')) ?>">
        </div>
        <div class="col-6">
          <label class="form-label">Contact 2 phone</label>
          <input class="form-control" name="ec2_phone" value="<?= e((string)($profile['emergency_contact_2_phone'] ?? '')) ?>">
        </div>
      </div>

      <h2 class="h6 mt-3 mb-2">Vitals</h2>
      <div class="row g-2">
        <div class="col-6">
          <label class="form-label">Blood pressure</label>
          <input class="form-control" value="<?= e((string)($profile['vitals_bp'] ?? '')) ?>" disabled>
        </div>
        <div class="col-6">
          <label class="form-label">Heart rate</label>
          <input class="form-control" value="<?= e((string)($profile['vitals_hr'] ?? '')) ?>" disabled>
        </div>
      </div>

      <button class="btn btn-primary mt-3" type="submit">Save comfort & contacts</button>
    </form>

    <div class="mt-4">
      <h2 class="h6 mb-2">Payment Health</h2>
      <?php if (!$paymentHealthEnabled): ?>
        <div class="cn-muted small mb-2">
          Payment Health is currently disabled because your database schema is missing some columns.
          Please run the admin migration to enable this feature.
        </div>
      <?php elseif ($riskCount <= 0): ?>
        <div class="cn-muted small mb-2">No visits are currently at risk.</div>
      <?php else: ?>
        <div class="alert alert-warning small mb-2">
          <strong>Action needed.</strong> Some visits have a payment deadline.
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
        <a class="btn btn-primary w-100" href="/senior_care_system/proxy/silverpoints.php">Gift points to secure</a>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

