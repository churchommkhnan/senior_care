<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$palId = currentUserId();

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT vr.*, u.name AS senior_name, sc.name AS service_name,
     (SELECT stars FROM ratings r WHERE r.visit_id=vr.id LIMIT 1) AS rating_stars
     FROM visit_requests vr
     JOIN users u ON u.id=vr.senior_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.id=:id AND vr.pal_id=:pid'
);
$stmt->execute([':id' => $id, ':pid' => $palId]);
$visit = $stmt->fetch();

if (!$visit) {
    flash_set('error', 'Visit not found.');
    header('Location: /senior_care_system/pal/visits.php');
    exit;
}

$seniorId = (int) ($visit['senior_id'] ?? 0);

// Handle message (Pal replies to Senior)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_validate($_POST['_csrf'] ?? null)) {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'message' && $seniorId > 0) {
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($message === '') {
            flash_set('error', 'Message cannot be empty.');
        } else {
            $palName = (string) ($_SESSION['name'] ?? 'Your Pal');
            $serviceName = (string) ($visit['service_name'] ?? 'a visit');

            $notifSenior = $pdo->prepare(
                'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                 VALUES (:uid, :title, :msg, 0, NOW())'
            );
            $notifSenior->execute([
                ':uid' => $seniorId,
                ':title' => 'Message from your Pal',
                ':msg' => $palName . ' wrote regarding "' . $serviceName . '": ' . $message,
            ]);

            $notifPal = $pdo->prepare(
                'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                 VALUES (:uid, :title, :msg, 0, NOW())'
            );
            $notifPal->execute([
                ':uid' => $palId,
                ':title' => 'Message sent',
                ':msg' => 'Your message to ' . ((string)($visit['senior_name'] ?? 'the senior')) . ' was sent.',
            ]);

            flash_set('success', 'Message sent to the senior.');
        }
    }
    header('Location: /senior_care_system/pal/visit-detail.php?id=' . $id);
    exit;
}

$title = 'Visit Details — Pal — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Visit Details</h1>

<p class="mb-3">
  <a href="/senior_care_system/pal/visits.php" class="btn btn-outline-secondary btn-sm">← Back to visits</a>
</p>

<dl class="row">
  <dt class="col-sm-3">Service</dt>
  <dd class="col-sm-9"><?= e((string)($visit['service_name'] ?? '')) ?></dd>

  <dt class="col-sm-3">Senior</dt>
  <dd class="col-sm-9"><?= e((string)($visit['senior_name'] ?? '')) ?></dd>

  <dt class="col-sm-3">Status</dt>
  <dd class="col-sm-9"><?= e((string)$visit['status']) ?></dd>

  <dt class="col-sm-3">Scheduled</dt>
  <dd class="col-sm-9">
    <?= e((string)($visit['scheduled_date'] ?? '')) ?>
    <?php if (!empty($visit['scheduled_time'])): ?>
      · <?= e((string)$visit['scheduled_time']) ?>
    <?php endif; ?>
  </dd>

  <dt class="col-sm-3">Description</dt>
  <dd class="col-sm-9"><?= nl2br(e((string)($visit['description'] ?? ''))) ?></dd>

  <?php if (!empty($visit['rating_stars'])): ?>
    <dt class="col-sm-3">Rating</dt>
    <dd class="col-sm-9"><?= e((string)$visit['rating_stars']) ?>/5</dd>
  <?php endif; ?>
</dl>

<?php if (in_array((string)$visit['status'], ['accepted', 'active', 'completed'], true) && $seniorId > 0): ?>
  <div class="card mt-4">
    <div class="card-header bg-transparent">
      <span class="fw-semibold">Message the Senior</span>
    </div>
    <div class="card-body">
      <form method="post" class="vstack gap-2">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="message">
        <textarea class="form-control" name="message" rows="3" placeholder="Write your reply..." required></textarea>
        <button class="btn btn-outline-primary" type="submit">Send message</button>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
