<?php
declare(strict_types=1);

require_once __DIR__ . '/_bootstrap_proxy.php';

// Load link
$linkStmt = $pdo->prepare(
    'SELECT * FROM proxy_senior_links WHERE proxy_user_id=:pid AND senior_user_id=:sid AND status="active" LIMIT 1'
);
$linkStmt->execute([':pid' => currentUserId(), ':sid' => $seniorId]);
$link = $linkStmt->fetch() ?: [];

// Handle updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'profile') {
            $u = $pdo->prepare('UPDATE users SET name=:n, phone=:p, address=:a WHERE id=:id');
            $u->execute([
                ':n' => $_POST['name'] ?? '',
                ':p' => $_POST['phone'] ?? '',
                ':a' => $_POST['address'] ?? '',
                ':id' => currentUserId(),
            ]);
            $rel = $_POST['relationship'] ?? '';
            $pl = $pdo->prepare(
                'UPDATE proxy_senior_links SET relationship=:rel WHERE id=:id'
            );
            $pl->execute([
                ':rel' => $rel,
                ':id' => $link['id'] ?? 0,
            ]);
            $_SESSION['name'] = $_POST['name'] ?? $_SESSION['name'] ?? '';
            flash_set('success', 'Profile updated.');
        } elseif ($action === 'password') {
            $current = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            $u = $pdo->prepare('SELECT password_hash FROM users WHERE id=:id');
            $u->execute([':id' => currentUserId()]);
            $hash = (string)$u->fetchColumn();
            if (!password_verify($current, $hash)) {
                flash_set('error', 'Current password is incorrect.');
            } elseif (strlen($new) < 8) {
                flash_set('error', 'New password must be at least 8 characters.');
            } elseif ($new !== $confirm) {
                flash_set('error', 'New password confirmation does not match.');
            } else {
                $upd = $pdo->prepare('UPDATE users SET password_hash=:h WHERE id=:id');
                $upd->execute([
                    ':h' => password_hash($new, PASSWORD_DEFAULT),
                    ':id' => currentUserId(),
                ]);
                flash_set('success', 'Password updated.');
            }
        } elseif ($action === 'unlink') {
            $up = $pdo->prepare(
                'UPDATE proxy_senior_links SET status="pending" WHERE id=:id AND proxy_user_id=:pid'
            );
            $up->execute([':id' => $link['id'] ?? 0, ':pid' => currentUserId()]);
            flash_set('success', 'Unlinked from senior. Please contact admin to re-link.');
            header('Location: /senior_care_system/pending.php');
            exit;
        }
    }
    header('Location: /senior_care_system/proxy/profile.php');
    exit;
}

// Reload user
$uStmt = $pdo->prepare('SELECT * FROM users WHERE id=:id');
$uStmt->execute([':id' => currentUserId()]);
$user = $uStmt->fetch() ?: [];

$title = 'My proxy profile — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">My profile</h1>

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Contact details</span>
      </div>
      <div class="card-body">
        <form method="post" class="vstack gap-2">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="profile">
          <div>
            <label class="form-label">Full name</label>
            <input class="form-control" name="name" value="<?= e((string)($user['name'] ?? '')) ?>" required>
          </div>
          <div>
            <label class="form-label">Phone</label>
            <input class="form-control" name="phone" value="<?= e((string)($user['phone'] ?? '')) ?>">
          </div>
          <div>
            <label class="form-label">Address</label>
            <input class="form-control" name="address" value="<?= e((string)($user['address'] ?? '')) ?>">
          </div>
          <div>
            <label class="form-label">Relationship to senior</label>
            <select class="form-select" name="relationship">
              <?php
              $rels = ['Son','Daughter','Spouse','Sibling','Caregiver','Other'];
              $currentRel = (string)($link['relationship'] ?? '');
              foreach ($rels as $r): ?>
                <option value="<?= e($r) ?>" <?= $currentRel === $r ? 'selected' : '' ?>><?= e($r) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-primary mt-2" type="submit">Save profile</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="card mb-3">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Change password</span>
      </div>
      <div class="card-body">
        <form method="post" class="vstack gap-2">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="password">
          <div>
            <label class="form-label">Current password</label>
            <input type="password" class="form-control" name="current_password" required>
          </div>
          <div>
            <label class="form-label">New password</label>
            <input type="password" class="form-control" name="new_password" minlength="8" required>
          </div>
          <div>
            <label class="form-label">Confirm new password</label>
            <input type="password" class="form-control" name="confirm_password" minlength="8" required>
          </div>
          <button class="btn btn-outline-primary mt-2" type="submit">Update password</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header bg-transparent">
        <span class="fw-semibold">Linked senior</span>
      </div>
      <div class="card-body small">
        <p class="mb-1"><strong><?= e($seniorName) ?></strong> (<?= e($seniorEmail) ?>)</p>
        <p class="cn-muted mb-2">Link status: <?= e((string)($link['status'] ?? 'active')) ?></p>
        <form method="post" onsubmit="return confirm('Unlink from this senior? You will need admin help to re-link.');">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="unlink">
          <button class="btn btn-outline-danger btn-sm" type="submit">Unlink from senior</button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>

