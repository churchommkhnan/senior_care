<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (csrf_validate($_POST['_csrf'] ?? null)) {
        $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=:id')->execute([':id' => $userId]);
        flash_set('success', 'All notifications marked as read.');
    }
    header('Location: /senior_care_system/senior/notifications.php');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM notifications WHERE user_id=:id ORDER BY created_at DESC');
$stmt->execute([':id' => $userId]);
$notifications = $stmt->fetchAll();

$title = 'Notifications — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Notifications</h1>
  <form method="post">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <button class="btn btn-outline-primary btn-sm" type="submit">Mark all as read</button>
  </form>
</div>

<?php if (empty($notifications)): ?>
  <div class="alert alert-info">No notifications yet.</div>
<?php else: ?>
  <ul class="list-group">
    <?php foreach ($notifications as $n): ?>
      <li class="list-group-item<?= empty($n['is_read']) ? ' fw-semibold' : '' ?>">
        <div><?= e((string)$n['title']) ?></div>
        <div class="cn-muted small mb-1"><?= e((string)($n['message'] ?? '')) ?></div>
        <div class="cn-muted small"><?= e(formatDate((string)($n['created_at'] ?? ''))) ?></div>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

