<?php
declare(strict_types=1);
?>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
  <div>
    <h1 class="h3 mb-1">SilverPoints</h1>
    <p class="text-secondary mb-0">Your balance and recent transactions.</p>
  </div>
  <div class="text-end">
    <div class="text-secondary small">User ID: <strong><?= htmlspecialchars((string) ($userId ?? 0)) ?></strong></div>
    <div class="h4 mb-0">Balance: <?= htmlspecialchars((string) ($balance ?? 0)) ?></div>
  </div>
</div>

<div class="table-responsive">
  <table class="table table-striped align-middle">
    <thead>
      <tr>
        <th>ID</th>
        <th>Visit</th>
        <th>Δ Points</th>
        <th>Type</th>
        <th>Reason</th>
        <th>Created</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach (($entries ?? []) as $e): ?>
        <tr>
          <td><?= htmlspecialchars((string) ($e['id'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string) ($e['related_visit_id'] ?? '')) ?></td>
          <td class="<?= ((int)($e['points_delta'] ?? 0) < 0) ? 'text-danger fw-semibold' : 'text-success fw-semibold' ?>">
            <?= htmlspecialchars((string) ($e['points_delta'] ?? 0)) ?>
          </td>
          <td><span class="badge text-bg-secondary"><?= htmlspecialchars((string) ($e['entry_type'] ?? '')) ?></span></td>
          <td style="max-width: 420px;"><?= htmlspecialchars((string) ($e['reason'] ?? '')) ?></td>
          <td class="text-secondary small"><?= htmlspecialchars((string) ($e['created_at'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>

      <?php if (empty($entries)): ?>
        <tr><td colspan="6" class="text-secondary">No transactions yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

