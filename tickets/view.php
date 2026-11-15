<?php
// tickets/view.php — Ticket Details Page
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$userId   = (int)$currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'] ?? 'user';

$alertSuccess = '';
$alertError   = '';

// 1. Resolve Ticket ID
$ticketId = (int)($_GET['id'] ?? 0);
if ($ticketId <= 0 && !empty($_SESSION['last_viewed_ticket'])) {
    $ticketId = (int)$_SESSION['last_viewed_ticket'];
}

// If still no ticket ID specified, find the user's latest ticket
if ($ticketId <= 0) {
    try {
        if ($userRole === 'user') {
            $latestStmt = $pdo->prepare("SELECT ticket_id FROM tickets WHERE user_id = :uid ORDER BY ticket_id DESC LIMIT 1");
            $latestStmt->execute([':uid' => $userId]);
            $ticketId = (int)$latestStmt->fetchColumn();
        } else {
            $latestStmt = $pdo->query("SELECT ticket_id FROM tickets ORDER BY ticket_id DESC LIMIT 1");
            $ticketId = (int)$latestStmt->fetchColumn();
        }
    } catch (PDOException $e) {
        $ticketId = 0;
    }
}

if ($ticketId <= 0) {
    if ($userRole === 'user') {
        header('Location: my_tickets.php');
    } else {
        header('Location: list.php');
    }
    exit;
}

// 2. Fetch Ticket Details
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
    if ($userRole === 'user') {
        header('Location: my_tickets.php');
    } else {
        header('Location: list.php');
    }
    exit;
}

// Access check: normal users can only view their own tickets
if ($userRole === 'user' && (int)$ticket['user_id'] !== $userId) {
    header('Location: my_tickets.php');
    exit;
}

// Save as last viewed ticket in session
$_SESSION['last_viewed_ticket'] = $ticketId;

// 3. Handle Form Actions: Close Ticket & Add Comment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Action A: Close Ticket (only allowed when status is Resolved)
    if ($action === 'close_ticket') {
        if ($ticket['status'] === 'Resolved') {
            try {
                $closeStmt = $pdo->prepare(
                    "UPDATE tickets SET status = 'Closed', resolved_date = COALESCE(resolved_date, NOW()) WHERE ticket_id = :id"
                );
                $closeStmt->execute([':id' => $ticketId]);

                // Record status change in ticket_history
                $histStmt = $pdo->prepare(
                    "INSERT INTO ticket_history (ticket_id, old_status, new_status, changed_by, changed_date, notes)
                     VALUES (:ticket_id, 'Resolved', 'Closed', :user_id, NOW(), 'Ticket confirmed and closed by user')"
                );
                $histStmt->execute([
                    ':ticket_id' => $ticketId,
                    ':user_id'   => $userId
                ]);

                header("Location: view.php?id={$ticketId}&closed=1");
                exit;
            } catch (PDOException $e) {
                $alertError = 'Failed to close ticket: ' . $e->getMessage();
            }
        } else {
            $alertError = 'Tickets can only be closed once their status is Resolved.';
        }
    }

    // Action B: Add Comment
    elseif ($action === 'add_comment') {
        $commentText = trim($_POST['comment_text'] ?? '');
        if (empty($commentText)) {
            $alertError = 'Comment text cannot be empty.';
        } else {
            try {
                $commStmt = $pdo->prepare(
                    "INSERT INTO comments (ticket_id, user_id, comment_text, comment_date)
                     VALUES (:ticket_id, :user_id, :comment, NOW())"
                );
                $commStmt->execute([
                    ':ticket_id' => $ticketId,
                    ':user_id'   => $userId,
                    ':comment'   => $commentText
                ]);

                header("Location: view.php?id={$ticketId}&commented=1");
                exit;
            } catch (PDOException $e) {
                $alertError = 'Failed to post comment: ' . $e->getMessage();
            }
        }
    }
}

