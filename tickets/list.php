<?php
// tickets/list.php — All Tickets Listing & Lifecycle Management
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$userRole  = $currentUser['role'] ?? 'user';
$isApi     = is_api_request();
if ($userRole === 'engineer') {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Access denied for Engineer role.'], 403);
    }
    header('Location: ../dashboard/index.php');
    exit;
}
if ($userRole === 'user') {
    if ($isApi) {
        send_json(['status' => 'failed', 'message' => 'Access denied: Admin or IT Staff role required.'], 403);
    }
    header('Location: my_tickets.php');
    exit;
}
$isAdmin   = ($userRole === 'admin');
$canDelete = in_array($userRole, ['admin', 'it_staff']);
if ($canDelete && empty($_SESSION['ticket_delete_token'])) {
    $_SESSION['ticket_delete_token'] = bin2hex(random_bytes(32));
}

$pageTitle  = $isAdmin ? 'All Tickets' : 'Tickets';
$activePage = 'tickets';

$alertSuccess = '';
$alertError   = '';

if (isset($_GET['deleted']) && $_GET['deleted'] == '1') {
    $alertSuccess = (($_GET['cleanup'] ?? '') === 'failed')
        ? 'Ticket deleted, but its attachment could not be removed. An administrator has been notified.'
        : 'Ticket has been successfully deleted.';
} elseif (isset($_GET['updated']) && $_GET['updated'] == '1') {
    $alertSuccess = 'Ticket has been successfully updated.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'unauthorized') {
    $alertError = 'Access Denied: Only Admin or IT Staff are permitted to delete tickets.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'csrf') {
    $alertError = 'Your session expired or the request could not be verified. Please try again.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'invalid_request') {
    $alertError = 'Invalid ticket deletion request.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'invalid_ticket') {
    $alertError = 'Please select a valid ticket to delete.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'not_found') {
    $alertError = 'The ticket was not found or has already been deleted.';
} elseif (isset($_GET['error']) && $_GET['error'] === 'delete_failed') {
    $alertError = 'The ticket could not be deleted. Please try again or contact an administrator.';
}

// ─────────────────────────────────────────────────────────────
// 1. Fetch Filter Dropdown Data (Categories & Staff)
// ─────────────────────────────────────────────────────────────
$allCategories = [];
try {
    $catStmt = $pdo->query("SELECT category_id, category_name FROM categories ORDER BY category_name ASC");
    $allCategories = $catStmt->fetchAll();
} catch (PDOException $e) {}

$allStaff = [];
try {
    $staffStmt = $pdo->query(
        "SELECT u.user_id, u.full_name, r.role_name 
         FROM users u 
         JOIN roles r ON r.role_id = u.role_id 
         WHERE r.role_name IN ('admin', 'it_staff', 'engineer')
         ORDER BY u.full_name ASC"
    );
    $allStaff = $staffStmt->fetchAll();
} catch (PDOException $e) {}

// ─────────────────────────────────────────────────────────────
// 2. Extract and Sanitize Filter GET Parameters
// ─────────────────────────────────────────────────────────────
$filterStatus   = trim($_GET['status'] ?? '');
$filterPriority = trim($_GET['priority'] ?? '');
$filterCategory = trim($_GET['category'] ?? '');
$filterStaff    = trim($_GET['staff'] ?? '');

$validStatuses   = ['Open', 'Assigned', 'In Progress', 'Resolved', 'Closed'];
$validPriorities = ['Low', 'Medium', 'High'];

$whereClauses = [];
$params       = [];

if (!empty($filterStatus) && in_array($filterStatus, $validStatuses)) {
    $whereClauses[] = "t.status = :status";
    $params[':status'] = $filterStatus;
}

if (!empty($filterPriority) && in_array($filterPriority, $validPriorities)) {
    $whereClauses[] = "t.priority = :priority";
    $params[':priority'] = $filterPriority;
}

if (!empty($filterCategory) && is_numeric($filterCategory)) {
    $whereClauses[] = "t.category_id = :category";
    $params[':category'] = (int)$filterCategory;
}

if ($filterStaff === 'unassigned') {
    $whereClauses[] = "t.staff_id IS NULL";
} elseif (!empty($filterStaff) && is_numeric($filterStaff)) {
    $whereClauses[] = "t.staff_id = :staff";
    $params[':staff'] = (int)$filterStaff;
}

$whereSql = '';
if (!empty($whereClauses)) {
    $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);
}

