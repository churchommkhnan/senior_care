<?php
declare(strict_types=1);
?>

<div class="row justify-content-center">
  <div class="col-12 col-md-7 col-lg-5">
    <div class="p-4 bg-black border border-secondary rounded">
      <div class="d-flex align-items-start justify-content-between gap-3">
        <div>
          <h1 class="h4 mb-1">Login</h1>
          <p class="text-secondary mb-3">Sign in using your account email and password.</p>
        </div>
      </div>

      <?php if (!empty($success)): ?>
        <div class="alert alert-success border-secondary" role="status">
          <?= htmlspecialchars((string) $success) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($error)): ?>
        <div class="alert alert-danger border-secondary" role="alert">
          <?= htmlspecialchars((string) $error) ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=login" class="mt-2">
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input
            id="email"
            name="email"
            type="email"
            class="form-control focus-ring"
            required
            autocomplete="email"
            placeholder="name@example.com"
          />
        </div>

        <div class="mb-3">
          <label class="form-label" for="password">Password</label>
          <input
            id="password"
            name="password"
            type="password"
            class="form-control focus-ring"
            required
            autocomplete="current-password"
          />
        </div>

        <button type="submit" class="btn btn-primary w-100 focus-ring">
          Login
        </button>

        <div class="text-secondary small mt-3">
          If you don't have an account yet, use the Register button in the navbar.
        </div>
      </form>
    </div>
  </div>
</div>

