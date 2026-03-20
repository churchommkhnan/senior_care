<?php
declare(strict_types=1);
?>
<?php $mode = (string) ($dashboard_mode ?? 'senior'); ?>
<div class="d-flex align-items-start justify-content-between gap-3">
  <div>
    <h1 class="h3 mb-3"><?= htmlspecialchars($mode === 'pal' ? 'Pal Dashboard' : 'Senior Dashboard') ?></h1>
    <p class="text-secondary mb-0">
      <?= htmlspecialchars($mode === 'pal'
        ? 'Track assigned visits, complete tasks, and earn SilverPoints from released escrow.'
        : 'Request services, discover verified pals, and track visit lifecycle + SilverPoints.' ) ?>
    </p>
  </div>
  <div class="text-end">
    <div class="text-secondary small">Mode: <strong><?= htmlspecialchars($mode) ?></strong></div>
    <?php if (!empty($user_id)): ?>
      <div class="text-secondary small">User ID: <strong><?= htmlspecialchars((string) $user_id) ?></strong></div>
    <?php endif; ?>
  </div>
</div>

<hr class="border-secondary" />

<div class="row g-3 <?= $mode === 'pal' ? 'pal-ui' : '' ?>">
  <div class="col-12 col-md-6">
    <div class="p-3 bg-black border border-secondary rounded">
      <div class="text-secondary small">Visits (total)</div>
      <div class="display-6"><?= htmlspecialchars((string) ($stats['visits_total'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-12 col-md-6">
    <div class="p-3 bg-black border border-secondary rounded">
      <div class="text-secondary small"><?= htmlspecialchars($mode === 'pal' ? 'Visits (accepted/live)' : 'Visits (requested)') ?></div>
      <div class="display-6"><?= htmlspecialchars((string) ($stats['visits_requested'] ?? 0)) ?></div>
    </div>
  </div>
  <div class="col-12 col-md-6">
    <div class="p-3 bg-black border border-secondary rounded">
      <div class="text-secondary small">SilverPoints ledger entries</div>
      <div class="display-6"><?= htmlspecialchars((string) ($stats['ledger_entries'] ?? 0)) ?></div>
    </div>
  </div>

  <div class="col-12 col-md-6">
    <div class="p-3 bg-black border border-secondary rounded">
      <div class="text-secondary small">Quick Links</div>
      <div class="d-flex flex-wrap gap-2 mt-2">
        <a class="btn btn-outline-light btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=service-request">New Service Request</a>
        <a class="btn btn-outline-light btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=pal-discovery">Pal Discovery</a>
        <a class="btn btn-outline-light btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits">Visits</a>
      </div>
    </div>
  </div>
</div>

