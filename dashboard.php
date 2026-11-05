<?php
// dashboard.php — IT Help Desk User Dashboard
session_start();

// Authentication guard: ensure user is logged in
if (empty($_SESSION['user_id']) || empty($_SESSION['user_role'])) {
    header('Location: login.php');
    exit;
}

// Redirect other roles to their dedicated dashboards if applicable
if ($_SESSION['user_role'] === 'admin') {
    header('Location: admin_dashboard.php');
    exit;
} elseif ($_SESSION['user_role'] === 'it_staff') {
    header('Location: staff_dashboard.php');
    exit;
}

require_once __DIR__ . '/db.php';

$userId   = (int)$_SESSION['user_id'];
$fullName = $_SESSION['full_name'] ?? 'User';
$email    = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'user';

$alertSuccess = '';
$alertError   = '';

if (isset($_GET['created']) && $_GET['created'] == '1') {
    $alertSuccess = 'Your new support ticket has been submitted successfully!';
}

// ─────────────────────────────────────────────────────────────
// Handle "Create New Ticket" Modal Submission
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_ticket') {
    $subject     = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $categoryId  = (int)($_POST['category_id'] ?? 1);
    $priority    = trim($_POST['priority'] ?? 'Medium');

    $validPriorities = ['Low', 'Medium', 'High'];
    if (!in_array($priority, $validPriorities)) {
        $priority = 'Medium';
    }

    if (empty($subject) || empty($description)) {
        $alertError = 'Please provide both a ticket subject and description.';
    } else {
        try {
            $insertStmt = $pdo->prepare(
                "INSERT INTO tickets (subject, description, priority, status, created_date, user_id, category_id, staff_id)
                 VALUES (:subject, :description, :priority, 'Open', NOW(), :user_id, :category_id, NULL)"
            );
            $insertStmt->execute([
                ':subject'     => $subject,
                ':description' => $description,
                ':priority'    => $priority,
                ':user_id'     => $userId,
                ':category_id' => $categoryId
            ]);
            $alertSuccess = 'Your new support ticket has been created successfully!';
        } catch (PDOException $e) {
            $alertError = 'Failed to submit ticket: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// Fetch Ticket Summary Metrics
// ─────────────────────────────────────────────────────────────
$totalCount   = 0;
$openCount    = 0;
$pendingCount = 0; // Assigned + In Progress
$closedCount  = 0; // Resolved + Closed

try {
    $countsStmt = $pdo->query(
        "SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) AS open_tickets,
            SUM(CASE WHEN status IN ('Assigned', 'In Progress') THEN 1 ELSE 0 END) AS pending_tickets,
            SUM(CASE WHEN status IN ('Closed', 'Resolved') THEN 1 ELSE 0 END) AS closed_tickets
         FROM tickets"
    );
    $countsRow = $countsStmt->fetch();
    if ($countsRow) {
        $totalCount   = (int)($countsRow['total'] ?? 0);
        $openCount    = (int)($countsRow['open_tickets'] ?? 0);
        $pendingCount = (int)($countsRow['pending_tickets'] ?? 0);
        $closedCount  = (int)($countsRow['closed_tickets'] ?? 0);
    }
} catch (PDOException $e) {
    // Graceful fallback to zeros
}

// ─────────────────────────────────────────────────────────────
// Fetch Available Categories for the Modal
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
// Fetch Tickets List with Caller, Category, Assignee
// ─────────────────────────────────────────────────────────────
$tickets = [];
try {
    $listStmt = $pdo->query(
        "SELECT 
            t.ticket_id,
            t.subject,
            t.description,
            t.priority,
            t.status,
            t.created_date,
            COALESCE(u.full_name, 'Unknown') AS caller_name,
            COALESCE(c.category_name, 'General') AS category_name,
            COALESCE(s.full_name, 'Unassigned') AS assignee_name
         FROM tickets t
         LEFT JOIN users u ON u.user_id = t.user_id
         LEFT JOIN categories c ON c.category_id = t.category_id
         LEFT JOIN users s ON s.user_id = t.staff_id
         ORDER BY t.ticket_id DESC"
    );
    $tickets = $listStmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard — IT Help Desk</title>
  <meta name="description" content="IT Help Desk User Dashboard — Ticket Summary & Activity" />

  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />
  <!-- Google Font: Inter -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

  <style>
    /* ── CSS Reset & Color Tokens matching UI ── */
    :root {
      --navy-sidebar:   #123c9b;
      --navy-sidebar-dark: #0d2f7d;
      --navy-topbar:    #1c439c;
      --bg-canvas:      #f0f3fa;
      --card-bg:        #ffffff;
      --text-dark:      #1a202c;
      --text-muted:     #718096;
      --border-color:   #e2e8f0;
      
      /* Stat Box Colors */
      --stat-total-border:   #b6cdfc;
      --stat-total-bg:       #dbeafe;
      --stat-total-num:      #111827;
      
      --stat-open-border:    #bfdbfe;
      --stat-open-bg:        #dbeafe;
      --stat-open-num:       #2563eb;
      
      --stat-pending-border: #fed7aa;
      --stat-pending-bg:     #ffedd5;
      --stat-pending-num:    #ea580c;
      
      --stat-closed-border:  #bbf7d0;
      --stat-closed-bg:      #dcfce7;
      --stat-closed-num:     #16a34a;

      /* Button Blue */
      --btn-blue:            #2563eb;
      --btn-blue-hover:      #1d4ed8;

      --sidebar-width:       250px;
      --topbar-height:       70px;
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
      transition: all 0.3s ease;
    }

    /* Sidebar Logo Box */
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

    /* Sidebar Navigation Links */
    .sidebar-nav {
      list-style: none;
      padding: 0 16px;
      margin: 0;
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }

    .nav-item {
      width: 100%;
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

    /* Active State matching design (White rounded box, blue text) */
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
      font-size: 0.88rem;
    }

    .topbar-search-input:focus {
      background: rgba(255, 255, 255, 0.25);
      border-color: #ffffff;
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
      position: relative;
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
       MAIN CARD CONTAINER (Holds Summary & Tickets)
    ══════════════════════════════════════════ */
    .dashboard-card {
      background: #ffffff;
      border-radius: 14px;
      border: 1px solid #e5eaf2;
      box-shadow: 0 2px 14px rgba(18, 60, 155, 0.04);
      padding: 30px 32px;
    }

    .section-heading {
      font-size: 1.12rem;
      font-weight: 700;
      color: #111827;
      margin-bottom: 18px;
    }

    /* ══════════════════════════════════════════
       TICKET SUMMARY METRIC BOXES
    ══════════════════════════════════════════ */
    .summary-grid {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 20px;
      margin-bottom: 24px;
    }

    .stat-box {
      border-radius: 10px;
      padding: 24px 16px;
      text-align: center;
      background: #dbeafe; /* Soft blue like screenshot */
      border: 1px solid #bfdbfe;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      min-height: 120px;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .stat-box:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 12px rgba(37, 99, 235, 0.08);
    }

    .stat-number {
      font-size: 2.1rem;
      font-weight: 800;
      line-height: 1.1;
      margin-bottom: 6px;
      letter-spacing: -0.5px;
    }

    .stat-label {
      font-size: 0.88rem;
      font-weight: 500;
      color: #475569;
    }

    /* Color variations matching the visual screenshot */
    .stat-box.stat-total .stat-number {
      color: #0f172a;
    }
    .stat-box.stat-open .stat-number {
      color: #2563eb;
    }
    .stat-box.stat-pending .stat-number {
      color: #f97316;
    }
    .stat-box.stat-closed .stat-number {
      color: #16a34a;
    }

    /* Create New Ticket Button */
    .btn-create-wrap {
      display: flex;
      justify-content: center;
      margin: 10px 0 36px;
    }

    .btn-create-ticket {
      background: #2563eb;
      color: #ffffff;
      font-weight: 600;
      font-size: 0.92rem;
      padding: 11px 32px;
      border-radius: 6px;
      border: none;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      box-shadow: 0 4px 14px rgba(37, 99, 235, 0.25);
      transition: all 0.2s ease;
    }

    .btn-create-ticket:hover {
      background: #1d4ed8;
      box-shadow: 0 6px 18px rgba(37, 99, 235, 0.35);
      color: #ffffff;
      transform: translateY(-1px);
    }

    /* ══════════════════════════════════════════
       TICKETS TABLE
    ══════════════════════════════════════════ */
    .tickets-table-container {
      border: 1px solid #edf2f7;
      border-radius: 10px;
      overflow: hidden;
      margin-top: 14px;
    }

    .tickets-table {
      width: 100%;
      border-collapse: collapse;
      margin: 0;
      font-size: 0.88rem;
    }

    .tickets-table thead tr {
      background: #fafbfd;
      border-bottom: 1px solid #edf2f7;
    }

    .tickets-table th {
      padding: 16px 20px;
      font-size: 0.82rem;
      font-weight: 700;
      color: #111827;
      text-align: left;
      letter-spacing: 0.2px;
    }

    .tickets-table tbody tr {
      border-bottom: 1px solid #f1f5f9;
      transition: background 0.15s ease;
    }

    .tickets-table tbody tr:last-child {
      border-bottom: none;
    }

    .tickets-table tbody tr:hover {
      background: #f8fafc;
    }

    .tickets-table td {
      padding: 18px 20px;
      vertical-align: middle;
      color: #334155;
    }

    .td-id {
      font-weight: 600;
      color: #1e293b;
      white-space: nowrap;
    }

    .td-desc {
      font-weight: 500;
      color: #1e293b;
      max-width: 320px;
    }

    .td-caller {
      color: #334155;
    }

    .td-category {
      color: #334155;
    }

    .td-assignee {
      color: #475569;
    }

    /* ─── STATUS PILLS (Exact match to screenshot) ─── */
    .status-badge {
      display: inline-block;
      padding: 3px 12px;
      border-radius: 4px;
      font-size: 0.74rem;
      font-weight: 600;
      text-align: center;
      line-height: 1.4;
      white-space: nowrap;
    }

    /* Status: New / Open */
    .status-badge.status-open,
    .status-badge.status-new {
      background: #e2e8f0;
      color: #475569;
    }

    /* Status: Assigned */
    .status-badge.status-assigned {
      background: #dbeafe;
      color: #1d4ed8;
    }

    /* Status: In Progress */
    .status-badge.status-in-progress {
      background: #dcfce7;
      color: #15803d;
    }

    /* Status: Resolved */
    .status-badge.status-resolved {
      background: #d1fae5;
      color: #047857;
    }

    /* Status: Closed */
    .status-badge.status-closed {
      background: #f1f5f9;
      color: #64748b;
    }

    /* ─── PRIORITY PILLS (Exact match to screenshot) ─── */
    .priority-badge {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 4px;
      font-size: 0.74rem;
      font-weight: 600;
      text-align: center;
      line-height: 1.4;
      white-space: nowrap;
    }

    /* Priority: High */
    .priority-badge.priority-high {
      background: #ffe4e6;
      color: #be123c;
    }

    /* Priority: Medium */
    .priority-badge.priority-medium {
      background: #fef3c7;
      color: #b45309;
    }

    /* Priority: Low */
    .priority-badge.priority-low {
      background: #f1f5f9;
      color: #64748b;
    }

    /* ══════════════════════════════════════════
       RESPONSIVE BREAKPOINTS
    ══════════════════════════════════════════ */
    @media (max-width: 992px) {
      .sidebar {
        transform: translateX(-100%);
      }
      .sidebar.show {
        transform: translateX(0);
      }
      .main-wrapper {
        margin-left: 0;
        width: 100%;
      }
      .summary-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 576px) {
      .summary-grid {
        grid-template-columns: 1fr;
      }
      .page-content {
        padding: 20px 16px;
      }
      .topbar {
        padding: 0 16px;
      }
      .dashboard-card {
        padding: 20px 16px;
      }
    }
  </style>
</head>
<body>

  <!-- ══════════════════════════════════════════
       SIDEBAR
  ══════════════════════════════════════════ -->
  <aside class="sidebar" id="sidebar">
    <!-- Brand / Logo Card -->
    <div class="sidebar-logo-container">
      <a href="dashboard.php" class="sidebar-logo-card">
        <div class="sidebar-logo-icon">
          <!-- Stylized IT Logo Icon -->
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

    <!-- Navigation Menu -->
    <ul class="sidebar-nav">
      <li class="nav-item">
        <a href="dashboard.php" class="nav-link-custom active">
          <i class="bi bi-house-door"></i>
          <span>Dashboard</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="submit_ticket.php" class="nav-link-custom">
          <i class="bi bi-ticket-perforated"></i>
          <span>Tickets</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="#categories" class="nav-link-custom" data-bs-toggle="modal" data-bs-target="#categoriesModal">
          <i class="bi bi-tag"></i>
          <span>Categories</span>
        </a>
      </li>
      <li class="nav-item">
        <a href="#reports" class="nav-link-custom" data-bs-toggle="modal" data-bs-target="#reportsModal">
          <i class="bi bi-grid"></i>
          <span>Reports</span>
        </a>
      </li>
    </ul>

    <!-- Logout Item at bottom -->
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
        <input type="text" class="topbar-search-input" id="tableSearchInput" placeholder="Search" />
      </div>

      <!-- Action Icons -->
      <div class="topbar-actions">
        <!-- Help -->
        <button class="topbar-btn" title="Help Center" data-bs-toggle="tooltip" data-bs-placement="bottom">
          <i class="bi bi-question-circle"></i>
        </button>
        <!-- Notifications -->
        <button class="topbar-btn" title="Notifications" data-bs-toggle="tooltip" data-bs-placement="bottom">
          <i class="bi bi-bell"></i>
        </button>
        <!-- User Profile Dropdown -->
        <div class="dropdown">
          <button class="topbar-btn dropdown-toggle border-0" id="userMenuBtn" data-bs-toggle="dropdown" aria-expanded="false" title="<?= htmlspecialchars($fullName) ?>">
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
      <h1 class="page-title">Dashboard</h1>
      <p class="page-subtitle">Welcome back. Here's an overview of your help desk activity.</p>

      <!-- Alert Messages -->
      <?php if (!empty($alertSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
          <i class="bi bi-check-circle-fill me-2"></i>
          <?= htmlspecialchars($alertSuccess) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <?php if (!empty($alertError)): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
          <i class="bi bi-exclamation-triangle-fill me-2"></i>
          <?= htmlspecialchars($alertError) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endif; ?>

      <!-- ── WHITE CANVAS CARD ── -->
      <div class="dashboard-card">

        <!-- 1. Ticket Summary Section -->
        <h2 class="section-heading">Ticket Summary</h2>

        <div class="summary-grid">
          <!-- Total -->
          <div class="stat-box stat-total">
            <div class="stat-number"><?= $totalCount ?></div>
            <div class="stat-label">Total</div>
          </div>

          <!-- Open -->
          <div class="stat-box stat-open">
            <div class="stat-number"><?= $openCount ?></div>
            <div class="stat-label">Open</div>
          </div>

          <!-- Pending -->
          <div class="stat-box stat-pending">
            <div class="stat-number"><?= $pendingCount ?></div>
            <div class="stat-label">Pending</div>
          </div>

          <!-- Closed -->
          <div class="stat-box stat-closed">
            <div class="stat-number"><?= $closedCount ?></div>
            <div class="stat-label">Closed</div>
          </div>
        </div>

        <!-- 2. Create New Ticket Button -->
        <div class="btn-create-wrap">
          <a href="submit_ticket.php" class="btn-create-ticket text-decoration-none">
            Create New Ticket
          </a>
        </div>

        <!-- 3. Tickets Section -->
        <div id="ticketsSection">
          <h2 class="section-heading mb-3">Tickets</h2>

          <div class="tickets-table-container table-responsive">
            <table class="tickets-table" id="ticketsTable">
              <thead>
                <tr>
                  <th style="width: 110px;">ID</th>
                  <th>Description</th>
                  <th style="width: 140px;">Caller</th>
                  <th style="width: 140px;">Category</th>
                  <th style="width: 120px;">Status</th>
                  <th style="width: 100px;">Priority</th>
                  <th style="width: 130px;">Assignee</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($tickets)): ?>
                  <tr>
                    <td colspan="7" class="text-center py-4 text-muted">
                      <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                      No tickets found. Click "Create New Ticket" to report your first issue.
                    </td>
                  </tr>
                <?php else: ?>
                  <?php foreach ($tickets as $t): ?>
                    <?php
                      // Formatted Ticket ID like INC-1024
                      $formattedId = 'INC-' . str_pad($t['ticket_id'], 4, '0', STR_PAD_LEFT);
                      
                      // Status slug for styling
                      $statusText = $t['status'];
                      $statusSlug = strtolower(str_replace(' ', '-', $statusText));
                      
                      // Priority slug for styling
                      $priorityText = $t['priority'];
                      $prioritySlug = strtolower($priorityText);
                    ?>
                    <tr>
                      <td class="td-id"><?= htmlspecialchars($formattedId) ?></td>
                      <td class="td-desc">
                        <div class="fw-semibold"><?= htmlspecialchars($t['subject']) ?></div>
                      </td>
                      <td class="td-caller"><?= htmlspecialchars($t['caller_name']) ?></td>
                      <td class="td-category"><?= htmlspecialchars($t['category_name']) ?></td>
                      <td>
                        <span class="status-badge status-<?= htmlspecialchars($statusSlug) ?>">
                          <?= htmlspecialchars($statusText) ?>
                        </span>
                      </td>
                      <td>
                        <span class="priority-badge priority-<?= htmlspecialchars($prioritySlug) ?>">
                          <?= htmlspecialchars($priorityText) ?>
                        </span>
                      </td>
                      <td class="td-assignee"><?= htmlspecialchars($t['assignee_name']) ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>

      </div><!-- /.dashboard-card -->

    </main>
  </div><!-- /.main-wrapper -->

  <!-- ══════════════════════════════════════════
       MODAL: CREATE NEW TICKET
  ══════════════════════════════════════════ -->
  <div class="modal fade" id="createTicketModal" tabindex="-1" aria-labelledby="createTicketModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <form method="POST" action="dashboard.php">
          <input type="hidden" name="action" value="create_ticket" />
          
          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title fs-6 fw-bold" id="createTicketModalLabel">
              <i class="bi bi-plus-circle me-1"></i> Create New Support Ticket
            </h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>

          <div class="modal-body p-4">
            <!-- Subject / Description summary -->
            <div class="mb-3">
              <label for="subject" class="form-label fw-bold text-dark small text-uppercase">Subject / Issue Summary</label>
              <input type="text" class="form-control" id="subject" name="subject" placeholder="e.g. Cannot access internal portal" required />
            </div>

            <!-- Category -->
            <div class="mb-3">
              <label for="category_id" class="form-label fw-bold text-dark small text-uppercase">Category</label>
              <select class="form-select" id="category_id" name="category_id" required>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= $cat['category_id'] ?>"><?= htmlspecialchars($cat['category_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- Priority -->
            <div class="mb-3">
              <label for="priority" class="form-label fw-bold text-dark small text-uppercase">Priority</label>
              <select class="form-select" id="priority" name="priority" required>
                <option value="Low">Low</option>
                <option value="Medium" selected>Medium</option>
                <option value="High">High</option>
              </select>
            </div>

            <!-- Detailed Description -->
            <div class="mb-3">
              <label for="description" class="form-label fw-bold text-dark small text-uppercase">Detailed Description</label>
              <textarea class="form-control" id="description" name="description" rows="4" placeholder="Describe the error, steps to reproduce, or equipment details..." required></textarea>
            </div>
          </div>

          <div class="modal-footer bg-light">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">Submit Ticket</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ══════════════════════════════════════════
       MODAL: CATEGORIES OVERVIEW
  ══════════════════════════════════════════ -->
  <div class="modal fade" id="categoriesModal" tabindex="-1" aria-labelledby="categoriesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="categoriesModalLabel"><i class="bi bi-tag me-2"></i> Support Categories</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body p-3">
          <ul class="list-group list-group-flush">
            <?php foreach ($categories as $c): ?>
              <li class="list-group-item d-flex justify-content-between align-items-center">
                <span><?= htmlspecialchars($c['category_name']) ?></span>
                <span class="badge bg-light text-primary border">ID #<?= $c['category_id'] ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- ══════════════════════════════════════════
       MODAL: REPORTS OVERVIEW
  ══════════════════════════════════════════ -->
  <div class="modal fade" id="reportsModal" tabindex="-1" aria-labelledby="reportsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <div class="modal-header">
          <h5 class="modal-title fw-bold" id="reportsModalLabel"><i class="bi bi-bar-chart-line me-2"></i> Help Desk Quick Report</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body p-4 text-center">
          <div class="row g-3">
            <div class="col-6">
              <div class="p-3 border rounded bg-light">
                <div class="fs-4 fw-bold text-primary"><?= $totalCount ?></div>
                <small class="text-muted">Total Submissions</small>
              </div>
            </div>
            <div class="col-6">
              <div class="p-3 border rounded bg-light">
                <div class="fs-4 fw-bold text-success"><?= $closedCount ?></div>
                <small class="text-muted">Resolved & Closed</small>
              </div>
            </div>
            <div class="col-6">
              <div class="p-3 border rounded bg-light">
                <div class="fs-4 fw-bold text-warning"><?= $openCount ?></div>
                <small class="text-muted">Awaiting IT Review</small>
              </div>
            </div>
            <div class="col-6">
              <div class="p-3 border rounded bg-light">
                <div class="fs-4 fw-bold text-info"><?= $pendingCount ?></div>
                <small class="text-muted">In Progress</small>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap 5 JS Bundle -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

  <!-- Pure Vanilla JavaScript for Client-side Table Filter & Search -->
  <script>
    "use strict";

    document.addEventListener('DOMContentLoaded', () => {
      const searchInput = document.getElementById('tableSearchInput');
      const table = document.getElementById('ticketsTable');

      if (searchInput && table) {
        searchInput.addEventListener('input', (e) => {
          const query = e.target.value.toLowerCase().trim();
          const rows = table.querySelectorAll('tbody tr');

          rows.forEach((row) => {
            const rowText = row.innerText.toLowerCase();
            if (rowText.includes(query)) {
              row.style.display = '';
            } else {
              row.style.display = 'none';
            }
          });
        });
      }
    });
  </script>
</body>
</html>
