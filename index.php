<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$loggedIn = isLoggedIn();
$role = currentUserRole();

$title = 'CareNest — Senior Care & Neighborly Assistance Network';
require __DIR__ . '/includes/header.php';

?>

<div class="row g-4 align-items-center">
  <div class="col-12 col-lg-7">
    <h1 class="display-5 mb-3">CareNest</h1>
    <p class="cn-muted fs-5 mb-4">
      A warm, accessible network that connects Seniors with trusted community Pals for everyday support—safely and respectfully.
    </p>
    <div class="d-flex flex-wrap gap-2">
      <?php if ($loggedIn): ?>
        <a class="btn btn-primary btn-lg" href="<?= e('/senior_care_system/' . ($role === 'admin' ? 'admin/dashboard.php' : $role . '/dashboard.php')) ?>">Go to Dashboard</a>
        <a class="btn btn-outline-primary btn-lg" href="/senior_care_system/index.php#about">About</a>
      <?php else: ?>
        <a class="btn btn-primary btn-lg" href="/senior_care_system/register.php">Get Started</a>
        <a class="btn btn-outline-primary btn-lg" href="/senior_care_system/login.php">Login</a>
      <?php endif; ?>
    </div>
    <div class="cn-muted small mt-3">
      New accounts start as <strong>pending</strong> until an Admin approves.
    </div>
  </div>
  <div class="col-12 col-lg-5">
    <div class="card border-0">
      <div class="card-body">
        <div class="fw-semibold mb-2">How it works</div>
        <ol class="cn-muted mb-0">
          <li>Register as Senior, Pal, Family Proxy, or Admin.</li>
          <li>Wait for approval.</li>
          <li>Use your dashboard to request or fulfill visits.</li>
        </ol>
      </div>
    </div>
  </div>
</div>

<hr class="my-5" id="about">

<div class="row g-4">
  <div class="col-12 col-lg-6">
    <h2 class="h3 mb-3">About CareNest</h2>
    <p class="cn-muted mb-0">
      CareNest is designed for seniors first—large text, high contrast, and simple navigation. Family Proxies can help manage schedules,
      while Pals support visits and earn SilverPoints through completed tasks.
    </p>
  </div>
  <div class="col-12 col-lg-6" id="safety">
    <h2 class="h3 mb-3">Safety</h2>
    <p class="cn-muted mb-0">
      Admin approval gates access. Visits are tracked with status changes and notifications. Always call local emergency services if you are in immediate danger.
    </p>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
