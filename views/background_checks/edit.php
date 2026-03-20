<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Edit Background Check</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-warning" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php $bc = $background_check ?? []; ?>
<?php if (!empty($bc)): ?>
  <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=background-checks&action=update">
    <input type="hidden" name="id" value="<?= htmlspecialchars((string)($bc['id'] ?? '')) ?>" />

    <div class="row g-3">
      <div class="col-12 col-md-6">
        <label class="form-label fw-semibold small">Status</label>
        <select class="form-select focus-ring" name="status">
          <?php foreach (['pending','passed','failed'] as $s): ?>
            <option value="<?= $s ?>" <?= (($bc['status'] ?? '') === $s) ? 'selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-6">
        <label class="form-label fw-semibold small">Provider Reference</label>
        <input class="form-control focus-ring" name="provider_reference" value="<?= htmlspecialchars((string)($bc['provider_reference'] ?? '')) ?>" />
      </div>

      <div class="col-12 col-md-6">
        <label class="form-label fw-semibold small">Completed At</label>
        <input class="form-control focus-ring" type="datetime-local" name="completed_at" value="<?= htmlspecialchars((string)($bc['completed_at'] ?? '')) ?>" />
      </div>

      <div class="col-12">
        <button class="btn btn-warning focus-ring" type="submit">Save</button>
        <a class="btn btn-outline-light focus-ring" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=background-checks&action=list">Cancel</a>
      </div>
    </div>
  </form>
<?php endif; ?>

