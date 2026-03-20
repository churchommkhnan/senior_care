<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

function runSchema(string $schemaPath): void
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = (int) (getenv('DB_PORT') ?: 3306);
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';

    $pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $host, $port), $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException('Cannot read schema.sql');
    }

    // Strip line comments starting with --
    $lines = preg_split('/\R/', $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        $trim = ltrim($line);
        if ($trim === '' || str_starts_with($trim, '--')) {
            continue;
        }
        $clean[] = $line;
    }
    $sql = implode("\n", $clean);

    // Execute statements split by ; (good enough for this schema).
    $stmts = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($stmts as $stmt) {
        $pdo->exec($stmt);
    }
}

$schemaPath = __DIR__ . '/schema.sql';
$error = null;
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        $error = 'Security check failed.';
    } else {
        try {
            runSchema($schemaPath);
            $done = true;
            flash_set('success', 'CareNest database installed. You can login now.');
            header('Location: /senior_care_system/login.php');
            exit;
        } catch (Throwable $e) {
            $error = 'Install failed. Check DB credentials and MySQL is running.';
        }
    }
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Install — CareNest</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="/senior_care_system/assets/style.css">
</head>
<body>
  <main class="container my-5">
    <div class="cn-shell">
      <h1 class="h3 mb-2">Install CareNest Database</h1>
      <p class="cn-muted mb-4">
        This will create the <strong>carenest</strong> database and all required tables from <code>schema.sql</code>.
      </p>

      <?php foreach (flash_get_all() as $f): ?>
        <?php $cls = $f['type'] === 'error' ? 'danger' : ($f['type'] === 'success' ? 'success' : 'info'); ?>
        <div class="alert alert-<?= e($cls) ?> mb-3" role="status"><?= e($f['message']) ?></div>
      <?php endforeach; ?>

      <?php if ($error): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <button class="btn btn-primary btn-lg" type="submit" data-confirm="Install database now?">
          Install Now
        </button>
      </form>

      <div class="cn-muted small mt-3">
        If you changed DB credentials, set <code>DB_HOST/DB_PORT/DB_USER/DB_PASS</code> environment variables first.
      </div>
    </div>
  </main>
  <script src="/senior_care_system/assets/app.js"></script>
</body>
</html>

