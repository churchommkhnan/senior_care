<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$pdo = DB::conn();
$userRepo = new User($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flash_set('error', 'Security check failed. Please try again.');
        header('Location: /senior_care_system/register.php');
        exit;
    }

    $name = trim((string) ($_POST['name'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    $role = (string) ($_POST['role'] ?? 'senior');

    $proxySeniorEmail = trim((string) ($_POST['senior_email'] ?? ''));
    $relationship = trim((string) ($_POST['relationship'] ?? ''));

    $allowedRoles = ['admin','senior','proxy','pal'];
    if ($name === '' || mb_strlen($name) < 2) {
        flash_set('error', 'Please enter your name.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash_set('error', 'Please enter a valid email.');
    } elseif (!in_array($role, $allowedRoles, true)) {
        flash_set('error', 'Invalid role.');
    } elseif ($password === '' || mb_strlen($password) < 6) {
        flash_set('error', 'Password must be at least 6 characters.');
    } elseif ($password !== $confirm) {
        flash_set('error', 'Passwords do not match.');
    } elseif ($role === 'proxy' && $proxySeniorEmail === '') {
        flash_set('error', 'Family Proxy must provide the Senior’s registered email.');
    } else {
        try {
            $existing = $userRepo->findByEmail($email);
            if ($existing) {
                flash_set('error', 'Email already registered.');
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $id = $userRepo->create([
                    'name' => $name,
                    'email' => $email,
                    'password_hash' => $hash,
                    'role' => $role,
                    'status' => 'pending',
                ]);

                // Create role-specific profile records
                if ($role === 'senior') {
                    $pdo->prepare('INSERT INTO senior_profiles (user_id) VALUES (:id)')->execute([':id' => $id]);
                }
                if ($role === 'pal') {
                    $pdo->prepare('INSERT INTO pal_profiles (user_id) VALUES (:id)')->execute([':id' => $id]);
                }
                if ($role === 'proxy') {
                    // Link request (pending) using senior email lookup
                    $senior = $userRepo->findByEmail($proxySeniorEmail);
                    if ($senior && (string) ($senior['role'] ?? '') === 'senior') {
                        $stmt = $pdo->prepare(
                            'INSERT INTO proxy_senior_links (proxy_user_id, senior_user_id, relationship, status)
                             VALUES (:p,:s,:r,"pending")'
                        );
                        $stmt->execute([
                            ':p' => $id,
                            ':s' => (int) $senior['id'],
                            ':r' => $relationship ?: null,
                        ]);
                    }
                }

                flash_set('success', 'Registration submitted. Please wait for admin approval.');
                header('Location: /senior_care_system/login.php');
                exit;
            }
        } catch (Throwable $e) {
            flash_set('error', 'Registration failed. Check database connection and schema.');
        }
    }
}

$title = 'Register — CareNest';
require __DIR__ . '/includes/header.php';
?>

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <h1 class="h3 mb-2">Create your CareNest account</h1>
    <p class="cn-muted mb-0">Select your role and we’ll guide you through the required details.</p>
  </div>
  <div class="col-12 col-lg-6">
    <form method="post" class="vstack gap-3">
      <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

      <div>
        <label class="form-label">Full Name</label>
        <input class="form-control" name="name" required minlength="2" value="<?= e((string)($_POST['name'] ?? '')) ?>">
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label">Email</label>
          <input class="form-control" name="email" type="email" required value="<?= e((string)($_POST['email'] ?? '')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label">Role</label>
          <select class="form-select" name="role" required data-role-select>
            <?php
              $sel = (string)($_POST['role'] ?? 'senior');
              foreach (['admin'=>'Admin','senior'=>'Senior','proxy'=>'Family Proxy','pal'=>'Pal'] as $k=>$lbl) {
                $s = $sel === $k ? 'selected' : '';
                echo '<option value="'.e($k).'" '.$s.'>'.e($lbl).'</option>';
              }
            ?>
          </select>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label">Password</label>
          <input class="form-control" name="password" type="password" required minlength="6">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label">Confirm Password</label>
          <input class="form-control" name="confirm_password" type="password" required minlength="6">
        </div>
      </div>

      <div data-role-block="proxy" class="p-3 rounded-4 border" style="border-color: rgba(44,44,44,0.10);" hidden>
        <div class="fw-semibold mb-1">Family Proxy Link</div>
        <div class="cn-muted small mb-3">Provide the Senior’s registered email to request linkage.</div>
        <div class="row g-3">
          <div class="col-12 col-md-7">
            <label class="form-label">Senior Email</label>
            <input class="form-control" name="senior_email" type="email" value="<?= e((string)($_POST['senior_email'] ?? '')) ?>">
          </div>
          <div class="col-12 col-md-5">
            <label class="form-label">Relationship</label>
            <input class="form-control" name="relationship" placeholder="Son/Daughter/Caregiver" value="<?= e((string)($_POST['relationship'] ?? '')) ?>">
          </div>
        </div>
      </div>

      <button class="btn btn-primary btn-lg w-100" type="submit">Submit Registration</button>
      <div class="cn-muted small text-center">
        Already have an account? <a href="/senior_care_system/login.php">Login</a>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

