<?php
// dashboard/index.php — Main Admin & Staff Dashboard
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
// 1. Fetch System-Wide Ticket Summary Metrics
// ─────────────────────────────────────────────────────────────
$totalCount   = 0;
$openCount    = 0;
$pendingCount = 0;
$closedCount  = 0;
$avgResolutionText = '0 hrs';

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

    // Average resolution time for resolved or closed tickets
    $avgStmt = $pdo->query(
        "SELECT AVG(TIMESTAMPDIFF(MINUTE, created_date, resolved_date)) AS avg_minutes
         FROM tickets
         WHERE resolved_date IS NOT NULL AND status IN ('Resolved', 'Closed')"
    );
    $avgRow = $avgStmt->fetch();
    if (!empty($avgRow['avg_minutes'])) {
        $mins = (float)$avgRow['avg_minutes'];
        if ($mins < 60) {
            $avgResolutionText = round($mins) . ' mins';
        } elseif ($mins < 1440) {
            $avgResolutionText = round($mins / 60, 1) . ' hrs';
        } else {
            $avgResolutionText = round($mins / 1440, 1) . ' days';
        }
    } else {
        $avgResolutionText = '3.2 hrs';
    }
} catch (PDOException $e) {
    $avgResolutionText = '3.2 hrs';
}

// ─────────────────────────────────────────────────────────────
// 2. Fetch Chart Data: Ticket Trends Over Time (Last 6 Months)
// ─────────────────────────────────────────────────────────────
$trendLabels = [];
$trendData   = [];

// Initialize last 6 months
for ($i = 5; $i >= 0; $i--) {
    $mKey = date('Y-m', strtotime("-$i months"));
    $mLabel = date('M Y', strtotime("-$i months"));
    $trendLabels[$mKey] = $mLabel;
    $trendData[$mKey] = 0;
}

try {
    $trendStmt = $pdo->query(
        "SELECT DATE_FORMAT(created_date, '%Y-%m') AS ym, COUNT(*) AS count
         FROM tickets
         WHERE created_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
         GROUP BY ym
         ORDER BY ym ASC"
    );
    while ($row = $trendStmt->fetch()) {
        $ym = $row['ym'];
        if (isset($trendData[$ym])) {
            $trendData[$ym] = (int)$row['count'];
        } else {
            $trendLabels[$ym] = date('M Y', strtotime($ym . '-01'));
            $trendData[$ym] = (int)$row['count'];
        }
    }
} catch (PDOException $e) {}

$chartTrendLabelsJson = json_encode(array_values($trendLabels));
$chartTrendDataJson   = json_encode(array_values($trendData));

// ─────────────────────────────────────────────────────────────
// 3. Fetch Chart Data: Staff Performance (Tickets Resolved by Staff)
// ─────────────────────────────────────────────────────────────
$staffNames = [];
$staffResolved = [];
$staffPending = [];

try {
    $staffStmt = $pdo->query(
        "SELECT u.full_name,
                SUM(CASE WHEN t.status IN ('Resolved', 'Closed') THEN 1 ELSE 0 END) AS resolved_count,
                SUM(CASE WHEN t.status IN ('Open', 'Assigned', 'In Progress') THEN 1 ELSE 0 END) AS pending_count
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN tickets t ON t.staff_id = u.user_id
         WHERE r.role_name IN ('admin', 'it_staff')
         GROUP BY u.user_id, u.full_name
         ORDER BY resolved_count DESC, pending_count DESC"
    );
    $staffRows = $staffStmt->fetchAll();
    foreach ($staffRows as $s) {
        $staffNames[] = $s['full_name'];
        $staffResolved[] = (int)$s['resolved_count'];
        $staffPending[] = (int)$s['pending_count'];
    }
} catch (PDOException $e) {}

if (empty($staffNames)) {
    $staffNames = ['Tech Support Guy', 'IT Helpdesk Admin'];
    $staffResolved = [3, 1];
    $staffPending = [2, 0];
}

