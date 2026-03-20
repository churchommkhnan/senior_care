<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Background Checks (KYC for Pal Verification)</h1>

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
            <th>Pal</th>
            <th>Status</th>
            <th>Provider Ref</th>
            <th>Completed At</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (($background_checks ?? []) as $bc): ?>
            <tr>
              <td><?= htmlspecialchars((string)$bc['id']) ?></td>
              <td class="fw-semibold">
                <?= htmlspecialchars((string)($bc['display_name'] ?? ('User #' . ($bc['user_id'] ?? '')))) ?>
              </td>
              <td><?= htmlspecialchars((string)($bc['status'] ?? '')) ?></td>
              <td><?= htmlspecialchars((string)($bc['provider_reference'] ?? '')) ?></td>
              <td><?= htmlspecialchars((string)($bc['completed_at'] ?? '')) ?></td>
              <td>
                <a class="btn btn-outline-light btn-sm" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=background-checks&action=edit&id=<?= htmlspecialchars((string)$bc['id']) ?>">Edit</a>
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=background-checks&action=delete" class="d-inline">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string)$bc['id']) ?>" />
                  <button class="btn btn-outline-danger btn-sm" type="submit" onclick="return confirm('Delete background check?')">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($background_checks)): ?>
            <tr><td colspan="6" class="text-secondary">No background checks yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <h2 class="h5 mb-3">Create Background Check</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=background-checks&action=create">
      <div class="mb-2">
        <label class="form-label fw-semibold small">User</label>
        <select class="form-select focus-ring" name="user_id">
          <?php foreach (($users ?? []) as $u): ?>
            <option value="<?= htmlspecialchars((string)$u['id']) ?>">
              <?= htmlspecialchars((string)$u['display_name']) ?> (<?= htmlspecialchars((string)($u['role'] ?? '')) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Status</label>
        <select class="form-select focus-ring" name="status">
          <option value="pending">pending</option>
          <option value="passed">passed</option>
          <option value="failed">failed</option>
        </select>
      </div>

      <div class="mb-2">
        <label class="form-label fw-semibold small">Provider Reference</label>
        <input class="form-control form-control-sm focus-ring" name="provider_reference" />
      </div>

      <div class="mb-3">
        <label class="form-label fw-semibold small">Completed At</label>
        <input class="form-control form-control-sm focus-ring" name="completed_at" type="datetime-local" />
      </div>

      <button class="btn btn-warning w-100 focus-ring" type="submit">Create</button>
    </form>
  </div>
</div>