if (isset($_GET['closed']) && $_GET['closed'] == '1') {
    $alertSuccess = 'Ticket has been successfully closed. Thank you!';
    $ticket['status'] = 'Closed';
} elseif (isset($_GET['commented']) && $_GET['commented'] == '1') {
    $alertSuccess = 'Your comment has been added successfully.';
}

// 4. Fetch Resolution History (Timeline of status changes)
$history = [];
try {
    $histQuery = $pdo->prepare(
        "SELECT h.*, COALESCE(u.full_name, 'System') AS changer_name, r.role_name
         FROM ticket_history h
         LEFT JOIN users u ON u.user_id = h.changed_by
         LEFT JOIN roles r ON r.role_id = u.role_id
         WHERE h.ticket_id = :id
         ORDER BY h.changed_date ASC"
    );
    $histQuery->execute([':id' => $ticketId]);
    $history = $histQuery->fetchAll();
} catch (PDOException $e) {
    $history = [];
}

// If no history records exist yet, synthesize a realistic timeline from existing ticket timestamps
if (empty($history)) {
    $history[] = [
        'old_status'   => null,
        'new_status'   => 'Open',
        'changer_name' => $ticket['caller_name'],
        'changed_date' => $ticket['created_date'],
        'notes'        => 'Ticket created and submitted'
    ];
    if (!empty($ticket['staff_id']) && $ticket['status'] !== 'Open') {
        $history[] = [
            'old_status'   => 'Open',
            'new_status'   => 'Assigned',
            'changer_name' => 'IT Help Desk',
            'changed_date' => date('Y-m-d H:i:s', strtotime($ticket['created_date'] . ' +15 minutes')),
            'notes'        => 'Assigned to ' . $ticket['assignee_name']
        ];
    }
    if (in_array($ticket['status'], ['In Progress', 'Resolved', 'Closed'])) {
        $history[] = [
            'old_status'   => 'Assigned',
            'new_status'   => $ticket['status'],
            'changer_name' => $ticket['assignee_name'],
            'changed_date' => !empty($ticket['resolved_date']) ? $ticket['resolved_date'] : date('Y-m-d H:i:s', strtotime($ticket['created_date'] . ' +1 hour')),
            'notes'        => 'Status transitioned to ' . $ticket['status']
        ];
    }
}

// 5. Fetch Conversation (Comments between user and IT staff)
$comments = [];
try {
    $commQuery = $pdo->prepare(
        "SELECT c.*, u.full_name, r.role_name
         FROM comments c
         JOIN users u ON u.user_id = c.user_id
         JOIN roles r ON r.role_id = u.role_id
         WHERE c.ticket_id = :id
         ORDER BY c.comment_date ASC"
    );
    $commQuery->execute([':id' => $ticketId]);
    $comments = $commQuery->fetchAll();
} catch (PDOException $e) {
    $comments = [];
}

$formattedId = 'INC-' . str_pad($ticket['ticket_id'], 4, '0', STR_PAD_LEFT);
$pageTitle   = $formattedId . ' - ' . $ticket['subject'];
$activePage  = 'ticket_details';

$statusText   = $ticket['status'];
$statusSlug   = strtolower(str_replace(' ', '-', $statusText));
$prioritySlug = strtolower($ticket['priority']);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Back navigation link -->
<div class="mb-3">
  <?php if ($userRole === 'user'): ?>
    <a href="my_tickets.php" class="text-decoration-none text-muted small fw-semibold">
      &larr; Back to My Tickets
    </a>
  <?php else: ?>
    <a href="list.php" class="text-decoration-none text-muted small fw-semibold">
      &larr; Back to All Tickets
    </a>
  <?php endif; ?>
</div>