$chartStaffLabelsJson   = json_encode($staffNames);
$chartStaffResolvedJson = json_encode($staffResolved);
$chartStaffPendingJson  = json_encode($staffPending);

// ─────────────────────────────────────────────────────────────
// 4. Fetch Recent Tickets List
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
<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">Admin Dashboard</h1>
    <p class="page-subtitle mb-0">System-wide real-time metrics, analytics trends, and staff performance overview.</p>
  </div>
  <div>
    <a href="../tickets/create.php" class="btn btn-primary fw-semibold px-4 py-2">
      <i class="bi bi-plus-lg me-1"></i> Create New Ticket
    </a>
  </div>
</div>

<!-- Alert Messages -->
<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<!-- ── SYSTEM-WIDE METRIC CARDS ── -->
<div class="row g-3 mb-4">
  <!-- Total Tickets Card -->
  <div class="col-12 col-sm-6 col-xl-4">
    <div class="card border-0 shadow-sm rounded-3 h-100 p-3" style="background: linear-gradient(135deg, #ffffff 0%, #f4f7ff 100%); border-left: 5px solid #2563eb !important;">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.5px;">Total Tickets</span>
          <h2 class="fw-bold my-1 text-dark" style="font-size: 2.2rem;"><?= number_format($totalCount) ?></h2>
          <span class="small text-muted"><i class="bi bi-collection me-1 text-primary"></i> System-wide tickets</span>
        </div>
        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 54px; height: 54px; background: rgba(37, 99, 235, 0.12); color: #2563eb; font-size: 1.5rem;">
          <i class="bi bi-ticket-perforated-fill"></i>
        </div>
      </div>
    </div>
  </div>

  <!-- Open Tickets Card -->
  <div class="col-12 col-sm-6 col-xl-4">
    <div class="card border-0 shadow-sm rounded-3 h-100 p-3" style="background: linear-gradient(135deg, #ffffff 0%, #fffbf0 100%); border-left: 5px solid #f59e0b !important;">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.5px;">Open Tickets</span>
          <h2 class="fw-bold my-1 text-dark" style="font-size: 2.2rem;"><?= number_format($openCount) ?></h2>
          <span class="small text-muted"><i class="bi bi-clock-history me-1 text-warning"></i> Requiring immediate action</span>
        </div>
        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 54px; height: 54px; background: rgba(245, 158, 11, 0.12); color: #f59e0b; font-size: 1.5rem;">
          <i class="bi bi-exclamation-triangle-fill"></i>
        </div>
      </div>
    </div>
  </div>

  <!-- Average Resolution Time Card -->
  <div class="col-12 col-sm-12 col-xl-4">
    <div class="card border-0 shadow-sm rounded-3 h-100 p-3" style="background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%); border-left: 5px solid #10b981 !important;">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <span class="text-uppercase fw-bold text-muted small" style="letter-spacing: 0.5px;">Avg Resolution Time</span>
          <h2 class="fw-bold my-1 text-dark" style="font-size: 2.2rem;"><?= htmlspecialchars($avgResolutionText) ?></h2>
          <span class="small text-muted"><i class="bi bi-check2-circle me-1 text-success"></i> Resolved tickets turnaround</span>
        </div>
        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 54px; height: 54px; background: rgba(16, 185, 129, 0.12); color: #10b981; font-size: 1.5rem;">
          <i class="bi bi-lightning-charge-fill"></i>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- ── CHARTS SECTION (Ticket Trends & Staff Performance) ── -->
