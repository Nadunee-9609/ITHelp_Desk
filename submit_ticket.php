<?php
// submit_ticket.php — IT Help Desk Submit a Ticket Page
session_start();

// Ensure user is logged in
if (empty($_SESSION['user_id']) || empty($_SESSION['user_role'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

$userId   = (int)$_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? 'User';
$email    = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'user';

$alertSuccess = '';
$alertError   = '';

// ─────────────────────────────────────────────────────────────
// Fetch Categories for Dropdown
// ─────────────────────────────────────────────────────────────
$categories = [];
try {
    $catStmt = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_name ASC");
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {
    $categories = [
        ['category_id' => 1, 'category_name' => 'Application'],
        ['category_id' => 2, 'category_name' => 'Network'],
        ['category_id' => 3, 'category_name' => 'Defect/Bug'],
        ['category_id' => 4, 'category_name' => 'Hardware'],
    ];
}

// ─────────────────────────────────────────────────────────────
// Fetch Assignees (IT Staff / Admins)
// ─────────────────────────────────────────────────────────────
$assignees = [];
try {
    $assigneeStmt = $pdo->query(
        "SELECT user_id, full_name, email FROM users WHERE role_id IN (1, 2) ORDER BY full_name ASC"
    );
    $assignees = $assigneeStmt->fetchAll();
} catch (PDOException $e) {
    $assignees = [];
}

// ─────────────────────────────────────────────────────────────
// Handle Form Submission
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $callerName  = trim($_POST['caller'] ?? $fullName);
    $categoryId  = (int)($_POST['category_id'] ?? 0);
    $state       = trim($_POST['state'] ?? 'Open');
    $priority    = trim($_POST['priority'] ?? '');
    $assignedTo  = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
    $description = trim($_POST['description'] ?? '');

    // Default subject / title extracted from description or category
    $subject = '';
    if (!empty($description)) {
        // Take first line or up to 60 chars as subject
        $firstLine = strtok($description, "\r\n");
        $subject = mb_substr($firstLine, 0, 80);
    } else {
        $subject = 'Support Request from ' . $callerName;
    }

    // Validation
    $validPriorities = ['Low', 'Medium', 'High'];
    $validStates     = ['Open', 'Assigned', 'In Progress', 'Resolved', 'Closed'];

    if (!in_array($priority, $validPriorities)) {
        $alertError = 'Please select a valid Priority level.';
    } elseif ($categoryId <= 0) {
        $alertError = 'Please select a valid Category.';
    } elseif (!in_array($state, $validStates)) {
        $state = 'Open';
    } elseif (empty($description)) {
        $alertError = 'Please provide a description of the issue.';
    } else {
        // Handle optional file upload
        $attachmentFilename = null;
        if (!empty($_FILES['attachment']['name'])) {
            $uploadDir = __DIR__ . '/uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $origName = basename($_FILES['attachment']['name']);
            $fileExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $newFileName = time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileExt;
            $targetPath = $uploadDir . $newFileName;

            if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetPath)) {
                $attachmentFilename = $newFileName;
            }
        }

        try {
            $insertSql = "INSERT INTO tickets 
                (subject, description, priority, status, created_date, user_id, category_id, staff_id, attachment)
                VALUES (:subject, :description, :priority, :status, NOW(), :user_id, :category_id, :staff_id, :attachment)";
            
            $insertStmt = $pdo->prepare($insertSql);
            $insertStmt->execute([
                ':subject'     => $subject,
                ':description' => $description,
                ':priority'    => $priority,
                ':status'      => $state,
                ':user_id'     => $userId,
                ':category_id' => $categoryId,
                ':staff_id'    => $assignedTo,
                ':attachment'  => $attachmentFilename
            ]);

            // Redirect back to dashboard with success query parameter
            header('Location: dashboard.php?created=1');
            exit;
        } catch (PDOException $e) {
            $alertError = 'Failed to submit ticket: ' . $e->getMessage();
        }
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Submit a Ticket — IT Help Desk</title>
  <meta name="description" content="Submit a new IT Help Desk support ticket." />

  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />
  <!-- Google Font: Inter -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

  <style>
    :root {
      --navy-sidebar:   #123c9b;
      --navy-sidebar-dark: #0d2f7d;
      --navy-topbar:    #1c439c;
      --bg-canvas:      #f0f3fa;
      --card-bg:        #ffffff;
      --text-dark:      #111827;
      --text-muted:     #6b7280;
      --border-color:   #d1d5db;
      --btn-blue:       #2563eb;
      --btn-blue-hover: #1d4ed8;
      --sidebar-width:  250px;
      --topbar-height:  70px;
    }

    *, *::before, *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    body {
      font-family: 'Inter', sans-serif;
      background-color: var(--bg-canvas);
      color: var(--text-dark);
      min-height: 100vh;
      display: flex;
    }

    /* ══════════════════════════════════════════
       SIDEBAR
    ══════════════════════════════════════════ */
    .sidebar {
      width: var(--sidebar-width);
      min-width: var(--sidebar-width);
      background: linear-gradient(180deg, #1843a8 0%, #0f3080 100%);
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      position: fixed;
      top: 0;
      bottom: 0;
      left: 0;
      z-index: 1000;
    }

    .sidebar-logo-container {
      padding: 24px 22px 28px;
    }

    .sidebar-logo-card {
      background: #ffffff;
      border-radius: 8px;
      padding: 10px 14px;
      display: flex;
      align-items: center;
      gap: 10px;
      box-shadow: 0 4px 14px rgba(0, 0, 0, 0.12);
      text-decoration: none;
    }

    .sidebar-logo-icon {
      width: 38px;
      height: 38px;
      border-radius: 6px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #fff;
    }

    .sidebar-logo-text {
      display: flex;
      align-items: baseline;
      font-weight: 800;
      font-size: 1.15rem;
      letter-spacing: -0.3px;
    }

    .sidebar-logo-text .it-part {
      color: #1a365d;
      font-weight: 900;
    }

    .sidebar-logo-text .help-part {
      color: #ea580c;
      font-weight: 600;
      margin-left: 3px;
    }

    .sidebar-logo-text .desk-part {
      color: #2b6cb0;
      font-weight: 600;
      margin-left: 2px;
    }

    .sidebar-nav {
      list-style: none;
      padding: 0 16px;
      margin: 0;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .nav-link-custom {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 12px 18px;
      border-radius: 8px;
      color: #d1dcfa;
      font-size: 0.93rem;
      font-weight: 500;
      text-decoration: none;
      transition: all 0.2s ease;
    }

    .nav-link-custom i {
      font-size: 1.15rem;
      width: 20px;
      text-align: center;
    }

    .nav-link-custom:hover {
      background: rgba(255, 255, 255, 0.12);
      color: #ffffff;
    }

    /* Active State (Tickets selected) */
    .nav-link-custom.active {
      background: #ffffff;
      color: #1e40af;
      font-weight: 700;
      box-shadow: 0 3px 10px rgba(0, 0, 0, 0.10);
    }

    .nav-link-custom.active i {
      color: #1e40af;
    }

    .sidebar-footer {
      padding: 16px;
    }

    /* ══════════════════════════════════════════
       MAIN CONTENT WRAPPER
    ══════════════════════════════════════════ */
    .main-wrapper {
      margin-left: var(--sidebar-width);
      flex: 1;
      display: flex;
      flex-direction: column;
      min-height: 100vh;
      width: calc(100% - var(--sidebar-width));
    }

    /* ══════════════════════════════════════════
       TOPBAR
    ══════════════════════════════════════════ */
    .topbar {
      height: var(--topbar-height);
      background: #1c439c;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 0 36px;
      color: #ffffff;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
      position: sticky;
      top: 0;
      z-index: 999;
    }

    .topbar-search-wrap {
      position: relative;
      width: 320px;
      max-width: 100%;
    }

    .topbar-search-input {
      width: 100%;
      background: rgba(255, 255, 255, 0.15);
      border: 1px solid rgba(255, 255, 255, 0.25);
      border-radius: 6px;
      padding: 8px 14px 8px 36px;
      font-size: 0.88rem;
      color: #ffffff;
      outline: none;
      transition: all 0.2s ease;
    }

    .topbar-search-input::placeholder {
      color: rgba(255, 255, 255, 0.65);
    }

    .topbar-search-icon {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: rgba(255, 255, 255, 0.75);
      font-size: 0.9rem;
      pointer-events: none;
    }

    .topbar-actions {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .topbar-btn {
      width: 38px;
      height: 38px;
      border-radius: 6px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.22);
      color: #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      font-size: 1rem;
      transition: all 0.2s ease;
      text-decoration: none;
    }

    .topbar-btn:hover {
      background: rgba(255, 255, 255, 0.25);
      color: #ffffff;
    }

    /* ══════════════════════════════════════════
       PAGE BODY
    ══════════════════════════════════════════ */
    .page-content {
      padding: 32px 36px 48px;
      flex: 1;
    }

    .page-title {
      font-size: 1.65rem;
      font-weight: 800;
      color: #111827;
      margin-bottom: 4px;
      letter-spacing: -0.4px;
    }

    .page-subtitle {
      font-size: 0.88rem;
      color: #64748b;
      margin-bottom: 24px;
    }

    /* ══════════════════════════════════════════
       WHITE SUBMIT CARD (Matches screenshot exactly)
    ══════════════════════════════════════════ */
    .submit-card {
      background: #ffffff;
      border-radius: 14px;
      border: 1px solid #e5eaf2;
      box-shadow: 0 2px 14px rgba(18, 60, 155, 0.04);
      padding: 36px 38px 40px;
    }

    /* Form Fields Styling */
    .form-group-label {
      font-size: 0.86rem;
      font-weight: 700;
      color: #111827;
      margin-bottom: 8px;
      display: block;
    }

    .form-control-custom,
    .form-select-custom {
      width: 100%;
      background: #ffffff;
      border: 1px solid #d1d5db;
      border-radius: 7px;
      padding: 10px 14px;
      font-size: 0.88rem;
      color: #374151;
      font-family: 'Inter', sans-serif;
      transition: all 0.2s ease;
      outline: none;
    }

    .form-control-custom::placeholder {
      color: #9ca3af;
      font-size: 0.88rem;
    }

    .form-control-custom:focus,
    .form-select-custom:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    .form-select-custom {
      appearance: none;
      -webkit-appearance: none;
      background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
      background-repeat: no-repeat;
      background-position: right 14px center;
      background-size: 13px 10px;
      cursor: pointer;
      color: #6b7280;
    }

    .form-select-custom option {
      color: #111827;
    }

    /* Large Description Textarea */
    .textarea-custom {
      width: 100%;
      background: #ffffff;
      border: 1px solid #d1d5db;
      border-radius: 7px;
      padding: 14px 16px;
      font-size: 0.88rem;
      color: #374151;
      font-family: 'Inter', sans-serif;
      min-height: 180px;
      resize: vertical;
      outline: none;
      transition: all 0.2s ease;
    }

    .textarea-custom::placeholder {
      color: #9ca3af;
      font-size: 0.88rem;
    }

    .textarea-custom:focus {
      border-color: #2563eb;
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
    }

    /* Attachment Box (Matches Screenshot) */
    .attachment-box {
      border: 1px solid #d1d5db;
      border-radius: 7px;
      padding: 10px 14px;
      background: #ffffff;
      display: flex;
      align-items: center;
      gap: 10px;
      cursor: pointer;
      transition: all 0.2s ease;
      position: relative;
    }

    .attachment-box:hover {
      border-color: #9ca3af;
      background: #f9fafb;
    }

    .attachment-box i {
      color: #6b7280;
      font-size: 1.1rem;
    }

    .attachment-text {
      color: #9ca3af;
      font-size: 0.88rem;
      flex: 1;
    }

    .attachment-file-input {
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      opacity: 0;
      cursor: pointer;
    }

    /* Buttons Row (Cancel & Submit Ticket aligned to right) */
    .form-actions-row {
      display: flex;
      align-items: center;
      justify-content: flex-end;
      gap: 14px;
      margin-top: 28px;
    }

    .btn-cancel {
      background: #ffffff;
      border: 1px solid #d1d5db;
      color: #374151;
      font-size: 0.9rem;
      font-weight: 500;
      padding: 10px 24px;
      border-radius: 6px;
      text-decoration: none;
      transition: all 0.2s ease;
      cursor: pointer;
    }

    .btn-cancel:hover {
      background: #f3f4f6;
      color: #111827;
    }

    .btn-submit-ticket {
      background: #2563eb;
      border: 1px solid #2563eb;
      color: #ffffff;
      font-size: 0.9rem;
      font-weight: 600;
      padding: 10px 26px;
      border-radius: 6px;
      cursor: pointer;
      transition: all 0.2s ease;
      box-shadow: 0 4px 14px rgba(37, 99, 235, 0.25);
    }

    .btn-submit-ticket:hover {
      background: #1d4ed8;
      border-color: #1d4ed8;
      box-shadow: 0 6px 18px rgba(37, 99, 235, 0.35);
      color: #ffffff;
    }

    @media (max-width: 992px) {
      .sidebar { transform: translateX(-100%); }
      .main-wrapper { margin-left: 0; width: 100%; }
    }

    @media (max-width: 576px) {
      .page-content { padding: 20px 16px; }
      .submit-card { padding: 20px 16px; }
      .topbar { padding: 0 16px; }
    }
  </style>
</head>
<body>

  <!-- ══════════════════════════════════════════
       SIDEBAR
  ══════════════════════════════════════════ -->
  <aside class="sidebar">
    <!-- Brand / Logo Card -->
    <div class="sidebar-logo-container">
      <a href="dashboard.php" class="sidebar-logo-card">
        <div class="sidebar-logo-icon">
          <svg width="28" height="28" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
            <rect width="32" height="32" rx="6" fill="#f8fafc"/>
            <path d="M7 8h6v16H7V8z" fill="#ea580c"/>
            <path d="M15 8h10v4h-3v12h-4V12h-3V8z" fill="#1e3a8a"/>
          </svg>
        </div>
        <div class="sidebar-logo-text">
          <span class="it-part">IT</span>
          <span class="help-part">help</span>
          <span class="desk-part">desk</span>
        </div>
      </a>
    </div>

    <!-- Navigation Menu (Tickets is Active) -->
    <ul class="sidebar-nav">
      <li class="nav-item">
        <a href="dashboard.php" class="nav-link-custom">
          <i class="bi bi-house-door"></i>
          <span>Dashboard</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="submit_ticket.php" class="nav-link-custom active">
          <i class="bi bi-ticket-perforated"></i>
          <span>Tickets</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="dashboard.php#categories" class="nav-link-custom">
          <i class="bi bi-tag"></i>
          <span>Categories</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="dashboard.php#reports" class="nav-link-custom">
          <i class="bi bi-grid"></i>
          <span>Reports</span>
        </a>
      </li>
    </ul>

    <!-- Logout -->
    <div class="sidebar-footer">
      <a href="logout.php" class="nav-link-custom text-white-50">
        <i class="bi bi-box-arrow-right"></i>
        <span>Log out</span>
      </a>
    </div>
  </aside>

  <!-- ══════════════════════════════════════════
       MAIN CONTENT WRAPPER
  ══════════════════════════════════════════ -->
  <div class="main-wrapper">

    <!-- Topbar Header -->
    <header class="topbar">
      <!-- Search Input -->
      <div class="topbar-search-wrap">
        <i class="bi bi-search topbar-search-icon"></i>
        <input type="text" class="topbar-search-input" placeholder="Search" />
      </div>

      <!-- Action Icons -->
      <div class="topbar-actions">
        <button class="topbar-btn" title="Help Center">
          <i class="bi bi-question-circle"></i>
        </button>
        <button class="topbar-btn" title="Notifications">
          <i class="bi bi-bell"></i>
        </button>
        <!-- User Profile Dropdown -->
        <div class="dropdown">
          <button class="topbar-btn dropdown-toggle border-0" id="userMenuBtn" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person"></i>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="userMenuBtn" style="min-width: 200px;">
            <li class="px-3 py-2 border-bottom">
              <div class="fw-bold text-dark text-truncate"><?= htmlspecialchars($fullName) ?></div>
              <small class="text-muted text-truncate d-block"><?= htmlspecialchars($email) ?></small>
              <span class="badge bg-primary text-uppercase mt-1" style="font-size: 0.65rem;"><?= htmlspecialchars($userRole) ?></span>
            </li>
            <li><a class="dropdown-item py-2" href="dashboard.php"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item py-2 text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Log Out</a></li>
          </ul>
        </div>
      </div>
    </header>

    <!-- Main Page Body -->
    <main class="page-content">

      <!-- Breadcrumb / Header Title -->
      <h1 class="page-title">Submit a Ticket</h1>
      <p class="page-subtitle">Create a new support request</p>

      <!-- Error Alert -->
      <?php if (!empty($alertError)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
          <i class="bi bi-exclamation-triangle-fill me-2"></i>
          <?= htmlspecialchars($alertError) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- ── WHITE SUBMIT CARD ── -->
      <div class="submit-card">
        <form method="POST" action="submit_ticket.php" enctype="multipart/form-data">

          <!-- Row 1: Caller, Category, State -->
          <div class="row g-4 mb-4">
            <!-- Caller -->
            <div class="col-md-4">
              <label class="form-group-label" for="caller">Caller</label>
              <input
                type="text"
                class="form-control-custom"
                id="caller"
                name="caller"
                placeholder="Enter caller name"
                value="<?= htmlspecialchars($fullName) ?>"
                required
              />
            </div>

            <!-- Category -->
            <div class="col-md-4">
              <label class="form-group-label" for="category_id">Category</label>
              <select class="form-select-custom" id="category_id" name="category_id" required>
                <option value="" disabled selected>Select category</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= $cat['category_id'] ?>">
                    <?= htmlspecialchars($cat['category_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- State -->
            <div class="col-md-4">
              <label class="form-group-label" for="state">State</label>
              <select class="form-select-custom" id="state" name="state" required>
                <option value="" disabled>Select state</option>
                <option value="Open" selected>Open</option>
                <option value="Assigned">Assigned</option>
                <option value="In Progress">In Progress</option>
                <option value="Resolved">Resolved</option>
                <option value="Closed">Closed</option>
              </select>
            </div>
          </div>

          <!-- Row 2: Priority, Assigned to -->
          <div class="row g-4 mb-4">
            <!-- Priority -->
            <div class="col-md-4">
              <label class="form-group-label" for="priority">Priority</label>
              <select class="form-select-custom" id="priority" name="priority" required>
                <option value="" disabled selected>Select priority</option>
                <option value="Low">Low</option>
                <option value="Medium">Medium</option>
                <option value="High">High</option>
              </select>
            </div>

            <!-- Assigned to -->
            <div class="col-md-4">
              <label class="form-group-label" for="assigned_to">Assigned to</label>
              <select class="form-select-custom" id="assigned_to" name="assigned_to">
                <option value="" selected>Select assignee</option>
                <?php foreach ($assignees as $staff): ?>
                  <option value="<?= $staff['user_id'] ?>">
                    <?= htmlspecialchars($staff['full_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <!-- Row 3: Description -->
          <div class="mb-4">
            <label class="form-group-label" for="description">Description</label>
            <textarea
              class="textarea-custom"
              id="description"
              name="description"
              placeholder="Describe the issue, expected behavior, and any relevant context."
              required
            ></textarea>
          </div>

          <!-- Row 4: Attachment -->
          <div class="mb-4">
            <label class="form-group-label">Attachment</label>
            <div class="attachment-box" id="attachmentBox">
              <i class="bi bi-paperclip"></i>
              <span class="attachment-text" id="attachmentText">Upload file</span>
              <input type="file" class="attachment-file-input" id="attachment" name="attachment" />
            </div>
          </div>

          <!-- Row 5: Action Buttons (Cancel, Submit Ticket) -->
          <div class="form-actions-row">
            <a href="dashboard.php" class="btn-cancel">Cancel</a>
            <button type="submit" class="btn-submit-ticket">Submit Ticket</button>
          </div>

        </form>
      </div><!-- /.submit-card -->

    </main>
  </div><!-- /.main-wrapper -->

  <!-- Bootstrap 5 JS Bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Pure Vanilla JavaScript -->
  <script>
    "use strict";

    document.addEventListener('DOMContentLoaded', () => {
      // Dynamic file attachment label update
      const fileInput = document.getElementById('attachment');
      const attachmentText = document.getElementById('attachmentText');

      if (fileInput && attachmentText) {
        fileInput.addEventListener('change', (e) => {
          if (fileInput.files && fileInput.files.length > 0) {
            attachmentText.textContent = fileInput.files[0].name;
            attachmentText.style.color = '#111827';
            attachmentText.style.fontWeight = '600';
          } else {
            attachmentText.textContent = 'Upload file';
            attachmentText.style.color = '#9ca3af';
            attachmentText.style.fontWeight = 'normal';
          }
        });
      }
    });
  </script>
</body>
</html>
