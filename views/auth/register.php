<?php
declare(strict_types=1);
?>

<div class="row justify-content-center">
  <div class="col-12 col-md-7 col-lg-5">
    <div class="p-4 bg-black border border-secondary rounded">
      <h1 class="h4 mb-1">Register</h1>
      <p class="text-secondary mb-3">Create your account in a few seconds.</p>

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

      <form method="post" action="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=register" class="mt-2">
        <div class="mb-3">
          <label class="form-label" for="display_name">Display Name</label>
          <input
            id="display_name"
            name="display_name"
            class="form-control focus-ring"
            required
            minlength="2"
            autocomplete="name"
          />
        </div>

        <div class="mb-3">
          <label class="form-label" for="role">Role</label>
          <select id="role" name="role" class="form-select focus-ring" required>
            <option value="senior">Senior</option>
            <option value="family_proxy">Family Proxy</option>
            <option value="pal">Pal</option>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label" for="subscription_tier">Subscription Tier</label>
          <select id="subscription_tier" name="subscription_tier" class="form-select focus-ring" required>
            <option value="none">None</option>
            <option value="basic">Basic</option>
            <option value="premium">Premium</option>
          </select>
        </div>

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
            minlength="6"
            autocomplete="new-password"
          />
        </div>

        <div class="mb-3">
          <label class="form-label" for="confirm_password">Confirm Password</label>
          <input
            id="confirm_password"
            name="confirm_password"
            type="password"
            class="form-control focus-ring"
            required
            minlength="6"
            autocomplete="new-password"
          />
        </div>

        <button type="submit" class="btn btn-primary w-100 focus-ring">
          Create Account
        </button>

        <div class="text-secondary small mt-3">
          Already have an account? <a href="<?= htmlspecialchars($baseUrl ?? '') ?>/?r=login">Login</a>
        </div>
      </form>
    </div>
  </div>
</div>

