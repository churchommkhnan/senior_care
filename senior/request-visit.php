<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

// Simple wizard state stored in session so the senior لا يضيع البيانات لو رجع.
if (!isset($_SESSION['visit_wizard'])) {
    $_SESSION['visit_wizard'] = [];
}

$wizard = &$_SESSION['visit_wizard'];
$step = max(1, min(4, (int) ($_POST['step'] ?? $_GET['step'] ?? 1)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed. Please try again.');
        header('Location: /senior_care_system/senior/request-visit.php');
        exit;
    }

    // Merge current step data into wizard state.
    $wizard = array_merge($wizard, $_POST);

    if (isset($_POST['prev'])) {
        $step = max(1, $step - 1);
    } elseif (isset($_POST['next'])) {
        $step = min(4, $step + 1);
    } elseif (isset($_POST['submit_final']) && $step === 4) {
        // Final submission: validate minimal fields and insert visit_requests row.
        $serviceId = (int) ($wizard['service_category_id'] ?? 0);
        $description = (string) ($wizard['description'] ?? '');
        $urgency = (string) ($wizard['urgency'] ?? 'low');
        $scheduledDate = $wizard['scheduled_date'] ?? null;
        $scheduledTime = $wizard['scheduled_time'] ?? null;
        $duration = $wizard['estimated_duration_hrs'] ?? null;
        $frequency = (string) ($wizard['frequency'] ?? 'once');

        if ($serviceId <= 0) {
            flash_set('error', 'Please select a service.');
            $step = 1;
        } else {
            // If Payment Health columns are missing, use legacy insert (no escrow/at_risk).
            $paymentHealthEnabled = paymentHealthColumnsAvailable($pdo);
            if (!$paymentHealthEnabled) {
                    // Legacy mode: still lock escrow in the ledger so cancellation/refunds work.
                    $costStmt = $pdo->prepare(
                        'SELECT base_points_cost FROM service_categories WHERE id=:id'
                    );
                    $costStmt->execute([':id' => $serviceId]);
                    $cost = (int) ($costStmt->fetchColumn() ?: 0);
                    if ($cost <= 0) {
                        flash_set('error', 'This service has no points cost configured.');
                        $step = 1;
                        header('Location: /senior_care_system/senior/request-visit.php');
                        exit;
                    }

                    $scheduledAt = null;
                    if (!empty((string) $scheduledDate) && !empty((string) $scheduledTime)) {
                        $scheduledAt = new DateTimeImmutable($scheduledDate . ' ' . $scheduledTime);
                    }

                    $pdo->beginTransaction();
                    try {
                        $stmt = $pdo->prepare(
                            'INSERT INTO visit_requests
                     (senior_id, pal_id, service_category_id, status, urgency, description,
                      scheduled_date, scheduled_time, estimated_duration_hrs, frequency)
                     VALUES
                     (:sid, NULL, :svc, "requested", :urgency, :description,
                      :sdate, :stime, :dur, :freq)'
                        );
                        $stmt->execute([
                            ':sid' => $userId,
                            ':svc' => $serviceId,
                            ':urgency' => $urgency,
                            ':description' => $description !== '' ? $description : null,
                            ':sdate' => $scheduledDate !== '' ? $scheduledDate : null,
                            ':stime' => $scheduledTime !== '' ? $scheduledTime : null,
                            ':dur' => $duration !== '' ? $duration : null,
                            ':freq' => $frequency,
                        ]);

                        $visitId = (int) $pdo->lastInsertId();

                        $pm = new PointsManager($pdo);
                        $pm->lockEscrowForVisit($userId, $visitId, $cost, $scheduledAt, 3);

                        $pdo->commit();
                        unset($_SESSION['visit_wizard']);
                        flash_set('success', 'Visit request created. ID #' . $visitId);
                        header('Location: /senior_care_system/senior/visits.php');
                        exit;
                    } catch (Throwable $e) {
                        $pdo->rollBack();
                        cn_debug_log('H-Legacy', 'senior/request-visit.php:legacy:escrow', 'Failed to lock escrow', [
                            'errorClass' => get_class($e),
                            'errorMessage' => $e->getMessage(),
                        ]);
                        flash_set('error', 'Could not create the visit request. Please try again.');
                        header('Location: /senior_care_system/senior/request-visit.php');
                        exit;
                    }
            }

            // Payment Health: escrow full service cost and set the grace deadline.
            $costStmt = $pdo->prepare(
                'SELECT base_points_cost FROM service_categories WHERE id=:id'
            );
            $costStmt->execute([':id' => $serviceId]);
            $cost = (int) ($costStmt->fetchColumn() ?: 0);

            if ($cost <= 0) {
                flash_set('error', 'This service has no points cost configured.');
                $step = 1;
            } else {
                $balanceBefore = getPointBalance($pdo, $userId);
                $graceDays = 3;
                $atRisk = $balanceBefore < $cost ? 1 : 0;
                $graceUntil = $atRisk
                    ? date('Y-m-d H:i:s', time() + ($graceDays * 86400))
                    : null;

                $stmt = $pdo->prepare(
                    'INSERT INTO visit_requests
                       (senior_id, pal_id, service_category_id, status, urgency, description,
                        scheduled_date, scheduled_time, estimated_duration_hrs, frequency,
                        points_required, points_locked, grace_until, at_risk)
                     VALUES
                       (:sid, NULL, :svc, "requested", :urgency, :description,
                        :sdate, :stime, :dur, :freq,
                        :preq, :plock, :grace, :atrisk)'
                );
                $stmt->execute([
                    ':sid' => $userId,
                    ':svc' => $serviceId,
                    ':urgency' => $urgency,
                    ':description' => $description !== '' ? $description : null,
                    ':sdate' => $scheduledDate !== '' ? $scheduledDate : null,
                    ':stime' => $scheduledTime !== '' ? $scheduledTime : null,
                    ':dur' => $duration !== '' ? $duration : null,
                    ':freq' => $frequency,
                    ':preq' => $cost,
                    ':plock' => $cost,
                    ':grace' => $graceUntil,
                    ':atrisk' => $atRisk,
                ]);

                $visitId = (int) $pdo->lastInsertId();

                // Lock escrow points immediately (even if the senior goes negative).
                $ledger = $pdo->prepare(
                    'INSERT INTO silverpoints_ledger
                     (user_id, transaction_type, amount, description, related_visit_id, created_at)
                     VALUES (:uid, "spent", :amt, :desc, :vid, NOW())'
                );
                $ledger->execute([
                    ':uid' => $userId,
                    ':amt' => -$cost,
                    ':desc' => 'Escrow for visit #' . $visitId,
                    ':vid' => $visitId,
                ]);

                // Notify senior + linked proxies if payment is at risk.
                if ($atRisk === 1) {
                    $missing = $cost - $balanceBefore;
                    $deadlineDate = $graceUntil ? date('l, F j, Y', strtotime($graceUntil)) : '';

                    $notif = $pdo->prepare(
                        'INSERT INTO notifications (user_id, title, message, is_read, created_at)
                         VALUES (:uid, :title, :msg, 0, NOW())'
                    );

                    $notif->execute([
                        ':uid' => $userId,
                        ':title' => 'Payment Risk: Visit at Deadline',
                        ':msg' => 'This visit needs ' . $cost . ' points, but your current balance is ' . $balanceBefore .
                            '. Add at least ' . $missing . ' points by ' . $deadlineDate . ' to secure it.',
                    ]);

                    $proxiesStmt = $pdo->prepare(
                        'SELECT proxy_user_id FROM proxy_senior_links
                         WHERE senior_user_id=:sid AND status="active"'
                    );
                    $proxiesStmt->execute([':sid' => $userId]);
                    $proxyIds = $proxiesStmt->fetchAll(PDO::FETCH_COLUMN);

                    foreach ($proxyIds as $pid) {
                        $notif->execute([
                            ':uid' => (int) $pid,
                            ':title' => 'Family Proxy Alert: Points Needed',
                            ':msg' => 'A linked senior requested a service costing ' . $cost .
                                ' points, but they currently have ' . $balanceBefore .
                                '. Please gift or top-up at least ' . $missing .
                                ' points by ' . $deadlineDate . ' to secure the visit.',
                        ]);
                    }
                }

                unset($_SESSION['visit_wizard']);
                flash_set('success', 'Visit request created. ID #' . $visitId);
                header('Location: /senior_care_system/senior/visits.php');
                exit;
                }
            }
        }
    }


