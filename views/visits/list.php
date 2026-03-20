<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Visits (State Machine + Safety + Geofence)</h1>
<p class="text-secondary">
  Lifecycle: <code>Requested</code> -> <code>Accepted</code> -> <code>Live</code> -> <code>Completed</code>.
  Security includes the Panic Button (escalation) and Geofenced Check-in required before LIVE.
</p>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="table-responsive">
  <table class="table table-dark table-striped align-middle">
    <thead>
      <tr>
        <th>ID</th>
        <th>Senior</th>
        <th>Pal</th>
        <th>Service</th>
        <th>Status</th>
        <th>Complexity</th>
        <th>Geofence</th>
        <th>Lifecycle Actions</th>
        <th>Safety Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach (($visits ?? []) as $v): ?>
        <tr>
          <td><?= htmlspecialchars((string) $v['id']) ?></td>
          <td><?= htmlspecialchars((string) ($v['senior_name'] ?? '')) ?></td>
          <td><?= htmlspecialchars((string) ($v['pal_name'] ?? '')) ?></td>
          <td>
            <div class="fw-semibold"><?= htmlspecialchars((string) ($v['service_name'] ?? '')) ?></div>
            <div class="text-secondary small"><?= htmlspecialchars((string) ($v['task_type'] ?? '')) ?></div>
          </td>
          <td>
            <?php
              $st = (string) ($v['status'] ?? '');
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
          <td><?= htmlspecialchars((string) ($v['complexity'] ?? '')) ?></td>
          <td style="min-width: 220px;">
            <?php
              $gf = (string) ($v['geofence_status'] ?? 'not_checked');
              $gfClass = match ($gf) {
                'checked' => 'text-bg-success',
                'failed' => 'text-bg-danger',
                default => 'text-bg-secondary',
              };
            ?>
            <span class="badge <?= $gfClass ?>"><?= htmlspecialchars($gf) ?></span>
            <?php if (!empty($v['geofence_checked_in_at'])): ?>
              <div class="text-secondary small mt-1">
                <?= htmlspecialchars((string) $v['geofence_checked_in_at']) ?>
              </div>
            <?php endif; ?>
          </td>

          <td style="min-width: 260px;">
            <?php if ($st === 'requested'): ?>
              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=accept">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) $v['id']) ?>" />
                <label class="form-label small text-secondary">Accept as Pal (Pal ID)</label>
                <input class="form-control form-control-sm focus-ring" name="pal_user_id" type="number" min="1" required />
                <button class="btn btn-outline-light btn-sm mt-2 focus-ring" type="submit">Accept</button>
              </form>
            <?php elseif ($st === 'accepted'): ?>
              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=geofence-checkin" class="mb-3">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) $v['id']) ?>" />
                <label class="form-label small text-secondary">Geofence Check-in (Pal ID)</label>
                <input class="form-control form-control-sm focus-ring mb-2" name="pal_user_id" type="number" min="1" required placeholder="Pal ID" />

                <div class="row g-2">
                  <div class="col-6">
                    <input class="form-control form-control-sm focus-ring" name="checkin_lat" type="number" step="0.000001" required placeholder="Latitude" />
                  </div>
                  <div class="col-6">
                    <input class="form-control form-control-sm focus-ring" name="checkin_lng" type="number" step="0.000001" required placeholder="Longitude" />
                  </div>
                </div>

                <button class="btn btn-outline-light btn-sm mt-2 focus-ring" type="submit">Check-in</button>
              </form>

              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=start-live">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) $v['id']) ?>" />
                <label class="form-label small text-secondary">Start Live (Pal ID)</label>
                <input class="form-control form-control-sm focus-ring" name="pal_user_id" type="number" min="1" required />
                <button class="btn btn-outline-light btn-sm mt-2 focus-ring" type="submit">Start Live</button>
              </form>
            <?php elseif ($st === 'live'): ?>
              <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=complete">
                <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) $v['id']) ?>" />
                <label class="form-label small text-secondary">Complete (Pal ID)</label>
                <input class="form-control form-control-sm focus-ring" name="pal_user_id" type="number" min="1" required />
                <button class="btn btn-outline-light btn-sm mt-2 focus-ring" type="submit">Complete</button>
              </form>
            <?php else: ?>
              <div class="text-secondary small">No lifecycle actions available.</div>
            <?php endif; ?>
          </td>

          <td style="min-width: 220px;">
            <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=safety&action=panic" class="mb-2">
              <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) $v['id']) ?>" />
              <label class="form-label small text-secondary">Panic (Senior/Proxy ID)</label>
              <input class="form-control form-control-sm focus-ring" name="actor_user_id" type="number" min="1" required />
              <button class="btn btn-outline-danger btn-sm mt-2 focus-ring" type="submit">Panic</button>
            </form>

            <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=safety&action=welfare">
              <input type="hidden" name="visit_id" value="<?= htmlspecialchars((string) $v['id']) ?>" />
              <label class="form-label small text-secondary">Welfare Check (Pal/System ID)</label>
              <input class="form-control form-control-sm focus-ring" name="actor_user_id" type="number" min="1" required />
              <button class="btn btn-outline-warning btn-sm mt-2 focus-ring" type="submit">Request Welfare</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>

      <?php if (empty($visits)): ?>
        <tr><td colspan="9" class="text-secondary">No visits found yet. Create a Service Request first.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<hr class="border-secondary" />

