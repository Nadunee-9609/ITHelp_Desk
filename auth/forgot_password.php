<?php
// auth/forgot_password.php — IT Help Desk Password Reset Page
session_start();

// If already logged in, redirect to dashboard
if (!empty($_SESSION['user_role'])) {
    header('Location: ../dashboard/index.php');
    exit;
}

require_once __DIR__ . '/../config/db.php';

$error   = '';
$success = '';
$step    = 1; // 1 = Enter Email, 2 = Enter New Password, 3 = Reset Success

// Allow resetting flow if requested
if (isset($_GET['restart'])) {
    unset($_SESSION['reset_email']);
    unset($_SESSION['reset_token']);
    header('Location: forgot_password.php');
    exit;
}

// Check if currently on Step 2 in session
if (!empty($_SESSION['reset_email'])) {
    $step = 2;
}

// ─────────────────────────────────────────────────────────────
// Handle POST Requests
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── STEP 1: Verify Email Address ──
    if ($action === 'verify_email') {
        $email = trim($_POST['email'] ?? '');

        if (empty($email)) {
            $error = 'Please enter your registered email address.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT user_id, full_name, status FROM users WHERE email = :email LIMIT 1");
                $stmt->execute([':email' => $email]);
                $user = $stmt->fetch();

                if (!$user) {
                    $error = 'No account found with this email address. Please check and try again.';
                } elseif (isset($user['status']) && $user['status'] === 'Inactive') {
                    $error = 'This account has been deactivated. Please contact an Administrator.';
                } else {
                    // Generate a secure reset token
                    $token = bin2hex(random_bytes(16));
                    $expiry = date('Y-m-d H:i:s', strtotime('+30 minutes'));

                    $upStmt = $pdo->prepare("UPDATE users SET reset_token = :token, reset_token_expiry = :expiry WHERE user_id = :id");
                    $upStmt->execute([
                        ':token'  => $token,
                        ':expiry' => $expiry,
                        ':id'     => $user['user_id']
                    ]);

                    $_SESSION['reset_email'] = $email;
                    $_SESSION['reset_token'] = $token;
                    $_SESSION['reset_name']  = $user['full_name'];
                    $step = 2;
                }
            } catch (PDOException $e) {
                $error = 'Database error: ' . $e->getMessage();
            }
        }
    }

    // ── STEP 2: Update Password ──
    elseif ($action === 'reset_password') {
        $email           = $_SESSION['reset_email'] ?? '';
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if (empty($email)) {
            $error = 'Session expired. Please enter your email again.';
            $step = 1;
        } elseif (empty($newPassword) || empty($confirmPassword)) {
            $error = 'Please enter and confirm your new password.';
            $step = 2;
        } elseif (strlen($newPassword) < 8 || strlen($newPassword) > 12) {
            $error = 'Password must be 8–12 characters long.';
            $step = 2;
        } elseif (!preg_match('/[A-Z]/', $newPassword)) {
            $error = 'Password must contain at least one uppercase letter (A–Z).';
            $step = 2;
        } elseif (!preg_match('/[a-z]/', $newPassword)) {
            $error = 'Password must contain at least one lowercase letter (a–z).';
            $step = 2;
        } elseif (!preg_match('/[0-9]/', $newPassword)) {
            $error = 'Password must contain at least one number (0–9).';
            $step = 2;
        } elseif (!preg_match('/[\W_]/', $newPassword)) {
            $error = 'Password must contain at least one special character (e.g. @, #, $, !).';
            $step = 2;
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'Password and Confirm Password do not match.';
            $step = 2;
        } else {
            try {
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $upStmt = $pdo->prepare(
                    "UPDATE users SET password = :pass, reset_token = NULL, reset_token_expiry = NULL WHERE email = :email"
                );
                $upStmt->execute([
                    ':pass'  => $hashedPassword,
                    ':email' => $email
                ]);

                unset($_SESSION['reset_email']);
                unset($_SESSION['reset_token']);
                unset($_SESSION['reset_name']);

                $step = 3;
                $success = 'Your password has been reset successfully! You can now log in with your new password.';
            } catch (PDOException $e) {
                $error = 'Failed to reset password: ' . $e->getMessage();
                $step = 2;
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reset Password — IT Help Desk</title>
  <meta name="description" content="Reset your IT Help Desk account password securely." />

  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />
  <!-- Google Font: Inter -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

  <style>
    /* ─── CSS Variables ─────────────────────────────────────── */
    :root {
      --blue-dark:   #1a2b8c;
      --blue-main:   #1e3fae;
      --blue-mid:    #2552cc;
      --blue-light:  #3d6ef5;
      --blue-bg:     #f0f4ff;
      --accent:      #4a90d9;
      --white:       #ffffff;
      --text-dark:   #1c2340;
      --text-muted:  #8a93b2;
      --border:      #d8dff0;
      --input-bg:    #f7f9ff;
      --success:     #28a745;
      --danger:      #dc3545;
      --shadow-card: 0 20px 60px rgba(26, 43, 140, 0.12);
      --radius-lg:   16px;
      --radius-sm:   10px;
      --transition:  all 0.25s ease;
    }

    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    body {
      font-family: 'Inter', sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #e8edf8;
      padding: 24px 16px;
    }

    .login-wrapper {
      display: flex;
      width: min(960px, 96vw);
      min-height: 560px;
      border-radius: var(--radius-lg);
      overflow: hidden;
      box-shadow: var(--shadow-card);
      position: relative;
      z-index: 1;
      background: var(--white);
    }

    /* ─── Left Panel ────────────────────────────────────────── */
    .left-panel {
      flex: 0 0 42%;
      background: linear-gradient(155deg, #1e3fae 0%, #1132a4 60%, #0a1f8f 100%);
      padding: 48px 36px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
      color: var(--white);
    }

    .left-panel::before,
    .left-panel::after {
      content: '';
      position: absolute;
      border-radius: 50%;
      opacity: 0.08;
      background: #ffffff;
    }
    .left-panel::before { width: 320px; height: 320px; top: -100px; right: -80px; }
    .left-panel::after  { width: 200px; height: 200px; bottom: -60px; left: -60px; }

    .brand-title {
      font-size: 1.6rem;
      font-weight: 800;
      letter-spacing: -0.4px;
      text-align: center;
      margin-bottom: 12px;
      position: relative;
      z-index: 2;
    }

    .brand-desc {
      font-size: 0.86rem;
      line-height: 1.6;
      text-align: center;
      opacity: 0.88;
      max-width: 290px;
      position: relative;
      z-index: 2;
      margin-bottom: 24px;
    }

    .bubble {
      position: absolute;
      background: rgba(255,255,255,0.15);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.1rem;
      color: #fff;
      backdrop-filter: blur(4px);
      border: 1px solid rgba(255,255,255,0.2);
      z-index: 3;
    }
    .bubble-sm { width: 42px; height: 42px; font-size: 0.9rem; }
    .b1 { top: 12%; left: 10%; }
    .b2 { bottom: 15%; right: 10%; }

    /* ─── Right Panel ───────────────────────────────────────── */
    .right-panel {
      flex: 1;
      background: var(--white);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 40px 48px;
    }

    .reset-card {
      width: 100%;
      max-width: 420px;
    }

    .card-heading {
      font-size: 1.55rem;
      font-weight: 800;
      color: var(--text-dark);
      margin-bottom: 6px;
      letter-spacing: -0.5px;
    }

    .card-subtext {
      font-size: 0.85rem;
      color: var(--text-muted);
      margin-bottom: 24px;
      line-height: 1.5;
    }

    /* ─── Alerts ────────────────────────────────────────────── */
    .alert-custom {
      border-radius: var(--radius-sm);
      padding: 12px 16px;
      font-size: 0.84rem;
      font-weight: 500;
      margin-bottom: 20px;
      display: flex;
      align-items: flex-start;
      gap: 10px;
      border: none;
      line-height: 1.45;
    }
    .alert-danger-custom  { background: #ffeef0; color: #c0392b; border-left: 4px solid #e74c3c; }
    .alert-success-custom { background: #eafaf1; color: #1e8449; border-left: 4px solid #2ecc71; }

    /* ─── Form Inputs ───────────────────────────────────────── */
    .form-group-custom {
      margin-bottom: 18px;
      position: relative;
    }

    .form-label-custom {
      display: block;
      font-size: 0.77rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      color: #434c6d;
      margin-bottom: 6px;
    }

    .input-wrap {
      position: relative;
    }

    .input-wrap .form-control {
      background: var(--input-bg);
      border: 1.5px solid var(--border);
      border-radius: var(--radius-sm);
      padding: 11px 42px 11px 16px;
      font-size: 0.88rem;
      color: var(--text-dark);
      font-family: 'Inter', sans-serif;
      transition: var(--transition);
      width: 100%;
      outline: none;
    }

    .input-wrap .form-control:focus {
      border-color: var(--blue-light);
      background: #ffffff;
      box-shadow: 0 0 0 4px rgba(61, 110, 245, 0.12);
    }

    .input-wrap .field-icon {
      position: absolute;
      right: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-muted);
      font-size: 1rem;
      pointer-events: none;
      transition: var(--transition);
    }

    .toggle-pw {
      pointer-events: all !important;
      cursor: pointer;
    }
    .toggle-pw:hover {
      color: var(--blue-main) !important;
    }

    /* ─── Password Strength Meter ───────────────────────────── */
    .strength-wrapper {
      margin-top: 6px;
      display: none;
    }

    .strength-bar {
      height: 4px;
      width: 100%;
      background: #e2e8f0;
      border-radius: 2px;
      overflow: hidden;
      margin-bottom: 4px;
    }

    .strength-fill {
      height: 100%;
      width: 0%;
      transition: all 0.3s ease;
      border-radius: 2px;
    }

    .strength-text {
      font-size: 0.72rem;
      font-weight: 600;
    }

    /* ─── Submit Button ─────────────────────────────────────── */
    .btn-submit {
      width: 100%;
      padding: 12px;
      background: linear-gradient(135deg, #1e3fae 0%, #2552cc 100%);
      color: #ffffff;
      font-size: 0.92rem;
      font-weight: 700;
      border: none;
      border-radius: var(--radius-sm);
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      box-shadow: 0 4px 14px rgba(30, 63, 174, 0.3);
      transition: var(--transition);
      text-decoration: none;
      margin-top: 10px;
    }

    .btn-submit:hover {
      background: linear-gradient(135deg, #163294 0%, #1e45b5 100%);
      box-shadow: 0 6px 18px rgba(30, 63, 174, 0.42);
      transform: translateY(-1px);
      color: #fff;
    }

    .step-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      padding: 4px 10px;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      margin-bottom: 12px;
    }
    .badge-step-active { background: #e0e7ff; color: #1e40af; }

    @media (max-width: 900px) {
      .login-wrapper {
        flex-direction: column;
        width: 100%;
        max-width: 480px;
      }
      .left-panel { flex: unset; padding: 32px 24px; }
      .right-panel { padding: 32px 20px; }
    }
  </style>
</head>
<body>

<div class="login-wrapper">

  <!-- ══════════════════════════════════════
       LEFT PANEL
  ══════════════════════════════════════ -->
  <div class="left-panel">
    <div class="bubble bubble-sm b1"><i class="bi bi-shield-lock-fill"></i></div>
    <div class="bubble bubble-sm b2"><i class="bi bi-key-fill"></i></div>

    <div class="mb-3 text-center">
      <div class="d-inline-flex align-items-center justify-content-center bg-white px-3 py-2 rounded-3 shadow-sm">
        <img src="../assets/img/logo.png" alt="IT Help Desk" style="max-height: 36px; width: auto; display: block;" />
      </div>
    </div>

    <h1 class="brand-title">Password Recovery</h1>
    <p class="brand-desc">
      Account Recovery & Password Assistance. Follow the steps to safely reset your password and regain access to your dashboard.
    </p>

    <!-- Inline Security Graphic -->
    <svg viewBox="0 0 240 160" xmlns="http://www.w3.org/2000/svg" style="max-width: 200px; width: 100%; opacity: 0.85;" aria-label="Password reset illustration">
      <circle cx="120" cy="80" r="60" fill="#ffffff" opacity="0.12"/>
      <circle cx="120" cy="80" r="45" fill="#ffffff" opacity="0.15"/>
      <!-- Padlock -->
      <rect x="100" y="70" width="40" height="34" rx="6" fill="#ffffff" opacity="0.9"/>
      <path d="M107 70 V56 A13 13 0 0 1 133 56 V70" stroke="#ffffff" stroke-width="5" fill="none" stroke-linecap="round"/>
      <circle cx="120" cy="84" r="3" fill="#1e3fae"/>
      <path d="M120 87 V93" stroke="#1e3fae" stroke-width="2" stroke-linecap="round"/>
      <!-- Check badge -->
      <circle cx="145" cy="55" r="10" fill="#10b981"/>
      <path d="M141 55 L144 58 L149 52" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
    </svg>
  </div>

  <!-- ══════════════════════════════════════
       RIGHT PANEL
  ══════════════════════════════════════ -->
  <div class="right-panel">
    <div class="reset-card">

      <!-- Alerts -->
      <?php if (!empty($error)): ?>
        <div class="alert-custom alert-danger-custom" role="alert">
          <i class="bi bi-exclamation-circle-fill fs-6"></i>
          <div><?= htmlspecialchars($error) ?></div>
        </div>
      <?php endif; ?>

      <?php if (!empty($success)): ?>
        <div class="alert-custom alert-success-custom" role="alert">
          <i class="bi bi-check-circle-fill fs-5" style="color: #27ae60;"></i>
          <div>
            <strong>Password Reset Successful!</strong>
            <div class="mt-1" style="font-size: 0.85rem; color: #1e8449; line-height: 1.45;">
              <?= htmlspecialchars($success) ?>
            </div>
          </div>
        </div>
      <?php endif; ?>

      <!-- ── STEP 1: Enter Email ── -->
      <?php if ($step === 1): ?>
        <span class="step-badge badge-step-active"><i class="bi bi-1-circle-fill"></i> Step 1 of 2: Verify Account</span>
        <h2 class="card-heading">Forgot Password</h2>
        <p class="card-subtext">
          Enter your registered email address below to reset your account password.
        </p>

        <form method="POST" action="forgot_password.php" novalidate>
          <input type="hidden" name="action" value="verify_email" />

          <div class="form-group-custom">
            <label class="form-label-custom" for="email">Registered Email Address</label>
            <div class="input-wrap">
              <input
                type="email"
                class="form-control"
                id="email"
                name="email"
                placeholder="e.g. yourname@helpdesk.com"
                value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                autocomplete="email"
                required
              />
              <span class="field-icon"><i class="bi bi-envelope"></i></span>
            </div>
          </div>

          <button type="submit" class="btn-submit">
            <span>Continue</span>
            <i class="bi bi-arrow-right"></i>
          </button>
        </form>

        <div class="text-center mt-4">
          <a href="login.php" class="text-decoration-none small text-muted">
            <i class="bi bi-arrow-left me-1"></i> Return to Sign In
          </a>
        </div>

      <!-- ── STEP 2: Enter New Password ── -->
      <?php elseif ($step === 2): ?>
        <span class="step-badge badge-step-active"><i class="bi bi-2-circle-fill"></i> Step 2 of 2: Set New Password</span>
        <h2 class="card-heading">Set New Password</h2>
        <p class="card-subtext">
          Create a new, secure password for <strong><?= htmlspecialchars($_SESSION['reset_email'] ?? '') ?></strong>.
          <br/><a href="forgot_password.php?restart=1" class="small text-primary text-decoration-none">Not your account? Start over</a>
        </p>

        <form method="POST" action="forgot_password.php" id="resetPwForm" novalidate>
          <input type="hidden" name="action" value="reset_password" />

          <!-- New Password -->
          <div class="form-group-custom">
            <label class="form-label-custom" for="new_password">New Password</label>
            <div class="input-wrap">
              <input
                type="password"
                class="form-control"
                id="new_password"
                name="new_password"
                placeholder="8–12 characters (e.g. Pass@123)"
                autocomplete="new-password"
                required
              />
              <span class="field-icon toggle-pw" id="toggleNewPw" title="Show / Hide password">
                <i class="bi bi-lock" id="newPwIcon"></i>
              </span>
            </div>
            <!-- Strength Indicator -->
            <div class="strength-wrapper" id="strengthWrapper">
              <div class="strength-bar">
                <div class="strength-fill" id="strengthFill"></div>
              </div>
              <span class="strength-text" id="strengthText"></span>
            </div>
          </div>

          <!-- Confirm New Password -->
          <div class="form-group-custom">
            <label class="form-label-custom" for="confirm_password">Confirm New Password</label>
            <div class="input-wrap">
              <input
                type="password"
                class="form-control"
                id="confirm_password"
                name="confirm_password"
                placeholder="Re-enter your new password"
                autocomplete="new-password"
                required
              />
              <span class="field-icon toggle-pw" id="toggleConfirmPw" title="Show / Hide password">
                <i class="bi bi-lock" id="confirmPwIcon"></i>
              </span>
            </div>
          </div>

          <button type="submit" class="btn-submit">
            <i class="bi bi-check2-circle"></i>
            <span>Reset Password</span>
          </button>
        </form>

        <div class="text-center mt-4">
          <a href="login.php" class="text-decoration-none small text-muted">
            <i class="bi bi-arrow-left me-1"></i> Return to Sign In
          </a>
        </div>

      <!-- ── STEP 3: Success Screen ── -->
      <?php elseif ($step === 3): ?>
        <h2 class="card-heading mt-2">All Set!</h2>
        <p class="card-subtext">
          Your account password has been updated. You can now use your new password to access your IT Help Desk account.
        </p>

        <a href="login.php" class="btn-submit">
          <i class="bi bi-box-arrow-in-right"></i>
          <span>Proceed to Sign In</span>
        </a>
      <?php endif; ?>

    </div>
  </div>

</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
  // Toggle password visibility
  function setupToggle(toggleId, inputId, iconId) {
    const toggle = document.getElementById(toggleId);
    const input  = document.getElementById(inputId);
    const icon   = document.getElementById(iconId);
    if (!toggle || !input || !icon) return;

    toggle.addEventListener('click', () => {
      const isPassword = input.type === 'password';
      input.type = isPassword ? 'text' : 'password';
      icon.className = isPassword ? 'bi bi-unlock' : 'bi bi-lock';
    });
  }

  setupToggle('toggleNewPw', 'new_password', 'newPwIcon');
  setupToggle('toggleConfirmPw', 'confirm_password', 'confirmPwIcon');

  // Password strength checker
  const pwInput = document.getElementById('new_password');
  const strengthWrapper = document.getElementById('strengthWrapper');
  const strengthFill = document.getElementById('strengthFill');
  const strengthText = document.getElementById('strengthText');

  if (pwInput && strengthWrapper && strengthFill && strengthText) {
    pwInput.addEventListener('input', () => {
      const val = pwInput.value;
      if (!val) {
        strengthWrapper.style.display = 'none';
        return;
      }
      strengthWrapper.style.display = 'block';

      let score = 0;
      if (val.length >= 8 && val.length <= 12) score++;
      if (/[A-Z]/.test(val)) score++;
      if (/[a-z]/.test(val)) score++;
      if (/[0-9]/.test(val)) score++;
      if (/[\W_]/.test(val)) score++;

      if (score <= 2) {
        strengthFill.style.width = '35%';
        strengthFill.style.backgroundColor = '#e74c3c';
        strengthText.textContent = 'Weak (Needs upper, lower, number, symbol & 8–12 chars)';
        strengthText.style.color = '#e74c3c';
      } else if (score <= 4) {
        strengthFill.style.width = '70%';
        strengthFill.style.backgroundColor = '#f39c12';
        strengthText.textContent = 'Moderate password strength';
        strengthText.style.color = '#f39c12';
      } else {
        strengthFill.style.width = '100%';
        strengthFill.style.backgroundColor = '#2ecc71';
        strengthText.textContent = 'Strong password compliant with policy';
        strengthText.style.color = '#27ae60';
      }
    });
  }
</script>

</body>
</html>