// Fetch categories for step 1 and 4 summary.
$services = $pdo->query('SELECT id,name,description,base_points_cost FROM service_categories ORDER BY name ASC')->fetchAll();

// Helper to get wizard field with default.
$val = function (string $key, string $default = '') use ($wizard): string {
    return isset($wizard[$key]) ? (string) $wizard[$key] : $default;
};

$title = 'Request Visit — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">Request a Visit</h1>
<p class="cn-muted mb-4">Follow these small steps. We’ll keep it simple.</p>

<div class="mb-3">
  <div class="progress" style="height: 12px;">
    <?php $p = $step * 25; ?>
    <div class="progress-bar bg-success" role="progressbar" style="width: <?= e((string)$p) ?>%;" aria-valuenow="<?= e((string)$p) ?>" aria-valuemin="0" aria-valuemax="100"></div>
  </div>
  <div class="cn-muted small mt-1">Step <?= e((string)$step) ?> of 4</div>
</div>

<form method="post" class="vstack gap-3">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
  <input type="hidden" name="step" value="<?= e((string)$step) ?>">

  <?php if ($step === 1): ?>
    <h2 class="h6 mb-2">Step 1 — Choose a service</h2>
    <div class="row g-3">
      <?php foreach ($services as $s): ?>
        <?php $checked = (int)$val('service_category_id') === (int)$s['id']; ?>
        <div class="col-12 col-md-6">
          <label class="card border-0 w-100" style="cursor:pointer;">
            <div class="card-body d-flex gap-2 align-items-start">
              <input class="form-check-input mt-1" type="radio" name="service_category_id" value="<?= e((string)$s['id']) ?>" <?= $checked ? 'checked' : '' ?> required>
              <div>
                <div class="fw-semibold"><?= e((string)$s['name']) ?></div>
                <?php if (!empty($s['description'])): ?>
                  <div class="cn-muted small"><?= e((string)$s['description']) ?></div>
                <?php endif; ?>
                <div class="cn-muted small mt-1"><?= e((string)($s['base_points_cost'] ?? 0)) ?> pts (approx)</div>
              </div>
            </div>
          </label>
        </div>
      <?php endforeach; ?>
    </div>
  <?php elseif ($step === 2): ?>
    <h2 class="h6 mb-2">Step 2 — Details</h2>
    <div class="row g-3">
      <div class="col-12">
        <label class="form-label">What do you need help with?</label>
        <textarea class="form-control" name="description" rows="3" required><?= e($val('description')) ?></textarea>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Preferred date</label>
        <input class="form-control" type="date" name="scheduled_date" value="<?= e($val('scheduled_date')) ?>">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Preferred time</label>
        <input class="form-control" type="time" name="scheduled_time" value="<?= e($val('scheduled_time')) ?>">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Estimated duration (hours)</label>
        <input class="form-control" type="number" step="0.5" min="0.5" max="12" name="estimated_duration_hrs" value="<?= e($val('estimated_duration_hrs')) ?>">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label">Frequency</label>
        <?php $freq = $val('frequency','once'); ?>
        <select class="form-select" name="frequency">
          <?php foreach (['once','weekly','biweekly','monthly'] as $f): ?>
            <option value="<?= e($f) ?>" <?= $freq === $f ? 'selected' : '' ?>><?= ucfirst($f) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  <?php elseif ($step === 3): ?>
    <h2 class="h6 mb-2">Step 3 — Urgency</h2>
    <?php $urg = $val('urgency','low'); ?>
    <div class="d-flex flex-column flex-md-row gap-3">
      <?php
        $options = [
          'low' => 'Low — whenever possible',
          'medium' => 'Medium — this week',
          'high' => 'High — as soon as you can',
        ];
      ?>
      <?php foreach ($options as $k => $label): ?>
        <label class="card border-0 flex-fill" style="cursor:pointer;">
          <div class="card-body d-flex align-items-center gap-2">
            <input class="form-check-input" type="radio" name="urgency" value="<?= e($k) ?>" <?= $urg === $k ? 'checked' : '' ?> required>
            <span><?= e($label) ?></span>
          </div>
        </label>
      <?php endforeach; ?>
    </div>
  <?php elseif ($step === 4): ?>
    <h2 class="h6 mb-2">Step 4 — Review</h2>
    <p class="cn-muted">Please check the information below, then press “Submit request”.</p>
    <dl class="row">
      <dt class="col-sm-3">Service</dt>
      <dd class="col-sm-9">
        <?php
          $svcName = 'Not selected';
          $chosen = (int)$val('service_category_id');
          foreach ($services as $s) {
            if ((int)$s['id'] === $chosen) { $svcName = (string)$s['name']; break; }
          }
        ?>
        <?= e($svcName) ?>
      </dd>

      <dt class="col-sm-3">Details</dt>
      <dd class="col-sm-9"><?= nl2br(e($val('description'))) ?></dd>

      <dt class="col-sm-3">When</dt>
      <dd class="col-sm-9">
        <?= e($val('scheduled_date')) ?>
        <?php if ($val('scheduled_time') !== ''): ?>
          · <?= e($val('scheduled_time')) ?>
        <?php endif; ?>
      </dd>

      <dt class="col-sm-3">Duration</dt>
      <dd class="col-sm-9"><?= e($val('estimated_duration_hrs')) ?> hours · <?= e($val('frequency','once')) ?></dd>

      <dt class="col-sm-3">Urgency</dt>
      <dd class="col-sm-9"><?= e($val('urgency','low')) ?></dd>
    </dl>
  <?php endif; ?>

  <div class="d-flex justify-content-between mt-3">
    <div>
      <?php if ($step > 1): ?>
        <button class="btn btn-outline-primary" type="submit" name="prev" value="1">Back</button>
      <?php endif; ?>
    </div>
    <div>
      <?php if ($step < 4): ?>
        <button class="btn btn-primary" type="submit" name="next" value="1">Next</button>
      <?php else: ?>
        <button class="btn btn-primary" type="submit" name="submit_final" value="1">Submit request</button>
      <?php endif; ?>
    </div>
  </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

