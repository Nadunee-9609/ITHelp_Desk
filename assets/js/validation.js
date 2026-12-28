// assets/js/validation.js — Shared Client-Side Form & Password Validation

function setFieldError(input, hintId, message, invalidClass = 'is-invalid', validClass = 'is-valid') {
  const hintEl = document.getElementById(hintId);
  if (message) {
    input.classList.add(invalidClass);
    input.classList.remove(validClass);
    if (hintEl) hintEl.textContent = message;
  } else {
    input.classList.remove(invalidClass);
    input.classList.add(validClass);
    if (hintEl) hintEl.textContent = '';
  }
}

function clearFieldError(input, hintId, invalidClass = 'is-invalid', validClass = 'is-valid') {
  input.classList.remove(invalidClass, validClass);
  const hintEl = document.getElementById(hintId);
  if (hintEl) hintEl.textContent = '';
}

function validatePasswordRules(val) {
  if (!val)                              return '';
  if (val.length < 8 || val.length > 12) return 'Password must be 8–12 characters long.';
  if (!/[A-Z]/.test(val))                return 'Add at least one uppercase letter (A–Z).';
  if (!/[a-z]/.test(val))                return 'Add at least one lowercase letter (a–z).';
  if (!/[0-9]/.test(val))                return 'Add at least one number (0–9).';
  if (!/[\W_]/.test(val))                return 'Add at least one special character (e.g. @, #, $, !).';
  return null;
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
    toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
  }

  toggleBtn.addEventListener('click', toggle);
  toggleBtn.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      toggle();
    }
  });
}
