<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Edit User</h1>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<?php $u = $user ?? []; ?>
<form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=users&action=update">
  <input type="hidden" name="id" value="<?= htmlspecialchars((string)($u['id'] ?? '')) ?>" />

  <div class="row g-3">
    <div class="col-12 col-md-6">
      <label class="form-label fw-semibold">Display Name</label>
      <input class="form-control focus-ring" name="display_name" value="<?= htmlspecialchars((string)($u['display_name'] ?? '')) ?>" required />
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label fw-semibold">Role</label>
      <select class="form-select focus-ring" name="role" required>
        <?php foreach (['senior','family_proxy','pal'] as $r): ?>
          <option value="<?= $r ?>" <?= (($u['role'] ?? '') === $r) ? 'selected' : '' ?>><?= $r ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label fw-semibold">KYC Status</label>
      <select class="form-select focus-ring" name="kyc_status" required>
        <?php foreach (['pending','verified','rejected'] as $k): ?>
          <option value="<?= $k ?>" <?= (($u['kyc_status'] ?? '') === $k) ? 'selected' : '' ?>><?= $k ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">Subscription Tier</label>
      <select class="form-select focus-ring" name="subscription_tier">
        <?php foreach (['none','basic','premium'] as $t): ?>
          <option value="<?= $t ?>" <?= (($u['subscription_tier'] ?? 'none') === $t) ? 'selected' : '' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">Email</label>
      <input class="form-control focus-ring" name="email" type="email" value="<?= htmlspecialchars((string)($u['email'] ?? '')) ?>" required />
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">New Password (optional)</label>
      <input class="form-control focus-ring" name="password" type="password" placeholder="Leave blank to keep current" />
    </div>
    <div class="col-12">
      <button class="btn btn-warning focus-ring" type="submit">Save Changes</button>
    </div>
  </div>
</form>