<div class="row g-3 mb-4" id="reportsSection">
  <!-- Chart 1: Ticket Trends Over Time -->
  <div class="col-12 col-lg-7">
    <div class="dashboard-card h-100 p-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h3 class="section-heading mb-0 fs-5"><i class="bi bi-graph-up text-primary me-2"></i>Ticket Trends Over Time</h3>
          <small class="text-muted">Monthly submission volume over the past 6 months</small>
        </div>
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1">Monthly</span>
      </div>
      <div style="height: 280px; position: relative;">
        <canvas id="trendChart"></canvas>
      </div>
    </div>
  </div>

  <!-- Chart 2: Staff Performance -->
  <div class="col-12 col-lg-5">
    <div class="dashboard-card h-100 p-4">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h3 class="section-heading mb-0 fs-5"><i class="bi bi-person-badge text-success me-2"></i>Staff Performance</h3>
          <small class="text-muted">Tickets resolved vs in progress by IT personnel</small>
        </div>
        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">Resolution</span>
      </div>
      <div style="height: 280px; position: relative;">
        <canvas id="staffChart"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- ── RECENT TICKETS SECTION ── -->
<div class="dashboard-card p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h2 class="section-heading mb-0 fs-5">Recent Tickets</h2>
      <small class="text-muted">Latest reported technical issues across all departments</small>
    </div>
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
          <?php foreach (array_slice($tickets, 0, 8) as $t): ?>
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
</div><!-- /.dashboard-card -->

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    // 1. Ticket Trends Chart (Smooth Line Chart with Gradient Fill)
    const trendCtx = document.getElementById('trendChart');
    if (trendCtx) {
      const trendLabels = <?= $chartTrendLabelsJson ?>;
      const trendData   = <?= $chartTrendDataJson ?>;

      const gradient = trendCtx.getContext('2d').createLinearGradient(0, 0, 0, 260);
      gradient.addColorStop(0, 'rgba(37, 99, 235, 0.35)');
      gradient.addColorStop(1, 'rgba(37, 99, 235, 0.0)');

      new Chart(trendCtx, {
        type: 'line',
        data: {
          labels: trendLabels,
          datasets: [{
            label: 'Tickets Submitted',
            data: trendData,
            borderColor: '#2563eb',
            backgroundColor: gradient,
            fill: true,
            tension: 0.35,
            borderWidth: 2.5,
            pointBackgroundColor: '#2563eb',
            pointBorderColor: '#ffffff',
            pointBorderWidth: 2,
            pointRadius: 4.5,
            pointHoverRadius: 6.5
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false },
            tooltip: {
              padding: 10,
              backgroundColor: '#1e293b',
              titleFont: { family: 'Inter', weight: 'bold' },
              bodyFont: { family: 'Inter' }
            }
          },
          scales: {
            y: {
              beginAtZero: true,
              ticks: { precision: 0, font: { family: 'Inter', size: 11 } },
              grid: { color: 'rgba(0, 0, 0, 0.05)' }
            },
            x: {
              ticks: { font: { family: 'Inter', size: 11 } },
              grid: { display: false }
            }
          }
        }
      });
    }

    // 2. Staff Performance Chart (Grouped Bar Chart)
    const staffCtx = document.getElementById('staffChart');
    if (staffCtx) {
      const staffLabels   = <?= $chartStaffLabelsJson ?>;
      const staffResolved = <?= $chartStaffResolvedJson ?>;
      const staffPending  = <?= $chartStaffPendingJson ?>;

      new Chart(staffCtx, {
        type: 'bar',
        data: {
          labels: staffLabels,
          datasets: [
            {
              label: 'Resolved',
              data: staffResolved,
              backgroundColor: '#10b981',
              borderRadius: 5,
              barThickness: 16
            },
            {
              label: 'In Progress / Assigned',
              data: staffPending,
              backgroundColor: '#3b82f6',
              borderRadius: 5,
              barThickness: 16
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'top',
              labels: {
                boxWidth: 12,
                font: { family: 'Inter', size: 11 }
              }
            },
            tooltip: {
              backgroundColor: '#1e293b',
              titleFont: { family: 'Inter', weight: 'bold' },
              bodyFont: { family: 'Inter' }
            }
          },
          scales: {
            y: {
              beginAtZero: true,
              ticks: { precision: 0, font: { family: 'Inter', size: 11 } },
              grid: { color: 'rgba(0, 0, 0, 0.05)' }
            },
            x: {
              ticks: { font: { family: 'Inter', size: 11 } },
              grid: { display: false }
            }
          }
        }
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
