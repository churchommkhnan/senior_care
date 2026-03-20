<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();

$stmt = $pdo->query('SELECT * FROM service_categories ORDER BY name ASC');
$services = $stmt->fetchAll();

$title = 'Services — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Available Services</h1>
<p class="cn-muted mb-4">
  Browse service categories. Choose one when you request a visit.
</p>

<div class="row g-3">
  <?php foreach ($services as $s): ?>
    <div class="col-12 col-md-6 col-lg-4">
      <div class="card border-0 h-100">
        <div class="card-body d-flex flex-column">
          <div class="fw-semibold mb-1"><?= e((string)$s['name']) ?></div>
          <?php if (!empty($s['description'])): ?>
            <div class="cn-muted small mb-2"><?= e((string)$s['description']) ?></div>
          <?php endif; ?>
          <div class="mt-auto d-flex justify-content-between align-items-center">
            <span class="badge text-bg-light border">
              <?= e((string)($s['base_points_cost'] ?? 0)) ?> pts
            </span>
            <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/senior/request-visit.php">
              Request this
            </a>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (empty($services)): ?>
    <div class="col-12">
      <div class="alert alert-info">No services configured yet.</div>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

