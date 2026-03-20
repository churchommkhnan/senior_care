<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Load service categories
$svcStmt = $pdo->query('SELECT id, name, base_points_cost FROM service_categories ORDER BY name ASC');
$services = $svcStmt->fetchAll();

// Map display names to IDs (fallback to first)
$serviceMap = [];
foreach ($services as $s) {
    $serviceMap[$s['name']] = (int) $s['id'];
}

// Session key for wizard
$key = '_proxy_visit_wizard';
if (!isset($_SESSION[$key])) {
    $_SESSION[$key] = [];
}
$state = &$_SESSION[$key];

$step = max(1, min(4, (int)($_GET['step'] ?? 1)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        if (isset($_POST['step']) && (int)$_POST['step'] === 1) {
            $state['service'] = $_POST['service'] ?? '';
            $step = 2;
        } elseif (isset($_POST['step']) && (int)$_POST['step'] === 2) {
            $state['description'] = $_POST['description'] ?? '';
            $state['scheduled_date'] = $_POST['scheduled_date'] ?? '';
            $state['scheduled_time'] = $_POST['scheduled_time'] ?? '';
            $state['duration'] = $_POST['estimated_duration_hrs'] ?? '';
            $state['frequency'] = $_POST['frequency'] ?? 'once';
            $state['special_notes'] = $_POST['special_notes'] ?? '';
            $step = 3;
        } elseif (isset($_POST['step']) && (int)$_POST['step'] === 3) {
            $state['urgency'] = $_POST['urgency'] ?? 'low';
            $step = 4;
        } elseif (isset($_POST['step']) && (int)$_POST['step'] === 4) {
            // Final submit
            $serviceName = (string)($state['service'] ?? '');
            $catId = $serviceMap[$serviceName] ?? (int)($services[0]['id'] ?? 1);

            $desc = trim((string)($state['description'] ?? ''));
            $special = trim((string)($state['special_notes'] ?? ''));
            $fullDesc = $desc;
            if ($special !== '') {
                $fullDesc = $desc . "\n\nSpecial notes: " . $special;
            }

            // If Payment Health columns are missing, fall back to legacy insert
            // (no escrow/points_required/at_risk).
            $paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
            if (!$paymentHealthEnabled) {
                // Legacy mode: still lock escrow in the ledger so cancellation/refunds work.
                $costStmt = $pdo->prepare('SELECT base_points_cost FROM service_categories WHERE id=:id');
                $costStmt->execute([':id' => $catId]);
                $cost = (int) ($costStmt->fetchColumn() ?: 0);
                if ($cost <= 0) {
                    flash_set('error', 'This service has no points cost configured.');
                    header('Location: /senior_care_system/proxy/request-visit.php');
                    exit;
                }

                $scheduledAt = null;
                if (!empty((string)($state['scheduled_date'] ?? '')) && !empty((string)($state['scheduled_time'] ?? ''))) {
                    $scheduledAt = new DateTimeImmutable((string)$state['scheduled_date'] . ' ' . (string)$state['scheduled_time']);
                }

                $ins = $pdo->prepare(
                    'INSERT INTO visit_requests
                     (senior_id, service_category_id, status, urgency, description,
                      scheduled_date, scheduled_time, estimated_duration_hrs,
                      frequency, special_notes, created_at)
                     VALUES
                     (:sid,:cid,"requested",:urg,:desc,:dt,:tm,:dur,:freq,:notes,NOW())'
                );
                $pdo->beginTransaction();
                try {
                    $ins->execute([
                        ':sid' => $seniorId,
                        ':cid' => $catId,
                        ':urg' => $state['urgency'] ?? 'low',
                        ':desc' => $desc !== '' ? $desc : null,
                        ':dt' => $state['scheduled_date'] ?? null,
                        ':tm' => $state['scheduled_time'] ?? null,
                        ':dur' => $state['duration'] ?? null,
                        ':freq' => $state['frequency'] ?? 'once',
                        ':notes' => $special !== '' ? $special : null,
                    ]);
                    $visitId = (int) $pdo->lastInsertId();

                    $pm = new PointsManager($pdo);
                    $pm->lockEscrowForVisit($seniorId, $visitId, $cost, $scheduledAt, 3);

                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    cn_debug_log('H-Legacy', 'proxy/request-visit.php:legacy:escrow', 'Failed to lock escrow', [
                        'errorClass' => get_class($e),
                        'errorMessage' => $e->getMessage(),
                    ]);
                    flash_set('error', 'Could not submit the visit request. Please try again.');
                    header('Location: /senior_care_system/proxy/request-visit.php');
                    exit;
                }

                unset($_SESSION[$key]);
                flash_set('success', 'Visit request submitted for ' . $seniorName . '.');
                header('Location: /senior_care_system/proxy/visits.php');
                exit;
            }

            // Payment Health: escrow the full service cost and create the grace deadline if needed.
            $costStmt = $pdo->prepare('SELECT base_points_cost FROM service_categories WHERE id=:id');
            $costStmt->execute([':id' => $catId]);
            $cost = (int) ($costStmt->fetchColumn() ?: 0);

            if ($cost <= 0) {
                flash_set('error', 'This service has no points cost configured.');
            } else {
                $balanceBefore = getPointBalance($pdo, $seniorId);
                $graceDays = 3;
                $atRisk = $balanceBefore < $cost ? 1 : 0;
                $graceUntil = $atRisk
                    ? date('Y-m-d H:i:s', time() + ($graceDays * 86400))
                    : null;

                $ins = $pdo->prepare(
                    'INSERT INTO visit_requests
                     (senior_id, service_category_id, status, urgency, description,
                      scheduled_date, scheduled_time, estimated_duration_hrs,
                      frequency,
                      points_required, points_locked, grace_until, at_risk)
                     VALUES
                     (:sid,:cid,"requested",:urg,:desc,:dt,:tm,:dur,:freq,
                      :preq,:plock,:grace,:atrisk)'
                );
                $ins->execute([
                    ':sid' => $seniorId,
                    ':cid' => $catId,
                    ':urg' => $state['urgency'] ?? 'low',
                    ':desc' => $fullDesc !== '' ? $fullDesc : null,
                    ':dt' => $state['scheduled_date'] ?? null,
                    ':tm' => $state['scheduled_time'] ?? null,
                    ':dur' => $state['duration'] ?? null,
                    ':freq' => $state['frequency'] ?? 'once',
                    ':preq' => $cost,
                    ':plock' => $cost,
                    ':grace' => $graceUntil,
                    ':atrisk' => $atRisk,
                ]);

                $visitId = (int)$pdo->lastInsertId();

                $esc = $pdo->prepare(
                    'INSERT INTO silverpoints_ledger
                     (user_id, transaction_type, amount, description, related_visit_id, created_at)
                     VALUES (:uid,"spent",:amt,:desc,:vid,NOW())'
                );
                $esc->execute([
                    ':uid' => $seniorId,
                    ':amt' => -$cost,
                    ':desc' => 'Escrow for visit #' . $visitId,
                    ':vid' => $visitId,
                ]);

                if ($atRisk === 1) {
                    $missing = $cost - $balanceBefore;
                    $deadlineDate = $graceUntil ? date('l, F j, Y', strtotime($graceUntil)) : '';
                    $notif = $pdo->prepare(
                        'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                         VALUES (:uid, :title, :msg, 0, NOW())'
                    );
                    $notif->execute([
                        ':uid' => $seniorId,
                        ':title' => 'Payment Risk: Visit at Deadline',
                        ':msg' => 'This visit needs ' . $cost . ' points, but your current balance is ' . $balanceBefore .
                            '. Add at least ' . $missing . ' points by ' . $deadlineDate . ' to secure it.',
                    ]);
                }

            unset($_SESSION[$key]);
            flash_set('success', 'Visit request submitted for ' . $seniorName . '.');
            header('Location: /senior_care_system/proxy/visits.php');
            exit;
            }
        }
    }
}

