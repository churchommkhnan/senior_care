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
        $message = trim((string)($_POST['message'] ?? ''));
        $audience = $_POST['audience'] ?? 'all';
        if ($message === '') {
            flash_set('error', 'Message cannot be empty.');
        } else {
            // Insert into admin_broadcasts
            $ins = $pdo->prepare(
                'INSERT INTO admin_broadcasts (admin_user_id, message, created_at)
                 VALUES (:aid, :msg, NOW())'
            );
            $ins->execute([
                ':aid' => (int)($_SESSION['user_id'] ?? 0),
                ':msg' => $message,
            ]);

            // Create notifications for target users
            $where = "role IN ('senior','pal','proxy')";
            if ($audience === 'seniors') $where = "role = 'senior'";
            if ($audience === 'pals') $where = "role = 'pal'";
            if ($audience === 'proxies') $where = "role = 'proxy'";

            $users = $pdo->query("SELECT id FROM users WHERE $where AND status='active'")->fetchAll();
            if ($users) {
                $notif = $pdo->prepare(
                    'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                     VALUES (:uid, :title, :msg, 0, NOW())'
                );
                foreach ($users as $u) {
                    $notif->execute([
                        ':uid' => $u['id'],
                        ':title' => 'Message from CareNest Admin',
                        ':msg' => $message,
                    ]);
                }
            }

            flash_set('success', 'Broadcast sent.');
        }
    }
    header('Location: /senior_care_system/admin/broadcast.php');
    exit;
}

$title = 'Admin Broadcast — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h3 mb-3">Broadcast message</h1>
<p class="cn-muted mb-3 small">Send an announcement to seniors, pals, proxies, or everyone. Recipients will see it as a notification.</p>

<form method="post" class="vstack gap-3">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <div>
    <label class="form-label">Audience</label>
    <select name="audience" class="form-select">
      <option value="all">All users (seniors, pals, proxies)</option>
      <option value="seniors">Seniors only</option>
      <option value="pals">Pals only</option>
      <option value="proxies">Family proxies only</option>
    </select>
  </div>
  <div>
    <label class="form-label">Message</label>
    <textarea name="message" class="form-control" rows="4" required></textarea>
  </div>
  <button type="submit" class="btn btn-primary">Send broadcast</button>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

