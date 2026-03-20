<?php
declare(strict_types=1);
?>

<h1 class="h3 mb-3">Pending Registrations</h1>
<p class="text-secondary mb-4">
  Approve or reject accounts after registration.
</p>

<?php if (empty($users)): ?>
  <div class="alert alert-info border-secondary" role="status">
    No pending users right now.
  </div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-dark table-striped align-middle">
      <thead>
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Subscription</th>
          <th>Created</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach (($users ?? []) as $u): ?>
          <tr>
            <td><?= htmlspecialchars((string) ($u['id'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string) ($u['display_name'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string) ($u['email'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string) ($u['role'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string) ($u['subscription_tier'] ?? '')) ?></td>
            <td><?= htmlspecialchars((string) ($u['created_at'] ?? '')) ?></td>
            <td>
              <div class="d-flex flex-wrap gap-2">
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=admin-pending&action=approve">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($u['id'] ?? 0)) ?>" />
                  <button class="btn btn-outline-light btn-sm focus-ring" type="submit">
                    Approve
                  </button>
                </form>
                <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=admin-pending&action=reject">
                  <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($u['id'] ?? 0)) ?>" />
                  <button class="btn btn-outline-danger btn-sm focus-ring" type="submit">
                    Reject
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

