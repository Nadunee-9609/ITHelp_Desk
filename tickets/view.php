<?php
// tickets/view.php — View Ticket Details
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$ticketId = (int)($_GET['id'] ?? 0);
if ($ticketId <= 0) {
    header('Location: list.php');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT 
        t.*,
        COALESCE(u.full_name, 'Unknown') AS caller_name,
        COALESCE(u.email, '') AS caller_email,
        COALESCE(c.category_name, 'General') AS category_name,
        COALESCE(s.full_name, 'Unassigned') AS assignee_name
     FROM tickets t
     LEFT JOIN users u ON u.user_id = t.user_id
     LEFT JOIN categories c ON c.category_id = t.category_id
     LEFT JOIN users s ON s.user_id = t.staff_id
     WHERE t.ticket_id = :id
     LIMIT 1"
);
$stmt->execute([':id' => $ticketId]);
$ticket = $stmt->fetch();

if (!$ticket) {
    header('Location: list.php');
    exit;
}

$formattedId = 'INC-' . str_pad($ticket['ticket_id'], 4, '0', STR_PAD_LEFT);
$pageTitle   = $formattedId . ' - ' . $ticket['subject'];
$activePage  = 'tickets';

$statusSlug   = strtolower(str_replace(' ', '-', $ticket['status']));
$prioritySlug = strtolower($ticket['priority']);

require_once __DIR__ . '/../includes/header.php';
?>

<?php
$userRole  = $currentUser['role'] ?? 'user';
$canDelete = in_array($userRole, ['admin', 'it_staff']);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <a href="list.php" class="text-decoration-none text-muted small">&larr; Back to Tickets</a>
    <h1 class="page-title mt-1 mb-0"><?= htmlspecialchars($formattedId) ?></h1>
  </div>
  <div class="d-flex gap-2">
    <a href="edit.php?id=<?= $ticket['ticket_id'] ?>" class="btn btn-outline-primary fw-semibold btn-sm px-3">
      <i class="bi bi-pencil me-1"></i> Edit Ticket
    </a>
    <?php if ($canDelete): ?>
      <a href="delete.php?id=<?= $ticket['ticket_id'] ?>" class="btn btn-outline-danger fw-semibold btn-sm px-3" onclick="return confirm('Delete this ticket?');">
        <i class="bi bi-trash me-1"></i> Delete
      </a>
    <?php endif; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-8">
    <div class="dashboard-card mb-4">
      <h3 class="fs-5 fw-bold text-dark mb-3"><?= htmlspecialchars($ticket['subject']) ?></h3>
      <div class="p-3 bg-light rounded border text-secondary" style="white-space: pre-wrap; line-height: 1.6;">
        <?= htmlspecialchars($ticket['description']) ?>
      </div>

      <?php if (!empty($ticket['attachment'])): ?>
        <div class="mt-4 pt-3 border-top">
          <label class="form-group-label mb-2"><i class="bi bi-paperclip me-1"></i> Attached File</label>
          <div>
            <a href="../uploads/<?= htmlspecialchars($ticket['attachment']) ?>" class="btn btn-sm btn-light border" target="_blank" download>
              <i class="bi bi-download me-1"></i> <?= htmlspecialchars($ticket['attachment']) ?>
            </a>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="dashboard-card">
      <h4 class="fs-6 fw-bold text-dark mb-3 text-uppercase tracking-wider">Ticket Information</h4>

      <ul class="list-unstyled mb-0">
        <li class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted small">Status:</span>
          <span class="status-badge status-<?= htmlspecialchars($statusSlug) ?>"><?= htmlspecialchars($ticket['status']) ?></span>
        </li>
        <li class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted small">Priority:</span>
          <span class="priority-badge priority-<?= htmlspecialchars($prioritySlug) ?>"><?= htmlspecialchars($ticket['priority']) ?></span>
        </li>
        <li class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted small">Category:</span>
          <span class="fw-semibold small"><?= htmlspecialchars($ticket['category_name']) ?></span>
        </li>
        <li class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted small">Caller:</span>
          <span class="fw-semibold small"><?= htmlspecialchars($ticket['caller_name']) ?></span>
        </li>
        <li class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted small">Assignee:</span>
          <span class="fw-semibold small"><?= htmlspecialchars($ticket['assignee_name']) ?></span>
        </li>
        <li class="d-flex justify-content-between py-2">
          <span class="text-muted small">Created Date:</span>
          <span class="fw-semibold small"><?= date('M d, Y H:i', strtotime($ticket['created_date'])) ?></span>
        </li>
      </ul>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
