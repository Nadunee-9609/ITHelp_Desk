<?php
// tickets/my_tickets.php — My Tickets Page (Tickets created by logged-in user)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'My Tickets';
$activePage = 'my_tickets';

$userId   = $currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'];

// Filter by status (GET)
$filterStatus = trim($_GET['status'] ?? '');
$searchQuery  = trim($_GET['q'] ?? '');

$validStatuses = ['Open', 'Assigned', 'In Progress', 'Resolved', 'Closed'];

$whereClauses = ["t.user_id = :user_id"];
$params       = [':user_id' => $userId];

if (!empty($filterStatus) && in_array($filterStatus, $validStatuses)) {
    $whereClauses[] = "t.status = :status";
    $params[':status'] = $filterStatus;
}

if (!empty($searchQuery)) {
    $whereClauses[] = "(t.subject LIKE :q OR t.description LIKE :q OR c.category_name LIKE :q OR CAST(t.ticket_id AS CHAR) LIKE :q)";
    $params[':q'] = '%' . $searchQuery . '%';
}

$whereSql = ' WHERE ' . implode(' AND ', $whereClauses);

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
            COALESCE(c.category_name, 'General') AS category_name,
            COALESCE(s.full_name, 'Unassigned') AS assignee_name
         FROM tickets t
         LEFT JOIN categories c ON c.category_id = t.category_id
         LEFT JOIN users s ON s.user_id = t.staff_id
         $whereSql
         ORDER BY t.ticket_id DESC"
    );
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">My Tickets</h1>
    <p class="page-subtitle mb-0">Browse and track tickets you have submitted to the IT Help Desk.</p>
  </div>
  <a href="create.php" class="btn btn-primary fw-semibold px-4 py-2">
    <i class="bi bi-plus-lg me-1"></i> Submit New Ticket
  </a>
</div>

<!-- ── FILTER AND SEARCH BAR ── -->
<div class="card border-0 shadow-sm rounded-3 mb-4 p-3 bg-white">
  <form method="GET" action="my_tickets.php" class="row g-3 align-items-end">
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
      <label class="form-label small fw-bold text-muted mb-1" for="ticketSearchBox">Search Tickets</label>
      <div class="input-group input-group-sm">
        <span class="input-group-text bg-light text-muted border-end-0">
          <i class="bi bi-search"></i>
        </span>
        <input
          type="text"
          class="form-control border-start-0"
          id="ticketSearchBox"
          name="q"
          placeholder="Type to filter by Ticket ID, Subject, or Category..."
          value="<?= htmlspecialchars($searchQuery) ?>"
        />
        <?php if (!empty($searchQuery) || !empty($filterStatus)): ?>
          <a href="my_tickets.php" class="btn btn-outline-secondary" title="Clear Filters">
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
    </div>
  </form>
</div>

<!-- ── TICKETS TABLE ── -->
<div class="dashboard-card p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">
      Showing <strong><?= count($tickets) ?></strong> ticket(s)
      <?php if (!empty($filterStatus) || !empty($searchQuery)): ?>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-2">Filtered</span>
      <?php endif; ?>
    </div>
    <span class="small text-muted fst-italic">
      <i class="bi bi-info-circle me-1"></i> Click any row to view ticket details
    </span>
  </div>

  <div class="tickets-table-container table-responsive">
    <table class="tickets-table" id="myTicketsTable">
      <thead>
        <tr>
          <th style="width: 120px;">Ticket ID</th>
          <th>Subject</th>
          <th style="width: 150px;">Category</th>
          <th style="width: 120px;">Priority</th>
          <th style="width: 130px;">Status</th>
          <th style="width: 130px;">Date</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tickets)): ?>
          <tr>
            <td colspan="6" class="text-center py-5 text-muted">
              <i class="bi bi-inbox fs-2 d-block mb-2"></i>
              <?php if (!empty($filterStatus) || !empty($searchQuery)): ?>
                No tickets match your filter criteria.
                <div class="mt-2">
                  <a href="my_tickets.php" class="btn btn-sm btn-outline-primary">Reset Filters</a>
                </div>
              <?php else: ?>
                You have not submitted any support tickets yet.
                <div class="mt-3">
                  <a href="create.php" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg me-1"></i> Submit a Ticket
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
    const searchInput = document.getElementById('ticketSearchBox');
    const tableBody   = document.querySelector('#myTicketsTable tbody');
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
