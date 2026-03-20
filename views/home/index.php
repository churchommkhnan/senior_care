<?php
declare(strict_types=1);
?>

<?php $mode = (string) ($mode ?? 'senior'); ?>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
  <div>
    <h1 class="h3 mb-1">Home</h1>
    <p class="text-secondary mb-0">
      <?= htmlspecialchars($mode === 'pal'
        ? 'See what’s coming up, track your SilverPoints, and manage your visits.'
        : 'Browse services, schedule a visit, and track your visit history and SilverPoints.' ) ?>
    </p>
  </div>

  <div class="text-end">
    <div class="text-secondary small">Perspective: <strong><?= htmlspecialchars($mode) ?></strong></div>
    <?php if (!empty($user_id)): ?>
      <div class="text-secondary small">User ID: <strong><?= htmlspecialchars((string) $user_id) ?></strong></div>
    <?php endif; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="p-3 border border-secondary rounded bg-white">
      <div class="text-secondary small">Visits (total)</div>
      <div class="display-6"><?= htmlspecialchars((string) ($stats['visits_total'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="p-3 border border-secondary rounded bg-white">
      <div class="text-secondary small"><?= htmlspecialchars($mode === 'pal' ? 'Visits (accepted/live)' : 'Visits (requested)') ?></div>
      <div class="display-6"><?= htmlspecialchars((string) ($stats['visits_requested'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="p-3 border border-secondary rounded bg-white">
      <div class="text-secondary small">SilverPoints entries</div>
      <div class="display-6"><?= htmlspecialchars((string) ($stats['ledger_entries'] ?? 0)) ?></div>
    </div>
  </div>
</div>

<div class="d-flex align-items-center justify-content-between gap-3 mb-2">
  <h2 class="h5 mb-0">Services</h2>
  <a class="btn btn-primary btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=service-request">
    Schedule a Visit
  </a>
</div>
<p class="text-secondary mb-3">Pick a service to get started.</p>

<div class="row g-3">
  <?php foreach (($services ?? []) as $s): ?>
    <div class="col-12 col-md-6 col-lg-4">
      <div class="h-100 p-3 border border-secondary rounded bg-white">
        <div class="d-flex align-items-start justify-content-between gap-2">
          <div class="fw-semibold"><?= htmlspecialchars((string) ($s['name'] ?? 'Service')) ?></div>
          <span class="badge text-bg-primary">Active</span>
        </div>
        <?php if (!empty($s['description'])): ?>
          <div class="text-secondary small mt-2">
            <?= htmlspecialchars((string) $s['description']) ?>
          </div>
        <?php endif; ?>
        <div class="mt-3 d-flex flex-wrap gap-2">
          <a class="btn btn-outline-primary btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=service-request">
            Request this service
          </a>
          <a class="btn btn-outline-secondary btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=services">
            View all services
          </a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if (empty($services)): ?>
    <div class="col-12">
      <div class="alert alert-info border-secondary" role="status">
        No active services found yet.
      </div>
    </div>
  <?php endif; ?>
</div>

