<?php
declare(strict_types=1);
?>

<div class="row g-4">
  <div class="col-12 col-lg-8">
    <h1 class="h3 mb-3">Safety & Security</h1>
    <p class="text-secondary">
      Safety is built into the workflow: identity checks for volunteers, visit lifecycle tracking, and quick access to
      emergency actions. If you ever feel unsafe, use the Panic Button (shown for seniors after login).
    </p>

    <div class="accordion" id="scnSafetyAccordion">
      <div class="accordion-item">
        <h2 class="accordion-header" id="s1">
          <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#c1" aria-expanded="true" aria-controls="c1">
            Verified Pals & Background Checks
          </button>
        </h2>
        <div id="c1" class="accordion-collapse collapse show" aria-labelledby="s1" data-bs-parent="#scnSafetyAccordion">
          <div class="accordion-body text-secondary">
            Pal accounts can be verified and their latest background check status can be reviewed by admins.
          </div>
        </div>
      </div>

      <div class="accordion-item">
        <h2 class="accordion-header" id="s2">
          <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#c2" aria-expanded="false" aria-controls="c2">
            Visit Tracking & History
          </button>
        </h2>
        <div id="c2" class="accordion-collapse collapse" aria-labelledby="s2" data-bs-parent="#scnSafetyAccordion">
          <div class="accordion-body text-secondary">
            Visit lifecycle states (requested → accepted → live → completed) are tracked for clarity and accountability.
          </div>
        </div>
      </div>

      <div class="accordion-item">
        <h2 class="accordion-header" id="s3">
          <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#c3" aria-expanded="false" aria-controls="c3">
            Panic Button & Welfare Checks
          </button>
        </h2>
        <div id="c3" class="accordion-collapse collapse" aria-labelledby="s3" data-bs-parent="#scnSafetyAccordion">
          <div class="accordion-body text-secondary">
            The Panic Button is designed to be prominent and easy to access. Welfare checks can also be requested from
            the safety workflow.
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <div class="p-4 border border-secondary rounded bg-white">
      <div class="fw-semibold mb-2">In an emergency</div>
      <ul class="mb-0 text-secondary">
        <li>If you are in immediate danger, call local emergency services.</li>
        <li>Use the Panic Button inside the app for fast escalation logging.</li>
        <li>Contact a trusted family member or caregiver when possible.</li>
      </ul>
    </div>
  </div>
</div>