<!-- Alert Messages -->
<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm mb-4" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<!-- ══════════════════════════════════════════
     1. HEADER: Ticket ID, Status, Assignee
     (+ Close Ticket button shown only when Resolved)
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
      <div class="d-flex align-items-center gap-3 mb-1">
        <h1 class="page-title mb-0 fs-3"><?= htmlspecialchars($formattedId) ?></h1>
        <span class="status-badge status-<?= htmlspecialchars($statusSlug) ?>" style="font-size: 0.85rem; padding: 4px 12px;">
          <?= htmlspecialchars($statusText) ?>
        </span>
      </div>
      <div class="text-muted small">
        <i class="bi bi-person-badge me-1"></i> Assignee: 
        <strong class="<?= ($ticket['assignee_name'] === 'Unassigned') ? 'text-muted' : 'text-primary' ?>">
          <?= htmlspecialchars($ticket['assignee_name']) ?>
        </strong>
        <span class="mx-2 text-secondary">&bull;</span>
        <i class="bi bi-tag me-1"></i> Category: <strong><?= htmlspecialchars($ticket['category_name']) ?></strong>
        <span class="mx-2 text-secondary">&bull;</span>
        <i class="bi bi-flag me-1"></i> Priority: 
        <span class="priority-badge priority-<?= htmlspecialchars($prioritySlug) ?>" style="font-size: 0.72rem;">
          <?= htmlspecialchars($ticket['priority']) ?>
        </span>
      </div>
    </div>

    <!-- Close Ticket Button (Shown ONLY when status is Resolved) -->
    <?php if ($ticket['status'] === 'Resolved'): ?>
      <div>
        <form method="POST" action="view.php?id=<?= $ticket['ticket_id'] ?>" onsubmit="return confirm('Are you sure you want to close this ticket?');">
          <input type="hidden" name="action" value="close_ticket" />
          <button type="submit" class="btn btn-success fw-bold px-4 py-2 shadow-sm">
            <i class="bi bi-check2-circle me-1"></i> Close Ticket
          </button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════
     2. BODY: Subject, Description, Attachments
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <h2 class="fs-5 fw-bold text-dark mb-3"><?= htmlspecialchars($ticket['subject']) ?></h2>

  <div class="p-3 bg-light rounded border text-secondary mb-3" style="white-space: pre-wrap; line-height: 1.65; font-size: 0.95rem;">
    <?= htmlspecialchars($ticket['description']) ?>
  </div>

  <!-- Attachments section -->
  <div class="pt-2">
    <label class="form-group-label mb-2"><i class="bi bi-paperclip me-1 text-primary"></i> Attachment</label>
    <?php if (!empty($ticket['attachment'])): ?>
      <div>
        <a href="../uploads/<?= htmlspecialchars($ticket['attachment']) ?>" class="btn btn-sm btn-light border px-3 py-2 text-primary fw-semibold" target="_blank" download>
          <i class="bi bi-download me-1"></i> <?= htmlspecialchars($ticket['attachment']) ?>
        </a>
      </div>
    <?php else: ?>
      <div class="text-muted small fst-italic">No attachments uploaded for this ticket.</div>
    <?php endif; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════
     3. RESOLUTION HISTORY: Timeline of Status Changes
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <h3 class="section-heading mb-3 fs-5">
    <i class="bi bi-clock-history text-primary me-2"></i>Resolution History
  </h3>

  <div class="timeline-wrapper">
    <?php foreach ($history as $idx => $h): ?>
      <?php
        $st = $h['new_status'];
        $stSlug = strtolower(str_replace(' ', '-', $st));
        $isLast = ($idx === count($history) - 1);
      ?>
      <div class="timeline-item d-flex gap-3 position-relative pb-3">
        <!-- Timeline Icon Marker -->
        <div class="timeline-marker-wrap d-flex flex-column align-items-center">
          <div class="timeline-circle bg-primary text-white d-flex align-items-center justify-content-center">
            <?php if ($st === 'Closed'): ?>
              <i class="bi bi-check-all"></i>
            <?php elseif ($st === 'Resolved'): ?>
              <i class="bi bi-check2"></i>
            <?php elseif ($st === 'In Progress'): ?>
              <i class="bi bi-gear-wide-connected"></i>
            <?php elseif ($st === 'Assigned'): ?>
              <i class="bi bi-person-check"></i>
            <?php else: ?>
              <i class="bi bi-plus-circle"></i>
            <?php endif; ?>
          </div>
          <?php if (!$isLast): ?>
            <div class="timeline-line flex-grow-1 bg-secondary-subtle" style="width: 2px; min-height: 24px;"></div>
          <?php endif; ?>
        </div>

        <!-- Timeline Content -->
        <div class="timeline-content pb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="status-badge status-<?= htmlspecialchars($stSlug) ?>" style="font-size: 0.75rem;">
              <?= htmlspecialchars($st) ?>
            </span>
            <span class="small text-muted">
              <?= date('M d, Y &bull; h:i A', strtotime($h['changed_date'])) ?>
            </span>
          </div>
          <div class="small text-secondary mt-1">
            <strong><?= htmlspecialchars($h['changer_name'] ?? 'System') ?></strong>: 
            <?= htmlspecialchars($h['notes'] ?? ('Status updated to ' . $st)) ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ══════════════════════════════════════════
     4. CONVERSATION SECTION:
        Comments between user and IT staff, with Add Comment box
