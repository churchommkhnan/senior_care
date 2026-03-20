<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

// Payment Health: update at-risk flags/cancellations for this senior.
applyPaymentHealth($pdo, $userId);

$id = (int) ($_GET['id'] ?? 0);

// Load visit ensuring it belongs to current senior.
$stmt = $pdo->prepare(
    'SELECT vr.*, u.name AS pal_name, sc.name AS service_name
     FROM visit_requests vr
     LEFT JOIN users u ON u.id=vr.pal_id
     JOIN service_categories sc ON sc.id=vr.service_category_id
     WHERE vr.id=:id AND vr.senior_id=:sid'
);
$stmt->execute([':id' => $id, ':sid' => $userId]);
$visit = $stmt->fetch();

if (!$visit) {
    flash_set('error', 'Visit not found.');
    header('Location: /senior_care_system/senior/visits.php');
    exit;
}

// Handle rating submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
        header('Location: /senior_care_system/senior/visit-detail.php?id=' . $id);
        exit;
    }

    $palId = (int) ($visit['pal_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? 'rate');

    if ($action === 'rate') {
        $stars = (int) ($_POST['stars'] ?? 0);
        $comment = trim((string) ($_POST['comment'] ?? ''));

        if ($palId <= 0) {
            flash_set('error', 'No pal assigned to this visit.');
        } elseif ($stars < 1 || $stars > 5) {
            flash_set('error', 'Please select a rating from 1 to 5.');
        } else {
            $already = $pdo->prepare('SELECT COUNT(*) FROM ratings WHERE visit_id=:vid AND rater_user_id=:uid');
            $already->execute([':vid' => $id, ':uid' => $userId]);
            if ((int) $already->fetchColumn() > 0) {
                flash_set('error', 'You already rated this visit.');
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO ratings (visit_id, rater_user_id, ratee_user_id, stars, comment)
                     VALUES (:v,:r,:t,:s,:c)'
                );
                $ins->execute([
                    ':v' => $id,
                    ':r' => $userId,
                    ':t' => $palId,
                    ':s' => $stars,
                    ':c' => $comment !== '' ? $comment : null,
                ]);

                // Notify the pal with stars + comment together.
                $notifPal = $pdo->prepare(
                    'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                     VALUES (:uid, :title, :msg, 0, NOW())'
                );
                $serviceName = (string) ($visit['service_name'] ?? 'a visit');
                $commentText = $comment !== '' ? $comment : '(no comment)';
                $notifPal->execute([
                    ':uid' => $palId,
                    ':title' => 'New visit rating received',
                    ':msg' => 'You received ' . $stars . '/5 for "' . $serviceName . '". Comment: ' . $commentText,
                ]);

                // Bonuses for the Pal
                try {
                    $pm = new PointsManager($pdo);
                    if ($stars === 5) {
                        $pm->awardFiveStarBonus($palId, $id);
                    }
                    $pm->awardKarmaBonusIfEligible($palId);
                } catch (Throwable $e) {
                    // Never block rating flow because of bonus logic.
                }

                flash_set('success', 'Thank you for rating this visit.' . ($stars === 5 ? ' The Pal received a 5-star bonus!' : ''));
            }
        }
    } elseif ($action === 'cancel') {
        if (in_array((string)$visit['status'], ['requested', 'accepted'], true)) {
            $pdo->beginTransaction();
            try {
                $paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
                $up = $pdo->prepare(
                    'UPDATE visit_requests SET status="cancelled"' .
                    ($paymentHealthEnabled ? ', at_risk=0, grace_until=NULL' : '') .
                    ', updated_at=NOW() WHERE id=:id AND senior_id=:sid'
                );
                $up->execute([':id' => $id, ':sid' => $userId]);
                $pm = new PointsManager($pdo);
                $pm->reconcileCancellation($id, $userId, $palId, 'senior');
                $pdo->commit();
                flash_set('success', 'Visit cancelled and points processed.');
                header('Location: /senior_care_system/senior/visits.php');
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Could not cancel. Please try again.');
            }
        }
    } elseif ($action === 'message') {
        $message = trim((string) ($_POST['message'] ?? ''));
        if ($palId <= 0) {
            flash_set('error', 'No pal assigned to this visit.');
        } elseif ($message === '') {
            flash_set('error', 'Message cannot be empty.');
        } else {
            $notifPal = $pdo->prepare(
                'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                 VALUES (:uid, :title, :msg, 0, NOW())'
            );
            $notifSenior = $pdo->prepare(
                'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                 VALUES (:uid, :title, :msg, 0, NOW())'
            );

            $serviceName = (string) ($visit['service_name'] ?? 'a visit');
            $notifPal->execute([
                ':uid' => $palId,
                ':title' => 'New message from your Senior',
                ':msg' => 'Message regarding "' . $serviceName . '": ' . $message,
            ]);
            $notifSenior->execute([
                ':uid' => $userId,
                ':title' => 'Message sent',
                ':msg' => 'Your message to ' . (string) ($visit['pal_name'] ?? 'your pal') . ' was sent.',
            ]);

            flash_set('success', 'Message sent to your pal.');
        }
    } else {
        flash_set('error', 'Unknown action.');
    }

    header('Location: /senior_care_system/senior/visit-detail.php?id=' . $id);
    exit;
}

