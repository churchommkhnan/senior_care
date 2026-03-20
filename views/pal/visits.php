<?php
declare(strict_types=1);
?>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
  <div>
    <h1 class="h3 mb-1">Upcoming Service Requests</h1>
    <p class="text-secondary mb-0">
      Accept a request, check in with geofence, start the visit, then complete it to earn SilverPoints.
    </p>
  </div>
  <div class="text-end">
    <div class="text-secondary small">Pal ID: <strong><?= htmlspecialchars((string) ($palId ?? 0)) ?></strong></div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="p-3 border border-secondary rounded bg-white">
      <div class="text-secondary small">Available (requested)</div>
      <div class="h3 mb-0">
        <?= htmlspecialchars((string) count(array_filter(($visits ?? []), fn($v) => (string)($v['status'] ?? '') === 'requested'))) ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="p-3 border border-secondary rounded bg-white">
      <div class="text-secondary small">Assigned to you</div>
      <div class="h3 mb-0">
        <?php
          $pid = (int) ($palId ?? 0);
          $assignedCount = 0;
          foreach (($visits ?? []) as $v) {
            if ((int) ($v['assigned_pal_user_id'] ?? 0) === $pid) {
              $assignedCount++;
            }
          }
          echo htmlspecialchars((string) $assignedCount);
        ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-4">
    <div class="p-3 border border-secondary rounded bg-white">
      <div class="text-secondary small">Tip</div>
      <div class="text-secondary small mb-0">
        Geofence check‑in must succeed before you can start a visit.
      </div>
    </div>
  </div>
</div>

<?php if (!empty($message)): ?>
  <div class="alert alert-info border-secondary" role="status"><?= htmlspecialchars((string) $message) ?></div>
<?php endif; ?>

<div class="table-responsive">
  <table class="table table-striped align-middle">
    <thead>
      <tr>
        <th>ID</th>
        <th>Senior</th>
        <th>Service</th>
        <th>Status</th>
        <th>Geofence</th>
        <th style="min-width: 320px;">Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach (($visits ?? []) as $v): ?>
        <?php
          $st = (string) ($v['status'] ?? '');
          $assignedPal = (int) ($v['assigned_pal_user_id'] ?? 0);
          $isMine = $assignedPal > 0 && $assignedPal === (int) ($palId ?? 0);
          $available = $st === 'requested';
          $gf = (string) ($v['geofence_status'] ?? 'not_checked');
        ?>
        <?php if (!$available && !$isMine) continue; ?>

        <tr>
          <td><?= htmlspecialchars((string) ($v['id'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string) ($v['senior_name'] ?? '')) ?></td>
          <td>
            <div class="fw-semibold"><?= htmlspecialchars((string) ($v['service_name'] ?? '')) ?></div>
            <div class="text-secondary small"><?= htmlspecialchars((string) ($v['task_type'] ?? '')) ?></div>
          </td>
          <td>
            <?php
              $badgeClass = match ($st) {
                'requested' => 'text-bg-secondary',
                'accepted' => 'text-bg-primary',
                'live' => 'text-bg-warning',
                'completed' => 'text-bg-success',
                default => 'text-bg-secondary',
              };
            ?>
            <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($st) ?></span>
          </td>
          <td>
            <?php
              $gfClass = match ($gf) {
                'checked' => 'text-bg-success',
                'failed' => 'text-bg-danger',
                default => 'text-bg-secondary',
              };
            ?>
            <span class="badge <?= $gfClass ?>"><?= htmlspecialchars($gf) ?></span>
            <?php if (!empty($v['geofence_checked_in_at'])): ?>
              <div class="text-secondary small mt-1"><?= htmlspecialchars((string) $v['geofence_checked_in_at']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($available): ?>
              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=accept" class="d-inline">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) ($v['id'] ?? 0)) ?>" />
                <button class="btn btn-primary btn-sm focus-ring" type="submit">Accept</button>
              </form>
            <?php elseif ($st === 'accepted' && $isMine): ?>
              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=geofence-checkin" class="d-inline">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) ($v['id'] ?? 0)) ?>" />
                <div class="row g-2">
                  <div class="col-6">
                    <input class="form-control form-control-sm focus-ring" name="checkin_lat" type="number" step="0.000001" required placeholder="Latitude" aria-label="Latitude" />
                  </div>
                  <div class="col-6">
                    <input class="form-control form-control-sm focus-ring" name="checkin_lng" type="number" step="0.000001" required placeholder="Longitude" aria-label="Longitude" />
                  </div>
                  <div class="col-12">
                    <button class="btn btn-outline-primary btn-sm w-100 focus-ring" type="submit">Geofence Check‑in</button>
                  </div>
                </div>
              </form>

              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=start-live" class="d-inline">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) ($v['id'] ?? 0)) ?>" />
                <button class="btn btn-outline-success btn-sm mt-2 focus-ring" type="submit" <?= $gf !== 'checked' ? 'disabled' : '' ?>>
                  Start Live
                </button>
              </form>
            <?php elseif ($st === 'live' && $isMine): ?>
              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=complete" class="d-inline">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) ($v['id'] ?? 0)) ?>" />
                <button class="btn btn-success btn-sm focus-ring" type="submit">Complete</button>
              </form>
            <?php else: ?>
              <span class="text-secondary small">No actions available.</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>

      <?php if (empty($visits)): ?>
        <tr><td colspan="6" class="text-secondary">No visits available yet.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

