<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Edit Service</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-warning" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php $s = $service ?? []; ?>
<?php if (!empty($service)): ?>
  <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=services&action=update">
    <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($s['id'] ?? '')) ?>" />
    <div class="row g-3">
      <div class="col-12">
        <label class="form-label fw-semibold">Name</label>
        <input class="form-control focus-ring" name="name" value="<?= htmlspecialchars((string) ($s['name'] ?? '')) ?>" required />
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold">Description</label>
        <input class="form-control focus-ring" name="description" value="<?= htmlspecialchars((string) ($s['description'] ?? '')) ?>" />
      </div>
      <div class="col-12 col-md-4">
        <label class="form-label fw-semibold">Active</label>
        <?php $active = (int) ($s['is_active'] ?? 1); ?>
        <select class="form-select focus-ring" name="is_active">
          <option value="1" <?= $active === 1 ? 'selected' : '' ?>>Yes</option>
          <option value="0" <?= $active === 0 ? 'selected' : '' ?>>No</option>
        </select>
      </div>
      <div class="col-12">
        <button class="btn btn-warning focus-ring" type="submit">Save</button>
        <a class="btn btn-outline-light focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=services&action=list">Cancel</a>
      </div>
    </div>
  </form>
<?php endif; ?>

