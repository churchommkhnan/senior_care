<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

try {
    $pdo = DB::conn();
} catch (Throwable $e) {
    http_response_code(500);
    $msg = 'Database not ready. Import schema.sql into "carenest" (or set DB_NAME).';
    echo '<!doctype html><html><head><meta charset="utf-8"><title>DB Error</title></head><body style="font-family:system-ui;padding:24px;">'
      . '<h2>CareNest database error</h2>'
      . '<p>' . htmlspecialchars($msg) . '</p>'
      . '<pre style="background:#f6f6f6;padding:12px;border-radius:8px;overflow:auto;">' . htmlspecialchars($e->getMessage()) . '</pre>'
      . '</body></html>';
    exit;
}
$role = currentUserRole();
$loggedIn = isLoggedIn();
$status = currentUserStatus();
$displayName = '';
$unread = 0;
if ($loggedIn) {
    try {
        $nm = $pdo->prepare('SELECT name FROM users WHERE id=:id LIMIT 1');
        $nm->execute([':id' => currentUserId()]);
        $displayName = (string) ($nm->fetchColumn() ?: ($_SESSION['name'] ?? 'User'));

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=:id AND is_read=0');
        $stmt->execute([':id' => currentUserId()]);
        $unread = (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        cn_debug_log('H2', 'includes/header.php:notifications_count', 'notifications count failed', [
            'errorClass' => get_class($e),
            'errorMessage' => $e->getMessage(),
        ]);
        throw $e;
    }
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?= e((string) ($title ?? 'CareNest')) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="/senior_care_system/assets/style.css">
</head>
<body>
  <a class="visually-hidden-focusable cn-skip" href="#main">Skip to content</a>

  <nav class="navbar navbar-expand-lg cn-navbar sticky-top" aria-label="Primary navigation">
    <div class="container-fluid">
      <a class="navbar-brand cn-brand" href="/senior_care_system/index.php">
        <span class="cn-mark" aria-hidden="true"></span>
        <span>CareNest</span>
      </a>

      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#cnNav" aria-controls="cnNav" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="cnNav">
        <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
          <li class="nav-item"><a class="nav-link" href="/senior_care_system/index.php#about">About</a></li>
          <li class="nav-item"><a class="nav-link" href="/senior_care_system/index.php#safety">Safety</a></li>

          <?php if ($loggedIn): ?>
            <li class="nav-item">
              <span class="navbar-text small fw-semibold">Hi, <?= e($displayName) ?></span>
            </li>
            <li class="nav-item">
              <a class="btn btn-outline-primary btn-sm position-relative" href="<?= e('/senior_care_system/' . ($role === 'admin' ? 'admin/dashboard.php' : $role . '/dashboard.php')) ?>">
                Dashboard
              </a>
            </li>
            <li class="nav-item">
              <a class="btn btn-outline-primary btn-sm position-relative" href="/senior_care_system/<?= e($role) ?>/notifications.php" aria-label="Notifications">
                Notifications
                <?php if ($unread > 0): ?>
                  <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger">
                    <?= e((string) $unread) ?>
                  </span>
                <?php endif; ?>
              </a>
            </li>
            <li class="nav-item">
              <a class="btn btn-terracotta btn-sm" href="/senior_care_system/logout.php" data-confirm="Log out?">Logout</a>
            </li>
          <?php else: ?>
            <li class="nav-item"><a class="btn btn-outline-primary btn-sm" href="/senior_care_system/login.php">Login</a></li>
            <li class="nav-item"><a class="btn btn-primary btn-sm" href="/senior_care_system/register.php">Register</a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </nav>

  <main id="main" class="container my-4">
    <div class="cn-shell">
      <?php foreach (flash_get_all() as $f): ?>
        <?php $cls = $f['type'] === 'error' ? 'danger' : ($f['type'] === 'success' ? 'success' : 'info'); ?>
        <div class="alert alert-<?= e($cls) ?> mb-3" role="status"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
