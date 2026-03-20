<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();

function columnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :t
           AND COLUMN_NAME = :c"
    );
    $stmt->execute([':t' => $table, ':c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

$table = 'visit_requests';
$need = [];
foreach (['points_required','points_locked','grace_until','at_risk'] as $col) {
    if (!columnExists($pdo, $table, $col)) $need[] = $col;
}

$title = 'Migrate Payment Health — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Payment Health Migration</h1>
<p class="cn-muted mb-4 small">
  This runs ALTER TABLE only if the required columns are missing.
  Run this once after updating your code.
</p>

<?php if (empty($need)): ?>
  <div class="alert alert-success">Migration already applied (all columns exist).</div>
<?php else: ?>
  <div class="alert alert-warning">
    Missing columns: <strong><?= e(implode(', ', $need)) ?></strong>
  </div>

  <form method="post">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <?php
      if ($_SERVER['REQUEST_METHOD'] === 'POST') {
          // no-op (handled below)
      }
    ?>
  </form>

  <?php
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      // handled above but request method is GET by default; keep for linter consistency
  }
  ?>

  <?php
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      // Show the run button as a GET fallback to keep it simple.
  }
  ?>

<?php endif; ?>

<?php
// POST handler (placed near bottom so the page is still readable)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $pdo->beginTransaction();
        try {
            if (in_array('points_required', $need, true)) {
                $pdo->exec("ALTER TABLE {$table} ADD points_required INT UNSIGNED NOT NULL DEFAULT 0");
            }
            if (in_array('points_locked', $need, true)) {
                $pdo->exec("ALTER TABLE {$table} ADD points_locked INT UNSIGNED NOT NULL DEFAULT 0");
            }
            if (in_array('grace_until', $need, true)) {
                $pdo->exec("ALTER TABLE {$table} ADD grace_until DATETIME NULL");
            }
            if (in_array('at_risk', $need, true)) {
                $pdo->exec("ALTER TABLE {$table} ADD at_risk BOOLEAN NOT NULL DEFAULT 0");
            }
            $pdo->commit();
            flash_set('success', 'Payment Health migration completed.');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Migration failed: ' . $e->getMessage());
        }
    }
    header('Location: /senior_care_system/admin/dashboard.php');
    exit;
}
?>

<?php if (!empty($need) && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>
  <form method="post" class="mt-3">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <button class="btn btn-primary" type="submit"
            data-confirm="This will run ALTER TABLE. Continue?">
      Run migration
    </button>
  </form>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

