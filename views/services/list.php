<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Services (CRUD)</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-12 col-lg-8">
    <div class="table-responsive">
      <table class="table table-dark table-striped align-middle">
        <thead>
          <tr>
            <th>ID</th>
            <th>Name</th>
            <th>Description</th>
            <th>Active</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (($services ?? []) as $s): ?>
            <tr>
              <td><?= htmlspecialchars((string) $s['id']) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars((string) $s['name']) ?></td>
              <td><?= htmlspecialchars((string) ($s['description'] ?? '')) ?></td>
              <td>
                <?php $active = (int) ($s['is_active'] ?? 1) === 1; ?>
                <span class="badge <?= $active ? 'text-bg-success' : 'text-bg-secondary' ?>">
                  <?= $active ? 'Yes' : 'No' ?>
                </span>
              </td>
              <td>
                <a class="btn btn-outline-light btn-sm focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=services&action=edit&id=<?= htmlspecialchars((string) $s['id']) ?>">Edit</a>
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=services&action=delete" class="d-inline">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string) $s['id']) ?>" />
                  <button class="btn btn-outline-danger btn-sm focus-ring" type="submit" onclick="return confirm('Delete service?')">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($services)): ?>
            <tr><td colspan="5" class="text-secondary">No services found.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <h2 class="h5 mb-3">Create Service</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=services&action=create">
      <div class="mb-2">
        <label class="form-label fw-semibold">Name</label>
        <input class="form-control focus-ring" name="name" required />
      </div>
      <div class="mb-2">
        <label class="form-label fw-semibold">Description</label>
        <input class="form-control focus-ring" name="description" />
      </div>
      <div class="mb-3">
        <label class="form-label fw-semibold">Active</label>
        <select class="form-select focus-ring" name="is_active">
          <option value="1">Yes</option>
          <option value="0">No</option>
        </select>
      </div>
      <button class="btn btn-warning w-100 focus-ring" type="submit">Create</button>
    </form>
  </div>
</div>

