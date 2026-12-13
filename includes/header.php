<?php
// includes/header.php — Shared Header, Topbar & Sidebar
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle  = $pageTitle ?? 'IT Help Desk';
$activePage = $activePage ?? 'dashboard';

// Determine base URL dynamically
$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
$basePath  = '/ITHelp_Desk';

$fullName = $_SESSION['full_name'] ?? 'User';
$email    = $_SESSION['user_email'] ?? '';
$userRole = $_SESSION['user_role'] ?? 'user';
$userId   = $_SESSION['user_id'] ?? 0;

// Fetch notifications for the current user
$notificationsList = [];
$unreadCount = 0;
if (!empty($userId)) {
    try {
        require_once __DIR__ . '/../config/db.php';
        if (!empty($_GET['notif_id'])) {
            $markStmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = :nid AND user_id = :uid");
            $markStmt->execute([
                ':nid' => (int)$_GET['notif_id'],
                ':uid' => $userId
            ]);
        }
        $notifStmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = :uid ORDER BY created_at DESC LIMIT 6");
        $notifStmt->execute([':uid' => $userId]);
        $notificationsList = $notifStmt->fetchAll();
        foreach ($notificationsList as $n) {
            if (empty($n['is_read'])) $unreadCount++;
        }
    } catch (Exception $e) {}
}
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
  <link rel="stylesheet" href="<?= $basePath ?>/assets/css/style.css?v=2.2" />
</head>
<body>

  <!-- ══════════════════════════════════════════
       SIDEBAR
  ══════════════════════════════════════════ -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-logo-container">
      <a href="<?= $basePath ?>/dashboard/index.php" class="sidebar-logo-card" style="width: 100%; box-sizing: border-box; display: flex; align-items: center; justify-content: center; background: #ffffff; border-radius: 10px; padding: 10px 16px; overflow: hidden; text-decoration: none;">
        <img src="<?= $basePath ?>/assets/img/logo.png" alt="IT Help Desk" class="sidebar-logo-img" style="max-width: 100%; max-height: 36px; width: auto; height: auto; object-fit: contain; display: block; margin: 0 auto;" />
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

      <?php elseif (($userRole ?? '') === 'engineer'): ?>
        <li class="nav-item">
          <a href="<?= $basePath ?>/dashboard/index.php" class="nav-link-custom <?= ($activePage === 'dashboard') ? 'active' : '' ?>">
            <i class="bi bi-house-door"></i>
            <span>Dashboard</span>
          </a>
        </li>

      <?php elseif (($userRole ?? '') === 'it_staff'): ?>
        <!-- IT STAFF TABS: Dashboard, Pending Tickets, My Assigned Tickets, Ticket Details, Reports -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/dashboard/index.php" class="nav-link-custom <?= ($activePage === 'dashboard') ? 'active' : '' ?>">
            <i class="bi bi-house-door"></i>
            <span>Dashboard</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/pending.php" class="nav-link-custom <?= ($activePage === 'pending_tickets') ? 'active' : '' ?>">
            <i class="bi bi-hourglass-split"></i>
            <span>Pending Tickets</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/assigned.php" class="nav-link-custom <?= (in_array($activePage, ['my_assigned_tickets', 'assigned_tickets'])) ? 'active' : '' ?>">
            <i class="bi bi-person-workspace"></i>
            <span>My Assigned Tickets</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/view.php<?= !empty($_SESSION['last_viewed_ticket']) ? '?id=' . (int)$_SESSION['last_viewed_ticket'] : '' ?>" class="nav-link-custom <?= ($activePage === 'ticket_details') ? 'active' : '' ?>">
            <i class="bi bi-card-text"></i>
            <span>Ticket Details</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/reports/index.php" class="nav-link-custom <?= ($activePage === 'reports') ? 'active' : '' ?>">
            <i class="bi bi-bar-chart-line"></i>
            <span>Reports</span>
          </a>
        </li>

      <?php else: ?>
        <!-- ADMIN TABS: Dashboard, User Management, Categories, All Tickets, Reports -->
        <li class="nav-item">
          <a href="<?= $basePath ?>/dashboard/index.php" class="nav-link-custom <?= ($activePage === 'dashboard') ? 'active' : '' ?>">
            <i class="bi bi-house-door"></i>
            <span>Dashboard</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/users/index.php" class="nav-link-custom <?= ($activePage === 'users') ? 'active' : '' ?>">
            <i class="bi bi-people"></i>
            <span>User Management</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/categories/index.php" class="nav-link-custom <?= ($activePage === 'categories') ? 'active' : '' ?>">
            <i class="bi bi-tag"></i>
            <span>Categories</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/tickets/list.php" class="nav-link-custom <?= ($activePage === 'tickets') ? 'active' : '' ?>">
            <i class="bi bi-ticket-perforated"></i>
            <span>All Tickets</span>
          </a>
        </li>
        <li class="nav-item">
          <a href="<?= $basePath ?>/reports/index.php" class="nav-link-custom <?= ($activePage === 'reports') ? 'active' : '' ?>">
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
        <input type="text" class="topbar-search-input" id="tableSearchInput" placeholder="Search tickets, knowledge base..." />
      </div>

      <div class="topbar-actions">
        <!-- Notification Dropdown -->
        <div class="dropdown">
          <button class="topbar-btn position-relative dropdown-toggle border-0" id="notifMenuBtn" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
            <i class="bi bi-bell"></i>
            <?php if ($unreadCount > 0): ?>
              <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle" style="width: 10px; height: 10px;">
                <span class="visually-hidden">New alerts</span>
              </span>
            <?php endif; ?>
          </button>
          <ul class="dropdown-menu dropdown-menu-end shadow-sm p-0" aria-labelledby="notifMenuBtn" style="min-width: 290px; max-width: 340px;">
            <li class="px-3 py-2 bg-light border-bottom d-flex justify-content-between align-items-center">
              <strong class="small text-dark">Notifications</strong>
              <span class="badge bg-primary-subtle text-primary" style="font-size: 0.65rem;"><?= $unreadCount ?> new</span>
            </li>
            <?php if (empty($notificationsList)): ?>
              <li class="p-3 text-center text-muted small">No new notifications.</li>
            <?php else: ?>
              <?php foreach ($notificationsList as $notif): ?>
                <li class="border-bottom">
                  <a class="dropdown-item py-2 px-3 text-wrap small" href="<?= $basePath ?>/tickets/view.php?id=<?= (int)$notif['ticket_id'] ?>&notif_id=<?= (int)$notif['notification_id'] ?>">
                    <div class="fw-semibold text-dark"><?= htmlspecialchars($notif['message']) ?></div>
                    <span class="text-muted" style="font-size: 0.72rem;"><?= date('M d, H:i', strtotime($notif['created_at'])) ?></span>
                  </a>
                </li>
              <?php endforeach; ?>
            <?php endif; ?>
          </ul>
        </div>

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
            <li><a class="dropdown-item py-2" href="<?= $basePath ?>/dashboard/index.php"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item py-2 text-danger" href="<?= $basePath ?>/auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i> Log Out</a></li>
          </ul>
        </div>
      </div>
    </header>

    <!-- Page Content Container Start -->
    <main class="page-content">
