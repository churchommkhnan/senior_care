<?php
declare(strict_types=1);
?>
<h1 class="h3 mb-3">Pal Discovery</h1>
<p class="text-secondary">Find verified pals by skill badges and matching affinity.</p>

<?php if (!empty($message)): ?>
  <div class="alert alert-info" role="status"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<form method="get" action="<?= htmlspecialchars($baseUrl ?? '') ?>/" class="mt-3">
  <input type="hidden" name="r" value="pal-discovery" />
  <div class="row g-3 align-items-end">
    <div class="col-12 col-md-5">
      <label for="skill_badge_id" class="form-label fw-semibold">Skill Badge</label>
      <select id="skill_badge_id" name="skill_badge_id" class="form-select focus-ring">
        <option value="">Any skill</option>
        <?php foreach (($badges ?? []) as $b): ?>
          <option value="<?= htmlspecialchars((string)$b['id']) ?>" <?= (string)($b['id']) === (string)($selectedBadgeId ?? '') ? 'selected' : '' ?>>
            <?= htmlspecialchars($b['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-12 col-md-3">
      <label for="senior_user_id" class="form-label fw-semibold">Senior ID</label>
      <input id="senior_user_id" type="number" name="senior_user_id" class="form-control focus-ring" value="<?= htmlspecialchars((string)($seniorUserId ?? 1)) ?>" />
    </div>
    <div class="col-12 col-md-4">
      <button class="btn btn-primary w-100 focus-ring" type="submit">Search Pals</button>
    </div>
  </div>
</form>

<hr class="border-secondary" />

<div class="row g-3">
  <?php if (empty($pals)): ?>
    <div class="col-12">
      <div class="alert alert-warning">No verified pals found yet. Add pals + badges in Users CRUD.</div>
    </div>
  <?php endif; ?>

  <?php foreach (($pals ?? []) as $pal): ?>
    <div class="col-12 col-md-6 col-lg-4">
      <div class="p-3 bg-black border border-secondary rounded h-100">
        <div class="d-flex justify-content-between align-items-start gap-2">
          <div>
            <div class="fw-bold"><?= htmlspecialchars($pal['display_name']) ?></div>
            <div class="text-secondary small">Pal ID: <?= htmlspecialchars((string)$pal['id']) ?></div>
          </div>
          <div class="badge text-bg-success">Verified</div>
        </div>

        <div class="mt-3">
          <div class="text-secondary small">Affinity Match</div>
          <div class="fs-4 fw-semibold"><?= htmlspecialchars((string)$pal['affinity_score']) ?>%</div>
        </div>

        <div class="mt-3">
          <div class="text-secondary small mb-2">Skill Badges</div>
          <div class="d-flex flex-wrap gap-2">
            <?php foreach (($pal['badges'] ?? []) as $sb): ?>
              <span class="badge text-bg-info">
                <?= htmlspecialchars($sb['name']) ?> (Lv <?= htmlspecialchars((string)$sb['level']) ?>)
              </span>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

