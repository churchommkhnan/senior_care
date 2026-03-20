<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (csrf_validate($_POST['_csrf'] ?? null)) {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'mark_one') {
            $id = (int) ($_POST['notification_id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=:id AND user_id=:uid')
                    ->execute([':id' => $id, ':uid' => $userId]);
                flash_set('success', 'Notification marked as read.');
            }
        } elseif ($action === 'mark_all') {
            $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=:uid')
                ->execute([':uid' => $userId]);
            flash_set('success', 'All notifications marked as read.');
        }
    }
    header('Location: /senior_care_system/admin/notifications.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT * FROM notifications WHERE user_id=:uid ORDER BY created_at DESC'
);
$stmt->execute([':uid' => $userId]);
$all = $stmt->fetchAll();

$today = [];
$week = [];
$older = [];
$now = time();
foreach ($all as $n) {
    $created = strtotime((string)($n['created_at'] ?? 'now'));
    $days = floor(($now - $created) / 86400);
    if ($days < 1) {
        $today[] = $n;
    } elseif ($days < 7) {
        $week[] = $n;
    } else {
        $older[] = $n;
    }
}

function adminTimeAgo(string $ts): string {
    $diff = time() - strtotime($ts);
    if ($diff < 60) return 'Just now';
    if ($diff < 3600) return (string)floor($diff / 60) . ' min ago';
    if ($diff < 86400) return (string)floor($diff / 3600) . ' h ago';
    return (string)floor($diff / 86400) . ' d ago';
}

$title = 'Notifications — Admin — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Notifications</h1>
  <?php if (!empty($all)): ?>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="mark_all">
      <button class="btn btn-outline-secondary btn-sm" type="submit">Mark all as read</button>
    </form>
  <?php endif; ?>
</div>

<?php if (empty($all)): ?>
  <div class="card border-0">
    <div class="card-body text-center py-5">
      <div class="fs-2 mb-2">🎉</div>
      <h2 class="h5 mb-1">You're all caught up!</h2>
      <p class="cn-muted mb-0 small">Cash-out requests and other admin alerts will appear here.</p>
    </div>
  </div>
<?php else: ?>
  <?php
  $groups = ['Today' => $today, 'This week' => $week, 'Older' => $older];
  foreach ($groups as $label => $items):
    if (empty($items)) continue;
  ?>
    <h2 class="h6 mt-3 mb-2"><?= e($label) ?></h2>
    <div class="vstack gap-2">
      <?php foreach ($items as $n): ?>
        <div class="card border-0<?= !$n['is_read'] ? ' border-start border-3 border-warning' : '' ?>">
          <div class="card-body py-2 d-flex align-items-start">
            <div class="me-2 fs-4">🔔</div>
            <div class="flex-grow-1">
              <div class="d-flex justify-content-between">
                <div class="fw-semibold small"><?= e((string)($n['title'] ?? '')) ?></div>
                <div class="cn-muted small"><?= e(adminTimeAgo((string)($n['created_at'] ?? ''))) ?></div>
              </div>
              <div class="small"><?= e((string)($n['message'] ?? '')) ?></div>
            </div>
            <?php if (!$n['is_read']): ?>
              <form method="post" class="ms-2">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="mark_one">
                <input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>">
                <button class="btn btn-outline-secondary btn-sm" type="submit">Mark as read</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endforeach; ?>
<?php endif; ?>

<p class="mt-4">
  <a href="/senior_care_system/admin/dashboard.php" class="btn btn-outline-primary btn-sm">← Back to Dashboard</a>
</p>

<?php require __DIR__ . '/../includes/footer.php'; ?>
