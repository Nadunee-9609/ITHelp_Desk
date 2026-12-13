<?php
// tickets/assigned.php — My Assigned Tickets (IT Staff & Admin)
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

$pageTitle  = 'My Assigned Tickets';
$activePage = 'assigned_tickets';

// Filter by status & search query (GET)
$filterStatus = trim($_GET['status'] ?? '');
$searchQuery  = trim($_GET['q'] ?? '');

$validStatuses = ['Assigned', 'In Progress', 'Resolved', 'Closed'];

$whereClauses = ["(t.staff_id = :assigned_to OR t.assigned_by = :assigned_by)"];
$params       = [':assigned_to' => $userId, ':assigned_by' => $userId];

if (!empty($filterStatus) && in_array($filterStatus, $validStatuses)) {
    $whereClauses[] = "t.status = :status";
    $params[':status'] = $filterStatus;
}

if (!empty($searchQuery)) {
    $whereClauses[] = "(t.subject LIKE :q OR t.description LIKE :q OR c.category_name LIKE :q OR u.full_name LIKE :q OR CAST(t.ticket_id AS CHAR) LIKE :q)";
    $params[':q'] = '%' . $searchQuery . '%';
}

$whereSql = ' WHERE ' . implode(' AND ', $whereClauses);

// Fetch summary metrics for this staff member
$countMetrics = ['total' => 0, 'assigned' => 0, 'in_progress' => 0, 'resolved' => 0];
try {
    $mStmt = $pdo->prepare(
        "SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Assigned' THEN 1 ELSE 0 END) AS c_assigned,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS c_progress,
            SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS c_resolved
         FROM tickets 
         WHERE staff_id = :assigned_to OR assigned_by = :assigned_by"
    );
    $mStmt->execute([':assigned_to' => $userId, ':assigned_by' => $userId]);
    $mRow = $mStmt->fetch();
    if ($mRow) {
        $countMetrics['total']       = (int)$mRow['total'];
        $countMetrics['assigned']    = (int)$mRow['c_assigned'];
        $countMetrics['in_progress'] = (int)$mRow['c_progress'];
        $countMetrics['resolved']    = (int)$mRow['c_resolved'];
    }
} catch (PDOException $e) {
    // fallback defaults
}