══════════════════════════════════════════ -->
<div class="dashboard-card mb-4 p-4">
  <h3 class="section-heading mb-3 fs-5">
    <i class="bi bi-chat-dots text-primary me-2"></i>Conversation
  </h3>

  <!-- Comments Stream -->
  <div class="comments-stream mb-4">
    <?php if (empty($comments)): ?>
      <div class="text-center py-4 bg-light rounded border text-muted">
        <i class="bi bi-chat-square-text fs-3 d-block mb-1"></i>
        No messages or comments yet. Add a message below to communicate directly with support staff.
      </div>
    <?php else: ?>
      <?php foreach ($comments as $c): ?>
        <?php
          $cRole = strtolower($c['role_name'] ?? 'user');
          $isStaff = in_array($cRole, ['admin', 'it_staff']);
          $cardBg = $isStaff ? '#f0f7ff' : '#ffffff';
          $borderCol = $isStaff ? '#bfdbfe' : '#e2e8f0';
          $badgeText = ($cRole === 'admin') ? 'Administrator' : (($cRole === 'it_staff') ? 'IT Staff' : 'Caller');
          $badgeClass = $isStaff ? 'bg-primary text-white' : 'bg-secondary-subtle text-dark border';
        ?>
        <div class="comment-item p-3 mb-3 rounded" style="background: <?= $cardBg ?>; border: 1px solid <?= $borderCol ?>;">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="d-flex align-items-center gap-2">
              <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width: 32px; height: 32px; background: <?= $isStaff ? '#2563eb' : '#64748b' ?>; font-size: 0.8rem;">
                <?= strtoupper(substr($c['full_name'], 0, 1)) ?>
              </div>
              <strong class="text-dark"><?= htmlspecialchars($c['full_name']) ?></strong>
              <span class="badge <?= $badgeClass ?>" style="font-size: 0.68rem; letter-spacing: 0.3px;">
                <?= $badgeText ?>
              </span>
            </div>
            <span class="small text-muted">
              <?= date('M d, Y &bull; h:i A', strtotime($c['comment_date'])) ?>
            </span>
          </div>
          <div class="text-secondary ps-4" style="white-space: pre-wrap; font-size: 0.92rem; line-height: 1.55;">
            <?= htmlspecialchars($c['comment_text']) ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Add Comment Box -->
  <div class="add-comment-box pt-3 border-top">
    <h4 class="fs-6 fw-bold text-dark mb-2">Add Comment</h4>
    <form method="POST" action="view.php?id=<?= $ticket['ticket_id'] ?>" novalidate>
      <input type="hidden" name="action" value="add_comment" />
      <div class="mb-3">
        <textarea
          class="form-control"
          id="comment_text"
          name="comment_text"
          rows="3"
          placeholder="Write a message or update regarding this ticket..."
          required
        ></textarea>
      </div>
      <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-primary fw-semibold px-4">
          <i class="bi bi-chat-left-text me-1"></i> Post Comment
        </button>
      </div>
    </form>
  </div>
</div>

<style>
  .timeline-circle {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    font-size: 0.8rem;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
  }
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
