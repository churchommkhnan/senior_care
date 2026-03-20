<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Escrow Holds (CRUD)</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-12 col-lg-7">
    <div class="table-responsive">
      <table class="table table-dark table-striped align-middle">
        <thead>
          <tr>
            <th>ID</th>
            <th>Visit</th>
            <th>Senior</th>
            <th>Pal</th>
            <th>Hold</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (($escrows ?? []) as $e): ?>
            <tr>
              <td><?= htmlspecialchars((string) $e['id']) ?></td>
              <td><?= htmlspecialchars((string) $e['visit_id']) ?></td>
              <td><?= htmlspecialchars((string) ($e['senior_name'] ?? '')) ?></td>
              <td><?= htmlspecialchars((string) ($e['pal_name'] ?? '')) ?></td>
              <td><?= htmlspecialchars((string) ($e['hold_points'] ?? 0)) ?> pts / <?= htmlspecialchars((string) ($e['hold_hours'] ?? 0)) ?> hrs</td>
              <td><?= htmlspecialchars((string) ($e['status'] ?? 'holding')) ?></td>
              <td>
                <a class="btn btn-outline-light btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=escrows&action=edit&id=<?= htmlspecialchars((string) $e['id']) ?>">Edit</a>
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=escrows&action=delete" class="d-inline">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string) $e['id']) ?>" />
                  <button class="btn btn-outline-danger btn-sm focus-ring" type="submit" onclick="return confirm('Delete escrow hold?')">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($escrows)): ?>
            <tr><td colspan="7" class="text-secondary">No escrow holds yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <?php if (!empty($editEscrow)): ?>
      <h2 class="h5 mb-3">Edit Escrow Hold</h2>
      <?php $e = $editEscrow; ?>
      <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=escrows&action=update">
        <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($e['id'] ?? '')) ?>" />
        <div class="mb-2">
          <label class="form-label fw-semibold small">Visit ID</label>
          <input class="form-control focus-ring" type="number" name="visit_id" value="<?= htmlspecialchars((string) ($e['visit_id'] ?? 0)) ?>" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Senior ID</label>
          <input class="form-control focus-ring" type="number" name="senior_user_id" value="<?= htmlspecialchars((string) ($e['senior_user_id'] ?? 0)) ?>" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Pal ID (optional)</label>
          <input class="form-control focus-ring" type="number" name="pal_user_id" value="<?= htmlspecialchars((string) ($e['pal_user_id'] ?? 0)) ?>" />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Hold Points</label>
          <input class="form-control focus-ring" type="number" name="hold_points" value="<?= htmlspecialchars((string) ($e['hold_points'] ?? 0)) ?>" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Hold Hours</label>
          <input class="form-control focus-ring" type="number" step="0.01" name="hold_hours" value="<?= htmlspecialchars((string) ($e['hold_hours'] ?? 0)) ?>" required />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold small">Status</label>
          <select class="form-select focus-ring" name="status">
            <option value="holding" <?= (($e['status'] ?? '') === 'holding') ? 'selected' : '' ?>>holding</option>
            <option value="released" <?= (($e['status'] ?? '') === 'released') ? 'selected' : '' ?>>released</option>
            <option value="cancelled" <?= (($e['status'] ?? '') === 'cancelled') ? 'selected' : '' ?>>cancelled</option>
          </select>
        </div>
        <button class="btn btn-warning w-100 focus-ring" type="submit">Save</button>
      </form>
    <?php else: ?>
      <h2 class="h5 mb-3">Create Escrow Hold</h2>
      <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=escrows&action=create">
        <div class="mb-2">
          <label class="form-label fw-semibold small">Visit ID</label>
          <input class="form-control focus-ring" type="number" name="visit_id" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Senior ID</label>
          <input class="form-control focus-ring" type="number" name="senior_user_id" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Pal ID (optional)</label>
          <input class="form-control focus-ring" type="number" name="pal_user_id" />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Hold Points</label>
          <input class="form-control focus-ring" type="number" name="hold_points" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Hold Hours</label>
          <input class="form-control focus-ring" type="number" step="0.01" name="hold_hours" required />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold small">Status</label>
          <select class="form-select focus-ring" name="status">
            <option value="holding">holding</option>
            <option value="released">released</option>
            <option value="cancelled">cancelled</option>
          </select>
        </div>
        <button class="btn btn-outline-light w-100 focus-ring" type="submit">Create</button>
      </form>
    <?php endif; ?>
  </div>
</div>

