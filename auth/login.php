<?php
// login.php — IT Help Desk Login Page
session_start();
require_once __DIR__ . '/../includes/helpers.php';

// Detect JSON / API request (Postman / API clients)
$isJsonBody = is_json_body();
$isApi      = is_api_request();

// Already logged in? Redirect or return JSON.
if (!empty($_SESSION['user_role'])) {
    if ($isApi) {
        send_json([
            'status'  => 'failed',
            'message' => 'Already logged in as ' . $_SESSION['user_role'] . '.'
        ], 200);
    }
    header('Location: ../dashboard/index.php');
    exit;
}

$error   = '';
$success = '';

if (isset($_GET['reset']) && $_GET['reset'] == '1') {
    $success = 'Your password has been reset successfully! Please sign in with your new password.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input         = $isJsonBody ? read_json_input() : $_POST;
    $emailInput    = $input['email'] ?? '';
    $passwordInput = $input['password'] ?? '';
    $roleInput     = $input['role'] ?? '';

    $email    = is_string($emailInput) ? trim($emailInput) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $role     = is_string($roleInput) ? trim($roleInput) : '';
    $httpCode = 400;

    if ($email === '') {
        $error = 'Email is required.';
    } elseif ($password === '') {
        $error = 'Password is required.';
    } elseif ($role === '') {
        $error = 'Please select your role.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (!in_array($role, ['user', 'it_staff', 'engineer', 'admin'], true)) {
        $error = 'Please select a valid role.';
    } else {
        require_once __DIR__ . '/../config/db.php';

        try {
            $stmt = $pdo->prepare(
                "SELECT u.user_id, u.full_name, u.email, u.password, u.role_id, u.status, r.role_name
                 FROM users u
                 JOIN roles r ON r.role_id = u.role_id
                 WHERE u.email = :email
                 LIMIT 1"
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                if (isset($user['status']) && $user['status'] === 'Inactive') {
                    $error = 'Your account has been deactivated by an Administrator. Please contact support.';
                    $httpCode = 403;
                } elseif ($user['role_name'] !== $role) {
                    $error = 'The selected role does not match your account. Please choose the correct role and try again.';
                    $httpCode = 403;
                } else {
                    session_regenerate_id(true);
                    $_SESSION['user_id']    = $user['user_id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['full_name']  = $user['full_name'];
                    $_SESSION['user_role']  = $user['role_name'];
                    $_SESSION['role_id']    = $user['role_id'];

                    if ($isApi) {
                        send_json([
                            'status'  => 'success',
                            'message' => 'Login successful! Welcome back, ' . $user['full_name'] . '.',
                            'user'    => [
                                'user_id'   => (int)$user['user_id'],
                                'full_name' => $user['full_name'],
                                'email'     => $user['email'],
                                'role'      => $user['role_name'],
                                'role_id'   => (int)$user['role_id']
                            ]
                        ], 200);
                    }

                    header('Location: ../dashboard/index.php');
                    exit;
                }
            } else {
                $error = 'Invalid email or password. Please try again.';
                $httpCode = 401;
            }
        } catch (PDOException $e) {
            $error = 'Login failed due to a database error.';
            $httpCode = 500;
        }
    }

    if ($isApi && $error !== '') {
        send_json([
            'status'  => 'failed',
            'message' => $error
        ], $httpCode);
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Login — IT Help Desk</title>
  <meta name="description" content="Login to the IT Help Desk Ticket Support System to manage and track your support tickets." />

  <!-- Bootstrap 5 CSS -->
  <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet" />
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />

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
      font-family: system-ui, -apple-system, "Segoe UI", sans-serif;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #e8edf8;
      overflow: hidden;
    }

    /* ─── Outer wrapper ─────────────────────────────────────── */
    .login-wrapper {
      display: flex;
      width: min(960px, 96vw);
      min-height: 580px;
      border-radius: var(--radius-lg);
      overflow: hidden;
      box-shadow: var(--shadow-card);
      position: relative;
      z-index: 1;
    }

    /* ─── Left Panel ────────────────────────────────────────── */
    .left-panel {
      flex: 0 0 42%;
      background: linear-gradient(155deg, #1e3fae 0%, #1132a4 60%, #0a1f8f 100%);
      padding: 48px 40px 40px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      position: relative;
      overflow: hidden;
      color: var(--white);
    }

    /* decorative circles */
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

    .left-panel .brand-title {
      font-size: 1.55rem;
      font-weight: 800;
      letter-spacing: -0.3px;
      text-align: center;
      margin-bottom: 14px;
      position: relative;
      z-index: 2;
    }

    .left-panel .brand-desc {
      font-size: 0.82rem;
      line-height: 1.6;
      text-align: center;
      opacity: 0.85;
      max-width: 260px;
      position: relative;
      z-index: 2;
    }

    .divider-line {
      display: flex;
      align-items: center;
      gap: 10px;
      margin: 22px 0;
      opacity: 0.4;
      z-index: 2;
      position: relative;
    }
    .divider-line span { width: 40px; height: 2px; background: #fff; border-radius: 2px; }
    .divider-line span:first-child { width: 20px; }
    .divider-line span:last-child  { width: 20px; }

    .illustration-wrap {
      position: relative;
      z-index: 2;
      width: 100%;
      max-width: 290px;
      margin-top: 10px;
    }

    .illustration-wrap img {
      width: 100%;
      filter: drop-shadow(0 10px 24px rgba(0,0,0,0.22));
      animation: float 4s ease-in-out infinite;
    }

    /* floating bubbles on left panel */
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
    .bubble-lg { width: 64px; height: 64px; font-size: 1.25rem; }

    .b1 { top: 18%;  left: 8%;  animation: pulse 3s ease-in-out infinite; }
    .b2 { top: 12%;  right: 12%; animation: pulse 3.5s ease-in-out 0.5s infinite; }
    .b3 { bottom: 28%; left: 6%;  animation: pulse 4s ease-in-out 1s infinite; }
    .b4 { bottom: 18%; right: 10%; animation: pulse 3s ease-in-out 0.2s infinite; }

    @keyframes float {
      0%, 100% { transform: translateY(0);    }
      50%       { transform: translateY(-8px); }
    }
    @keyframes pulse {
      0%, 100% { transform: scale(1);    opacity: 1;    }
      50%       { transform: scale(1.08); opacity: 0.85; }
    }
    @keyframes shake {
      0%, 100% { transform: translateX(0); }
      20% { transform: translateX(-8px); }
      40% { transform: translateX(8px); }
      60% { transform: translateX(-6px); }
      80% { transform: translateX(6px); }
    }

    /* ─── Right Panel ───────────────────────────────────────── */
    .right-panel {
      flex: 1;
      background: #f5f7fc;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 48px 40px;
      position: relative;
      overflow: hidden;
    }

    /* decorative dots grid */
    .right-panel::before {
      content: '';
      position: absolute;
      top: 0; right: 0;
      width: 200px; height: 200px;
      background-image: radial-gradient(circle, #bbc6e8 1.5px, transparent 1.5px);
      background-size: 18px 18px;
      opacity: 0.5;
    }

    /* decorative + signs */
    .deco-plus {
      position: absolute;
      font-size: 1.3rem;
      color: #bbc6e8;
      opacity: 0.7;
      font-weight: 300;
      user-select: none;
    }
    .dp1 { top: 14%;  left: 6%;  }
    .dp2 { top: 10%;  right: 24%; }
    .dp3 { bottom: 20%; left: 12%; }
    .dp4 { bottom: 15%; right: 5%; }

    /* decorative card icons */
    .deco-card {
      position: absolute;
      width: 52px; height: 36px;
      background: #e2e8f8;
      border-radius: 6px;
      opacity: 0.55;
    }
    .deco-card::before {
      content: '';
      position: absolute;
      top: 8px; left: 8px;
      right: 8px; height: 6px;
      background: #c4cde8;
      border-radius: 3px;
    }
    .deco-card::after {
      content: '';
      position: absolute;
      top: 20px; left: 8px;
      width: 60%; height: 5px;
      background: #c4cde8;
      border-radius: 3px;
    }
    .dc1 { top: 8%;   left: 4%;  }
    .dc2 { top: 38%;  left: 2%;  }
    .dc3 { bottom: 30%; left: 4%; }
    .dc4 { top: 10%;  right: 4%; }
    .dc5 { bottom: 12%; right: 4%; }

    /* ─── Login Card ────────────────────────────────────────── */
    .login-card {
      background: var(--white);
      border-radius: var(--radius-lg);
      padding: 44px 40px;
      width: 100%;
      max-width: 400px;
      box-shadow: 0 8px 40px rgba(26,43,140,0.10);
      position: relative;
      z-index: 2;
      animation: slideUp 0.5s ease both;
    }

    @keyframes slideUp {
      from { opacity: 0; transform: translateY(24px); }
      to   { opacity: 1; transform: translateY(0);    }
    }

    .card-heading {
      font-size: 1.65rem;
      font-weight: 800;
      color: var(--text-dark);
      margin-bottom: 8px;
      letter-spacing: -0.5px;
    }

    .card-subtext {
      font-size: 0.82rem;
      color: var(--text-muted);
      margin-bottom: 28px;
      line-height: 1.5;
    }

    .card-subtext a {
      color: var(--blue-main);
      font-weight: 600;
      text-decoration: underline;
      text-underline-offset: 2px;
    }
    .card-subtext a:hover { color: var(--blue-light); }

    /* ─── Alerts ────────────────────────────────────────────── */
    .alert-custom {
      border-radius: var(--radius-sm);
      padding: 10px 14px;
      font-size: 0.82rem;
      font-weight: 500;
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 8px;
      border: none;
    }
    .alert-danger-custom  { background: #ffeef0; color: #c0392b; }
    .alert-success-custom { background: #eafaf1; color: #1e8449; }

    /* ─── Input Groups ──────────────────────────────────────── */
    .input-group-custom {
      position: relative;
      margin-bottom: 16px;
    }

    .input-group-custom .form-control,
    .input-group-custom .form-select {
      background: var(--input-bg);
      border: 1.5px solid var(--border);
      border-radius: var(--radius-sm);
      padding: 13px 44px 13px 18px;
      font-size: 0.875rem;
      color: var(--text-dark);
      font-family: inherit;
      transition: var(--transition);
      width: 100%;
      outline: none;
      appearance: none;
      -webkit-appearance: none;
    }

    .input-group-custom .form-select {
      background-image: none; /* remove default arrow */
      cursor: pointer;
    }

    .input-group-custom .form-control.is-invalid,
    .input-group-custom .form-select.is-invalid:not([multiple]):not([size]) {
      background-image: none;
    }

    .input-group-custom .form-control::placeholder { color: var(--text-muted); }

    .input-group-custom .form-control:focus,
    .input-group-custom .form-select:focus {
      border-color: var(--blue-light);
      background: #fff;
      box-shadow: 0 0 0 4px rgba(61, 110, 245, 0.10);
    }

    .input-group-custom .field-icon {
      position: absolute;
      right: 14px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-muted);
      font-size: 1rem;
      pointer-events: none;
      transition: var(--transition);
    }

    .input-group-custom:focus-within .field-icon { color: var(--blue-light); }

    /* toggle password icon — make it clickable */
    .input-group-custom button.field-icon.toggle-pw {
      pointer-events: auto;
      cursor: pointer;
      z-index: 5;
      border: 0;
      padding: 0;
      background: transparent;
    }
    .input-group-custom button.field-icon.toggle-pw:hover,
    .input-group-custom button.field-icon.toggle-pw:focus-visible {
      color: var(--blue-light);
    }

    /* Role select custom arrow */
    .select-wrapper { position: relative; }
    .select-wrapper .field-icon { pointer-events: none; }

    /* ─── Remember / Forgot ─────────────────────────────────── */
    .extras-row {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 24px;
      margin-top: 4px;
    }

    .remember-label {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 0.82rem;
      color: var(--text-dark);
      cursor: pointer;
      user-select: none;
    }

    .remember-label input[type="checkbox"] {
      width: 17px; height: 17px;
      accent-color: var(--blue-main);
      cursor: pointer;
    }

    .forgot-link {
      font-size: 0.82rem;
      color: var(--blue-main);
      font-weight: 600;
      text-decoration: none;
      transition: var(--transition);
    }
    .forgot-link:hover { color: var(--blue-light); text-decoration: underline; }

    /* ─── Login Button ──────────────────────────────────────── */
    .btn-login {
      width: 100%;
      padding: 14px 20px;
      background: linear-gradient(135deg, var(--blue-main) 0%, var(--blue-mid) 100%);
      color: #fff;
      border: none;
      border-radius: var(--radius-sm);
      font-size: 0.95rem;
      font-weight: 700;
      font-family: inherit;
      letter-spacing: 0.3px;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: var(--transition);
      box-shadow: 0 6px 20px rgba(30, 63, 174, 0.35);
      position: relative;
      overflow: hidden;
    }

    .btn-login::before {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(135deg, var(--blue-mid) 0%, var(--blue-light) 100%);
      opacity: 0;
      transition: var(--transition);
    }

    .btn-login:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(30,63,174,0.40); }
    .btn-login:hover::before { opacity: 1; }
    .btn-login:active { transform: translateY(0); }

    .btn-login span, .btn-login i { position: relative; z-index: 1; }



    /* ─── Loading spinner inside button ─────────────────────── */
    .btn-login .spinner-border { width: 1rem; height: 1rem; }

    .shake { animation: shake 0.4s ease; }

    /* ─── Responsive ────────────────────────────────────────── */
    @media (max-width: 768px) {
      body { align-items: flex-start; background: var(--white); }
      .login-wrapper { flex-direction: column; min-height: 100vh; border-radius: 0; box-shadow: none; width: 100%; }
      .left-panel {
        flex: 0 0 auto;
        padding: 36px 30px 30px;
        min-height: 260px;
        border-radius: 0;
      }
      .illustration-wrap { max-width: 200px; }
      .right-panel { padding: 36px 24px; background: #fff; }
      .login-card { padding: 0; box-shadow: none; max-width: 100%; }
      .deco-card, .deco-plus, .right-panel::before { display: none; }
    }

    @media (max-width: 400px) {
      .left-panel { padding: 28px 20px; }
      .login-card { padding: 0; }
    }
  </style>
</head>
<body>

<div class="login-wrapper">

  <!-- ══════════════════════════════════════
       LEFT PANEL
  ══════════════════════════════════════ -->
  <div class="left-panel">
    <!-- Floating bubbles -->
    <div class="bubble bubble-sm b3" aria-hidden="true">@</div>
    <div class="bubble bubble-sm b4" aria-hidden="true">...</div>

    <div class="mb-3 text-center">
      <div class="d-inline-flex align-items-center justify-content-center bg-white px-3 py-2 rounded-3 shadow-sm">
        <img src="../assets/img/logo.png" alt="IT Help Desk" style="max-height: 36px; width: auto; display: block;" />
      </div>
    </div>

    <h1 class="brand-title">Ticket Support System</h1>
    <p class="brand-desc">
      An IT Help Desk ticketing system helps you convert customer
      issues into tickets, compiles and organises them in one place
      so no complaint goes unnoticed.
    </p>

    <div class="divider-line">
      <span></span><span style="width:10px;height:10px;background:#fff;border-radius:50%;display:inline-block;"></span><span></span>
    </div>

    <div class="illustration-wrap">
      <!-- Inline SVG illustration (no external dependency) -->
      <svg viewBox="0 0 320 240" xmlns="http://www.w3.org/2000/svg" fill="none" aria-label="IT support agent illustration">
        <!-- Desk -->
        <rect x="30" y="165" width="260" height="10" rx="4" fill="#ffffff" opacity="0.25"/>
        <rect x="60" y="175" width="10" height="50" rx="4" fill="#ffffff" opacity="0.18"/>
        <rect x="250" y="175" width="10" height="50" rx="4" fill="#ffffff" opacity="0.18"/>

        <!-- Monitor -->
        <rect x="130" y="110" width="100" height="56" rx="6" fill="#ffffff" opacity="0.22"/>
        <rect x="134" y="114" width="92" height="44" rx="4" fill="#1a2b8c" opacity="0.5"/>
        <!-- screen glare -->
        <line x1="138" y1="118" x2="152" y2="132" stroke="#fff" stroke-width="1.5" opacity="0.3"/>
        <!-- monitor stand -->
        <rect x="174" y="166" width="12" height="8" rx="2" fill="#fff" opacity="0.2"/>
        <rect x="168" y="173" width="24" height="4" rx="2" fill="#fff" opacity="0.15"/>

        <!-- Keyboard -->
        <rect x="130" y="168" width="80" height="8" rx="3" fill="#ffffff" opacity="0.15"/>

        <!-- Chair back -->
        <rect x="92" y="100" width="30" height="66" rx="8" fill="#ffffff" opacity="0.20"/>
        <!-- Chair seat -->
        <rect x="86" y="160" width="42" height="12" rx="6" fill="#ffffff" opacity="0.15"/>
        <!-- Chair leg -->
        <line x1="107" y1="172" x2="107" y2="200" stroke="#fff" stroke-width="4" stroke-linecap="round" opacity="0.2"/>
        <line x1="107" y1="200" x2="88"  y2="212" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity="0.2"/>
        <line x1="107" y1="200" x2="126" y2="212" stroke="#fff" stroke-width="3" stroke-linecap="round" opacity="0.2"/>

        <!-- Person body -->
        <rect x="98" y="128" width="28" height="40" rx="8" fill="#ffffff" opacity="0.30"/>
        <!-- Person head -->
        <circle cx="112" cy="115" r="14" fill="#ffffff" opacity="0.35"/>
        <!-- Headset arc -->
        <path d="M100 112 Q112 96 124 112" stroke="#3d6ef5" stroke-width="3" fill="none" opacity="0.8"/>
        <circle cx="100" cy="113" r="4" fill="#3d6ef5" opacity="0.8"/>
        <circle cx="124" cy="113" r="4" fill="#3d6ef5" opacity="0.8"/>
        <!-- mic boom -->
        <path d="M100 117 Q94 122 96 126" stroke="#3d6ef5" stroke-width="2" fill="none" opacity="0.8"/>
        <circle cx="96" cy="127" r="2.5" fill="#3d6ef5" opacity="0.9"/>

        <!-- Person arms -->
        <path d="M100 142 Q82 150 88 165" stroke="#fff" stroke-width="7" stroke-linecap="round" opacity="0.28" fill="none"/>
        <path d="M126 142 Q138 150 134 162" stroke="#fff" stroke-width="7" stroke-linecap="round" opacity="0.28" fill="none"/>

        <!-- Floating chat bubble 1 (question) -->
        <rect x="28" y="68" width="42" height="30" rx="8" fill="#ffffff" opacity="0.22"/>
        <text x="49" y="88" text-anchor="middle" font-size="14" fill="#fff" opacity="0.9" font-weight="700">?</text>
        <polygon points="38,98 28,104 48,98" fill="#ffffff" opacity="0.22"/>

        <!-- Floating gear bubble -->
        <rect x="238" y="55" width="42" height="30" rx="8" fill="#ffffff" opacity="0.20"/>
        <text x="259" y="75" text-anchor="middle" font-size="13" fill="#fff" opacity="0.85">⚙</text>
        <polygon points="252,85 262,85 257,92" fill="#ffffff" opacity="0.20"/>

        <!-- Floating dots bubble (typing) -->
        <rect x="58" y="32" width="52" height="26" rx="8" fill="#ffffff" opacity="0.18"/>
        <circle cx="72"  cy="45" r="3" fill="#fff" opacity="0.9"/>
        <circle cx="84"  cy="45" r="3" fill="#fff" opacity="0.9"/>
        <circle cx="96"  cy="45" r="3" fill="#fff" opacity="0.9"/>
        <polygon points="68,58 80,58 68,66" fill="#ffffff" opacity="0.18"/>

        <!-- 24/7 bubble -->
        <rect x="220" y="90" width="50" height="28" rx="8" fill="#ffffff" opacity="0.20"/>
        <text x="245" y="109" text-anchor="middle" font-size="10" fill="#fff" font-weight="800" opacity="0.95">24/7</text>
        <polygon points="230,118 242,118 236,125" fill="#ffffff" opacity="0.20"/>

        <!-- Plant on desk -->
        <rect x="282" y="152" width="14" height="16" rx="3" fill="#ffffff" opacity="0.15"/>
        <ellipse cx="289" cy="146" rx="10" ry="12" fill="#2ecc71" opacity="0.45"/>
        <ellipse cx="282" cy="150" rx="7"  ry="8"  fill="#27ae60" opacity="0.35"/>

        <!-- Coffee cup -->
        <rect x="52" y="155" width="16" height="14" rx="3" fill="#ffffff" opacity="0.20"/>
        <path d="M68 161 Q76 161 76 166 Q76 171 68 171" stroke="#fff" stroke-width="2" fill="none" opacity="0.20"/>
        <rect x="54" y="152" width="12" height="4" rx="2" fill="#ffffff" opacity="0.15"/>
      </svg>
    </div>
  </div>

  <!-- ══════════════════════════════════════
       RIGHT PANEL
  ══════════════════════════════════════ -->
  <div class="right-panel">
    <!-- Decorative elements -->
    <span class="deco-plus dp1">+</span>
    <span class="deco-plus dp2">+</span>
    <span class="deco-plus dp3">+</span>
    <span class="deco-plus dp4">+</span>
    <div class="deco-card dc1"></div>
    <div class="deco-card dc2"></div>
    <div class="deco-card dc3"></div>
    <div class="deco-card dc4"></div>
    <div class="deco-card dc5"></div>

    <!-- ── Login Card ── -->
    <div class="login-card">
      <h2 class="card-heading">WELCOME  BACK</h2>
      <p class="card-subtext">
        Login to your IT Help Desk account to manage tickets.<br/>
        New user? <a href="register.php">Create an account</a>.
      </p>

      <!-- PHP alerts -->
      <?php if ($error): ?>
        <div class="alert-custom alert-danger-custom" role="alert" id="errorAlert">
          <span aria-hidden="true">!</span>
          <?= htmlspecialchars($error) ?>
        </div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="alert-custom alert-success-custom" role="alert" id="successAlert">
          <span aria-hidden="true">+</span>
          <?= htmlspecialchars($success) ?>
        </div>
      <?php endif; ?>

      <!-- Login Form -->
      <form id="loginForm" method="POST" action="login.php" novalidate>

        <!-- Email -->
        <div class="input-group-custom">
          <input
            type="email"
            class="form-control"
            id="email"
            name="email"
            placeholder="Email Address"
            value="<?= htmlspecialchars(is_string($_POST['email'] ?? null) ? $_POST['email'] : '', ENT_QUOTES, 'UTF-8') ?>"
            autocomplete="email"
            aria-describedby="emailError"
            required
          />
          <span class="field-icon" aria-hidden="true"><i class="bi bi-envelope"></i></span>
          <div class="invalid-feedback" id="emailError"></div>
        </div>

        <!-- Password -->
        <div class="input-group-custom">
          <input
            type="password"
            class="form-control"
            id="password"
            name="password"
            placeholder="Password"
            autocomplete="current-password"
            aria-describedby="passwordError"
            required
          />
          <button type="button" class="field-icon toggle-pw" id="togglePw" aria-label="Show password" aria-pressed="false">
            <i class="bi bi-lock" id="pwIcon" aria-hidden="true"></i>
          </button>
          <div class="invalid-feedback" id="passwordError"></div>
        </div>

        <!-- Role -->
        <div class="input-group-custom select-wrapper">
          <select class="form-select" id="role" name="role" required>
            <option value="" disabled <?= empty($_POST['role']) ? 'selected' : '' ?>>Select Your Role</option>
            <option value="user"     <?= (($_POST['role'] ?? '') === 'user')     ? 'selected' : '' ?>>User</option>
            <option value="it_staff" <?= (($_POST['role'] ?? '') === 'it_staff') ? 'selected' : '' ?>>IT Staff</option>
            <option value="engineer" <?= (($_POST['role'] ?? '') === 'engineer') ? 'selected' : '' ?>>Engineer</option>
            <option value="admin"    <?= (($_POST['role'] ?? '') === 'admin')    ? 'selected' : '' ?>>Admin</option>
          </select>
          <span class="field-icon" aria-hidden="true"><i class="bi bi-person-vcard"></i></span>
          <div class="invalid-feedback" id="roleError"></div>
        </div>

        <!-- Remember Me & Forgot Password -->
        <div class="extras-row">
          <label class="remember-label" for="rememberMe">
            <input type="checkbox" id="rememberMe" name="remember_me" <?= isset($_POST['remember_me']) ? 'checked' : '' ?> />
            Remember Me
          </label>
          <a href="forgot_password.php" class="forgot-link">Forgot Password</a>
        </div>

        <!-- Submit -->
        <button type="submit" class="btn-login" id="loginBtn">
          <span id="btnText">Sign in</span>
          <span class="spinner-border spinner-border-sm d-none" id="btnSpinner" aria-hidden="true"></span>
        </button>

      </form>
    </div><!-- /.login-card -->
  </div><!-- /.right-panel -->

</div><!-- /.login-wrapper -->

<!-- Bootstrap 5 JS -->
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/validation.js"></script>

<script>
  "use strict";

  /* ── Toggle password visibility ─────────────────────────── */
  const togglePw = document.getElementById('togglePw');
  const pwInput  = document.getElementById('password');
  const pwIcon   = document.getElementById('pwIcon');

  function togglePassword() {
    const isHidden = pwInput.type === 'password';
    pwInput.type   = isHidden ? 'text' : 'password';
    pwIcon.classList.toggle('bi-lock', !isHidden);
    pwIcon.classList.toggle('bi-unlock', isHidden);
    togglePw.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    togglePw.setAttribute('aria-pressed', String(isHidden));
  }

  togglePw.addEventListener('click', togglePassword);

  /* ── Client-side validation ─────────────────────────────── */
  const loginForm = document.getElementById('loginForm');
  const loginBtn  = document.getElementById('loginBtn');
  const btnText   = document.getElementById('btnText');
  const btnSpinner = document.getElementById('btnSpinner');

  const emailInput = document.getElementById('email');
  const roleSelect = document.getElementById('role');

  function setError(inputEl, errorId, message) {
    inputEl.classList.add('is-invalid');
    inputEl.setAttribute('aria-invalid', 'true');
    const el = document.getElementById(errorId);
    if (el) {
      el.textContent = message;
      el.classList.add('d-block');
    }
  }

  function clearError(inputEl, errorId) {
    inputEl.classList.remove('is-invalid');
    inputEl.removeAttribute('aria-invalid');
    const el = document.getElementById(errorId);
    if (el) {
      el.textContent = '';
      el.classList.remove('d-block');
    }
  }

  /* Real-time feedback */
  emailInput.addEventListener('input', () => {
    if (emailInput.value && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value)) {
      setError(emailInput, 'emailError', 'Please enter a valid email address.');
    } else {
      clearError(emailInput, 'emailError');
    }
  });

  pwInput.addEventListener('input', () => {
    const msg = validatePasswordRules(pwInput.value);
    if (msg) {
      setError(pwInput, 'passwordError', msg);
    } else {
      clearError(pwInput, 'passwordError');
    }
  });

  roleSelect.addEventListener('change', () => clearError(roleSelect, 'roleError'));

  /* Form submit */
  loginForm.addEventListener('submit', function (e) {
    let valid = true;

    if (!emailInput.value.trim()) {
      setError(emailInput, 'emailError', 'Email is required.');
      valid = false;
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value.trim())) {
      setError(emailInput, 'emailError', 'Please enter a valid email address.');
      valid = false;
    } else {
      clearError(emailInput, 'emailError');
    }

    if (!pwInput.value) {
      setError(pwInput, 'passwordError', 'Password is required.');
      valid = false;
    } else {
      const pwMsg = validatePasswordRules(pwInput.value);
      if (pwMsg) {
        setError(pwInput, 'passwordError', pwMsg);
        valid = false;
      } else {
        clearError(pwInput, 'passwordError');
      }
    }

    if (!roleSelect.value) {
      setError(roleSelect, 'roleError', 'Please select your role.');
      valid = false;
    } else {
      clearError(roleSelect, 'roleError');
    }

    if (!valid) {
      e.preventDefault();
      /* Shake animation on card */
      const card = document.querySelector('.login-card');
      card.classList.remove('shake');
      void card.offsetWidth;
      card.classList.add('shake');
      return;
    }

    /* Show loading state */
    loginBtn.disabled = true;
    loginBtn.setAttribute('aria-busy', 'true');
    btnText.textContent = 'Signing in…';
    btnSpinner.classList.remove('d-none');
  });

  /* Auto-dismiss PHP error alert after 6 s */
  const errAlert = document.getElementById('errorAlert');
  if (errAlert) {
    setTimeout(() => {
      errAlert.style.transition = 'opacity 0.5s';
      errAlert.style.opacity    = '0';
      setTimeout(() => errAlert.remove(), 500);
    }, 6000);
  }
</script>
</body>
</html>

