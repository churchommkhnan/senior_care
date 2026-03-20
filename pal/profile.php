<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

requireRole('pal');
redirectIfNotActive();

$pdo = DB::conn();
$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed.');
        header('Location: /senior_care_system/pal/profile.php');
        exit;
    }

    // Update pal profile + basic user info.
    $bio = $_POST['bio'] ?? null;
    $radius = (int) ($_POST['service_radius_km'] ?? 10);
    $transport = (string) ($_POST['transport_mode'] ?? 'driving');
    $availability = $_POST['availability_notes'] ?? null;

    $pdo->prepare(
        'UPDATE pal_profiles
         SET bio=:b, service_radius_km=:r, transport_mode=:t, availability_notes=:a
         WHERE user_id=:id'
    )->execute([
        ':b' => $bio,
        ':r' => $radius,
        ':t' => $transport,
        ':a' => $availability,
        ':id' => $userId,
    ]);

    // Optional: change password
    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if ($newPassword !== '') {
        if ($newPassword === $confirm && mb_strlen($newPassword) >= 6) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash=:h, updated_at=NOW() WHERE id=:id')
                ->execute([':h' => $hash, ':id' => $userId]);
        } else {
            flash_set('error', 'Password not changed (must match and be at least 6 characters).');
        }
    }

    flash_set('success', 'Profile updated.');
    header('Location: /senior_care_system/pal/profile.php');
    exit;
}

$uStmt = $pdo->prepare('SELECT name,email FROM users WHERE id=:id');
$uStmt->execute([':id' => $userId]);
$user = $uStmt->fetch() ?: [];

$pStmt = $pdo->prepare('SELECT * FROM pal_profiles WHERE user_id=:id');
$pStmt->execute([':id' => $userId]);
$profile = $pStmt->fetch() ?: [];

$title = 'My Profile — Pal — CareNest';
require __DIR__ . '/../includes/header.php';
?>

<h1 class="h4 mb-3">My Pal Profile</h1>

<form method="post" class="row g-4">
  <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Basics</h2>
    <div class="mb-2">
      <label class="form-label">Name</label>
      <input class="form-control" value="<?= e((string)($user['name'] ?? '')) ?>" disabled>
    </div>
    <div class="mb-2">
      <label class="form-label">Email</label>
      <input class="form-control" value="<?= e((string)($user['email'] ?? '')) ?>" disabled>
    </div>

    <h2 class="h6 mt-4 mb-2">Change password</h2>
    <div class="mb-2">
      <label class="form-label">New password</label>
      <input class="form-control" name="new_password" type="password" minlength="6">
    </div>
    <div class="mb-2">
      <label class="form-label">Confirm password</label>
      <input class="form-control" name="confirm_password" type="password" minlength="6">
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <h2 class="h6 mb-2">Service details</h2>
    <div class="mb-2">
      <label class="form-label">Bio</label>
      <textarea class="form-control" name="bio" rows="3"><?= e((string)($profile['bio'] ?? '')) ?></textarea>
    </div>
    <div class="mb-2">
      <label class="form-label">Service radius (km)</label>
      <input class="form-control" type="number" min="1" name="service_radius_km" value="<?= e((string)($profile['service_radius_km'] ?? 10)) ?>">
    </div>
    <div class="mb-2">
      <label class="form-label">Transport mode</label>
      <?php $tm = (string)($profile['transport_mode'] ?? 'driving'); ?>
      <select class="form-select" name="transport_mode">
        <?php foreach (['walking','cycling','driving'] as $mode): ?>
          <option value="<?= e($mode) ?>" <?= $tm === $mode ? 'selected' : '' ?>><?= ucfirst($mode) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="mb-2">
      <label class="form-label">Availability</label>
      <textarea class="form-control" name="availability_notes" rows="3"><?= e((string)($profile['availability_notes'] ?? '')) ?></textarea>
    </div>
  </div>

  <div class="col-12">
    <button class="btn btn-primary" type="submit">Save changes</button>
  </div>
</form>

<?php require __DIR__ . '/../includes/footer.php'; ?>

