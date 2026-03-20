// CareNest small interactions (no dead UI)
document.addEventListener('DOMContentLoaded', () => {
  // Confirm dialogs
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure?';
      if (!confirm(msg)) e.preventDefault();
    });
  });

  // Simple role-based field toggling on register page (progressive enhancement)
  const role = document.querySelector('[data-role-select]');
  if (role) {
    const apply = () => {
      const v = role.value;
      document.querySelectorAll('[data-role-block]').forEach((b) => {
        b.hidden = b.getAttribute('data-role-block') !== v;
      });
    };
    role.addEventListener('change', apply);
    apply();
  }
});

// Minimal, accessible UI behaviors (no heavy frontend frameworks).
document.addEventListener('DOMContentLoaded', function () {
  const typeSelect = document.getElementById('task_type');
  const blocks = document.querySelectorAll('[data-task-block]');
  if (typeSelect && blocks.length) {
    const apply = () => {
      const selected = typeSelect.value;
      blocks.forEach((b) => {
        b.hidden = !(b.getAttribute('data-task-block') === selected);
      });
    };
    typeSelect.addEventListener('change', apply);
    apply();
  }
});

