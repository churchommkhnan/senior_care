<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Emergency schema defensively (for existing installs).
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

$proxyId = currentUserId();
$seniorIdLocal = (int) $seniorId; // from _bootstrap_proxy.php
$seniorNameLocal = (string) ($seniorName ?? 'Senior');

// Determine active thread
$threadId = (int) ($_GET['thread_id'] ?? 0);
if ($threadId <= 0) {
    $tStmt = $pdo->prepare(
        "SELECT id FROM emergency_threads
         WHERE senior_id=:sid AND status='open'
         ORDER BY created_at DESC
         LIMIT 1"
    );
    $tStmt->execute([':sid' => $seniorIdLocal]);
    $threadId = (int) ($tStmt->fetchColumn() ?: 0);
}

// List open threads
$openThreadsStmt = $pdo->prepare(
    "SELECT id, created_at FROM emergency_threads
     WHERE senior_id=:sid AND status='open'
     ORDER BY created_at DESC
     LIMIT 10"
);
$openThreadsStmt->execute([':sid' => $seniorIdLocal]);
$openThreads = $openThreadsStmt->fetchAll();

// Load messages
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
        header('Location: /senior_care_system/proxy/emergency.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $tid = (int) ($_POST['thread_id'] ?? 0);

    // Security: thread must exist for linked senior and be open.
    if ($tid <= 0) {
        flash_set('error', 'No active emergency thread.');
        header('Location: /senior_care_system/proxy/emergency.php');
        exit;
    }
    $chk = $pdo->prepare(
        "SELECT id FROM emergency_threads
         WHERE id=:tid AND senior_id=:sid AND status='open'
         LIMIT 1"
    );
    $chk->execute([':tid' => $tid, ':sid' => $seniorIdLocal]);
    $threadOk = (bool) $chk->fetch();
    if (!$threadOk) {
        flash_set('error', 'Emergency thread not found or already resolved.');
        header('Location: /senior_care_system/proxy/emergency.php');
        exit;
    }

    if ($action === 'send_message') {
        $msg = trim((string) ($_POST['message'] ?? ''));
        if ($msg === '') {
            flash_set('error', 'Message cannot be empty.');
        } else {
            $pdo->beginTransaction();
            try {
                $msgIns = $pdo->prepare(
                    "INSERT INTO emergency_messages (thread_id, sender_user_id, message, created_at)
                     VALUES (:tid, :sender, :msg, NOW())"
                );
                $msgIns->execute([':tid' => $tid, ':sender' => $proxyId, ':msg' => $msg]);

                // Notify senior
                $notif = $pdo->prepare(
                    "INSERT INTO notifications (user_id, title, message, is_read, created_at)
                     VALUES (:uid, :title, :msg, 0, NOW())"
                );
                $notif->execute([
                    ':uid' => $seniorIdLocal,
                    ':title' => 'Emergency update received from proxy',
                    ':msg' => $msg,
                ]);

                $pdo->commit();
                flash_set('success', 'Emergency message sent.');
                header('Location: /senior_care_system/proxy/emergency.php?thread_id=' . $tid);
                exit;
            } catch (Throwable $e) {
                $pdo->rollBack();
                flash_set('error', 'Could not send emergency message.');
            }
        }
    } elseif ($action === 'resolve') {
        $pdo->beginTransaction();
        try {
            $up = $pdo->prepare(
                "UPDATE emergency_threads
                 SET status='resolved', resolved_by_user_id=:rid, resolved_at=NOW(), updated_at=NOW()
                 WHERE id=:tid AND senior_id=:sid AND status='open'"
            );
            $up->execute([':rid' => $proxyId, ':tid' => $tid, ':sid' => $seniorIdLocal]);

            // Notify senior
            $notif = $pdo->prepare(
                "INSERT INTO notifications (user_id, title, message, is_read, created_at)
                 VALUES (:uid, :title, :msg, 0, NOW())"
            );
            $notif->execute([
                ':uid' => $seniorIdLocal,
                ':title' => 'Emergency resolved',
                ':msg' => $seniorNameLocal . ' emergency has been resolved by your proxy.',
            ]);

            $pdo->commit();
            flash_set('success', 'Emergency resolved.');
            header('Location: /senior_care_system/proxy/emergency.php');
            exit;
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash_set('error', 'Could not resolve emergency.');
        }
    }

    header('Location: /senior_care_system/proxy/emergency.php?thread_id=' . $tid);
    exit;
}

$title = 'Emergency — Proxy — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
  <h1 class="h4 mb-1">Emergency</h1>
  <p class="cn-muted mb-0">Manage emergency alerts for <?= e($seniorNameLocal) ?>.</p>
</div>

<?php if (empty($openThreads)): ?>
  <div class="alert alert-info small">No open emergency threads right now.</div>
<?php else: ?>
  <div class="card border-0 mb-4">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
          <h2 class="h6 mb-1">Open threads</h2>
          <div class="cn-muted small"><?= count($openThreads) ?> open</div>
        </div>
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
      </div>
    </div>
  </div>

  <div class="card border-0 mb-4">
    <div class="card-body">
      <h2 class="h6 mb-3">Thread #<?= e((string)$threadId) ?></h2>

      <div class="vstack gap-2 mb-4">
        <?php foreach ($messages as $m): ?>
          <div class="card border-0 <?= ((int)($m['sender_user_id'] ?? 0) === (int)$proxyId) ? 'bg-light' : '' ?>">
            <div class="card-body py-2">
              <div class="d-flex justify-content-between align-items-center gap-2">
                <div class="fw-semibold small">
                  <?= ((int)($m['sender_user_id'] ?? 0) === (int)$proxyId) ? 'You (Proxy)' : 'Senior' ?>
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
              <label class="form-label">Reply to the Senior</label>
              <textarea class="form-control" name="message" rows="3" required placeholder="Example: I’m on my way. Stay where you are."></textarea>
            </div>
            <button class="btn btn-primary" type="submit">Send reply</button>
          </form>
        </div>

        <div class="col-12 col-lg-5">
          <form method="post" class="vstack gap-2">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="resolve">
            <input type="hidden" name="thread_id" value="<?= e((string)$threadId) ?>">
            <button class="btn btn-outline-success" type="submit" data-confirm="Mark this emergency as resolved?">Resolve</button>
            <div class="cn-muted small">This will notify the Senior immediately.</div>
          </form>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