$title = 'Request Visit — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <h1 class="h4 mb-1">Requesting on behalf of <?= e($seniorName) ?></h1>
  <p class="cn-muted mb-0">Walk through the steps to schedule a safe, supported visit.</p>
</div>

<div class="mb-3">
  <div class="progress" style="height: 6px;">
    <div class="progress-bar" role="progressbar" style="width: <?= $step * 25 ?>%;"></div>
  </div>
  <div class="d-flex justify-content-between small mt-1 cn-muted">
    <span>1. Service</span><span>2. Details</span><span>3. Urgency</span><span>4. Review</span>
  </div>
</div>

<?php if ($step === 1): ?>
  <form method="post" class="row g-3">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="step" value="1">
    <div class="col-12">
      <p class="mb-2">What kind of help does <?= e($seniorName) ?> need?</p>
    </div>
    <?php
    $options = [
        'Grocery & Errands' => '🛒 Grocery & Errands',
        'Transportation' => '🚗 Transportation',
        'Medical Escort' => '🏥 Medical Escort',
        'Companionship' => '💬 Companionship',
        'Home Maintenance' => '🔧 Home Maintenance',
        'Other' => '📦 Other',
    ];
    foreach ($options as $name => $label): ?>
      <div class="col-12 col-md-4">
        <label class="card h-100 hover-shadow position-relative">
          <input type="radio" name="service" class="position-absolute top-0 end-0 m-2 form-check-input"
                 value="<?= e($name) ?>" <?= ($state['service'] ?? '') === $name ? 'checked' : '' ?> required>
          <div class="card-body">
            <div class="fs-3 mb-2"><?= $label[0] ?></div>
            <div class="fw-semibold"><?= e($name) ?></div>
          </div>
        </label>
      </div>
    <?php endforeach; ?>
    <div class="col-12 d-flex justify-content-end">
      <button class="btn btn-primary" type="submit">Next</button>
    </div>
  </form>

