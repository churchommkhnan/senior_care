<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Skill Badges</h1>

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
            <th>Name</th>
            <th>Description</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach (($badges ?? []) as $b): ?>
            <tr>
              <td><?= htmlspecialchars((string)$b['id']) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars((string)$b['name']) ?></td>
              <td><?= htmlspecialchars((string)($b['description'] ?? '')) ?></td>
              <td>
                <a class="btn btn-outline-light btn-sm" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=edit&id=<?= htmlspecialchars((string)$b['id']) ?>">Edit</a>
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=delete" class="d-inline">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string)$b['id']) ?>" />
                  <button class="btn btn-outline-danger btn-sm" type="submit" onclick="return confirm('Delete badge?')">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (empty($badges)): ?>
            <tr><td colspan="4" class="text-secondary">No badges yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <h2 class="h5 mb-3">Create Badge</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=create">
      <div class="mb-2">
        <label class="form-label fw-semibold">Name</label>
        <input class="form-control focus-ring" name="name" required />
      </div>
      <div class="mb-3">
        <label class="form-label fw-semibold">Description</label>
        <input class="form-control focus-ring" name="description" />
      </div>
      <button class="btn btn-warning w-100 focus-ring" type="submit">Create</button>
    </form>

    <hr class="border-secondary" />

    <h2 class="h5 mb-3">Assign Badge to User</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=assign">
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
        <label class="form-label fw-semibold small">Badge</label>
        <select class="form-select focus-ring" name="badge_id">
          <?php foreach (($badges ?? []) as $b): ?>
            <option value="<?= htmlspecialchars((string)$b['id']) ?>"><?= htmlspecialchars((string)$b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="mb-3">
        <label class="form-label fw-semibold small">Level</label>
        <select class="form-select focus-ring" name="level">
          <option value="basic">basic</option>
          <option value="intermediate">intermediate</option>
          <option value="advanced">advanced</option>
        </select>
      </div>
      <button class="btn btn-outline-light w-100 focus-ring" type="submit">Assign</button>
    </form>

    <hr class="border-secondary" />

    <h2 class="h5 mb-3">Remove Badge from User</h2>
    <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=unassign">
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
        <label class="form-label fw-semibold small">Badge</label>
        <select class="form-select focus-ring" name="badge_id">
          <?php foreach (($badges ?? []) as $b): ?>
            <option value="<?= htmlspecialchars((string)$b['id']) ?>"><?= htmlspecialchars((string)$b['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-outline-warning w-100 focus-ring" type="submit">Remove</button>
    </form>
  </div>
</div>

