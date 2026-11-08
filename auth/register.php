<?php
// register.php — IT Help Desk Registration Page
session_start();

// If already logged in, redirect to the appropriate dashboard
if (!empty($_SESSION['user_role'])) {
    header('Location: ../dashboard/index.php');
    exit;
}

$error   = '';
$success = '';
$registered = false;

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName        = trim($_POST['full_name'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $role            = trim($_POST['role'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // 1. Validation
    if (empty($fullName) || empty($email) || empty($role) || empty($password) || empty($confirmPassword)) {
        $error = 'All fields are required. Please fill in all details.';
    } elseif (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 100) {
        $error = 'Full name must be between 2 and 100 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8 || strlen($password) > 12) {
        $error = 'Password must be 8–12 characters long.';
    } elseif (!preg_match('/[A-Z]/', $password)) {
        $error = 'Password must contain at least one uppercase letter (A–Z).';
    } elseif (!preg_match('/[a-z]/', $password)) {
        $error = 'Password must contain at least one lowercase letter (a–z).';
    } elseif (!preg_match('/[0-9]/', $password)) {
        $error = 'Password must contain at least one number (0–9).';
    } elseif (!preg_match('/[\W_]/', $password)) {
        $error = 'Password must contain at least one special character (e.g. @, #, $, !).';
    } elseif ($password !== $confirmPassword) {
        $error = 'Password and Confirm Password do not match.';
    } else {
        // Normalize role key
        $allowedRoles = [
            'user'     => 3,
            'it_staff' => 2,
            'admin'    => 1
        ];

        if (!array_key_exists($role, $allowedRoles)) {
            $error = 'Invalid role selected. Please choose a valid role.';
        } else {
            require_once __DIR__ . '/../config/db.php';

            try {
                // Ensure roles table exists and has rows; query role_id dynamically
                $roleStmt = $pdo->prepare("SELECT role_id FROM roles WHERE role_name = :role_name LIMIT 1");
                $roleStmt->execute([':role_name' => $role]);
                $roleRow = $roleStmt->fetch();

                if ($roleRow && !empty($roleRow['role_id'])) {
                    $roleId = (int)$roleRow['role_id'];
                } else {
                    // Fallback to predefined mapping if not yet inserted in roles table
                    $roleId = $allowedRoles[$role];
                    // Also attempt to insert missing role record into roles table
                    try {
                        $insertRole = $pdo->prepare("INSERT IGNORE INTO roles (role_id, role_name) VALUES (:id, :name)");
                        $insertRole->execute([':id' => $roleId, ':name' => $role]);
                    } catch (Exception $re) {
                        // Ignore if table has different structure
                    }
                }

                // Check for existing email in users table
                $checkStmt = $pdo->prepare("SELECT user_id FROM users WHERE email = :email LIMIT 1");
                $checkStmt->execute([':email' => $email]);

                if ($checkStmt->fetch()) {
                    $error = 'This email address is already registered. Please sign in instead.';
                } else {
                    // Hash password securely with Bcrypt
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    // Insert new user into database
                    $insertSql = "INSERT INTO users (full_name, email, password, role_id, created_at)
                                  VALUES (:full_name, :email, :password, :role_id, NOW())";
                    $insertStmt = $pdo->prepare($insertSql);
                    $insertStmt->execute([
                        ':full_name' => $fullName,
                        ':email'     => $email,
                        ':password'  => $hashedPassword,
                        ':role_id'   => $roleId
                    ]);

                    $registered = true;
                    $success = 'Account created successfully! You can now sign in to your account.';
                }
            } catch (PDOException $e) {
                $error = 'Registration failed due to a database error: ' . $e->getMessage();
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Create Account — IT Help Desk</title>
  <meta name="description" content="Register a new account on the IT Help Desk Ticket Support System to submit and track support tickets." />

  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />
  <!-- Google Font: Inter -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

  <style>
    /* ─── CSS Custom Properties ─────────────────────────────── */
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

    /* ─── Reset & Base ──────────────────────────────────────── */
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

    /* ─── Outer wrapper ─────────────────────────────────────── */
    .register-wrapper {
      display: flex;
      width: min(1040px, 96vw);
      min-height: 640px;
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
    .left-panel::before { width: 340px; height: 340px; top: -110px; right: -90px; }
    .left-panel::after  { width: 220px; height: 220px; bottom: -70px; left: -70px; }

    .brand-badge {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.25);
      border-radius: 30px;
      padding: 5px 14px;
      font-size: 0.78rem;
      font-weight: 600;
      letter-spacing: 0.4px;
      text-transform: uppercase;
      margin-bottom: 16px;
      backdrop-filter: blur(4px);
      position: relative;
      z-index: 2;
    }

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
      font-size: 0.84rem;
      line-height: 1.6;
      text-align: center;
      opacity: 0.88;
      max-width: 290px;
      position: relative;
      z-index: 2;
      margin-bottom: 18px;
    }

    .features-list {
      list-style: none;
      width: 100%;
      max-width: 290px;
      margin: 10px 0 20px;
      position: relative;
      z-index: 2;
    }

    .features-list li {
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 0.82rem;
      padding: 8px 12px;
      margin-bottom: 8px;
      background: rgba(255, 255, 255, 0.1);
      border-radius: 8px;
      backdrop-filter: blur(4px);
      border: 1px solid rgba(255, 255, 255, 0.15);
    }

    .features-list li i {
      color: #6ee7b7;
      font-size: 1rem;
    }

    /* Floating bubbles */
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
    .bubble-md { width: 54px; height: 54px; }
    .b1 { top: 12%;  left: 8%;   animation: pulse 3s ease-in-out infinite; }
    .b2 { top: 10%;  right: 10%; animation: pulse 3.5s ease-in-out 0.5s infinite; }
    .b3 { bottom: 18%; left: 8%; animation: pulse 4s ease-in-out 1s infinite; }
    .b4 { bottom: 12%; right: 8%; animation: pulse 3s ease-in-out 0.2s infinite; }

    @keyframes pulse {
      0%, 100% { transform: scale(1);    opacity: 1;    }
      50%       { transform: scale(1.08); opacity: 0.85; }
    }

    /* ─── Right Panel ───────────────────────────────────────── */
    .right-panel {
      flex: 1;
      background: #f5f7fc;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 36px 36px;
      position: relative;
      overflow-y: auto;
    }

    /* Decorative dots */
    .right-panel::before {
      content: '';
      position: absolute;
      top: 0; right: 0;
      width: 200px; height: 200px;
      background-image: radial-gradient(circle, #bbc6e8 1.5px, transparent 1.5px);
      background-size: 18px 18px;
      opacity: 0.5;
    }

    .register-card {
      background: var(--white);
      border-radius: var(--radius-lg);
      padding: 36px 36px;
      width: 100%;
      max-width: 460px;
      box-shadow: 0 8px 40px rgba(26,43,140,0.08);
      position: relative;
      z-index: 2;
      animation: slideUp 0.45s ease both;
    }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(20px); }
      to   { opacity: 1; transform: translateY(0);    }
    }

    .card-heading {
      font-size: 1.55rem;
      font-weight: 800;
      color: var(--text-dark);
      margin-bottom: 6px;
      letter-spacing: -0.5px;
    }

    .card-subtext {
      font-size: 0.83rem;
      color: var(--text-muted);
      margin-bottom: 22px;
      line-height: 1.5;
    }

    .card-subtext a {
      color: var(--blue-main);
      font-weight: 600;
      text-decoration: underline;
      text-underline-offset: 2px;
      transition: var(--transition);
    }
    .card-subtext a:hover { color: var(--blue-light); }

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
      margin-bottom: 16px;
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

    .input-wrap .form-control,
    .input-wrap .form-select {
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

    .input-wrap .form-control::placeholder {
      color: var(--text-muted);
      font-size: 0.85rem;
    }

    .input-wrap .form-control:focus,
    .input-wrap .form-select:focus {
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

    .input-wrap:focus-within .field-icon {
      color: var(--blue-light);
    }

    .toggle-pw {
      pointer-events: all !important;
      cursor: pointer;
    }
    .toggle-pw:hover {
      color: var(--blue-main) !important;
    }

    /* ─── Field Validation State ────────────────────────────── */
    .is-invalid-input {
      border-color: var(--danger) !important;
      background-color: #fff9f9 !important;
    }
    .is-valid-input {
      border-color: var(--success) !important;
    }

    .field-hint {
      display: block;
      font-size: 0.75rem;
      color: var(--danger);
      margin-top: 4px;
      min-height: 16px;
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
    .btn-register {
      width: 100%;
      padding: 13px 20px;
      background: linear-gradient(135deg, var(--blue-main) 0%, var(--blue-mid) 100%);
      color: #ffffff;
      border: none;
      border-radius: var(--radius-sm);
      font-size: 0.95rem;
      font-weight: 700;
      font-family: 'Inter', sans-serif;
      letter-spacing: 0.3px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      transition: var(--transition);
      box-shadow: 0 4px 16px rgba(30, 63, 174, 0.35);
      margin-top: 10px;
    }

    .btn-register:hover {
      background: linear-gradient(135deg, var(--blue-light) 0%, var(--blue-main) 100%);
      box-shadow: 0 6px 20px rgba(61, 110, 245, 0.45);
      transform: translateY(-1px);
    }

    .btn-register:active {
      transform: translateY(1px);
      box-shadow: 0 2px 8px rgba(30, 63, 174, 0.3);
    }

    .btn-register:disabled {
      opacity: 0.65;
      cursor: not-allowed;
      transform: none;
    }

    .spin {
      animation: spin 0.8s linear infinite;
    }
    @keyframes spin {
      to { transform: rotate(360deg); }
    }

    /* ─── Success Box for Auto Redirect ─────────────────────── */
    .success-actions {
      margin-top: 20px;
      display: flex;
      flex-direction: column;
      gap: 10px;
      align-items: center;
    }

    .btn-goto-login {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      width: 100%;
      padding: 12px 20px;
      background: var(--blue-main);
      color: #fff;
      font-weight: 600;
      border-radius: var(--radius-sm);
      text-decoration: none;
      transition: var(--transition);
    }
    .btn-goto-login:hover {
      background: var(--blue-light);
      color: #fff;
    }

    /* ─── Responsive Breakpoints ────────────────────────────── */
    @media (max-width: 900px) {
      .register-wrapper {
        flex-direction: column;
        width: 100%;
        max-width: 500px;
      }
      .left-panel {
        flex: unset;
        padding: 32px 24px;
      }
      .right-panel {
        padding: 32px 20px;
      }
      .register-card {
        padding: 24px 20px;
      }
    }
  </style>
</head>
<body>

<div class="register-wrapper">

  <!-- ══════════════════════════════════════
       LEFT PANEL
  ══════════════════════════════════════ -->
  <div class="left-panel">
    <!-- Floating bubbles -->
    <div class="bubble bubble-sm b1"><i class="bi bi-shield-lock-fill"></i></div>
    <div class="bubble bubble-sm b2"><i class="bi bi-person-check-fill"></i></div>
    <div class="bubble bubble-sm b3"><i class="bi bi-ticket-detailed-fill"></i></div>
    <div class="bubble bubble-sm b4"><i class="bi bi-headset"></i></div>

    <span class="brand-badge"><i class="bi bi-patch-check"></i> IT Help Desk Portal</span>
    <h1 class="brand-title">Create Account</h1>
    <p class="brand-desc">
      Join the IT Help Desk platform to report technical problems, request equipment, and track resolution in real time.
    </p>

    <ul class="features-list">
      <li>
        <i class="bi bi-check-circle-fill"></i>
        <span>Track ticket status from start to finish</span>
      </li>
      <li>
        <i class="bi bi-check-circle-fill"></i>
        <span>Direct communication with IT specialists</span>
      </li>
      <li>
        <i class="bi bi-check-circle-fill"></i>
        <span>Role-based access: Admin, IT Staff & User</span>
      </li>
    </ul>

    <!-- Inline SVG Graphic -->
    <svg viewBox="0 0 280 140" xmlns="http://www.w3.org/2000/svg" style="max-width: 250px; width: 100%; opacity: 0.85;" aria-label="Account setup graphic">
      <!-- Shield / Security Card -->
      <rect x="70" y="15" width="140" height="110" rx="12" fill="#ffffff" opacity="0.15"/>
      <rect x="80" y="25" width="120" height="90" rx="8" fill="#ffffff" opacity="0.1"/>
      <circle cx="140" cy="55" r="18" fill="#ffffff" opacity="0.3"/>
      <path d="M120 90 C120 78, 160 78, 160 90 Z" fill="#ffffff" opacity="0.3"/>
      <circle cx="185" cy="40" r="12" fill="#2ecc71" opacity="0.75"/>
      <path d="M180 40 L184 44 L191 37" stroke="#ffffff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
    </svg>
  </div>

  <!-- ══════════════════════════════════════
       RIGHT PANEL (REGISTRATION FORM)
  ══════════════════════════════════════ -->
  <div class="right-panel">
    <div class="register-card">
      <h2 class="card-heading">REGISTER</h2>
      <p class="card-subtext">
        Create your user profile to get started.<br/>
        Already have an account? <a href="login.php">Sign in here</a>.
      </p>

      <!-- Alert Messages -->
      <?php if (!empty($error)): ?>
        <div class="alert-custom alert-danger-custom" role="alert" id="errorAlert">
          <i class="bi bi-exclamation-circle-fill fs-6"></i>
          <div><?= htmlspecialchars($error) ?></div>
        </div>
      <?php endif; ?>

      <?php if (!empty($success)): ?>
        <div class="alert-custom alert-success-custom" role="alert" id="successAlert">
          <i class="bi bi-check-circle-fill fs-5" style="color: #27ae60;"></i>
          <div>
            <strong>Registration Successful!</strong>
            <div class="mt-1" style="font-size: 0.85rem; color: #1e8449; line-height: 1.45;">
              <?= htmlspecialchars($success) ?>
            </div>
          </div>
        </div>

        <div class="success-actions">
          <a href="login.php" class="btn-goto-login">
            <i class="bi bi-box-arrow-in-right"></i> Sign In to Your Account
          </a>
          <a href="register.php" class="mt-2 text-decoration-none" style="font-size: 0.83rem; color: var(--blue-main); font-weight: 500;">
            <i class="bi bi-person-plus"></i> Register another account
          </a>
        </div>
      <?php endif; ?>

      <!-- Registration Form (hidden once successfully registered) -->
      <form id="registerForm" method="POST" action="register.php" novalidate style="<?= $registered ? 'display: none;' : '' ?>">

        <!-- Full Name -->
        <div class="form-group-custom">
          <label class="form-label-custom" for="fullName">Full Name</label>
          <div class="input-wrap">
            <input
              type="text"
              class="form-control"
              id="fullName"
              name="full_name"
              placeholder="e.g. Alex Johnson"
              value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
              autocomplete="name"
              required
            />
            <span class="field-icon"><i class="bi bi-person"></i></span>
          </div>
          <span class="field-hint" id="fullNameHint"></span>
        </div>

        <!-- Email Address -->
        <div class="form-group-custom">
          <label class="form-label-custom" for="email">Email Address</label>
          <div class="input-wrap">
            <input
              type="email"
              class="form-control"
              id="email"
              name="email"
              placeholder="e.g. alex@example.com"
              value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
              autocomplete="email"
              required
            />
            <span class="field-icon"><i class="bi bi-envelope"></i></span>
          </div>
          <span class="field-hint" id="emailHint"></span>
        </div>

        <!-- Role Selection -->
        <div class="form-group-custom">
          <label class="form-label-custom" for="role">Assign Role</label>
          <div class="input-wrap">
            <select class="form-select" id="role" name="role" required>
              <option value="" disabled <?= empty($_POST['role']) ? 'selected' : '' ?>>Select Role (Admin, IT Staff, User)</option>
              <option value="user"     <?= (($_POST['role'] ?? 'user') === 'user')     ? 'selected' : '' ?>>User (Standard Employee / Client)</option>
              <option value="it_staff" <?= (($_POST['role'] ?? '') === 'it_staff') ? 'selected' : '' ?>>IT Staff (Support Technician)</option>
              <option value="admin"    <?= (($_POST['role'] ?? '') === 'admin')    ? 'selected' : '' ?>>Admin (System Administrator)</option>
            </select>
            <span class="field-icon"><i class="bi bi-person-badge"></i></span>
          </div>
          <span class="field-hint" id="roleHint"></span>
        </div>

        <!-- Password -->
        <div class="form-group-custom">
          <label class="form-label-custom" for="password">Password</label>
          <div class="input-wrap">
            <input
              type="password"
              class="form-control"
              id="password"
              name="password"
              placeholder="8–12 characters (e.g. Pass@123)"
              autocomplete="new-password"
              required
            />
            <span class="field-icon toggle-pw" id="togglePw" title="Show / Hide Password" tabindex="0" role="button" aria-label="Toggle password visibility">
              <i class="bi bi-lock" id="pwIcon"></i>
            </span>
          </div>
          <!-- Strength Indicator -->
          <div class="strength-wrapper" id="strengthWrapper">
            <div class="strength-bar">
              <div class="strength-fill" id="strengthFill"></div>
            </div>
            <span class="strength-text" id="strengthText"></span>
          </div>
          <span class="field-hint" id="passwordHint"></span>
        </div>

        <!-- Confirm Password -->
        <div class="form-group-custom">
          <label class="form-label-custom" for="confirmPassword">Confirm Password</label>
          <div class="input-wrap">
            <input
              type="password"
              class="form-control"
              id="confirmPassword"
              name="confirm_password"
              placeholder="Re-enter your password"
              autocomplete="new-password"
              required
            />
            <span class="field-icon toggle-pw" id="toggleConfirmPw" title="Show / Hide Password" tabindex="0" role="button" aria-label="Toggle confirm password visibility">
              <i class="bi bi-lock" id="confirmPwIcon"></i>
            </span>
          </div>
          <span class="field-hint" id="confirmPasswordHint"></span>
        </div>

        <!-- Submit Button -->
        <button type="submit" class="btn-register" id="registerBtn">
          <span id="btnText">Register</span>
          <i class="bi bi-arrow-right-short fs-5" id="btnArrow"></i>
          <i class="bi bi-arrow-clockwise spin d-none" id="btnSpinner"></i>
        </button>

      </form>
    </div>
  </div>

</div>

<!-- Bootstrap 5 JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
"use strict";

document.addEventListener('DOMContentLoaded', () => {
  // Elements
  const form            = document.getElementById('registerForm');
  const registerBtn     = document.getElementById('registerBtn');
  const btnText         = document.getElementById('btnText');
  const btnArrow        = document.getElementById('btnArrow');
  const btnSpinner      = document.getElementById('btnSpinner');

  const fullNameInput   = document.getElementById('fullName');
  const emailInput      = document.getElementById('email');
  const roleSelect      = document.getElementById('role');
  const passwordInput   = document.getElementById('password');
  const confirmPwInput  = document.getElementById('confirmPassword');

  const togglePw        = document.getElementById('togglePw');
  const pwIcon          = document.getElementById('pwIcon');
  const toggleConfirmPw = document.getElementById('toggleConfirmPw');
  const confirmPwIcon   = document.getElementById('confirmPwIcon');

  const strengthWrapper = document.getElementById('strengthWrapper');
  const strengthFill    = document.getElementById('strengthFill');
  const strengthText    = document.getElementById('strengthText');

  // Password visibility toggle helpers
  function setupToggle(toggleBtn, inputField, iconField) {
    if (!toggleBtn || !inputField || !iconField) return;

    function toggle() {
      const isHidden = inputField.type === 'password';
      inputField.type = isHidden ? 'text' : 'password';
      iconField.className = isHidden ? 'bi bi-unlock' : 'bi bi-lock';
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

  setupToggle(togglePw, passwordInput, pwIcon);
  setupToggle(toggleConfirmPw, confirmPwInput, confirmPwIcon);

  // Field error helpers
  function setFieldError(input, hintId, message) {
    const hintEl = document.getElementById(hintId);
    if (message) {
      input.classList.add('is-invalid-input');
      input.classList.remove('is-valid-input');
      if (hintEl) hintEl.textContent = message;
    } else {
      input.classList.remove('is-invalid-input');
      input.classList.add('is-valid-input');
      if (hintEl) hintEl.textContent = '';
    }
  }

  function clearFieldError(input, hintId) {
    input.classList.remove('is-invalid-input');
    input.classList.remove('is-valid-input');
    const hintEl = document.getElementById(hintId);
    if (hintEl) hintEl.textContent = '';
  }

  /* Password strength rules — same as login page */
  function validatePassword(val) {
    if (!val)                                          return '';
    if (val.length < 8 || val.length > 12)             return 'Password must be 8–12 characters long.';
    if (!/[A-Z]/.test(val))                            return 'Add at least one uppercase letter (A–Z).';
    if (!/[a-z]/.test(val))                            return 'Add at least one lowercase letter (a–z).';
    if (!/[0-9]/.test(val))                            return 'Add at least one number (0–9).';
    if (!/[\W_]/.test(val))                            return 'Add at least one special character (e.g. @, #, $, !).';
    return null; // valid
  }

  // Real-time password validation & strength meter
  if (passwordInput) {
    passwordInput.addEventListener('input', () => {
      const val = passwordInput.value;
      if (!val) {
        strengthWrapper.style.display = 'none';
        clearFieldError(passwordInput, 'passwordHint');
        return;
      }

      const pwMsg = validatePassword(val);
      if (pwMsg) {
        setFieldError(passwordInput, 'passwordHint', pwMsg);
      } else {
        clearFieldError(passwordInput, 'passwordHint');
        passwordInput.classList.add('is-valid-input');
        const hintEl = document.getElementById('passwordHint');
        if (hintEl) {
          hintEl.textContent = '✓ Password meets all security requirements!';
          hintEl.style.color = '#28a745';
        }
      }

      // Dynamic Strength Meter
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
        strengthText.textContent = 'Weak';
        strengthText.style.color = '#e74c3c';
      } else if (score < 5) {
        strengthFill.style.width = '70%';
        strengthFill.style.backgroundColor = '#f39c12';
        strengthText.textContent = 'Medium password';
        strengthText.style.color = '#f39c12';
      } else {
        strengthFill.style.width = '100%';
        strengthFill.style.backgroundColor = '#2ecc71';
        strengthText.textContent = 'Strong password (all requirements met)';
        strengthText.style.color = '#2ecc71';
      }

      // Check confirm password match dynamically
      if (confirmPwInput.value) {
        checkConfirmPasswordMatch();
      }
    });
  }

  function checkConfirmPasswordMatch() {
    if (!confirmPwInput.value) {
      clearFieldError(confirmPwInput, 'confirmPasswordHint');
      return true;
    }
    if (passwordInput.value !== confirmPwInput.value) {
      setFieldError(confirmPwInput, 'confirmPasswordHint', 'Passwords do not match.');
      return false;
    } else {
      setFieldError(confirmPwInput, 'confirmPasswordHint', '');
      return true;
    }
  }

  if (confirmPwInput) {
    confirmPwInput.addEventListener('input', checkConfirmPasswordMatch);
  }

  // Realtime blur / input handlers
  if (fullNameInput) {
    fullNameInput.addEventListener('blur', () => {
      const val = fullNameInput.value.trim();
      if (!val) {
        setFieldError(fullNameInput, 'fullNameHint', 'Full name is required.');
      } else if (val.length < 2) {
        setFieldError(fullNameInput, 'fullNameHint', 'Full name must be at least 2 characters.');
      } else {
        setFieldError(fullNameInput, 'fullNameHint', '');
      }
    });
  }

  if (emailInput) {
    emailInput.addEventListener('blur', () => {
      const val = emailInput.value.trim();
      const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      if (!val) {
        setFieldError(emailInput, 'emailHint', 'Email address is required.');
      } else if (!emailRegex.test(val)) {
        setFieldError(emailInput, 'emailHint', 'Please enter a valid email address.');
      } else {
        setFieldError(emailInput, 'emailHint', '');
      }
    });
  }

  if (roleSelect) {
    roleSelect.addEventListener('change', () => {
      if (!roleSelect.value) {
        setFieldError(roleSelect, 'roleHint', 'Please select a role.');
      } else {
        setFieldError(roleSelect, 'roleHint', '');
      }
    });
  }

  // Form submission validation
  if (form) {
    form.addEventListener('submit', (e) => {
      let isValid = true;

      // Validate Full Name
      const nameVal = fullNameInput.value.trim();
      if (!nameVal) {
        setFieldError(fullNameInput, 'fullNameHint', 'Full name is required.');
        isValid = false;
      } else if (nameVal.length < 2) {
        setFieldError(fullNameInput, 'fullNameHint', 'Full name must be at least 2 characters.');
        isValid = false;
      } else {
        setFieldError(fullNameInput, 'fullNameHint', '');
      }

      // Validate Email
      const emailVal = emailInput.value.trim();
      const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      if (!emailVal) {
        setFieldError(emailInput, 'emailHint', 'Email address is required.');
        isValid = false;
      } else if (!emailRegex.test(emailVal)) {
        setFieldError(emailInput, 'emailHint', 'Please enter a valid email address.');
        isValid = false;
      } else {
        setFieldError(emailInput, 'emailHint', '');
      }

      // Validate Role
      if (!roleSelect.value) {
        setFieldError(roleSelect, 'roleHint', 'Please select a role.');
        isValid = false;
      } else {
        setFieldError(roleSelect, 'roleHint', '');
      }

      // Validate Password (same rules as login page)
      const pwVal = passwordInput.value;
      if (!pwVal) {
        setFieldError(passwordInput, 'passwordHint', 'Password is required.');
        isValid = false;
      } else {
        const pwMsg = validatePassword(pwVal);
        if (pwMsg) {
          setFieldError(passwordInput, 'passwordHint', pwMsg);
          isValid = false;
        } else {
          setFieldError(passwordInput, 'passwordHint', '');
        }
      }

      // Validate Confirm Password
      const confirmVal = confirmPwInput.value;
      if (!confirmVal) {
        setFieldError(confirmPwInput, 'confirmPasswordHint', 'Please confirm your password.');
        isValid = false;
      } else if (pwVal !== confirmVal) {
        setFieldError(confirmPwInput, 'confirmPasswordHint', 'Passwords do not match.');
        isValid = false;
      } else {
        setFieldError(confirmPwInput, 'confirmPasswordHint', '');
      }

      if (!isValid) {
        e.preventDefault();
        return;
      }

      // Loading UI State
      if (registerBtn) {
        registerBtn.disabled = true;
        if (btnText) btnText.textContent = 'Registering...';
        if (btnArrow) btnArrow.classList.add('d-none');
        if (btnSpinner) btnSpinner.classList.remove('d-none');
      }
    });
  }
});
</script>

</body>
</html>
