<?php
// tickets/edit.php — Edit Ticket Details
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$userRole = $currentUser['role'] ?? 'user';
if ($userRole === 'engineer') {
    header('Location: ../dashboard/index.php');
    exit;
}
if ($userRole === 'admin') {
    header('Location: list.php');
    exit;
}

$ticketId = (int)($_GET['id'] ?? 0);
if ($ticketId <= 0) {
    header('Location: list.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM tickets WHERE ticket_id = :id LIMIT 1");
$stmt->execute([':id' => $ticketId]);
$ticket = $stmt->fetch();

if (!$ticket) {
    header('Location: list.php');
    exit;
}

$pageTitle  = 'Edit Ticket INC-' . str_pad($ticket['ticket_id'], 4, '0', STR_PAD_LEFT);
$activePage = 'tickets';
$alertError = '';

// Fetch Categories
$categories = [];
try {
    $catStmt = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_name ASC");
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {}

// Fetch Assignees
$assignees = [];
try {
    $assigneeStmt = $pdo->query(
        "SELECT u.user_id, u.full_name, r.role_name
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         WHERE r.role_name IN ('admin', 'it_staff', 'engineer')
         ORDER BY u.full_name ASC"
    );
    $assignees = $assigneeStmt->fetchAll();
} catch (PDOException $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject     = trim($_POST['subject'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $categoryId  = (int)($_POST['category_id'] ?? 0);
    $priority    = trim($_POST['priority'] ?? 'Medium');
    $status      = trim($_POST['status'] ?? 'Open');
    $assignedTo  = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
    $currentAssigneeId = !empty($ticket['staff_id']) ? (int)$ticket['staff_id'] : null;
    $assignedBy = ($assignedTo === null)
        ? null
        : (($assignedTo !== $currentAssigneeId) ? (int)$currentUser['id'] : ($ticket['assigned_by'] ?? null));

    if (empty($subject) || empty($description)) {
        $alertError = 'Please provide both a subject and description.';
    } else {
        try {
            $isResolved = in_array($status, ['Resolved', 'Closed']);
            $upStmt = $pdo->prepare(
                "UPDATE tickets SET 
                    subject = :subject,
                    description = :description,
                    category_id = :category_id,
                    priority = :priority,
                    status = :status,
                    staff_id = :staff_id,
                    assigned_by = :assigned_by,
                    resolved_date = " . ($isResolved ? "COALESCE(resolved_date, NOW())" : "NULL") . "
                 WHERE ticket_id = :id"
            );
            $upStmt->execute([
                ':subject'     => $subject,
                ':description' => $description,
                ':category_id' => $categoryId,
                ':priority'    => $priority,
                ':status'      => $status,
                ':staff_id'    => $assignedTo,
                ':assigned_by' => $assignedBy,
                ':id'          => $ticketId
            ]);

            // Record status change in ticket_history if status changed
            if ($ticket['status'] !== $status) {
                try {
                    $histStmt = $pdo->prepare(
                        "INSERT INTO ticket_history (ticket_id, old_status, new_status, changed_by, changed_date, notes)
                         VALUES (:ticket_id, :old_status, :new_status, :changed_by, NOW(), :notes)"
                    );
                    $histStmt->execute([
                        ':ticket_id'   => $ticketId,
                        ':old_status'  => $ticket['status'],
                        ':new_status'  => $status,
                        ':changed_by'  => $currentUser['id'],
                        ':notes'       => 'Status updated by ' . $currentUser['full_name']
                    ]);
                } catch (PDOException $e) {}
            }

            header('Location: list.php?updated=1');
            exit;
        } catch (PDOException $e) {
            $alertError = 'Failed to update ticket: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-3">
  <a href="view.php?id=<?= $ticket['ticket_id'] ?>" class="text-decoration-none text-muted small">&larr; Back to Ticket</a>
  <h1 class="page-title mt-1 mb-0">Edit Ticket</h1>
</div>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="submit-card">
  <form method="POST" action="edit.php?id=<?= $ticket['ticket_id'] ?>">
    <div class="mb-3">
      <label class="form-group-label" for="subject">Subject</label>
      <input type="text" class="form-control-custom" id="subject" name="subject" value="<?= htmlspecialchars($ticket['subject']) ?>" required />
    </div>

    <div class="row g-4 mb-3">
      <div class="col-md-4">
        <label class="form-group-label" for="category_id">Category</label>
        <select class="form-select-custom" id="category_id" name="category_id" required>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['category_id'] ?>" <?= ($cat['category_id'] == $ticket['category_id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($cat['category_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-group-label" for="priority">Priority</label>
        <select class="form-select-custom" id="priority" name="priority" required>
          <option value="Low" <?= ($ticket['priority'] === 'Low') ? 'selected' : '' ?>>Low</option>
          <option value="Medium" <?= ($ticket['priority'] === 'Medium') ? 'selected' : '' ?>>Medium</option>
          <option value="High" <?= ($ticket['priority'] === 'High') ? 'selected' : '' ?>>High</option>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-group-label" for="status">Status</label>
        <select class="form-select-custom" id="status" name="status" required>
          <option value="Open" <?= ($ticket['status'] === 'Open') ? 'selected' : '' ?>>Open</option>
          <option value="Assigned" <?= ($ticket['status'] === 'Assigned') ? 'selected' : '' ?>>Assigned</option>
          <option value="In Progress" <?= ($ticket['status'] === 'In Progress') ? 'selected' : '' ?>>In Progress</option>
          <option value="Resolved" <?= ($ticket['status'] === 'Resolved') ? 'selected' : '' ?>>Resolved</option>
          <option value="Closed" <?= ($ticket['status'] === 'Closed') ? 'selected' : '' ?>>Closed</option>
        </select>
      </div>
    </div>

    <div class="mb-3">
      <label class="form-group-label" for="assigned_to">Assignee</label>
      <select class="form-select-custom" id="assigned_to" name="assigned_to">
        <option value="">Unassigned</option>
        <?php foreach ($assignees as $staff): ?>
          <option value="<?= $staff['user_id'] ?>" <?= ($staff['user_id'] == $ticket['staff_id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($staff['full_name']) ?><?= ($staff['role_name'] === 'engineer') ? ' (Engineer)' : '' ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="mb-4">
      <label class="form-group-label" for="description">Description</label>
      <textarea class="textarea-custom" id="description" name="description" rows="5" required><?= htmlspecialchars($ticket['description']) ?></textarea>
    </div>

    <div class="form-actions-row">
      <a href="view.php?id=<?= $ticket['ticket_id'] ?>" class="btn-cancel">Cancel</a>
      <button type="submit" class="btn-submit-ticket">Save Changes</button>
    </div>
  </form>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
