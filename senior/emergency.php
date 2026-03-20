<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('senior');
redirectIfNotActive();

$pdo = DB::conn();
$seniorId = currentUserId();

// Create emergency schema defensively (for existing installs).
$pdo->exec("
CREATE TABLE IF NOT EXISTS emergency_threads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  senior_id INT UNSIGNED NOT NULL,
  status ENUM('open','resolved','cancelled') NOT NULL DEFAULT 'open',
  created_by_user_id INT UNSIGNED NOT NULL,
  resolved_by_user_id INT UNSIGNED NULL,
  resolved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_emergency_threads_senior_status (senior_id, status),
  CONSTRAINT fk_emergency_threads_senior FOREIGN KEY (senior_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS emergency_messages (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id INT UNSIGNED NOT NULL,
  sender_user_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_emergency_messages_thread (thread_id),
  CONSTRAINT fk_emergency_messages_thread FOREIGN KEY (thread_id) REFERENCES emergency_threads(id) ON DELETE CASCADE
) ENGINE=InnoDB
");

// Emergency contact info (from senior_profiles)
$contactsStmt = $pdo->prepare(
    "SELECT emergency_contact_1_name, emergency_contact_1_phone, emergency_contact_2_name, emergency_contact_2_phone
     FROM senior_profiles
     WHERE user_id=:sid
     LIMIT 1"
);
$contactsStmt->execute([':sid' => $seniorId]);
$contacts = $contactsStmt->fetch() ?: [];

// Determine active thread to show.
$threadId = (int) ($_GET['thread_id'] ?? 0);
if ($threadId <= 0) {
    $tStmt = $pdo->prepare(
        "SELECT id FROM emergency_threads
         WHERE senior_id=:sid AND status='open'
         ORDER BY created_at DESC
         LIMIT 1"
    );
    $tStmt->execute([':sid' => $seniorId]);
    $threadId = (int) ($tStmt->fetchColumn() ?: 0);
}

// Load open threads list (for quick switching)
$openThreads = $pdo->prepare(
    "SELECT id, created_at FROM emergency_threads
     WHERE senior_id=:sid AND status='open'
     ORDER BY created_at DESC
     LIMIT 10"
);
$openThreads->execute([':sid' => $seniorId]);
$openThreads = $openThreads->fetchAll();

// Load thread messages
$messages = [];
if ($threadId > 0) {
    $mStmt = $pdo->prepare(
        "SELECT em.*, u.name AS sender_name
         FROM emergency_messages em
         JOIN users u ON u.id=em.sender_user_id
         WHERE em.thread_id=:tid
         ORDER BY em.created_at ASC"
    );
    $mStmt->execute([':tid' => $threadId]);
    $messages = $mStmt->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
        header('Location: /senior_care_system/senior/emergency.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'start') {
        $firstMessage = trim((string) ($_POST['message'] ?? ''));
        if ($firstMessage === '') {
            flash_set('error', 'Message cannot be empty.');
        } else {
            $pdo->beginTransaction();
            try {
                $thIns = $pdo->prepare(
                    "INSERT INTO emergency_threads (senior_id, status, created_by_user_id, updated_at)
                     VALUES (:sid, 'open', :creator, NOW())"
                );
                $thIns->execute([':sid' => $seniorId, ':creator' => $seniorId]);
                $newThreadId = (int) $pdo->lastInsertId();

                $msgIns = $pdo->prepare(
                    "INSERT INTO emergency_messages (thread_id, sender_user_id, message, created_at)
                     VALUES (:tid, :sender, :msg, NOW())"
                );
                $msgIns->execute([
                    ':tid' => $newThreadId,
                    ':sender' => $seniorId,
                    ':msg' => $firstMessage,
                ]);

                // Notify all active proxies linked to this senior.
                $proxyStmt = $pdo->prepare(
                    "SELECT proxy_user_id FROM proxy_senior_links
                     WHERE senior_user_id=:sid AND status='active'"
                );
                $proxyStmt->execute([':sid' => $seniorId]);
                $proxyIds = $proxyStmt->fetchAll(PDO::FETCH_COLUMN);

                $notifStmt = $pdo->prepare(
                    "INSERT INTO notifications (user_id, title, message, is_read, created_at)
                     VALUES (:uid, :title, :msg, 0, NOW())"
                );

                $notifStmt->execute([
                    ':uid' => $seniorId,
                    ':title' => 'Emergency started',
                    ':msg' => 'Your emergency alert was sent to your proxy(s).',
                ]);

                foreach ($proxyIds as $pid) {
                    $notifStmt->execute([
                        ':uid' => (int) $pid,
                        ':title' => 'Emergency alert: Senior needs help',
                        ':msg' => 'Senior #' . $seniorId . ' sent an emergency message: ' . $firstMessage,
                    ]);
                }

                $pdo->commit();
                flash_set('success', 'Emergency alert sent.');
                header('Location: /senior_care_system/senior/emergency.php?thread_id=' . $newThreadId);
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
                cn_debug_log('H-Emergency', 'senior/emergency.php:start', 'failed', [
                    'errorClass' => get_class($e),
                    'errorMessage' => $e->getMessage(),
                ]);
                flash_set('error', 'Could not start emergency. Please try again.');
            }
        }
    } elseif ($action === 'send_message') {
        $msg = trim((string) ($_POST['message'] ?? ''));
        $tid = (int) ($_POST['thread_id'] ?? 0);
        if ($tid <= 0) {
            flash_set('error', 'No active emergency thread.');
        } elseif ($msg === '') {
            flash_set('error', 'Message cannot be empty.');
        } else {
            // Security: thread must belong to this senior and be open.
            $chk = $pdo->prepare(
                "SELECT id FROM emergency_threads
                 WHERE id=:tid AND senior_id=:sid AND status='open'
                 LIMIT 1"
            );
            $chk->execute([':tid' => $tid, ':sid' => $seniorId]);
            if (!$chk->fetch()) {
                flash_set('error', 'Emergency thread not found or already resolved.');
            } else {
                $pdo->beginTransaction();
                try {
                    $msgIns = $pdo->prepare(
                        "INSERT INTO emergency_messages (thread_id, sender_user_id, message, created_at)
                         VALUES (:tid, :sender, :msg, NOW())"
                    );
                    $msgIns->execute([
                        ':tid' => $tid,
                        ':sender' => $seniorId,
                        ':msg' => $msg,
                    ]);

                    $proxyStmt = $pdo->prepare(
                        "SELECT proxy_user_id FROM proxy_senior_links
                         WHERE senior_user_id=:sid AND status='active'"
                    );
                    $proxyStmt->execute([':sid' => $seniorId]);
                    $proxyIds = $proxyStmt->fetchAll(PDO::FETCH_COLUMN);

                    $notifStmt = $pdo->prepare(
                        "INSERT INTO notifications (user_id, title, message, is_read, created_at)
                         VALUES (:uid, :title, :msg, 0, NOW())"
                    );
                    foreach ($proxyIds as $pid) {
                        $notifStmt->execute([
                            ':uid' => (int) $pid,
                            ':title' => 'Emergency update',
                            ':msg' => $msg,
                        ]);
                    }

                    $pdo->commit();
                    flash_set('success', 'Emergency message sent.');
                    header('Location: /senior_care_system/senior/emergency.php?thread_id=' . $tid);
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    flash_set('error', 'Could not send emergency message.');
                }
            }
        }
    } elseif ($action === 'resolve') {
        $tid = (int) ($_POST['thread_id'] ?? 0);
        if ($tid <= 0) {
            flash_set('error', 'No active emergency thread.');
        } else {
            $chk = $pdo->prepare(
                "SELECT id FROM emergency_threads
                 WHERE id=:tid AND senior_id=:sid AND status='open'
                 LIMIT 1"
            );
            $chk->execute([':tid' => $tid, ':sid' => $seniorId]);
            if (!$chk->fetch()) {
                flash_set('error', 'Emergency thread not found or already resolved.');
            } else {
                $pdo->beginTransaction();
                try {
                    $up = $pdo->prepare(
                        "UPDATE emergency_threads
                         SET status='resolved', resolved_by_user_id=:rid, resolved_at=NOW(), updated_at=NOW()
                         WHERE id=:tid AND senior_id=:sid AND status='open'"
                    );
                    $up->execute([':rid' => $seniorId, ':tid' => $tid, ':sid' => $seniorId]);

                    // Notify proxies
                    $proxyStmt = $pdo->prepare(
                        "SELECT proxy_user_id FROM proxy_senior_links
                         WHERE senior_user_id=:sid AND status='active'"
                    );
                    $proxyStmt->execute([':sid' => $seniorId]);
                    $proxyIds = $proxyStmt->fetchAll(PDO::FETCH_COLUMN);

                    $notifStmt = $pdo->prepare(
                        "INSERT INTO notifications (user_id, title, message, is_read, created_at)
                         VALUES (:uid, :title, :msg, 0, NOW())"
                    );
                    foreach ($proxyIds as $pid) {
                        $notifStmt->execute([
                            ':uid' => (int) $pid,
                            ':title' => 'Emergency resolved',
                            ':msg' => 'Senior resolved the emergency thread.',
                        ]);
                    }

                    $pdo->commit();
                    flash_set('success', 'Emergency marked as resolved.');
                    header('Location: /senior_care_system/senior/emergency.php');
                    exit;
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    flash_set('error', 'Could not resolve emergency.');
                }
            }
        }
    }

    header('Location: /senior_care_system/senior/emergency.php' . (!empty($threadId) ? '?thread_id=' . $threadId : ''));
    exit;
}

$title = 'Emergency — Senior — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h4 mb-1">Emergency</h1>
  <p class="cn-muted mb-0">Send an emergency alert to your linked Family Proxy. You can also chat until it is resolved.</p>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-6">
    <div class="card border-0 h-100">
      <div class="card-body">
        <h2 class="h6 mb-3">Emergency contacts</h2>
        <div class="small cn-muted mb-2">Use these contacts if needed while your proxy responds.</div>
        <div class="vstack gap-2">
          <div>
            <div class="fw-semibold"><?= e((string)($contacts['emergency_contact_1_name'] ?? 'Contact 1')) ?></div>
            <div class="cn-muted small">
              <?= e((string)($contacts['emergency_contact_1_phone'] ?? '')) ?>
            </div>
          </div>
          <div>
            <div class="fw-semibold"><?= e((string)($contacts['emergency_contact_2_name'] ?? 'Contact 2')) ?></div>
            <div class="cn-muted small">
              <?= e((string)($contacts['emergency_contact_2_phone'] ?? '')) ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="card border-0 h-100">
      <div class="card-body">
        <h2 class="h6 mb-3">Start emergency</h2>
        <?php if ($threadId > 0): ?>
          <div class="alert alert-info small mb-3">You already have an open emergency. Send updates below.</div>
        <?php endif; ?>
        <form method="post" class="vstack gap-2">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="start">
          <div>
            <label class="form-label">Message to your proxy(s)</label>
            <textarea class="form-control" name="message" rows="3" required placeholder="Example: I need help right now..."></textarea>
          </div>
          <button class="btn btn-terracotta" type="submit">Send emergency</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php if ($threadId <= 0): ?>
  <div class="alert alert-info small">No open emergency threads right now.</div>
<?php else: ?>
  <div class="card border-0 mb-4">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
          <h2 class="h6 mb-1">Emergency thread #<?= e((string)$threadId) ?></h2>
          <div class="cn-muted small">
            Started: <?= e(formatDate((string)($openThreads[0]['created_at'] ?? ''))) ?>
          </div>
        </div>
        <?php if (!empty($openThreads)): ?>
          <form method="get" class="d-flex gap-2 align-items-center">
            <select name="thread_id" class="form-select form-select-sm" onchange="this.form.submit()">
              <?php foreach ($openThreads as $t): ?>
                <option value="<?= (int)$t['id'] ?>" <?= ((int)$t['id'] === (int)$threadId) ? 'selected' : '' ?>>
                  #<?= (int)$t['id'] ?> · <?= e(formatDate((string)($t['created_at'] ?? ''))) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <noscript><button class="btn btn-outline-secondary btn-sm" type="submit">Go</button></noscript>
          </form>
        <?php endif; ?>
      </div>

      <div class="vstack gap-2 mb-4">
        <?php foreach ($messages as $m): ?>
          <div class="card border-0 <?= ((int)($m['sender_user_id'] ?? 0) === $seniorId) ? 'bg-light' : '' ?>">
            <div class="card-body py-2">
              <div class="d-flex justify-content-between align-items-center gap-2">
                <div class="fw-semibold small">
                  <?= ((int)($m['sender_user_id'] ?? 0) === $seniorId) ? 'You (Senior)' : 'Proxy' ?>
                </div>
                <div class="cn-muted small"><?= e(formatDate((string)($m['created_at'] ?? ''))) ?></div>
              </div>
              <div class="small mt-1" style="white-space:pre-wrap;"><?= e((string)($m['message'] ?? '')) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="row g-3 align-items-start">
        <div class="col-12 col-lg-7">
          <form method="post" class="vstack gap-2">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="send_message">
            <input type="hidden" name="thread_id" value="<?= e((string)$threadId) ?>">
            <div>
              <label class="form-label">Send an update</label>
              <textarea class="form-control" name="message" rows="3" required placeholder="What is happening now?"></textarea>
            </div>
            <button class="btn btn-primary" type="submit">Send update</button>
          </form>
        </div>
        <div class="col-12 col-lg-5">
          <form method="post" class="vstack gap-2">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="resolve">
            <input type="hidden" name="thread_id" value="<?= e((string)$threadId) ?>">
            <button class="btn btn-outline-success" type="submit" data-confirm="Mark emergency as resolved?">Resolve</button>
            <div class="cn-muted small">This will notify your proxy(s).</div>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