// Fetch rating (if any)
$rStmt = $pdo->prepare('SELECT * FROM ratings WHERE visit_id=:vid AND rater_user_id=:uid LIMIT 1');
$rStmt->execute([':vid' => $id, ':uid' => $userId]);
$rating = $rStmt->fetch();

$title = 'Visit Details — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Visit Details</h1>

<?php if (in_array((string)$visit['status'], ['requested', 'accepted'], true)): ?>
  <form method="post" class="mb-3">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="action" value="cancel">
    <button class="btn btn-outline-danger" type="submit" data-confirm="Cancel this visit? Points will be refunded.">Cancel visit</button>
  </form>
<?php endif; ?>

<dl class="row">
  <dt class="col-sm-3">Service</dt>
  <dd class="col-sm-9"><?= e((string)($visit['service_name'] ?? '')) ?></dd>

  <dt class="col-sm-3">Pal</dt>
  <dd class="col-sm-9"><?= e((string)($visit['pal_name'] ?? 'Not assigned yet')) ?></dd>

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
</dl>

<?php if ($visit['status'] === 'completed'): ?>
  <hr class="my-4">
  <h2 class="h5 mb-2">Your rating</h2>
  <?php if ($rating): ?>
    <p class="cn-muted">You rated this visit <?= e((string)$rating['stars']) ?>/5.</p>
    <?php if (!empty($rating['comment'])): ?>
      <p class="cn-muted"><?= nl2br(e((string)$rating['comment'])) ?></p>
    <?php endif; ?>
  <?php else: ?>
    <form method="post" class="vstack gap-3">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="rate">
      <div>
        <label class="form-label">Rating (1–5)</label>
        <select class="form-select" name="stars" required>
          <option value="">Select...</option>
          <?php for ($i=1; $i<=5; $i++): ?>
            <option value="<?= $i ?>"><?= $i ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div>
        <label class="form-label">Comment (optional)</label>
        <textarea class="form-control" name="comment" rows="3"></textarea>
      </div>
      <button class="btn btn-primary" type="submit">Submit rating</button>
    </form>
  <?php endif; ?>
<?php endif; ?>

<?php
  $palIdView = (int)($visit['pal_id'] ?? 0);
?>
<?php if ($palIdView > 0): ?>
  <div class="card mt-4">
    <div class="card-header bg-transparent">
      <span class="fw-semibold">Message your Pal</span>
    </div>
    <div class="card-body">
      <form method="post" class="vstack gap-2">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="message">
        <textarea class="form-control" name="message" rows="3" placeholder="Write your message..." required></textarea>
        <button class="btn btn-outline-primary" type="submit">Send message</button>
      </form>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

