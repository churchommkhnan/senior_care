<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">SilverPoints Ledger</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-12 col-lg-7">
    <div class="mb-3">
      <form method="get" action="<?= htmlspecialchars($baseUrl ?? '') ?>/" class="row g-2 align-items-end">
        <input type="hidden" name="r" value="silverpoints" />
        <div class="col-12 col-md-8">
          <label class="form-label fw-semibold small">User ID</label>
          <input class="form-control form-control-sm focus-ring" name="user_id" type="number" min="1" value="<?= htmlspecialchars((string)($selectedUserId ?? 0)) ?>" />
        </div>
        <div class="col-12 col-md-4">
          <button class="btn btn-primary btn-sm w-100 focus-ring" type="submit">Load</button>
        </div>
      </form>
    </div>

    <div class="table-responsive">
      <table class="table table-dark table-striped align-middle">
        <thead>
          <tr>
            <th>ID</th>
            <th>User</th>
            <th>Visit</th>
            <th>Δ Points</th>
            <th>Type</th>
            <th>Reason</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (($entries ?? []) as $e): ?>
            <tr>
              <td><?= htmlspecialchars((string)$e['id']) ?></td>
              <td><?= htmlspecialchars((string)$e['user_id']) ?></td>
              <td><?= htmlspecialchars((string)($e['related_visit_id'] ?? '')) ?></td>
              <td class="<?= ((int)($e['points_delta'] ?? 0) < 0) ? 'text-danger fw-semibold' : 'text-success fw-semibold' ?>">
                <?= htmlspecialchars((string)($e['points_delta'] ?? 0)) ?>
              </td>
              <td>
                <span class="badge text-bg-secondary"><?= htmlspecialchars((string)($e['entry_type'] ?? 'deduction')) ?></span>
              </td>
              <td style="max-width: 320px;"><?= htmlspecialchars((string)($e['reason'] ?? '')) ?></td>
              <td>
                <a class="btn btn-outline-light btn-sm" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=silverpoints&action=edit&id=<?= htmlspecialchars((string)$e['id']) ?>">Edit</a>
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=silverpoints&action=delete" class="d-inline">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string)$e['id']) ?>" />
                  <input type="hidden" name="user_id" value="<?= htmlspecialchars((string)$e['user_id']) ?>" />
                  <button class="btn btn-outline-danger btn-sm" type="submit" onclick="return confirm('Delete ledger entry?')">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($entries)): ?>
            <tr><td colspan="6" class="text-secondary">No entries for selected user.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <?php if (!empty($editEntry)): ?>
      <h2 class="h5 mb-3">Edit Ledger Entry</h2>
      <?php $e = $editEntry; ?>
      <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=silverpoints&action=update">
        <input type="hidden" name="id" value="<?= htmlspecialchars((string)$e['id']) ?>" />
        <div class="mb-2">
          <label class="form-label fw-semibold small">User ID</label>
          <input class="form-control focus-ring" name="user_id" type="number" min="1" value="<?= htmlspecialchars((string)$e['user_id']) ?>" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Related Visit ID</label>
          <input class="form-control focus-ring" name="related_visit_id" type="number" value="<?= htmlspecialchars((string)($e['related_visit_id'] ?? '')) ?>" />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Points Delta</label>
          <input class="form-control focus-ring" name="points_delta" type="number" value="<?= htmlspecialchars((string)($e['points_delta'] ?? 0)) ?>" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Entry Type</label>
          <select class="form-select focus-ring" name="entry_type" required>
            <?php foreach (['escrow_hold','escrow_release','deduction','award','adjustment'] as $t): ?>
              <option value="<?= $t ?>" <?= (($e['entry_type'] ?? 'deduction') === $t) ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Reason</label>
          <input class="form-control focus-ring" name="reason" value="<?= htmlspecialchars((string)($e['reason'] ?? '')) ?>" required />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold small">Subscription Tier</label>
          <input class="form-control focus-ring" name="subscription_tier" value="<?= htmlspecialchars((string)($e['subscription_tier'] ?? 'none')) ?>" />
        </div>
        <button class="btn btn-warning w-100 focus-ring" type="submit">Save</button>
        <a class="btn btn-outline-light w-100 focus-ring mt-2" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=silverpoints">Cancel</a>
      </form>
    <?php else: ?>
      <h2 class="h5 mb-3">Create Ledger Entry (CRUD)</h2>
      <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=silverpoints&action=create">
        <div class="mb-2">
          <label class="form-label fw-semibold small">User ID</label>
          <input class="form-control focus-ring" name="user_id" type="number" min="1" value="<?= htmlspecialchars((string)($selectedUserId ?? 1)) ?>" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Related Visit ID</label>
          <input class="form-control focus-ring" name="related_visit_id" type="number" />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Points Delta</label>
          <input class="form-control focus-ring" name="points_delta" type="number" value="0" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Entry Type</label>
          <select class="form-select focus-ring" name="entry_type" required>
            <?php foreach (['escrow_hold','escrow_release','deduction','award','adjustment'] as $t): ?>
              <option value="<?= $t ?>" <?= $t === 'deduction' ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Reason</label>
          <input class="form-control focus-ring" name="reason" value="Manual entry" required />
        </div>
        <div class="mb-2">
          <label class="form-label fw-semibold small">Complexity (optional)</label>
          <input class="form-control focus-ring" name="complexity" type="number" min="1" max="5" />
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold small">Subscription Tier</label>
          <input class="form-control focus-ring" name="subscription_tier" value="none" />
        </div>
        <button class="btn btn-outline-light w-100 focus-ring" type="submit">Create</button>
      </form>
    <?php endif; ?>
  </div>
</div>