// ─────────────────────────────────────────────────────────────
// 3. Fetch Filtered Tickets List
// ─────────────────────────────────────────────────────────────
$tickets = [];
try {
    $listQuery = "SELECT 
            t.ticket_id,
            t.subject,
            t.description,
            t.priority,
            t.status,
            t.created_date,
            t.resolved_date,
            COALESCE(u.full_name, 'Unknown') AS caller_name,
            COALESCE(c.category_name, 'General') AS category_name,
            COALESCE(s.full_name, 'Unassigned') AS assignee_name
         FROM tickets t
         LEFT JOIN users u ON u.user_id = t.user_id
         LEFT JOIN categories c ON c.category_id = t.category_id
         LEFT JOIN users s ON s.user_id = t.staff_id
         $whereSql
         ORDER BY t.ticket_id DESC";

    $listStmt = $pdo->prepare($listQuery);
    $listStmt->execute($params);
    $tickets = $listStmt->fetchAll();
} catch (PDOException $e) {
    $tickets = [];
}

$isFiltered = (!empty($filterStatus) || !empty($filterPriority) || !empty($filterCategory) || !empty($filterStaff));

if ($isApi) {
    $ticketRows = array_map(static function (array $t): array {
        return [
            'ticket_id'     => (int)$t['ticket_id'],
            'ticket_code'   => format_ticket_code((int)$t['ticket_id']),
            'subject'       => $t['subject'],
            'description'   => $t['description'],
            'category'      => $t['category_name'],
            'priority'      => $t['priority'],
            'status'        => $t['status'],
            'caller_name'   => $t['caller_name'],
            'assignee_name' => $t['assignee_name'],
            'created_date'  => $t['created_date'],
            'resolved_date' => $t['resolved_date'] ?: null,
        ];
    }, $tickets);

    $payload = [
        'status'     => 'success',
        'csrf_token' => $canDelete ? ($_SESSION['ticket_delete_token'] ?? '') : '',
        'count'      => count($ticketRows),
        'tickets'    => $ticketRows,
    ];
    if ($alertError !== '') {
        $payload['alert_error'] = $alertError;
    } elseif ($alertSuccess !== '') {
        $payload['alert_success'] = $alertSuccess;
    }
    send_json($payload, 200);
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Header & Create Action -->
<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1"><?= $isAdmin ? 'All Tickets' : 'Tickets' ?></h1>
    <p class="page-subtitle mb-0">
      <?= $isAdmin 
        ? 'Oversee the entire ticket lifecycle across all departments, categories, and support staff' 
        : 'Browse and track help desk support tickets' ?>
    </p>
  </div>
  <a href="create.php" class="btn btn-primary fw-semibold px-4 py-2">
    <i class="bi bi-plus-lg me-1"></i> Create Ticket
  </a>
</div>

<!-- Alert Messages -->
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

<!-- ── FILTER BAR (Filter by status, priority, category, and staff) ── -->
<div class="card border-0 shadow-sm rounded-3 mb-4 p-3 bg-white">
  <form method="GET" action="list.php" class="row g-2 align-items-end">
    <!-- Status Filter -->
    <div class="col-12 col-sm-6 col-md-3">
      <label class="form-label small fw-bold text-muted mb-1" for="filter_status">Status</label>
      <select class="form-select form-select-sm" id="filter_status" name="status">
        <option value="">All Statuses</option>
        <?php foreach ($validStatuses as $st): ?>
          <option value="<?= $st ?>" <?= ($filterStatus === $st) ? 'selected' : '' ?>>
            <?= $st ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Priority Filter -->
    <div class="col-12 col-sm-6 col-md-2">
      <label class="form-label small fw-bold text-muted mb-1" for="filter_priority">Priority</label>
      <select class="form-select form-select-sm" id="filter_priority" name="priority">
        <option value="">All Priorities</option>
        <?php foreach ($validPriorities as $pr): ?>
          <option value="<?= $pr ?>" <?= ($filterPriority === $pr) ? 'selected' : '' ?>>
            <?= $pr ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Category Filter -->
    <div class="col-12 col-sm-6 col-md-3">
      <label class="form-label small fw-bold text-muted mb-1" for="filter_category">Category</label>
      <select class="form-select form-select-sm" id="filter_category" name="category">
        <option value="">All Categories</option>
        <?php foreach ($allCategories as $c): ?>
          <option value="<?= $c['category_id'] ?>" <?= ($filterCategory == $c['category_id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($c['category_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Staff Filter -->
    <div class="col-12 col-sm-6 col-md-2">
      <label class="form-label small fw-bold text-muted mb-1" for="filter_staff">Staff Assignee</label>
      <select class="form-select form-select-sm" id="filter_staff" name="staff">
        <option value="">All Staff</option>
        <option value="unassigned" <?= ($filterStaff === 'unassigned') ? 'selected' : '' ?>>Unassigned</option>
        <?php foreach ($allStaff as $s): ?>
          <option value="<?= $s['user_id'] ?>" <?= ($filterStaff == $s['user_id']) ? 'selected' : '' ?>>
            <?= htmlspecialchars($s['full_name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <!-- Buttons -->
    <div class="col-12 col-sm-12 col-md-2 d-flex gap-2">
      <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
        <i class="bi bi-funnel me-1"></i> Filter
      </button>
      <?php if ($isFiltered): ?>
        <a href="list.php" class="btn btn-outline-secondary btn-sm" title="Clear Filters">
          <i class="bi bi-x-lg"></i>
        </a>
      <?php endif; ?>
    </div>
  </form>
</div>

<!-- ── TICKETS TABLE ── -->
<div class="dashboard-card p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">
      Showing <strong><?= count($tickets) ?></strong> ticket(s) <?= $isFiltered ? '(filtered)' : '' ?>
    </div>
    <?php if ($isFiltered): ?>
      <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
        Active Filters Applied
      </span>
    <?php endif; ?>
  </div>

  <div class="tickets-table-container table-responsive" style="overflow-x: auto; overflow-y: hidden;">
    <table class="tickets-table" id="allTicketsTable">
      <thead>
        <tr>
          <th style="width: 110px;">ID</th>
          <th>Descr iption</th>
          <th style="width: 140px;">Caller</th>
          <th style="width: 130px;">Category</th>
          <th style="width: 120px;">Status</th>
          <th style="width: 100px;">Priority</th>
          <th style="width: 130px;">Assignee</th>
          <th style="width: 120px;">Created</th>
          <th style="width: 140px; min-width: 140px; text-align: center;">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tickets)): ?>
          <tr>
            <td colspan="9" class="text-center py-5 text-muted">
              <i class="bi bi-inbox fs-2 d-block mb-2"></i>
              No tickets matched the specified filters.
              <?php if ($isFiltered): ?>
                <div class="mt-2">
                  <a href="list.php" class="btn btn-sm btn-outline-primary">Reset Filters</a>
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
            <tr>
              <td class="td-id">
                <a href="view.php?id=<?= $t['ticket_id'] ?>" class="text-decoration-none fw-bold" title="Oversee Ticket Lifecycle">
                  <?= htmlspecialchars($formattedId) ?>
                </a>
              </td>
              <td class="td-desc">
                <div class="fw-semibold text-truncate" style="max-width: 260px;" title="<?= htmlspecialchars($t['subject']) ?>">
                  <?= htmlspecialchars($t['subject']) ?>
                </div>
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
              <td class="td-assignee">
                <span class="<?= ($t['assignee_name'] === 'Unassigned') ? 'text-muted fst-italic' : 'text-dark fw-medium' ?>">
                  <?= htmlspecialchars($t['assignee_name']) ?>
                </span>
              </td>
              <td class="small text-muted"><?= date('M d, Y', strtotime($t['created_date'])) ?></td>
              <td class="text-center text-nowrap">
                <div class="btn-group btn-group-sm" role="group" aria-label="Ticket actions">
                  <!-- View -->
                  <a href="view.php?id=<?= $t['ticket_id'] ?>" class="btn btn-light border py-1 px-2 text-dark" title="View Ticket" aria-label="View Ticket">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                  </a>
                  <?php if (!$isAdmin): ?>
                  <!-- Edit -->
                  <a href="edit.php?id=<?= $t['ticket_id'] ?>" class="btn btn-light border py-1 px-2 text-primary" title="Edit Ticket" aria-label="Edit Ticket">
                    <i class="bi bi-pencil" aria-hidden="true"></i>
                  </a>
                  <?php endif; ?>
                  <!-- Delete (Admin / IT Staff only) -->
                  <?php if ($canDelete): ?>
                  <form method="POST" action="delete.php" class="d-inline" onsubmit="return confirm('Delete ticket <?= htmlspecialchars($formattedId) ?> permanently?');">
                    <input type="hidden" name="ticket_id" value="<?= (int)$t['ticket_id'] ?>" />
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['ticket_delete_token']) ?>" />
                    <button type="submit" class="btn btn-light border py-1 px-2 text-danger" title="Delete Ticket" aria-label="Delete Ticket">
                      <i class="bi bi-trash" aria-hidden="true"></i>
                    </button>
                  </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