<div class="row g-4">
  <div class="col-12 col-lg-4">
    <h2 class="h5 mb-3">Create Visit (CRUD)</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=create">
      <div class="mb-2">
        <label class="form-label fw-semibold small">Requested By User ID</label>
        <input class="form-control form-control-sm focus-ring" name="requested_by_user_id" type="number" min="1" value="1" required />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Senior User ID</label>
        <input class="form-control form-control-sm focus-ring" name="senior_user_id" type="number" min="1" value="1" required />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Service</label>
        <select class="form-select form-select-sm focus-ring" name="service_id" required>
          <?php foreach (($services ?? []) as $s): ?>
            <option value="<?= htmlspecialchars((string) $s['id']) ?>"><?= htmlspecialchars((string) $s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Task Type</label>
        <input class="form-control form-control-sm focus-ring" name="task_type" placeholder="e.g., errand" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Details</label>
        <input class="form-control form-control-sm focus-ring" name="details" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Complexity (1-5)</label>
        <input class="form-control form-control-sm focus-ring" name="complexity" type="number" min="1" max="5" value="2" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Scheduled Start</label>
        <input class="form-control form-control-sm focus-ring" name="scheduled_start_at" type="datetime-local" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Geofence Center Latitude</label>
        <input class="form-control form-control-sm focus-ring" name="geofence_center_lat" type="number" step="0.000001" value="40.712776" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Geofence Center Longitude</label>
        <input class="form-control form-control-sm focus-ring" name="geofence_center_lng" type="number" step="0.000001" value="-74.005974" />
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold small">Geofence Radius (meters)</label>
        <input class="form-control form-control-sm focus-ring" name="geofence_radius_meters" type="number" min="0" value="250" />
      </div>

      <button class="btn btn-outline-light btn-sm w-100 focus-ring" type="submit">Create</button>
    </form>
  </div>

  <div class="col-12 col-lg-4">
    <h2 class="h5 mb-3">Update Visit (CRUD)</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=update">
      <div class="mb-2">
        <label class="form-label fw-semibold small">Visit ID</label>
        <input class="form-control form-control-sm focus-ring" name="visit_id" type="number" min="1" required />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Service</label>
        <select class="form-select form-select-sm focus-ring" name="service_id" required>
          <?php foreach (($services ?? []) as $s): ?>
            <option value="<?= htmlspecialchars((string) $s['id']) ?>"><?= htmlspecialchars((string) $s['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Task Type</label>
        <input class="form-control form-control-sm focus-ring" name="task_type" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Details</label>
        <input class="form-control form-control-sm focus-ring" name="details" />
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Complexity (1-5)</label>
        <input class="form-control form-control-sm focus-ring" name="complexity" type="number" min="1" max="5" value="2" />
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold small">Scheduled Start</label>
        <input class="form-control form-control-sm focus-ring" name="scheduled_start_at" type="datetime-local" />
      </div>

      <button class="btn btn-outline-light btn-sm w-100 focus-ring" type="submit">Update</button>
    </form>
  </div>

  <div class="col-12 col-lg-4">
    <h2 class="h5 mb-3">Delete Visit (CRUD)</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=visits&action=delete">
      <div class="mb-2">
        <label class="form-label fw-semibold small">Visit ID</label>
        <input class="form-control form-control-sm focus-ring" name="visit_id" type="number" min="1" required />
      </div>
      <button class="btn btn-outline-danger btn-sm w-100 focus-ring" type="submit" onclick="return confirm('Delete this visit?')">Delete</button>
    </form>
  </div>
</div>

