<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Service Request</h1>
<p class="text-secondary">
  Choose a task type. The form will guide you with senior-friendly wording.
</p>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=service-request&action=create" class="mt-3">
  <div class="row g-3">
    <div class="col-12">
      <label for="service_id" class="form-label fw-semibold">Service</label>
      <select id="service_id" name="service_id" class="form-select focus-ring" required>
        <option value="">Select a service</option>
        <?php foreach (($services ?? []) as $s): ?>
          <option value="<?= htmlspecialchars((string)$s['id']) ?>"
            <?= (string)($_POST['service_id'] ?? '') === (string)$s['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars((string)$s['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-12">
      <label for="task_type" class="form-label fw-semibold">Task Type</label>
      <select id="task_type" name="task_type" class="form-select focus-ring" required>
        <option value="">Select a task</option>
        <option value="errand" <?= (($_POST['task_type'] ?? '') === 'errand') ? 'selected' : '' ?>>Errand / Shopping</option>
        <option value="meal" <?= (($_POST['task_type'] ?? '') === 'meal') ? 'selected' : '' ?>>Meal Assistance</option>
        <option value="tech_help" <?= (($_POST['task_type'] ?? '') === 'tech_help') ? 'selected' : '' ?>>Technology Help</option>
        <option value="transport" <?= (($_POST['task_type'] ?? '') === 'transport') ? 'selected' : '' ?>>Transportation</option>
      </select>
    </div>

    <div class="col-12" data-task-block="errand">
      <div class="p-3 bg-black border border-secondary rounded">
        <label class="form-label fw-semibold">What do you need?</label>
        <input type="text" class="form-control focus-ring" name="details_errand" placeholder="e.g., groceries from Market" />
      </div>
    </div>

    <div class="col-12" data-task-block="meal" hidden>
      <div class="p-3 bg-black border border-secondary rounded">
        <label class="form-label fw-semibold">Meal assistance details</label>
        <input type="text" class="form-control focus-ring" name="details_meal" placeholder="e.g., prepare soup and tea" />
      </div>
    </div>

    <div class="col-12" data-task-block="tech_help" hidden>
      <div class="p-3 bg-black border border-secondary rounded">
        <label class="form-label fw-semibold">Technology help details</label>
        <input type="text" class="form-control focus-ring" name="details_tech_help" placeholder="e.g., fix Wi-Fi connection" />
      </div>
    </div>

    <div class="col-12" data-task-block="transport" hidden>
      <div class="p-3 bg-black border border-secondary rounded">
        <label class="form-label fw-semibold">Transportation details</label>
        <input type="text" class="form-control focus-ring" name="details_transport" placeholder="e.g., ride to pharmacy 2pm" />
      </div>
    </div>

    <div class="col-12 col-md-6">
      <label for="complexity" class="form-label fw-semibold">Complexity (1-5)</label>
      <input id="complexity" type="number" min="1" max="5" step="1" name="complexity" class="form-control focus-ring" value="<?= htmlspecialchars((string)($_POST['complexity'] ?? 2)) ?>" required />
      <div class="form-text text-secondary">Higher complexity may cost more SilverPoints.</div>
    </div>

    <div class="col-12 col-md-6">
      <label for="scheduled_start_at" class="form-label fw-semibold">Preferred Time</label>
      <input id="scheduled_start_at" type="datetime-local" name="scheduled_start_at" class="form-control focus-ring" />
    </div>

    <div class="col-12">
      <label for="senior_user_id" class="form-label fw-semibold">Your Senior ID</label>
      <input id="senior_user_id" type="number" name="senior_user_id" class="form-control focus-ring" placeholder="(for demo/testing)" value="<?= htmlspecialchars((string)($_POST['senior_user_id'] ?? 1)) ?>" required />
    </div>

    <hr class="border-secondary my-2" />

    <div class="col-12">
      <h2 class="h5 mb-2">Geofenced Check-in (demo inputs)</h2>
      <div class="text-secondary small mb-2">
        The Pal must check-in near the saved center location (within radius).
        For testing, you can set any coordinates and then use the same coordinates in the Pal check-in.
      </div>
    </div>

    <div class="col-12 col-md-4">
      <label for="geofence_center_lat" class="form-label fw-semibold">Center Latitude</label>
      <input id="geofence_center_lat" name="geofence_center_lat" type="number" step="0.000001" class="form-control focus-ring"
        value="<?= htmlspecialchars((string)($_POST['geofence_center_lat'] ?? 40.712776)) ?>" />
    </div>
    <div class="col-12 col-md-4">
      <label for="geofence_center_lng" class="form-label fw-semibold">Center Longitude</label>
      <input id="geofence_center_lng" name="geofence_center_lng" type="number" step="0.000001" class="form-control focus-ring"
        value="<?= htmlspecialchars((string)($_POST['geofence_center_lng'] ?? -74.005974)) ?>" />
    </div>
    <div class="col-12 col-md-4">
      <label for="geofence_radius_meters" class="form-label fw-semibold">Radius (meters)</label>
      <input id="geofence_radius_meters" name="geofence_radius_meters" type="number" min="0" class="form-control focus-ring"
        value="<?= htmlspecialchars((string)($_POST['geofence_radius_meters'] ?? 250)) ?>" />
    </div>

    <div class="col-12">
      <button class="btn btn-warning w-100 focus-ring" type="submit">Request Service</button>
    </div>
  </div>
</form>

