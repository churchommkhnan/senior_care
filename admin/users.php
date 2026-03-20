<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();
$userRepo = new User($pdo);

// Handle POST actions: approve / reject / suspend / delete.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
        header('Location: /senior_care_system/admin/users.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['user_id'] ?? 0);

    if ($id > 0) {
        try {
            if ($action === 'approve') {
                $userRepo->setStatus($id, 'active');
                // If this is a proxy account, activate its pending senior link.
                $roleStmt = $pdo->prepare('SELECT role FROM users WHERE id=:id');
                $roleStmt->execute([':id' => $id]);
                $role = (string) ($roleStmt->fetchColumn() ?: '');
                if ($role === 'proxy') {
                    $pdo->prepare(
                        'UPDATE proxy_senior_links
                         SET status="active"
                         WHERE proxy_user_id=:pid'
                    )->execute([':pid' => $id]);
                }
                flash_set('success', 'User approved.');
            } elseif ($action === 'reject') {
                $userRepo->setStatus($id, 'rejected');
                flash_set('success', 'User rejected.');
            } elseif ($action === 'suspend') {
                $userRepo->setStatus($id, 'suspended');
                flash_set('success', 'User suspended.');
            } elseif ($action === 'delete') {
                $stmt = $pdo->prepare('DELETE FROM users WHERE id=:id');
                $stmt->execute([':id' => $id]);
                flash_set('success', 'User deleted.');
            }
        } catch (Throwable $e) {
            flash_set('error', 'Action failed: ' . $e->getMessage());
        }
    }

    header('Location: /senior_care_system/admin/users.php?' . http_build_query([
        'role' => $_GET['role'] ?? '',
        'status' => $_GET['status'] ?? '',
    ]));
    exit;
}

$roleFilter = isset($_GET['role']) && $_GET['role'] !== '' ? (string) $_GET['role'] : null;
$statusFilter = isset($_GET['status']) && $_GET['status'] !== '' ? (string) $_GET['status'] : null;

$users = $userRepo->listAll($roleFilter, $statusFilter);

$title = 'Manage Users — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
  <div>
    <h1 class="h3 mb-1">Users</h1>
    <p class="cn-muted mb-0">Approve, suspend, or manage any account across all roles.</p>
  </div>
  <div>
    <a class="btn btn-primary btn-sm" href="/senior_care_system/admin/user-create.php">Create User</a>
  </div>
</div>

<form method="get" class="row g-3 align-items-end mb-4">
  <div class="col-12 col-md-4">
    <label class="form-label">Role</label>
    <select class="form-select" name="role">
      <?php
        $roles = ['' => 'All roles', 'admin' => 'Admin', 'senior' => 'Senior', 'proxy' => 'Family Proxy', 'pal' => 'Pal'];
        foreach ($roles as $val => $label) {
            $sel = ((string)($roleFilter ?? '') === $val) ? 'selected' : '';
            echo '<option value="'.e($val).'" '.$sel.'>'.e($label).'</option>';
        }
      ?>
    </select>
  </div>
  <div class="col-12 col-md-4">
    <label class="form-label">Status</label>
    <select class="form-select" name="status">
      <?php
        $statuses = ['' => 'All statuses', 'pending' => 'Pending', 'active' => 'Active', 'rejected' => 'Rejected', 'suspended' => 'Suspended'];
        foreach ($statuses as $val => $label) {
            $sel = ((string)($statusFilter ?? '') === $val) ? 'selected' : '';
            echo '<option value="'.e($val).'" '.$sel.'>'.e($label).'</option>';
        }
      ?>
    </select>
  </div>
  <div class="col-12 col-md-4">
    <button class="btn btn-primary w-100" type="submit">Apply Filters</button>
  </div>
</form>

<?php if (empty($users)): ?>
  <div class="alert alert-info">No users match the current filters.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead>
        <tr>
          <th>ID</th>
          <th>Name</th>
          <th>Email</th>
          <th>Role</th>
          <th>Status</th>
          <th>Registered</th>
          <th>Earnings</th>
          <th>Completed services</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u): ?>
          <tr>
            <td><?= e((string)$u['id']) ?></td>
            <td class="fw-semibold"><?= e((string)$u['name']) ?></td>
            <td><?= e((string)$u['email']) ?></td>
            <td><span class="badge text-bg-light border"><?= e((string)$u['role']) ?></span></td>
            <td>
              <?php
                $st = (string)$u['status'];
                $badge = match ($st) {
                  'active' => 'text-bg-success',
                  'pending' => 'text-bg-warning',
                  'suspended' => 'text-bg-secondary',
                  'rejected' => 'text-bg-danger',
                  default => 'text-bg-light',
                };
              ?>
              <span class="badge <?= $badge ?>"><?= e($st) ?></span>
            </td>
            <td class="cn-muted small"><?= e(formatDate((string)($u['created_at'] ?? ''))) ?></td>
            <td>
              <?php if ((string)($u['role'] ?? '') === 'pal'): ?>
                <?php
                  $earnStmt = $pdo->prepare(
                      "SELECT COALESCE(SUM(amount),0)
                       FROM silverpoints_ledger
                       WHERE user_id=:id AND transaction_type='earned'"
                  );
                  $earnStmt->execute([':id' => (int)$u['id']]);
                  $earnings = (int)$earnStmt->fetchColumn();
                ?>
                <?= e((string)$earnings) ?>
              <?php else: ?>
                <span class="cn-muted">—</span>
              <?php endif; ?>
            </td>
            <td>
              <?php if ((string)($u['role'] ?? '') === 'pal'): ?>
                <?php
                  $svcStmt = $pdo->prepare(
                      "SELECT COUNT(*)
                       FROM visit_requests
                       WHERE pal_id=:id AND status='completed'"
                  );
                  $svcStmt->execute([':id' => (int)$u['id']]);
                  $completedServices = (int)$svcStmt->fetchColumn();
                ?>
                <?= e((string)$completedServices) ?>
              <?php else: ?>
                <span class="cn-muted">—</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/admin/user-edit.php?id=<?= e((string)$u['id']) ?>">
                  View / Edit
                </a>

                <form method="post" class="d-inline">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                  <button class="btn btn-primary btn-sm" name="action" value="approve" type="submit">Approve</button>
                </form>

                <form method="post" class="d-inline">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                  <button class="btn btn-outline-primary btn-sm" name="action" value="suspend" type="submit">Suspend</button>
                </form>

                <form method="post" class="d-inline">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                  <button class="btn btn-outline-secondary btn-sm" name="action" value="reject" type="submit">Reject</button>
                </form>

                <form method="post" class="d-inline">
                  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                  <button class="btn btn-terracotta btn-sm" name="action" value="delete" type="submit" data-confirm="Delete this user? This cannot be undone.">
                    Delete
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

<?php require __DIR__ . '/../includes/footer.php'; ?>

