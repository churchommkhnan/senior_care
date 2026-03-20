<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('admin');
redirectIfNotActive();

$pdo = DB::conn();
$userRepo = new User($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
        header('Location: /senior_care_system/admin/dashboard.php');
        exit;
    }
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['user_id'] ?? 0);

    // Monthly tier top-up (PointsManager: Bronze 100, Silver 250, Gold 500)
    if ($action === 'monthly_topup') {
        try {
            $pm = new PointsManager($pdo);
            $result = $pm->applyMonthlyTierTopUp();
            flash_set('success', 'Monthly top-up: ' . $result['applied'] . ' seniors awarded, ' . $result['skipped'] . ' skipped (already this month).');
        } catch (Throwable $e) {
            flash_set('error', 'Monthly top-up failed: ' . $e->getMessage());
        }
        header('Location: /senior_care_system/admin/dashboard.php');
        exit;
    }

    if ($id > 0) {
        try {
            if ($action === 'approve') {
                $userRepo->setStatus($id, 'active');

                // If this is a proxy account, also activate its pending senior link.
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
            }
            if ($action === 'reject') $userRepo->setStatus($id, 'rejected');
            if ($action === 'suspend') $userRepo->setStatus($id, 'suspended');
            if ($action === 'delete') {
            $pdo->prepare('DELETE FROM users WHERE id=:id')->execute([':id' => $id]);
            }
        } catch (Throwable $e) {
            flash_set('error', 'Action failed: ' . $e->getMessage());
        }
        flash_set('success', 'Action applied.');
    }
    header('Location: /senior_care_system/admin/dashboard.php');
    exit;
}

$stats = [
    'seniors' => 0,
    'pals' => 0,
    'proxies' => 0,
    'pending' => 0,
    'today' => 0,
];

$stats['seniors'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='senior'")->fetchColumn();
$stats['pals'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='pal'")->fetchColumn();
$stats['proxies'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='proxy'")->fetchColumn();
$stats['pending'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status='pending'")->fetchColumn();
$stats['today'] = (int) $pdo->query("SELECT COUNT(*) FROM visit_requests WHERE scheduled_date=CURDATE()")->fetchColumn();

// Platform earnings (insurance levy 5% + cancellation fees — goes to first admin)
$platformAdminId = (int) ($pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
$platformEarnings = 0;
if ($platformAdminId > 0) {
    $st = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM silverpoints_ledger WHERE user_id=:uid AND transaction_type='admin_award' AND amount>0");
    $st->execute([':uid' => $platformAdminId]);
    $platformEarnings = (int) $st->fetchColumn();
}

$pendingUsers = $userRepo->listAll(null, 'pending');

$title = 'Admin Dashboard — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
  <div>
    <h1 class="h3 mb-1">Admin Dashboard</h1>
    <div class="cn-muted">Approve users and monitor the community.</div>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-primary" href="/senior_care_system/admin/users.php">Manage Users</a>
    <a class="btn btn-outline-primary" href="/senior_care_system/admin/earnings.php">Platform Earnings</a>
    <a class="btn btn-outline-primary" href="/senior_care_system/admin/cashout-requests.php">Cash-out Requests</a>
    <a class="btn btn-primary" href="/senior_care_system/admin/broadcast.php">Broadcast</a>
  </div>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([
    'Total Seniors' => $stats['seniors'],
    'Total Pals' => $stats['pals'],
    'Total Proxies' => $stats['proxies'],
    'Pending Approvals' => $stats['pending'],
    'Visits Today' => $stats['today'],
    'Platform Earnings' => $platformEarnings . ' pts',
  ] as $label => $val): ?>
    <div class="col-12 col-md-6 col-lg-4">
      <div class="card border-0">
        <div class="card-body">
          <div class="cn-muted small"><?= e($label) ?></div>
          <div class="h3 mb-0"><?= e((string)$val) ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="card border-0 mb-4">
  <div class="card-body">
    <h2 class="h6 mb-2">Subscription &amp; points</h2>
    <p class="small cn-muted mb-2">Award monthly tier points to active seniors (Bronze 100, Silver 250, Gold 500). Run once per month.</p>
    <form method="post" class="d-inline">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="monthly_topup">
      <button class="btn btn-outline-primary btn-sm" type="submit" data-confirm="Award monthly tier points to all active seniors?">Run monthly tier top-up</button>
    </form>
  </div>
</div>

<h2 class="h4 mb-3">Pending approvals</h2>
<?php if (empty($pendingUsers)): ?>
  <div class="alert alert-info">No pending users.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table align-middle">
      <thead>
        <tr>
          <th>Name</th><th>Email</th><th>Role</th><th>Registered</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pendingUsers as $u): ?>
          <tr>
            <td class="fw-semibold"><?= e((string)$u['name']) ?></td>
            <td><?= e((string)$u['email']) ?></td>
            <td><span class="badge text-bg-light border"><?= e((string)$u['role']) ?></span></td>
            <td class="cn-muted small"><?= e(formatDate((string)($u['created_at'] ?? ''))) ?></td>
            <td>
              <form method="post" class="d-inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                <button class="btn btn-primary btn-sm" name="action" value="approve" type="submit">Approve</button>
              </form>
              <form method="post" class="d-inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                <button class="btn btn-outline-primary btn-sm" name="action" value="reject" type="submit" data-confirm="Reject this user?">Reject</button>
              </form>
              <form method="post" class="d-inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                <button class="btn btn-terracotta btn-sm" name="action" value="delete" type="submit" data-confirm="Delete this user?">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

