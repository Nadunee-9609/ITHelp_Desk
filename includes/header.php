<?php
// includes/header.php — Shared Header, Topbar & Sidebar
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'IT Help Desk';
$activePage = $activePage ?? 'dashboard';

// Determine base URL dynamically
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$basePath = '/ITHelp_Desk';

$fullName = $_SESSION['full_name'] ?? 'User';
$email    = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'user';
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($pageTitle) ?> — IT Help Desk</title>

  <!-- Bootstrap 5 CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" />
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet" />
  <!-- Google Font: Inter -->
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
  <!-- Custom Helpdesk Styles -->
  <link href="<?= $basePath ?>/assets/css/style.css" rel="stylesheet" />
</head>
<body>

  <!-- ══════════════════════════════════════════
       SIDEBAR
  ══════════════════════════════════════════ -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-logo-container">
      <a href="<?= $basePath ?>/dashboard/index.php" class="sidebar-logo-card">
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

    <!-- Navigation Menu -->
    <ul class="sidebar-nav">
      <?php if (($userRole ?? '') === 'user'): ?>
        <!-- USER TABS: Dashboard, Submit Ticket, My Tickets, Ticket Details -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/dashboard/index.php" class="nav-link-custom <?= ($activePage === 'dashboard') ? 'active' : '' ?>">
            <i class="bi bi-house-door"></i>
            <span>Dashboard</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/create.php" class="nav-link-custom <?= ($activePage === 'submit_ticket' || $activePage === 'create_ticket') ? 'active' : '' ?>">
            <i class="bi bi-plus-circle"></i>
            <span>Submit Ticket</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/my_tickets.php" class="nav-link-custom <?= ($activePage === 'my_tickets') ? 'active' : '' ?>">
            <i class="bi bi-ticket-perforated"></i>
            <span>My Tickets</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/view.php<?= !empty($_SESSION['last_viewed_ticket']) ? '?id=' . (int)$_SESSION['last_viewed_ticket'] : '' ?>" class="nav-link-custom <?= ($activePage === 'ticket_details') ? 'active' : '' ?>">
            <i class="bi bi-card-text"></i>
            <span>Ticket Details</span>
          </a>
        </li>
      <?php else: ?>
        <!-- ADMIN & IT STAFF TABS -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/dashboard/index.php" class="nav-link-custom <?= ($activePage === 'dashboard') ? 'active' : '' ?>">
            <i class="bi bi-house-door"></i>
            <span>Dashboard</span>
          </a>
        </li>

        <?php if (($userRole ?? '') === 'admin'): ?>
          <!-- User Management (Admin tab) -->
          <li class="nav-item">
            <a href="<?= $basePath ?>/users/index.php" class="nav-link-custom <?= ($activePage === 'users') ? 'active' : '' ?>">
              <i class="bi bi-people"></i>
              <span>User Management</span>
            </a>
          </li>
        <?php endif; ?>

        <!-- Categories -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/categories/index.php" class="nav-link-custom <?= ($activePage === 'categories') ? 'active' : '' ?>">
            <i class="bi bi-tag"></i>
            <span>Categories</span>
          </a>
        </li>

        <!-- All Tickets -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/list.php" class="nav-link-custom <?= ($activePage === 'tickets') ? 'active' : '' ?>">
            <i class="bi bi-ticket-perforated"></i>
            <span><?= (($userRole ?? '') === 'admin') ? 'All Tickets' : 'Tickets' ?></span>
          </a>
        </li>

        <!-- Reports -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/dashboard/index.php#reportsSection" class="nav-link-custom <?= ($activePage === 'reports') ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line"></i>
            <span>Reports</span>
          </a>
        </li>
      <?php endif; ?>
    </ul>

    <!-- Logout -->
    <div class="sidebar-footer">
      <a href="<?= $basePath ?>/auth/logout.php" class="nav-link-custom text-white-50">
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
      <div class="topbar-search-wrap">
        <i class="bi bi-search topbar-search-icon"></i>
        <input type="text" class="topbar-search-input" id="tableSearchInput" placeholder="Search" />
      </div>

      <div class="topbar-actions">
        <button class="topbar-btn" title="Help Center">
          <i class="bi bi-question-circle"></i>
        </button>
        <button class="topbar-btn" title="Notifications">
          <i class="bi bi-bell"></i>
        </button>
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
            <li><a class="dropdown-item py-2" href="<?= $basePath ?>/dashboard/index.php"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item py-2 text-danger" href="<?= $basePath ?>/auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i> Log Out</a></li>
          </ul>
        </div>
      </div>
    </header>

    <!-- Page Content Container Start -->
    <main class="page-content">
