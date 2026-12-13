<?php
// tickets/pending.php — Pending Unassigned Tickets Queue (IT Staff & Admin)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$userId   = (int)$currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'] ?? 'user';

// Access Gate: IT Staff & Admin only
if (!in_array($userRole, ['it_staff', 'admin'])) {
    if ($userRole === 'engineer') {
        header('Location: ../dashboard/index.php');
        exit;
    }
    header('Location: my_tickets.php');
    exit;
}

$pageTitle  = 'Pending Tickets';
$activePage = 'pending_tickets';
$alertSuccess = '';
$alertError = '';

if (isset($_GET['assigned']) && $_GET['assigned'] === '1') {
    $alertSuccess = 'Ticket assigned successfully.';
}

if (empty($_SESSION['ticket_assignment_token'])) {
    $_SESSION['ticket_assignment_token'] = bin2hex(random_bytes(32));
}

// ─────────────────────────────────────────────────────────────
// Fetch active Admin and Engineer accounts eligible for assignment
// ─────────────────────────────────────────────────────────────
$staffList = [];
try {
    $staffStmt = $pdo->query(
        "SELECT u.user_id, u.full_name, u.email, u.designation, r.role_name
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         WHERE r.role_name IN ('admin', 'engineer')
           AND u.status = 'Active'
         ORDER BY u.full_name ASC"
    );
    $staffList = $staffStmt->fetchAll();
} catch (PDOException $e) {
    $staffList = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'assign_ticket') {
    $ticketId = (int)($_POST['ticket_id'] ?? 0);
    $assigneeId = (int)($_POST['staff_id'] ?? 0);
    $postedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($postedToken) || !hash_equals($_SESSION['ticket_assignment_token'], $postedToken)) {
        $alertError = 'Your session expired. Refresh the page and try again.';
    } elseif ($ticketId <= 0 || $assigneeId <= 0) {
        $alertError = 'Select a ticket and an assignee before confirming.';
    } else {
        try {
            $pdo->beginTransaction();

            $ticketStmt = $pdo->prepare(
                "SELECT ticket_id, subject, status, staff_id
                 FROM tickets
                 WHERE ticket_id = :ticket_id
                 FOR UPDATE"
            );
            $ticketStmt->execute([':ticket_id' => $ticketId]);
            $ticket = $ticketStmt->fetch();

            if (!$ticket || !in_array($ticket['status'], ['Open', 'Assigned'], true)) {
                $pdo->rollBack();
                $alertError = 'This ticket is no longer available for assignment.';
            } else {
                $hasAssignee = false;
                if (!empty($ticket['staff_id'])) {
                    $currentAssigneeStmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id = :user_id LIMIT 1");
                    $currentAssigneeStmt->execute([':user_id' => (int)$ticket['staff_id']]);
                    $hasAssignee = (bool)$currentAssigneeStmt->fetchColumn();
                }

                if ($hasAssignee) {
                    $pdo->rollBack();
                    $alertError = 'This ticket has already been assigned.';
                } else {
                    $assigneeStmt = $pdo->prepare(
                        "SELECT u.user_id, u.full_name
                         FROM users u
                         JOIN roles r ON r.role_id = u.role_id
                         WHERE u.user_id = :user_id
                           AND u.status = 'Active'
                           AND r.role_name IN ('admin', 'engineer')
                         FOR UPDATE"
                    );
                    $assigneeStmt->execute([':user_id' => $assigneeId]);
                    $assignee = $assigneeStmt->fetch();

                    if (!$assignee) {
                        $pdo->rollBack();
                        $alertError = 'The selected assignee is no longer active or eligible.';
                    } else {
                        $updateStmt = $pdo->prepare(
                            "UPDATE tickets
                             SET staff_id = :staff_id, assigned_by = :assigned_by, status = 'Assigned'
                             WHERE ticket_id = :ticket_id"
                        );
                        $updateStmt->execute([
                            ':staff_id' => $assigneeId,
                            ':assigned_by' => $userId,
                            ':ticket_id' => $ticketId
                        ]);

                        $ticketCode = 'INC-' . str_pad($ticketId, 4, '0', STR_PAD_LEFT);
                        $notificationStmt = $pdo->prepare(
                            "INSERT INTO notifications (user_id, ticket_id, message, is_read, created_at)
                             VALUES (:user_id, :ticket_id, :message, 0, NOW())"
                        );
                        $notificationStmt->execute([
                            ':user_id' => $assigneeId,
                            ':ticket_id' => $ticketId,
                            ':message' => 'Ticket ' . $ticketCode . ' assigned to you: ' . $ticket['subject']
                        ]);

                        $pdo->commit();
                        header('Location: pending.php?assigned=1');
                        exit;
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Pending ticket assignment failed: ' . $e->getMessage());
            $alertError = 'Failed to assign ticket: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// Fetch Unassigned Tickets (High Priority Shown First)
// ─────────────────────────────────────────────────────────────
$pendingTickets = [];
try {
    $q = "SELECT 
            t.ticket_id,
            t.subject,
            t.description,
            t.priority,
            t.status,
            t.created_date,
            COALESCE(u.full_name, 'Unknown') AS caller_name,
            COALESCE(c.category_name, 'General') AS category_name
          FROM tickets t
          LEFT JOIN users u ON u.user_id = t.user_id
          LEFT JOIN categories c ON c.category_id = t.category_id
          LEFT JOIN users s ON s.user_id = t.staff_id
          WHERE (t.staff_id IS NULL OR t.staff_id = 0 OR s.user_id IS NULL) AND t.status IN ('Open', 'Assigned')
          ORDER BY 
            CASE 
              WHEN t.priority = 'High' THEN 1 
              WHEN t.priority = 'Medium' THEN 2 
              WHEN t.priority = 'Low' THEN 3 
              ELSE 4 
            END ASC, 
            t.created_date ASC";
    $pendingTickets = $pdo->query($q)->fetchAll();
} catch (PDOException $e) {
    $pendingTickets = [];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">Pending Tickets Queue</h1>
    <p class="page-subtitle mb-0">Unassigned support tickets awaiting IT specialist allocation. High priority issues shown first.</p>
  </div>
  <a href="assigned.php" class="btn btn-outline-primary fw-semibold btn-sm px-3">
    <i class="bi bi-person-workspace me-1"></i> My Assigned Tickets
  </a>
</div>

<!-- Alert Messages -->
<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert" style="border-left: 5px solid #16a34a;">
    <i class="bi bi-check-circle-fill me-2 text-success"></i>
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert" style="border-left: 5px solid #dc2626;">
    <i class="bi bi-exclamation-triangle-fill me-2 text-danger"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<div class="dashboard-card p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">
      Pending Tickets: <strong><?= count($pendingTickets) ?></strong> unassigned ticket(s)
    </div>
    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
      <i class="bi bi-sort-down me-1"></i> Sorted: High Priority First
    </span>
  </div>

  <div class="tickets-table-container table-responsive">
    <table class="tickets-table" id="pendingTicketsTable">
      <thead>
        <tr>
          <th style="width: 110px;">ID</th>
          <th>Subject / Description</th>
          <th style="width: 140px;">Caller</th>
          <th style="width: 140px;">Category</th>
          <th style="width: 110px;">Priority</th>
          <th style="width: 110px;">Status</th>
          <th style="width: 120px;">Submitted</th>
          <th style="width: 130px;" class="text-center">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($pendingTickets)): ?>
          <tr>
            <td colspan="8" class="text-center py-5 text-muted">
              <i class="bi bi-check-circle fs-2 text-success d-block mb-2"></i>
              Great job! There are currently no unassigned pending tickets in the queue.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($pendingTickets as $t): ?>
            <?php
              $formattedId = 'INC-' . str_pad($t['ticket_id'], 4, '0', STR_PAD_LEFT);
              $priorityText = $t['priority'];
              $prioritySlug = strtolower($priorityText);
              $isHigh = ($priorityText === 'High');
            ?>
            <tr style="<?= $isHigh ? 'background-color: #fffaf0;' : '' ?>">
              <td class="td-id">
                <a href="view.php?id=<?= $t['ticket_id'] ?>" class="text-decoration-none fw-bold">
                  <?= htmlspecialchars($formattedId) ?>
                </a>
              </td>
              <td class="td-desc">
                <div class="fw-semibold text-dark text-truncate" style="max-width: 280px;" title="<?= htmlspecialchars($t['subject']) ?>">
                  <?= htmlspecialchars($t['subject']) ?>
                </div>
                <small class="text-muted text-truncate d-block" style="max-width: 280px;">
                  <?= htmlspecialchars(mb_substr($t['description'], 0, 70)) ?>...
                </small>
              </td>
              <td class="td-caller"><?= htmlspecialchars($t['caller_name']) ?></td>
              <td class="td-category"><?= htmlspecialchars($t['category_name']) ?></td>
              <td>
                <span class="priority-badge priority-<?= htmlspecialchars($prioritySlug) ?>">
                  <?= htmlspecialchars($priorityText) ?>
                </span>
              </td>
              <td>
                <span class="status-badge status-open">Open</span>
              </td>
              <td class="small text-muted"><?= date('M d, Y', strtotime($t['created_date'])) ?></td>
              <td class="text-center">
                <!-- Assign Button opens panel/modal -->
                <button
                  type="button"
                  class="btn btn-sm btn-primary px-3 fw-semibold shadow-sm"
                  data-bs-toggle="modal"
                  data-bs-target="#assignTicketModal"
                  data-ticket-id="<?= $t['ticket_id'] ?>"
                  data-ticket-code="<?= htmlspecialchars($formattedId) ?>"
                  data-ticket-subject="<?= htmlspecialchars($t['subject'], ENT_QUOTES) ?>"
                >
                  <i class="bi bi-person-plus me-1"></i> Assign
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══════════════════════════════════════════
     MODAL PANEL: PICK STAFF MEMBER & CONFIRM
══════════════════════════════════════════ -->
<div class="modal fade" id="assignTicketModal" tabindex="-1" aria-labelledby="assignModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title fs-6 fw-bold" id="assignModalLabel">
          <i class="bi bi-person-plus me-1"></i> Assign Ticket to Staff
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-4">
        <form method="POST" action="pending.php" id="assignTicketForm">
          <input type="hidden" name="action" value="assign_ticket" />
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ticket_assignment_token']) ?>" />
          <input type="hidden" id="modal_ticket_id" name="ticket_id" value="" />
          <div class="p-3 bg-light rounded border mb-3">
            <span class="badge bg-primary text-uppercase" id="modal_ticket_code">INC-0000</span>
            <div class="fw-bold text-dark mt-1" id="modal_ticket_subject">Ticket Subject</div>
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="modal_staff_id">Select Assignee (Engineer or Admin)</label>
            <select class="form-select" id="modal_staff_id" name="staff_id" required>
              <option value="" disabled selected>-- Select Engineer or Admin --</option>
              <?php foreach ($staffList as $st): ?>
                <?php $isCurrentUser = ($st['user_id'] == $userId); ?>
                <?php
                  $accountLabel = $st['full_name'];
                  if ($st['role_name'] === 'engineer' && !empty($st['designation'])) {
                      $designationLabel = 'Engineer(' . $st['designation'] . ')';
                      $accountLabel = ($st['full_name'] === $designationLabel)
                          ? $designationLabel
                          : $st['full_name'] . ' — ' . $designationLabel;
                  }
                ?>
                <option value="<?= $st['user_id'] ?>" <?= $isCurrentUser ? 'selected' : '' ?>>
                  <?= htmlspecialchars($accountLabel) ?><?= ($st['role_name'] === 'admin') ? ' (Admin)' : '' ?> <?= $isCurrentUser ? '— (You)' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
            <small class="text-muted d-block mt-2">
              <i class="bi bi-bell-fill text-warning me-1"></i> Once confirmed, ticket status will transition to <strong>Assigned</strong> and an automatic notification will be sent to the technician.
            </small>
          </div>
        </form>
      </div>

      <div class="modal-footer bg-light">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="assignTicketForm" class="btn btn-primary btn-sm px-3 fw-bold">
          <i class="bi bi-check2-circle me-1"></i> Confirm Assignment
        </button>
      </div>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const assignModal = document.getElementById('assignTicketModal');
    if (assignModal) {
      assignModal.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        const ticketId = button.getAttribute('data-ticket-id');
        const ticketCode = button.getAttribute('data-ticket-code');
        const ticketSubject = button.getAttribute('data-ticket-subject');

        document.getElementById('modal_ticket_id').value = ticketId;
        document.getElementById('modal_ticket_code').textContent = ticketCode;
        document.getElementById('modal_ticket_subject').textContent = ticketSubject;
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
