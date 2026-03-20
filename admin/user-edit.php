<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id');
$stmt->execute([':id' => $id]);
$user = $stmt->fetch();

if (!$user) {
    flash_set('error', 'User not found.');
    header('Location: /senior_care_system/admin/users.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = (string)($_POST['role'] ?? $user['role']);
        $status = (string)($_POST['status'] ?? $user['status']);

        if ($name === '' || $email === '') {
            flash_set('error', 'Name and email are required.');
        } else {
            $upd = $pdo->prepare(
                'UPDATE users SET name=:n, email=:e, role=:r, status=:s WHERE id=:id'
            );
            try {
                $upd->execute([
                    ':n' => $name,
                    ':e' => $email,
                    ':r' => $role,
                    ':s' => $status,
                    ':id' => $id,
                ]);
                flash_set('success', 'User updated.');
                header('Location: /senior_care_system/admin/users.php');
                exit;
            } catch (Throwable $e) {
                flash_set('error', 'Update failed: ' . $e->getMessage());
            }
        }
    }
}

$title = 'Edit User — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Edit user</h1>

<form method="post" class="row g-3 mb-4">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <div class="col-12 col-md-6">
    <label class="form-label">Name</label>
    <input type="text" name="name" class="form-control" value="<?= e((string)$user['name']) ?>" required>
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label">Email</label>
    <input type="email" name="email" class="form-control" value="<?= e((string)$user['email']) ?>" required>
  </div>
  <div class="col-12 col-md-4">
    <label class="form-label">Role</label>
    <select name="role" class="form-select">
      <?php foreach (['admin','senior','proxy','pal'] as $role): ?>
        <option value="<?= e($role) ?>" <?= $user['role'] === $role ? 'selected' : '' ?>><?= e(ucfirst($role)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-12 col-md-4">
    <label class="form-label">Status</label>
    <select name="status" class="form-select">
      <?php foreach (['pending','active','rejected','suspended'] as $st): ?>
        <option value="<?= e($st) ?>" <?= $user['status'] === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-12 col-md-4 d-flex align-items-end">
    <button type="submit" class="btn btn-primary w-100">Save changes</button>
  </div>
</form>

<?php if ($user['role'] === 'senior'): ?>
  <div class="card">
    <div class="card-header bg-transparent">
      <span class="fw-semibold">Quick SilverPoints link</span>
    </div>
    <div class="card-body small">
      <p class="mb-2">Open the SilverPoints admin page for this senior to award or deduct points.</p>
      <a class="btn btn-outline-primary btn-sm" href="/senior_care_system/admin/silverpoints.php?user_id=<?= (int)$user['id'] ?>">
        Manage SilverPoints for this senior
      </a>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

