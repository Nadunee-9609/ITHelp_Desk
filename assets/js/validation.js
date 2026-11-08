// assets/js/validation.js — Client-Side Form Validation

function setFieldError(input, hintId, message) {
  const hintEl = document.getElementById(hintId);
  if (message) {
    input.classList.add('is-invalid');
    input.classList.remove('is-valid');
    if (hintEl) hintEl.textContent = message;
  } else {
    input.classList.remove('is-invalid');
    input.classList.add('is-valid');
    if (hintEl) hintEl.textContent = '';
  }
}

function clearFieldError(input, hintId) {
  input.classList.remove('is-invalid');
  input.classList.remove('is-valid');
  const hintEl = document.getElementById(hintId);
  if (hintEl) hintEl.textContent = '';
}

function setupPasswordToggle(toggleBtnId, inputId, iconId) {
  const toggleBtn = document.getElementById(toggleBtnId);
  const inputEl   = document.getElementById(inputId);
  const iconEl    = document.getElementById(iconId);

  if (!toggleBtn || !inputEl || !iconEl) return;

  function toggle() {
    const isHidden = inputEl.type === 'password';
    inputEl.type = isHidden ? 'text' : 'password';
    iconEl.className = isHidden ? 'bi bi-unlock' : 'bi bi-lock';
  }

  toggleBtn.addEventListener('click', toggle);
  toggleBtn.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      toggle();
    }
  });
}
