<?php
// dashboard/index.php — Main User Dashboard
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

$userId   = $currentUser['id'];
$fullName = $currentUser['full_name'];
$email    = $currentUser['email'];
$userRole = $currentUser['role'];

$alertSuccess = '';
$alertError   = '';

if (isset($_GET['created']) && $_GET['created'] == '1') {
    $alertSuccess = 'Your new support ticket has been submitted successfully!';
}

// ─────────────────────────────────────────────────────────────
// Fetch Ticket Summary Metrics
// ─────────────────────────────────────────────────────────────
$totalCount   = 0;
$openCount    = 0;
$pendingCount = 0;
$closedCount  = 0;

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
} catch (PDOException $e) {}

// ─────────────────────────────────────────────────────────────
// Fetch Tickets List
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

require_once __DIR__ . '/../includes/header.php';
?>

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
    <a href="../tickets/create.php" class="btn-create-ticket text-decoration-none">
      Create New Ticket
    </a>
  </div>

  <!-- 3. Tickets Section -->
  <div id="ticketsSection">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2 class="section-heading mb-0">Tickets</h2>
      <a href="../tickets/list.php" class="btn btn-sm btn-outline-primary fw-semibold">View All Tickets &rarr;</a>
    </div>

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
            <th style="width: 100px;">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($tickets)): ?>
            <tr>
              <td colspan="8" class="text-center py-4 text-muted">
                <i class="bi bi-inbox fs-3 d-block mb-2"></i>
                No tickets found. Click "Create New Ticket" to report your first issue.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach (array_slice($tickets, 0, 10) as $t): ?>
              <?php
                $formattedId = 'INC-' . str_pad($t['ticket_id'], 4, '0', STR_PAD_LEFT);
                $statusText = $t['status'];
                $statusSlug = strtolower(str_replace(' ', '-', $statusText));
                $priorityText = $t['priority'];
                $prioritySlug = strtolower($priorityText);
              ?>
              <tr>
                <td class="td-id">
                  <a href="../tickets/view.php?id=<?= $t['ticket_id'] ?>" class="text-decoration-none fw-bold">
                    <?= htmlspecialchars($formattedId) ?>
                  </a>
                </td>
                <td class="td-desc">
                  <div class="fw-semibold text-truncate" style="max-width: 280px;"><?= htmlspecialchars($t['subject']) ?></div>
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
                <td>
                  <a href="../tickets/view.php?id=<?= $t['ticket_id'] ?>" class="btn btn-sm btn-light border py-1 px-2" title="View details">
                    <i class="bi bi-eye"></i>
                  </a>
                  <?php if (in_array($userRole, ['admin', 'it_staff'])): ?>
                    <a href="../tickets/delete.php?id=<?= $t['ticket_id'] ?>" class="btn btn-sm btn-light border py-1 px-2 text-danger ms-1" title="Delete ticket" onclick="return confirm('Are you sure you want to delete this ticket?');">
                      <i class="bi bi-trash"></i>
                    </a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div><!-- /.dashboard-card -->

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
