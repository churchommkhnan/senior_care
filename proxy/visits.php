<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $action = $_POST['action'] ?? '';
        $visitId = (int)($_POST['visit_id'] ?? 0);

        // Ensure visit belongs to linked senior
        $ownStmt = $pdo->prepare('SELECT * FROM visit_requests WHERE id=:id AND senior_id=:sid');
        $ownStmt->execute([':id' => $visitId, ':sid' => $seniorId]);
        $visit = $ownStmt->fetch();

        if (!$visit) {
            flash_set('error', 'Visit not found for this senior.');
        } elseif ($action === 'cancel' && in_array((string)$visit['status'], ['requested', 'accepted'], true)) {
            $pdo->beginTransaction();
            try {
                $paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
                if ($paymentHealthEnabled) {
                    $up = $pdo->prepare(
                        'UPDATE visit_requests
                         SET status="cancelled", at_risk=0, grace_until=NULL, updated_at=NOW()
                         WHERE id=:id AND senior_id=:sid'
                    );
                    $up->execute([':id' => $visitId, ':sid' => $seniorId]);
                } else {
                    $up = $pdo->prepare(
                        'UPDATE visit_requests
                         SET status="cancelled", updated_at=NOW()
                         WHERE id=:id AND senior_id=:sid'
                    );
                    $up->execute([':id' => $visitId, ':sid' => $seniorId]);
                }

                // Refund or apply cancellation fee based on actual escrow locked points in the ledger.
                $pm = new PointsManager($pdo);
                $pm->reconcileCancellation($visitId, $seniorId, (int)($visit['pal_id'] ?? 0), 'senior');

                $pdo->commit();
                flash_set('success', 'Visit cancelled and points processed.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                cn_debug_log('H-Cancel', 'proxy/visits.php:cancel', 'Cancellation reconciliation failed', [
                    'errorClass' => get_class($e),
                    'errorMessage' => $e->getMessage(),
                    'visitId' => $visitId,
                    'seniorId' => $seniorId,
                ]);
                flash_set('error', 'Could not cancel this visit request. Please try again.');
            }
        } elseif ($action === 'rate' && $visit['status'] === 'completed') {
            $stars = max(1, min(5, (int)($_POST['stars'] ?? 0)));
            $comment = (string)($_POST['comment'] ?? '');
            // Check if rating already exists
            $chk = $pdo->prepare('SELECT COUNT(*) FROM ratings WHERE visit_id=:vid');
            $chk->execute([':vid' => $visitId]);
            if ($chk->fetchColumn() > 0) {
                flash_set('error', 'This visit is already rated.');
            } else {
                $ins = $pdo->prepare(
                    'INSERT INTO ratings
                     (visit_id,rater_user_id,ratee_user_id,stars,comment,created_at)
                     VALUES (:vid,:rater,:ratee,:stars,:comment,NOW())'
                );
                $ins->execute([
                    ':vid' => $visitId,
                    ':rater' => currentUserId(),
                    ':ratee' => (int)($visit['pal_id'] ?? 0),
                    ':stars' => $stars,
                    ':comment' => $comment,
                ]);
                $palId = (int)($visit['pal_id'] ?? 0);
                if ($palId > 0) {
                    $svcStmt = $pdo->prepare('SELECT name FROM service_categories WHERE id=(SELECT service_category_id FROM visit_requests WHERE id=:id)');
                    $svcStmt->execute([':id' => $visitId]);
                    $svcName = (string)($svcStmt->fetchColumn() ?: 'a visit');
                    $notif = $pdo->prepare('INSERT INTO notifications (user_id, title, message, is_read, created_at) VALUES (:uid,:title,:msg,0,NOW())');
                    $notif->execute([
                        ':uid' => $palId,
                        ':title' => 'New visit rating received',
                        ':msg' => 'You received ' . $stars . '/5 for "' . $svcName . '". Comment: ' . ($comment !== '' ? $comment : '(no comment)'),
                    ]);
                    try {
                        $pm = new PointsManager($pdo);
                        if ($stars === 5) $pm->awardFiveStarBonus($palId, $visitId);
                        $pm->awardKarmaBonusIfEligible($palId);
                    } catch (Throwable $e) { /* never block */ }
                }
                flash_set('success', 'Thank you for rating this visit.' . ($stars === 5 ? ' The Pal received a 5-star bonus!' : ''));
            }
        }
    }
    header('Location: /senior_care_system/proxy/visits.php');
    exit;
}

// Payment Health: update at-risk flags/cancellations before showing the list.
applyPaymentHealth($pdo, $seniorId);

// Filters
$statusFilter = $_GET['status'] ?? '';
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$where = ['vr.senior_id = :sid'];
$params = [':sid' => $seniorId];

if ($statusFilter !== '') {
    $where[] = 'vr.status = :st';
    $params[':st'] = $statusFilter;
}
if ($from !== '') {
    $where[] = 'vr.scheduled_date >= :from';
    $params[':from'] = $from;
}
if ($to !== '') {
    $where[] = 'vr.scheduled_date <= :to';
    $params[':to'] = $to;
}

$whereSql = implode(' AND ', $where);

// Pagination
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM visit_requests vr WHERE $whereSql");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));

$sql = "SELECT vr.*, sc.name AS service_name, p.name AS pal_name,
               (SELECT stars FROM ratings r WHERE r.visit_id=vr.id LIMIT 1) AS rating_stars
        FROM visit_requests vr
        JOIN service_categories sc ON sc.id=vr.service_category_id
        LEFT JOIN users p ON p.id=vr.pal_id
        WHERE $whereSql
        ORDER BY vr.scheduled_date DESC, vr.scheduled_time DESC
        LIMIT :lim OFFSET :off";
