<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Edit Skill Badge</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-warning" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php $b = $badge ?? []; ?>
<?php if (!empty($badge)): ?>
  <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=update">
    <input type="hidden" name="id" value="<?= htmlspecialchars((string)$b['id']) ?>" />
    <div class="row g-3">
      <div class="col-12">
        <label class="form-label fw-semibold">Name</label>
        <input class="form-control focus-ring" name="name" value="<?= htmlspecialchars((string)$b['name']) ?>" required />
      </div>
      <div class="col-12">
        <label class="form-label fw-semibold">Description</label>
        <input class="form-control focus-ring" name="description" value="<?= htmlspecialchars((string)($b['description'] ?? '')) ?>" />
      </div>
      <div class="col-12">
        <button class="btn btn-warning focus-ring" type="submit">Save</button>
        <a class="btn btn-outline-light focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=badges&action=list">Cancel</a>
      </div>
    </div>
  </form>
<?php endif; ?>