// Fetch assigned tickets
$tickets = [];
try {
    $stmt = $pdo->prepare(
        "SELECT 
            t.ticket_id,
            t.subject,
            t.description,
            t.priority,
            t.status,
            t.created_date,
            t.resolved_date,
            COALESCE(c.category_name, 'General') AS category_name,
            COALESCE(u.full_name, 'Unknown Caller') AS caller_name,
            COALESCE(u.email, '') AS caller_email,
            COALESCE(a.full_name, 'Unassigned') AS assignee_name,
            a.designation AS assignee_designation,
            ar.role_name AS assignee_role
         FROM tickets t
         LEFT JOIN categories c ON c.category_id = t.category_id
         LEFT JOIN users u ON u.user_id = t.user_id
         LEFT JOIN users a ON a.user_id = t.staff_id
         LEFT JOIN roles ar ON ar.role_id = a.role_id
         $whereSql
         ORDER BY 
            CASE t.status 
              WHEN 'In Progress' THEN 1 
              WHEN 'Assigned' THEN 2 
              WHEN 'Resolved' THEN 3 
              ELSE 4 
            END ASC,
            CASE t.priority 
              WHEN 'High' THEN 1 
              WHEN 'Medium' THEN 2 
              WHEN 'Low' THEN 3 
              ELSE 4 
            END ASC,
            t.ticket_id DESC"
    );
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- ── PAGE HEADER ── -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h1 class="page-title mb-1">My Assigned Tickets</h1>
    <p class="page-subtitle mb-0">Manage tickets assigned to you or delegated by you.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="pending.php" class="btn btn-outline-primary fw-semibold px-3 py-2">
      <i class="bi bi-inbox me-1"></i> Pick Pending Tickets
    </a>
  </div>
</div>

<!-- ── QUICK METRICS PILLS ── -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="dashboard-card p-3 d-flex align-items-center gap-3">
      <div class="rounded-circle d-flex align-items-center justify-content-center bg-primary-subtle text-primary" style="width: 44px; height: 44px; font-size: 1.25rem;">
        <i class="bi bi-stack"></i>
      </div>
      <div>
        <div class="small text-muted fw-semibold">Total Managed</div>
        <div class="fs-4 fw-bold text-dark"><?= $countMetrics['total'] ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="dashboard-card p-3 d-flex align-items-center gap-3">
      <div class="rounded-circle d-flex align-items-center justify-content-center bg-info-subtle text-info" style="width: 44px; height: 44px; font-size: 1.25rem;">
        <i class="bi bi-person-check"></i>
      </div>
      <div>
        <div class="small text-muted fw-semibold">New Assigned</div>
        <div class="fs-4 fw-bold text-dark"><?= $countMetrics['assigned'] ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="dashboard-card p-3 d-flex align-items-center gap-3">
      <div class="rounded-circle d-flex align-items-center justify-content-center bg-warning-subtle text-warning" style="width: 44px; height: 44px; font-size: 1.25rem;">
        <i class="bi bi-gear-wide-connected"></i>
      </div>
      <div>
        <div class="small text-muted fw-semibold">In Progress</div>
        <div class="fs-4 fw-bold text-dark"><?= $countMetrics['in_progress'] ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="dashboard-card p-3 d-flex align-items-center gap-3">
      <div class="rounded-circle d-flex align-items-center justify-content-center bg-success-subtle text-success" style="width: 44px; height: 44px; font-size: 1.25rem;">
        <i class="bi bi-check2-circle"></i>
      </div>
      <div>
        <div class="small text-muted fw-semibold">Resolved</div>
        <div class="fs-4 fw-bold text-dark"><?= $countMetrics['resolved'] ?></div>
      </div>
    </div>
  </div>
</div>

<!-- ── FILTER AND SEARCH BAR ── -->
<div class="card border-0 shadow-sm rounded-3 mb-4 p-3 bg-white">
  <form method="GET" action="assigned.php" class="row g-3 align-items-end">
    <!-- Filter by Status -->
    <div class="col-12 col-md-4 col-lg-3">
      <label class="form-label small fw-bold text-muted mb-1" for="statusFilter">Filter by Status</label>
      <select class="form-select form-select-sm" id="statusFilter" name="status" onchange="this.form.submit()">
        <option value="">All Statuses</option>
        <?php foreach ($validStatuses as $st): ?>
          <option value="<?= $st ?>" <?= ($filterStatus === $st) ? 'selected' : '' ?>>
            <?= $st ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Search Box -->
    <div class="col-12 col-md-6 col-lg-6">
      <label class="form-label small fw-bold text-muted mb-1" for="assignedSearchBox">Search Tickets</label>
      <div class="input-group input-group-sm">
        <span class="input-group-text bg-light text-muted border-end-0">
          <i class="bi bi-search"></i>
        </span>
        <input
          type="text"
          class="form-control border-start-0"
          id="assignedSearchBox"
          name="q"
          placeholder="Filter by Ticket ID, Subject, Caller, or Category..."
          value="<?= htmlspecialchars($searchQuery) ?>"
        />
        <?php if (!empty($searchQuery) || !empty($filterStatus)): ?>
          <a href="assigned.php" class="btn btn-outline-secondary" title="Clear Filters">
            <i class="bi bi-x-lg"></i>
          </a>
        <?php endif; ?>
      </div>
    </div>

    <!-- Submit Search Button -->
    <div class="col-12 col-md-2 col-lg-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary btn-sm px-3 fw-semibold">
        <i class="bi bi-funnel me-1"></i> Filter
      </button>
      <?php if (!empty($searchQuery) || !empty($filterStatus)): ?>
        <a href="assigned.php" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- ── ASSIGNED TICKETS TABLE ── -->
<div class="dashboard-card p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">
      Showing <strong><?= count($tickets) ?></strong> ticket(s) assigned to or delegated by you
      <?php if (!empty($filterStatus) || !empty($searchQuery)): ?>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2">Filtered</span>
      <?php endif; ?>
    </div>
    <span class="small text-muted fst-italic">
      <i class="bi bi-cursor me-1"></i> Click any row to open Ticket Details
    </span>
  </div>

  <div class="tickets-table-container table-responsive">
    <table class="tickets-table" id="assignedTicketsTable">
      <thead>
        <tr>
          <th style="width: 120px;">Ticket ID</th>
          <th>Subject</th>
          <th style="width: 180px;">Assignee</th>
          <th style="width: 150px;">Caller</th>
          <th style="width: 140px;">Category</th>
          <th style="width: 110px;">Priority</th>
          <th style="width: 130px;">Status</th>
          <th style="width: 130px;">Created Date</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tickets)): ?>
          <tr>
            <td colspan="8" class="text-center py-5 text-muted">
              <i class="bi bi-check-circle fs-2 text-success d-block mb-2"></i>
              <?php if (!empty($filterStatus) || !empty($searchQuery)): ?>
                No assigned tickets match your filter criteria.
                <div class="mt-2">
                  <a href="assigned.php" class="btn btn-sm btn-outline-primary">Reset Filters</a>
                </div>
              <?php else: ?>
                You currently have no tickets assigned to or delegated by you.
                <div class="mt-3">
                  <a href="pending.php" class="btn btn-sm btn-primary">
                    <i class="bi bi-inbox me-1"></i> Go to Pending Tickets Queue
                  </a>
                </div>
              <?php endif; ?>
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
            <tr
              class="ticket-clickable-row"
              data-href="view.php?id=<?= $t['ticket_id'] ?>"
              tabindex="0"
              title="Click to view details for <?= htmlspecialchars($formattedId) ?>"
            >
              <td class="td-id">
                <a href="view.php?id=<?= $t['ticket_id'] ?>" class="text-decoration-none fw-bold" onclick="event.stopPropagation();">
                  <?= htmlspecialchars($formattedId) ?>
                </a>
              </td>
              <td class="td-desc">
                <div class="fw-semibold text-dark text-truncate" style="max-width: 320px;" title="<?= htmlspecialchars($t['subject']) ?>">
                  <?= htmlspecialchars($t['subject']) ?>
                </div>
                <div class="text-muted small text-truncate" style="max-width: 320px;">
                  <?= htmlspecialchars($t['description']) ?>
                </div>
              </td>
              <td>
                <div class="fw-semibold text-dark small"><?= htmlspecialchars($t['assignee_name']) ?></div>
                <?php if ($t['assignee_role'] === 'engineer' && !empty($t['assignee_designation'])): ?>
                  <div class="text-muted small">Engineer(<?= htmlspecialchars($t['assignee_designation']) ?>)</div>
                <?php endif; ?>
              </td>
              <td>
                <div class="fw-semibold text-dark small"><?= htmlspecialchars($t['caller_name']) ?></div>
                <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars($t['caller_email']) ?></div>
              </td>
              <td class="td-category"><?= htmlspecialchars($t['category_name']) ?></td>
              <td>
                <span class="priority-badge priority-<?= htmlspecialchars($prioritySlug) ?>">
                  <?= htmlspecialchars($priorityText) ?>
                </span>
              </td>
              <td>
                <span class="status-badge status-<?= htmlspecialchars($statusSlug) ?>">
                  <?= htmlspecialchars($statusText) ?>
                </span>
              </td>
              <td class="small text-muted"><?= date('M d, Y', strtotime($t['created_date'])) ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<style>
  .ticket-clickable-row {
    cursor: pointer;
    transition: background-color 0.15s ease;
  }
  .ticket-clickable-row:hover {
    background-color: #f1f5f9 !important;
  }
  .ticket-clickable-row:focus {
    outline: 2px solid #2563eb;
    background-color: #f8fafc;
  }
</style>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    // Row click navigation to Ticket Details
    const rows = document.querySelectorAll('.ticket-clickable-row');
    rows.forEach(row => {
      row.addEventListener('click', () => {
        const href = row.getAttribute('data-href');
        if (href) {
          window.location.href = href;
        }
      });
      row.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          const href = row.getAttribute('data-href');
          if (href) {
            window.location.href = href;
          }
        }
      });
    });

    // Real-time client-side search filtering
    const searchInput = document.getElementById('assignedSearchBox');
    const tableBody   = document.querySelector('#assignedTicketsTable tbody');
    if (searchInput && tableBody) {
      searchInput.addEventListener('input', () => {
        const query = searchInput.value.toLowerCase().trim();
        const tableRows = tableBody.querySelectorAll('tr.ticket-clickable-row');

        tableRows.forEach(tr => {
          const text = tr.innerText.toLowerCase();
          if (text.includes(query)) {
            tr.style.display = '';
          } else {
            tr.style.display = 'none';
          }
        });
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
