<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Users (CRUD demo)</h1>
<p class="text-secondary">This is a course scaffold. Use JSON endpoints for API-style CRUD too.</p>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="table-responsive">
  <table class="table table-dark table-striped align-middle">
    <thead>
      <tr>
        <th>ID</th>
        <th>Name</th>
        <th>Role</th>
        <th>KYC</th>
        <th>Subscription</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach (($users ?? []) as $u): ?>
        <tr>
          <td><?= htmlspecialchars((string)$u['id']) ?></td>
          <td><?= htmlspecialchars($u['display_name']) ?></td>
          <td><?= htmlspecialchars($u['role']) ?></td>
          <td><?= htmlspecialchars($u['kyc_status']) ?></td>
          <td><?= htmlspecialchars($u['subscription_tier']) ?></td>
          <td>
            <a class="btn btn-outline-light btn-sm" href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=users&action=edit&id=<?= htmlspecialchars((string)$u['id']) ?>">Edit</a>
            <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=users&action=delete" class="d-inline">
              <input type="hidden" name="id" value="<?= htmlspecialchars((string)$u['id']) ?>" />
              <button class="btn btn-outline-danger btn-sm" type="submit" onclick="return confirm('Delete user?')">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($users)): ?>
        <tr><td colspan="6" class="text-secondary">No users found. Create one.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>

<hr class="border-secondary" />

<h2 class="h5 mb-3">Create user</h2>
<form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=users&action=create">
  <div class="row g-3">
    <div class="col-12 col-md-5">
      <label class="form-label fw-semibold">Display Name</label>
      <input class="form-control focus-ring" name="display_name" required />
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label fw-semibold">Role</label>
      <select class="form-select focus-ring" name="role" required>
        <option value="senior">Senior</option>
        <option value="family_proxy">Family Proxy</option>
        <option value="pal">Pal</option>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">KYC Status</label>
      <select class="form-select focus-ring" name="kyc_status" required>
        <option value="pending">Pending</option>
        <option value="verified">Verified</option>
        <option value="rejected">Rejected</option>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">Subscription Tier</label>
      <select class="form-select focus-ring" name="subscription_tier">
        <option value="none">None</option>
        <option value="basic">Basic</option>
        <option value="premium">Premium</option>
      </select>
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">Email</label>
      <input class="form-control focus-ring" name="email" type="email" required />
    </div>
    <div class="col-12 col-md-4">
      <label class="form-label fw-semibold">Password</label>
      <input class="form-control focus-ring" name="password" type="password" required />
    </div>
    <div class="col-12">
      <button class="btn btn-warning focus-ring" type="submit">Create User</button>
    </div>
  </div>
</form>

