<?php
declare(strict_types=1);

/**
 * Global header (Navbar + Offcanvas Sidebar).
 *
 * Role-based perspective rule (core requirement):
 * - We only render links that the current session role is allowed to use.
 * - Guests see public links + Login/Register only.
 * - Authenticated users see role-specific sidebar links only.
 *
 * Session keys used:
 * - $_SESSION['is_admin'] (bool)          : true for admins (from admins table)
 * - $_SESSION['user_role'] (string|null) : 'senior' | 'family_proxy' | 'pal' | 'admin'
 * - $_SESSION['is_verified_pal'] (bool)  : true only if pal passes verification rule
 */

$baseUrl = (string) ($baseUrl ?? '');
$title = (string) ($title ?? 'SeniorCare Network');

$isAdmin = !empty($_SESSION['is_admin'] ?? false);
$role = (string) ($_SESSION['user_role'] ?? ($isAdmin ? 'admin' : 'guest'));
$loggedIn = $isAdmin || !empty($_SESSION['user_id'] ?? null);

// "Verified Pal" perspective is stricter than role=pal.
$isVerifiedPal = !empty($_SESSION['is_verified_pal'] ?? false);
$isPal = $role === 'pal';
$isSenior = $role === 'senior';
$isFamilyProxy = $role === 'family_proxy';

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($title) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($baseUrl) ?>/assets/app.css">
</head>
<body class="scn-body">
  <a class="visually-hidden-focusable scn-skip-link" href="#main">Skip to content</a>

  <nav class="navbar navbar-expand-lg bg-white border-bottom sticky-top scn-navbar" role="navigation" aria-label="Main navigation">
    <div class="container-fluid">
      <button
        class="btn btn-outline-secondary me-2"
        type="button"
        data-bs-toggle="offcanvas"
        data-bs-target="#scnSidebar"
        aria-controls="scnSidebar"
        aria-label="Open menu"
      >
        <span class="navbar-toggler-icon scn-hamburger"></span>
      </button>

      <a class="navbar-brand d-flex align-items-center gap-2 fw-semibold" href="<?= htmlspecialchars($baseUrl) ?>/?r=home" aria-label="SeniorCare Network home">
        <span class="scn-logo" aria-hidden="true"></span>
        <span>SeniorCare Network</span>
      </a>

      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#scnNavbar" aria-controls="scnNavbar" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="scnNavbar">
        <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
          <li class="nav-item">
            <a class="nav-link" href="<?= htmlspecialchars($baseUrl) ?>/?r=about">About Us</a>
          </li>
          <li class="nav-item">
            <a class="nav-link" href="<?= htmlspecialchars($baseUrl) ?>/?r=safety-info">Safety</a>
          </li>

          <?php if ($isSenior): ?>
            <li class="nav-item ms-lg-2">
              <a class="btn btn-danger btn-sm scn-panic" href="<?= htmlspecialchars($baseUrl) ?>/?r=visits" aria-label="Open panic and safety actions">
                Panic Button
              </a>
            </li>
          <?php endif; ?>

          <li class="nav-item ms-lg-2">
            <?php if ($loggedIn): ?>
              <div class="dropdown">
                <button class="btn btn-outline-primary btn-sm dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Open profile menu">
                  Profile
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                  <li>
                    <span class="dropdown-item-text small text-secondary">
                      <?= $isAdmin ? 'Admin' : 'Role: ' . htmlspecialchars($role) ?>
                    </span>
                  </li>
                  <li><hr class="dropdown-divider"></li>
                  <li><a class="dropdown-item" href="<?= htmlspecialchars($baseUrl) ?>/?r=logout">Logout</a></li>
                </ul>
              </div>
            <?php else: ?>
              <div class="d-flex gap-2">
                <a class="btn btn-outline-primary btn-sm" href="<?= htmlspecialchars($baseUrl) ?>/?r=login">Login</a>
                <a class="btn btn-primary btn-sm" href="<?= htmlspecialchars($baseUrl) ?>/?r=register">Register</a>
              </div>
            <?php endif; ?>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <div class="offcanvas offcanvas-start" tabindex="-1" id="scnSidebar" aria-labelledby="scnSidebarLabel">
    <div class="offcanvas-header">
      <h2 class="h5 mb-0" id="scnSidebarLabel">Menu</h2>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close menu"></button>
    </div>
    <div class="offcanvas-body">
      <?php if (!$loggedIn): ?>
        <div class="text-secondary small mb-3">Public links</div>
        <div class="list-group list-group-flush">
          <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=about">About Us</a>
          <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=safety-info">Safety</a>
        </div>
      <?php else: ?>
        <div class="text-secondary small mb-3">
          <?= $isAdmin ? 'Admin tools' : 'Your tools' ?>
        </div>
        <div class="list-group list-group-flush">
          <?php if ($isAdmin): ?>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=admin-pending">Pending Registrations</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=users&action=list">Manage Users</a>
          <?php elseif ($isPal): ?>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=visits">Upcoming Service Requests</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=silverpoints">SilverPoint Balance</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=background-checks">Background Check Status</a>
            <?php if (!$isVerifiedPal): ?>
              <div class="small text-secondary mt-2">
                Your Pal account is not verified yet. Some actions may be restricted until approval.
              </div>
            <?php endif; ?>
          <?php elseif ($isSenior): ?>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=service-request">Schedule a Visit</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=visits">My Visit History</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=pal-discovery">Affinity Matches</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=silverpoints">View SilverPoints</a>
          <?php elseif ($isFamilyProxy): ?>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=users&action=list">Linked Senior Profile</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=service-request">Manage Schedule</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=visits">Service History</a>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=pal-discovery">Affinity Matches</a>
          <?php else: ?>
            <a class="list-group-item list-group-item-action" href="<?= htmlspecialchars($baseUrl) ?>/?r=home">Home</a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <main id="main" class="container-fluid py-4">
    <div class="scn-shell">
