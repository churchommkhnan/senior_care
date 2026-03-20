<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $role = (string)($_POST['role'] ?? 'senior');
        $status = (string)($_POST['status'] ?? 'active');
        $password = (string)($_POST['password'] ?? '');

        if ($name === '' || $email === '' || $password === '') {
            flash_set('error', 'Name, email and password are required.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO users (name, email, password_hash, role, status, created_at)
                 VALUES (:n, :e, :p, :r, :s, NOW())'
            );
            try {
                $stmt->execute([
                    ':n' => $name,
                    ':e' => $email,
                    ':p' => password_hash($password, PASSWORD_DEFAULT),
                    ':r' => $role,
                    ':s' => $status,
                ]);
                flash_set('success', 'User created.');
                header('Location: /senior_care_system/admin/users.php');
                exit;
            } catch (Throwable $e) {
                flash_set('error', 'Could not create user: ' . $e->getMessage());
            }
        }
    }
}

$title = 'Create User — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Create user</h1>

<form method="post" class="row g-3">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <div class="col-12 col-md-6">
    <label class="form-label">Name</label>
    <input type="text" name="name" class="form-control" required>
  </div>
  <div class="col-12 col-md-6">
    <label class="form-label">Email</label>
    <input type="email" name="email" class="form-control" required>
  </div>
  <div class="col-12 col-md-4">
    <label class="form-label">Role</label>
    <select name="role" class="form-select">
      <option value="senior">Senior</option>
      <option value="proxy">Family proxy</option>
      <option value="pal">Pal</option>
      <option value="admin">Admin</option>
    </select>
  </div>
  <div class="col-12 col-md-4">
    <label class="form-label">Status</label>
    <select name="status" class="form-select">
      <option value="active">Active</option>
      <option value="pending">Pending</option>
      <option value="suspended">Suspended</option>
      <option value="rejected">Rejected</option>
    </select>
  </div>
  <div class="col-12 col-md-4">
    <label class="form-label">Password</label>
    <input type="password" name="password" class="form-control" required minlength="8">
  </div>
  <div class="col-12">
    <button type="submit" class="btn btn-primary">Create</button>
  </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