<?php elseif ($step === 2): ?>
  <form method="post" class="vstack gap-3">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="step" value="2">
    <div>
      <label class="form-label">Describe what support is needed</label>
      <textarea class="form-control" name="description" rows="3" required><?= e((string)($state['description'] ?? '')) ?></textarea>
    </div>
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Date</label>
        <input type="date" class="form-control" name="scheduled_date"
               min="<?= date('Y-m-d') ?>"
               value="<?= e((string)($state['scheduled_date'] ?? '')) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Time</label>
        <input type="time" class="form-control" name="scheduled_time"
               value="<?= e((string)($state['scheduled_time'] ?? '')) ?>" required>
      </div>
      <div class="col-md-4">
        <label class="form-label">Estimated duration</label>
        <select class="form-select" name="estimated_duration_hrs" required>
          <?php
          $durations = ['0.5','1','1.5','2','3','4'];
          foreach ($durations as $d): ?>
            <option value="<?= e($d) ?>" <?= ($state['duration'] ?? '') === $d ? 'selected' : '' ?>>
              <?= e($d) ?> hours
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div>
      <label class="form-label">How often should this repeat?</label>
      <select class="form-select" name="frequency">
        <?php
        $freqs = ['once'=>'Once','weekly'=>'Weekly','biweekly'=>'Every 2 weeks','monthly'=>'Monthly'];
        foreach ($freqs as $val => $label): ?>
          <option value="<?= e($val) ?>" <?= ($state['frequency'] ?? 'once') === $val ? 'selected' : '' ?>>
            <?= e($label) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="form-label">Anything else pals should know?</label>
      <textarea class="form-control" name="special_notes" rows="2"><?= e((string)($state['special_notes'] ?? '')) ?></textarea>
    </div>
    <div class="d-flex justify-content-between">
      <a class="btn btn-outline-secondary" href="?step=1">Back</a>
      <button class="btn btn-primary" type="submit">Next</button>
    </div>
  </form>

<?php elseif ($step === 3): ?>
  <form method="post" class="row g-3">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="step" value="3">
    <div class="col-12">
      <p class="mb-2">How urgent is this request?</p>
    </div>
    <?php
    $choices = [
        'low' => ['label' => 'Low priority', 'desc' => 'Flexible timing, no rush.'],
        'medium' => ['label' => 'Medium', 'desc' => 'Needs attention in the next few days.'],
        'high' => ['label' => 'Urgent', 'desc' => 'Same-day or next-day support.'],
    ];
    foreach ($choices as $val => $info): ?>
      <div class="col-12 col-md-4">
        <label class="card h-100 hover-shadow position-relative">
          <input type="radio" name="urgency" class="position-absolute top-0 end-0 m-2 form-check-input"
                 value="<?= e($val) ?>" <?= ($state['urgency'] ?? 'low') === $val ? 'checked' : '' ?> required>
          <div class="card-body">
            <div class="fs-5 mb-1">
              <?= $val === 'low' ? '🟢' : ($val === 'medium' ? '🟡' : '🔴') ?>
              <?= e($info['label']) ?>
            </div>
            <div class="cn-muted small"><?= e($info['desc']) ?></div>
          </div>
        </label>
      </div>
    <?php endforeach; ?>
    <div class="col-12 d-flex justify-content-between">
      <a class="btn btn-outline-secondary" href="?step=2">Back</a>
      <button class="btn btn-primary" type="submit">Next</button>
    </div>
  </form>

<?php else: ?>
  <form method="post" class="card">
    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="step" value="4">
    <div class="card-body">
      <h2 class="h5 mb-3">Review request</h2>
      <dl class="row small">
        <dt class="col-sm-3">Service</dt>
        <dd class="col-sm-9"><?= e((string)($state['service'] ?? '')) ?></dd>
        <dt class="col-sm-3">Date &amp; time</dt>
        <dd class="col-sm-9">
          <?= e((string)($state['scheduled_date'] ?? '')) ?>
          <?= e((string)($state['scheduled_time'] ?? '')) ?>
        </dd>
        <dt class="col-sm-3">Duration</dt>
        <dd class="col-sm-9"><?= e((string)($state['duration'] ?? '')) ?> hours</dd>
        <dt class="col-sm-3">Frequency</dt>
        <dd class="col-sm-9"><?= e((string)($state['frequency'] ?? 'once')) ?></dd>
        <dt class="col-sm-3">Urgency</dt>
        <dd class="col-sm-9">
          <?php
            $u = (string)($state['urgency'] ?? 'low');
            $uLabel = $u === 'high' ? 'Urgent' : ucfirst($u);
          ?>
          <?= e($uLabel) ?>
        </dd>
        <dt class="col-sm-3">Description</dt>
        <dd class="col-sm-9"><?= nl2br(e((string)($state['description'] ?? ''))) ?></dd>
        <dt class="col-sm-3">Notes</dt>
        <dd class="col-sm-9"><?= nl2br(e((string)($state['special_notes'] ?? ''))) ?></dd>
      </dl>
      <div class="alert alert-warning small mb-3">
        SilverPoints for this visit will be held in a temporary escrow when you submit.
      </div>
      <div class="d-flex justify-content-between">
        <a class="btn btn-outline-secondary" href="?step=3">Back</a>
        <button class="btn btn-primary" type="submit">Submit request</button>
      </div>
    </div>
  </form>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