$stmt = $pdo->prepare($sql);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset, PDO::PARAM_INT);
$stmt->execute();
$visits = $stmt->fetchAll();

function statusBadgeClass(string $st): string {
    return match ($st) {
        'requested' => 'bg-secondary-subtle text-secondary',
        'accepted' => 'bg-primary-subtle text-primary',
        'active' => 'bg-warning-subtle text-warning',
        'completed' => 'bg-success-subtle text-success',
        'cancelled' => 'bg-danger-subtle text-danger',
        default => 'bg-light text-body',
    };
}

$title = 'Senior Visits — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">All visits for <?= e($seniorName) ?></h1>

<form class="row g-2 align-items-end mb-3" method="get">
  <div class="col-md-3">
    <label class="form-label">Status</label>
    <select class="form-select" name="status">
      <option value="">All</option>
      <?php foreach (['requested','accepted','active','completed','cancelled'] as $st): ?>
        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e(ucfirst($st)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-3">
    <label class="form-label">From</label>
    <input type="date" class="form-control" name="from" value="<?= e($from) ?>">
  </div>
  <div class="col-md-3">
    <label class="form-label">To</label>
    <input type="date" class="form-control" name="to" value="<?= e($to) ?>">
  </div>
  <div class="col-md-3 d-flex gap-2">
    <button class="btn btn-primary flex-fill" type="submit">Filter</button>
    <a class="btn btn-outline-secondary" href="/senior_care_system/proxy/visits.php">Reset</a>
  </div>
</form>

<div class="table-responsive">
  <table class="table align-middle">
    <thead>
      <tr>
        <th>Date</th>
        <th>Service</th>
        <th>Pal</th>
        <th>Duration</th>
        <th>Status</th>
        <th>Rating</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($visits)): ?>
        <tr><td colspan="7" class="text-center cn-muted small">No visits found.</td></tr>
      <?php else: foreach ($visits as $v): ?>
        <tr>
          <td><?= e((string)($v['scheduled_date'] ?? '')) ?></td>
          <td><?= e((string)($v['service_name'] ?? '')) ?></td>
          <td><?= e((string)($v['pal_name'] ?? '—')) ?></td>
          <td><?= e(formatDuration((string)($v['estimated_duration_hrs'] ?? ''))) ?></td>
          <td>
            <span class="badge <?= statusBadgeClass((string)$v['status']) ?>">
              <?= e((string)$v['status']) ?>
            </span>
            <?php if (!empty($v['at_risk']) && (int)$v['at_risk'] === 1): ?>
              <div class="cn-muted small mt-1">
                Payment at risk · Due:
                <?= !empty($v['grace_until']) ? e(date('l, F j, Y', strtotime((string)$v['grace_until']))) : '' ?>
              </div>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!empty($v['rating_stars'])): ?>
              <?= str_repeat('★', (int)$v['rating_stars']) ?>
            <?php else: ?>
              <span class="cn-muted small">Not rated</span>
            <?php endif; ?>
          </td>
          <td class="text-nowrap">
            <a class="btn btn-link btn-sm p-0 me-2"
               href="/senior_care_system/proxy/visit-detail.php?id=<?= (int)$v['id'] ?>">View details</a>
            <?php if (in_array((string)$v['status'], ['requested', 'accepted'], true)): ?>
              <form method="post" class="d-inline">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="visit_id" value="<?= (int)$v['id'] ?>">
                <input type="hidden" name="action" value="cancel">
                <button class="btn btn-outline-danger btn-sm" type="submit"
                        data-confirm="Cancel this visit? Points will be refunded.">
                  Cancel
                </button>
              </form>
            <?php elseif ($v['status'] === 'completed' && empty($v['rating_stars'])): ?>
              <button class="btn btn-outline-primary btn-sm"
                      data-bs-toggle="modal"
                      data-bs-target="#rateModal"
                      data-visit-id="<?= (int)$v['id'] ?>">
                Rate visit
              </button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<?php if ($pages > 1): ?>
  <nav class="mt-2">
    <ul class="pagination pagination-sm">
      <?php for ($i = 1; $i <= $pages; $i++): ?>
        <li class="page-item <?= $i === $page ? 'active' : '' ?>">
          <a class="page-link" href="?<?= http_build_query(['status'=>$statusFilter,'from'=>$from,'to'=>$to,'page'=>$i]) ?>"><?= $i ?></a>
        </li>
      <?php endfor; ?>
    </ul>
  </nav>
<?php endif; ?>

<!-- Rate modal -->
<div class="modal fade" id="rateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="rate">
      <input type="hidden" name="visit_id" id="rate-visit-id">
      <div class="modal-header">
        <h5 class="modal-title">Rate this visit</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Stars</label>
          <select class="form-select" name="stars" required>
            <?php for ($s=5; $s>=1; $s--): ?>
              <option value="<?= $s ?>"><?= $s ?> stars</option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="mb-0">
          <label class="form-label">Comments (optional)</label>
          <textarea class="form-control" name="comment" rows="3"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button>
        <button class="btn btn-primary" type="submit">Submit rating</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var modal = document.getElementById('rateModal');
  if (!modal) return;
  modal.addEventListener('show.bs.modal', function (event) {
    var button = event.relatedTarget;
    var id = button.getAttribute('data-visit-id');
    document.getElementById('rate-visit-id').value = id;
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>

