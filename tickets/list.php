<?php
// tickets/list.php — Tickets Listing
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'Tickets';
$activePage = 'tickets';

$userRole  = $currentUser['role'] ?? 'user';
$canDelete = in_array($userRole, ['admin', 'it_staff']);

$alertSuccess = '';
$alertError   = '';

if (isset($_GET['deleted']) && $_GET['deleted'] == '1') {
    $alertSuccess = 'Ticket has been successfully deleted.';
} elseif (isset($_GET['updated']) && $_GET['updated'] == '1') {
    $alertSuccess = 'Ticket has been successfully updated.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'unauthorized') {
    $alertError = 'Access Denied: Only Admin or IT Staff are permitted to delete tickets.';
}

// Fetch all tickets
$tickets = [];
try {
    $listStmt = $pdo->query(
        "SELECT 
            t.ticket_id,
            t.subject,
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

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">Tickets</h1>
    <p class="page-subtitle mb-0">Browse and manage all help desk support tickets</p>
  </div>
  <a href="create.php" class="btn btn-primary fw-semibold px-4 py-2">
    <i class="bi bi-plus-lg me-1"></i> Create Ticket
  </a>
</div>

<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
    <i class="bi bi-shield-x me-2"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<div class="dashboard-card">
  <div class="tickets-table-container table-responsive">
    <table class="tickets-table">
      <thead>
        <tr>
          <th style="width: 110px;">ID</th>
          <th>Description</th>
          <th style="width: 140px;">Caller</th>
          <th style="width: 140px;">Category</th>
          <th style="width: 120px;">Status</th>
          <th style="width: 100px;">Priority</th>
          <th style="width: 130px;">Assignee</th>
          <th style="width: 140px;" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tickets)): ?>
          <tr>
            <td colspan="8" class="text-center py-5 text-muted">
              <i class="bi bi-inbox fs-2 d-block mb-2"></i>
              No tickets recorded yet.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($tickets as $t): ?>
            <?php
              $formattedId = 'INC-' . str_pad($t['ticket_id'], 4, '0', STR_PAD_LEFT);
              $statusText = $t['status'];
              $statusSlug = strtolower(str_replace(' ', '-', $statusText));
              $priorityText = $t['priority'];
              $prioritySlug = strtolower($priorityText);
            ?>
            <tr>
              <td class="td-id">
                <a href="view.php?id=<?= $t['ticket_id'] ?>" class="text-decoration-none fw-bold">
                  <?= htmlspecialchars($formattedId) ?>
                </a>
              </td>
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
              <td class="text-end">
                <a href="view.php?id=<?= $t['ticket_id'] ?>" class="btn btn-sm btn-light border py-1 px-2" title="View details">
                  <i class="bi bi-eye"></i>
                </a>
                <a href="edit.php?id=<?= $t['ticket_id'] ?>" class="btn btn-sm btn-light border py-1 px-2 text-primary" title="Edit ticket">
                  <i class="bi bi-pencil"></i>
                </a>
                <?php if ($canDelete): ?>
                  <a href="delete.php?id=<?= $t['ticket_id'] ?>" class="btn btn-sm btn-light border py-1 px-2 text-danger" title="Delete ticket" onclick="return confirm('Are you sure you want to delete this ticket?');">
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
