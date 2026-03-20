<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

$id = (int)($_GET['id'] ?? 0);

// Payment Health: update at-risk flags/cancellations for this senior.
applyPaymentHealth($pdo, $seniorId);

$stmt = $pdo->prepare(
    'SELECT vr.*, sc.name AS service_name,
            p.name AS pal_name, p.bio AS pal_bio,
            (SELECT stars FROM ratings r WHERE r.visit_id=vr.id LIMIT 1) AS rating_stars,
            (SELECT comment FROM ratings r WHERE r.visit_id=vr.id LIMIT 1) AS rating_comment
     FROM visit_requests vr
     JOIN service_categories sc ON sc.id=vr.service_category_id
     LEFT JOIN pal_profiles pp ON pp.user_id=vr.pal_id
     LEFT JOIN users p ON p.id=vr.pal_id
     WHERE vr.id=:id AND vr.senior_id=:sid'
);
$stmt->execute([':id' => $id, ':sid' => $seniorId]);
$visit = $stmt->fetch();

if (!$visit) {
    flash_set('error', 'Visit not found.');
    header('Location: /senior_care_system/proxy/visits.php');
    exit;
}

$title = 'Visit details — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<a href="/senior_care_system/proxy/visits.php" class="btn btn-link btn-sm px-0 mb-3">&larr; Back to all visits</a>

<div class="card mb-3">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-start mb-2">
      <div>
        <h1 class="h5 mb-1"><?= e((string)($visit['service_name'] ?? 'Visit')) ?></h1>
        <div class="cn-muted small">
          <?= e((string)($visit['scheduled_date'] ?? '')) ?>
          <?= e((string)($visit['scheduled_time'] ?? '')) ?>
        </div>
      </div>
      <span class="badge text-bg-light"><?= e((string)$visit['status']) ?></span>
    </div>
    <div class="small mb-1">
      Urgency:
      <?php
        $urg = (string)($visit['urgency'] ?? 'low');
        $badge = $urg === 'high' ? 'danger' : ($urg === 'medium' ? 'warning' : 'success');
        $label = $urg === 'high' ? 'Urgent' : ucfirst($urg);
      ?>
      <span class="badge text-bg-<?= $badge ?>">
        <?= e($label) ?>
      </span>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-12 col-lg-7">
    <div class="card mb-3">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Task details</span>
      </div>
      <div class="card-body small">
        <p><strong>Description</strong><br><?= nl2br(e((string)($visit['description'] ?? ''))) ?></p>
        <p><strong>Estimated duration</strong><br><?= e(formatDuration((string)($visit['estimated_duration_hrs'] ?? ''))) ?></p>
        <p><strong>Frequency</strong><br><?= e((string)($visit['frequency'] ?? 'once')) ?></p>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Visit timeline</span>
      </div>
      <div class="card-body small">
        <p><strong>Check-in time</strong><br><?= e((string)($visit['checkin_time'] ?? '—')) ?></p>
        <p><strong>Check-out time</strong><br><?= e((string)($visit['checkout_time'] ?? '—')) ?></p>
        <p><strong>Pal notes</strong><br><?= nl2br(e((string)($visit['pal_notes'] ?? ''))) ?></p>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <div class="card mb-3">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Pal</span>
      </div>
      <div class="card-body small">
        <?php if (!empty($visit['pal_name'])): ?>
          <p class="mb-1"><strong><?= e((string)$visit['pal_name']) ?></strong></p>
          <p class="cn-muted mb-2"><?= nl2br(e((string)($visit['pal_bio'] ?? ''))) ?></p>
        <?php else: ?>
          <p class="cn-muted">No pal has accepted this visit yet.</p>
        <?php endif; ?>
        <?php if (!empty($visit['rating_stars'])): ?>
          <p class="mb-1"><strong>Your rating</strong><br><?= str_repeat('★', (int)$visit['rating_stars']) ?></p>
          <p class="small cn-muted"><?= nl2br(e((string)$visit['rating_comment'])) ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">SilverPoints</span>
      </div>
      <div class="card-body small">
        <p><strong>Escrow locked</strong><br><?= e((string)($visit['points_locked'] ?? '—')) ?> pts</p>
        <?php if (!empty($visit['at_risk']) && (int)$visit['at_risk'] === 1): ?>
          <p class="small cn-muted mb-0">
            Payment at risk until:
            <?= !empty($visit['grace_until']) ? e(date('l, F j, Y', strtotime((string)$visit['grace_until']))) : '' ?>
          </p>
        <?php else: ?>
          <p class="small cn-muted mb-0">Payment is secured.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

