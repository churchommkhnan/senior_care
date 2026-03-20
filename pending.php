<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

requireLogin();

$title = 'Pending Approval — CareNest';
require __DIR__ . '/includes/header.php';
?>

<div class="text-center py-4">
  <h1 class="h3 mb-2">Your account is pending</h1>
  <p class="cn-muted mb-4">
    Thanks for registering. An admin needs to review your account before you can access the dashboard.
  </p>

  <div class="row justify-content-center">
    <div class="col-12 col-lg-7">
      <div class="card border-0">
        <div class="card-body">
          <div class="fw-semibold mb-2">What you can do now</div>
          <ul class="text-start cn-muted mb-0">
            <li>Check back later and try logging in again.</li>
            <li>If you believe this is a mistake, contact an admin.</li>
          </ul>
        </div>
      </div>
      <div class="mt-4 d-flex justify-content-center gap-2">
        <a class="btn btn-outline-primary" href="/senior_care_system/index.php">Back to Home</a>
        <a class="btn btn-terracotta" href="/senior_care_system/logout.php" data-confirm="Log out?">Logout</a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>

