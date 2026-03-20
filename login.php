<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

try {
    $pdo = DB::conn();
    $userRepo = new User($pdo);
} catch (Throwable $e) {
    http_response_code(500);
    $msg = 'Database not ready. Import schema.sql into a database named "carenest" (or set DB_NAME).';
    echo '<!doctype html><html><head><meta charset="utf-8"><title>DB Error</title></head><body style="font-family:system-ui;padding:24px;">'
      . '<h2>CareNest database error</h2>'
      . '<p>' . htmlspecialchars($msg) . '</p>'
      . '<pre style="background:#f6f6f6;padding:12px;border-radius:8px;overflow:auto;">' . htmlspecialchars($e->getMessage()) . '</pre>'
      . '</body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed. Please try again.');
        header('Location: /senior_care_system/login.php');
        exit;
    }

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $u = $userRepo->findByEmail($email);
    if (!$u || !password_verify($password, (string) ($u['password_hash'] ?? ''))) {
        flash_set('error', 'Invalid email or password.');
        header('Location: /senior_care_system/login.php');
        exit;
    }

    $_SESSION['user_id'] = (int) $u['id'];
    $_SESSION['role'] = (string) $u['role'];
    $_SESSION['status'] = (string) $u['status'];
    $_SESSION['name'] = (string) $u['name'];

    if ((string)$u['status'] !== 'active') {
        header('Location: /senior_care_system/pending.php');
        exit;
    }

    $role = (string) $u['role'];
    $target = match ($role) {
        'admin' => '/senior_care_system/admin/dashboard.php',
        'senior' => '/senior_care_system/senior/dashboard.php',
        'proxy' => '/senior_care_system/proxy/dashboard.php',
        'pal' => '/senior_care_system/pal/dashboard.php',
        default => '/senior_care_system/index.php',
    };
    header('Location: ' . $target);
    exit;
}

$title = 'Login — CareNest';
require __DIR__ . '/includes/header.php';
?>

<div class="row justify-content-center">
  <div class="col-12 col-md-8 col-lg-5">
    <h1 class="h3 mb-2">Welcome back</h1>
    <p class="cn-muted mb-4">Log in to your CareNest dashboard.</p>

    <form method="post" class="vstack gap-3">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <div>
        <label class="form-label">Email</label>
        <input class="form-control" name="email" type="email" required>
      </div>
      <div>
        <label class="form-label">Password</label>
        <input class="form-control" name="password" type="password" required>
      </div>
      <button class="btn btn-primary btn-lg w-100" type="submit">Login</button>
      <div class="cn-muted small text-center">
        New here? <a href="/senior_care_system/register.php">Create an account</a>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

