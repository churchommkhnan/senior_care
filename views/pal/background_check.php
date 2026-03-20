<?php
declare(strict_types=1);
?>

<h1 class="h3 mb-2">Background Check Status</h1>
<p class="text-secondary mb-3">
  This page shows your latest background check records. Admins manage verification.
</p>

<div class="table-responsive">
  <table class="table table-striped align-middle">
    <thead>
      <tr>
        <th>ID</th>
        <th>Status</th>
        <th>Provider Ref</th>
        <th>Completed At</th>
        <th>Created</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach (($background_checks ?? []) as $bc): ?>
        <?php
          $st = (string) ($bc['status'] ?? '');
          $badge = match ($st) {
            'passed' => 'text-bg-success',
            'failed' => 'text-bg-danger',
            default => 'text-bg-secondary',
          };
        ?>
        <tr>
          <td><?= htmlspecialchars((string) ($bc['id'] ?? '')) ?></td>
          <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($st) ?></span></td>
          <td><?= htmlspecialchars((string) ($bc['provider_reference'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string) ($bc['completed_at'] ?? '')) ?></td>
          <td class="text-secondary small"><?= htmlspecialchars((string) ($bc['created_at'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>

      <?php if (empty($background_checks)): ?>
        <tr><td colspan="5" class="text-secondary">No background checks found yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

