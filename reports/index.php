<?php
// reports/index.php — IT Support Reports & Analytics (IT Staff & Admin)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$userId   = (int)$currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'] ?? 'user';

// Access Gate: IT Staff & Admin only
if (!in_array($userRole, ['it_staff', 'admin'])) {
    header('Location: ../dashboard/index.php');
    exit;
}

$pageTitle  = 'IT Support Reports';
$activePage = 'reports';

// Helper function to format duration in minutes to human-readable string
function formatDuration($minutes) {
    if ($minutes === null || $minutes <= 0) return 'N/A';
    $mins = (int)round($minutes);
    $hours = floor($mins / 60);
    $remMins = $mins % 60;
    if ($hours >= 24) {
        $days = round($hours / 24, 1);
        return $days . ' day' . ($days > 1 ? 's' : '');
    }
    if ($hours > 0) {
        return "{$hours}h {$remMins}m";
    }
    return "{$mins}m";
}

// ─────────────────────────────────────────────────────────────
// Handle "Generate Report" CSV Export
// ─────────────────────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=ITHelpDesk_Report_' . date('Ymd_His') . '.csv');
    $output = fopen('php://output', 'w');

    // Header row
    fputcsv($output, [
        'Ticket ID', 'Subject', 'Caller Name', 'Caller Email',
        'Assignee', 'Category', 'Priority', 'Status',
        'Created Date', 'Resolved Date', 'Resolution Minutes', 'Resolution Duration'
    ]);

    try {
        $expStmt = $pdo->query(
            "SELECT 
                t.ticket_id, t.subject,
                COALESCE(u.full_name, 'Unknown') AS caller_name,
                COALESCE(u.email, '') AS caller_email,
                COALESCE(s.full_name, 'Unassigned') AS assignee_name,
                COALESCE(c.category_name, 'General') AS category_name,
                t.priority, t.status, t.created_date, t.resolved_date,
                CASE WHEN t.resolved_date IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_date, t.resolved_date) ELSE NULL END AS res_mins
             FROM tickets t
             LEFT JOIN users u ON u.user_id = t.user_id
             LEFT JOIN users s ON s.user_id = t.staff_id
             LEFT JOIN categories c ON c.category_id = t.category_id
             ORDER BY t.ticket_id DESC"
        );
        while ($row = $expStmt->fetch()) {
            $formattedId = 'INC-' . str_pad($row['ticket_id'], 4, '0', STR_PAD_LEFT);
            $resMins = $row['res_mins'];
            $formattedDuration = ($resMins !== null && $resMins > 0) ? formatDuration($resMins) : 'N/A';
            fputcsv($output, [
                $formattedId,
                $row['subject'],
                $row['caller_name'],
                $row['caller_email'],
                $row['assignee_name'],
                $row['category_name'],
                $row['priority'],
                $row['status'],
                $row['created_date'],
                $row['resolved_date'] ?? 'N/A',
                $resMins ?? '',
                $formattedDuration
            ]);
        }
    } catch (PDOException $e) {
        // Output error in CSV
        fputcsv($output, ['Error generating export', $e->getMessage()]);
    }

    fclose($output);
    exit;
}

// ─────────────────────────────────────────────────────────────
// Overall Metrics & Resolution Times
// ─────────────────────────────────────────────────────────────
$overall = [
    'total'         => 0,
    'open'          => 0,
    'in_progress'   => 0,
    'resolved'      => 0,
    'closed'        => 0,
    'avg_res_mins'  => null,
    'res_rate'      => 0
];

try {
    $mStmt = $pdo->query(
        "SELECT 
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) AS c_open,
            SUM(CASE WHEN status = 'Assigned' THEN 1 ELSE 0 END) AS c_assigned,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS c_progress,
            SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS c_resolved,
            SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) AS c_closed,
            AVG(CASE WHEN status IN ('Resolved', 'Closed') AND resolved_date IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_date, resolved_date) ELSE NULL END) AS avg_mins
         FROM tickets"
    );
    $mRow = $mStmt->fetch();
    if ($mRow) {
        $overall['total']        = (int)$mRow['total'];
        $overall['open']         = (int)$mRow['c_open'] + (int)$mRow['c_assigned'];
        $overall['in_progress']  = (int)$mRow['c_progress'];
        $overall['resolved']     = (int)$mRow['c_resolved'];
        $overall['closed']       = (int)$mRow['c_closed'];
        $overall['avg_res_mins'] = $mRow['avg_mins'] ? (float)$mRow['avg_mins'] : null;

        $completedCount = $overall['resolved'] + $overall['closed'];
        if ($overall['total'] > 0) {
            $overall['res_rate'] = round(($completedCount / $overall['total']) * 100, 1);
        }
    }
} catch (PDOException $e) {
    // fallback
}

// ─────────────────────────────────────────────────────────────
// Category Volume & Resolution Times Breakdown
// ─────────────────────────────────────────────────────────────
$categoryData = [];
try {
    $catStmt = $pdo->query(
        "SELECT 
            c.category_name,
            COUNT(t.ticket_id) AS total_count,
            SUM(CASE WHEN t.status IN ('Resolved', 'Closed') THEN 1 ELSE 0 END) AS resolved_count,
            SUM(CASE WHEN t.status IN ('Open', 'Assigned', 'In Progress') THEN 1 ELSE 0 END) AS active_count,
            AVG(CASE WHEN t.status IN ('Resolved', 'Closed') AND t.resolved_date IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_date, t.resolved_date) ELSE NULL END) AS avg_mins
         FROM categories c
         LEFT JOIN tickets t ON t.category_id = c.category_id
         GROUP BY c.category_id, c.category_name
         ORDER BY total_count DESC, c.category_name ASC"
    );
    $categoryData = $catStmt->fetchAll();
} catch (PDOException $e) {
    $categoryData = [];
}

// ─────────────────────────────────────────────────────────────
// Priority Breakdown
// ─────────────────────────────────────────────────────────────
$priorityData = [];
try {
    $prioStmt = $pdo->query(
        "SELECT 
            priority,
            COUNT(*) AS total_count,
            SUM(CASE WHEN status IN ('Resolved', 'Closed') THEN 1 ELSE 0 END) AS resolved_count,
            AVG(CASE WHEN status IN ('Resolved', 'Closed') AND resolved_date IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_date, resolved_date) ELSE NULL END) AS avg_mins
         FROM tickets
         GROUP BY priority
         ORDER BY 
            CASE priority 
              WHEN 'High' THEN 1 
              WHEN 'Medium' THEN 2 
              WHEN 'Low' THEN 3 
              ELSE 4 
            END ASC"
    );
    $priorityData = $prioStmt->fetchAll();
} catch (PDOException $e) {
    $priorityData = [];
}

// ─────────────────────────────────────────────────────────────
// Staff Performance & Workload Overview
// ─────────────────────────────────────────────────────────────
$staffData = [];
try {
    $stStmt = $pdo->query(
        "SELECT 
            u.user_id,
            u.full_name,
            r.role_name,
            COUNT(t.ticket_id) AS total_assigned,
            SUM(CASE WHEN t.status IN ('Assigned', 'In Progress') THEN 1 ELSE 0 END) AS active_tickets,
            SUM(CASE WHEN t.status IN ('Resolved', 'Closed') THEN 1 ELSE 0 END) AS resolved_tickets,
            AVG(CASE WHEN t.status IN ('Resolved', 'Closed') AND t.resolved_date IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, t.created_date, t.resolved_date) ELSE NULL END) AS avg_mins
         FROM users u
         JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN tickets t ON t.staff_id = u.user_id
         WHERE r.role_name IN ('it_staff', 'admin') AND u.status = 'Active'
         GROUP BY u.user_id, u.full_name, r.role_name
         ORDER BY total_assigned DESC, u.full_name ASC"
    );
    $staffData = $stStmt->fetchAll();
} catch (PDOException $e) {
    $staffData = [];
}

// Prep Chart JSON Data
$catLabels  = [];
$catVolumes = [];
foreach ($categoryData as $cat) {
    $catLabels[]  = $cat['category_name'];
    $catVolumes[] = (int)$cat['total_count'];
}

$prioLabels  = [];
$prioVolumes = [];
$prioColors  = [];
foreach ($priorityData as $prio) {
    $prioLabels[]  = $prio['priority'];
    $prioVolumes[] = (int)$prio['total_count'];
    if ($prio['priority'] === 'High') {
        $prioColors[] = '#ef4444'; // Red
    } elseif ($prio['priority'] === 'Medium') {
        $prioColors[] = '#f59e0b'; // Amber
    } else {
        $prioColors[] = '#10b981'; // Green
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<!-- ── PAGE HEADER & GENERATE REPORT BUTTON ── -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h1 class="page-title mb-1">IT Support Analytics & Reports</h1>
    <p class="page-subtitle mb-0">System-wide ticket volume metrics, resolution benchmarks, and operational reports.</p>
  </div>
  <div class="d-flex gap-2">
    <!-- Generate Report dropdown / actions -->
    <a href="index.php?export=csv" class="btn btn-primary fw-bold px-4 py-2 shadow-sm">
      <i class="bi bi-file-earmark-arrow-down me-1"></i> Generate Report (CSV)
    </a>
    <button onclick="window.print()" class="btn btn-outline-secondary fw-semibold px-3 py-2">
      <i class="bi bi-printer me-1"></i> Print Summary
    </button>
  </div>
</div>

<!-- ── SYSTEM METRIC KPI CARDS ── -->
<div class="row g-4 mb-4">
  <!-- Card 1: Total Ticket Volume -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dashboard-card p-4 h-100">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="card-metric-title">Total Ticket Volume</span>
        <div class="rounded-circle d-flex align-items-center justify-content-center bg-primary-subtle text-primary" style="width: 44px; height: 44px; font-size: 1.25rem;">
          <i class="bi bi-ticket-perforated"></i>
        </div>
      </div>
      <div class="card-metric-value text-dark mb-1"><?= $overall['total'] ?></div>
      <div class="text-muted small">
        <i class="bi bi-graph-up text-primary me-1"></i> Lifetime help desk submissions
      </div>
    </div>
  </div>

  <!-- Card 2: Active Backlog (Open & In Progress) -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dashboard-card p-4 h-100">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="card-metric-title">Active Workload</span>
        <div class="rounded-circle d-flex align-items-center justify-content-center bg-warning-subtle text-warning" style="width: 44px; height: 44px; font-size: 1.25rem;">
          <i class="bi bi-hourglass-split"></i>
        </div>
      </div>
      <div class="card-metric-value text-dark mb-1"><?= $overall['open'] + $overall['in_progress'] ?></div>
      <div class="text-muted small">
        <span class="text-warning fw-semibold"><?= $overall['open'] ?> Open</span> &bull; 
        <span class="text-primary fw-semibold"><?= $overall['in_progress'] ?> In Progress</span>
      </div>
    </div>
  </div>

  <!-- Card 3: Resolved & Closed Volume -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dashboard-card p-4 h-100">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="card-metric-title">Resolved Tickets</span>
        <div class="rounded-circle d-flex align-items-center justify-content-center bg-success-subtle text-success" style="width: 44px; height: 44px; font-size: 1.25rem;">
          <i class="bi bi-check-circle-fill"></i>
        </div>
      </div>
      <div class="card-metric-value text-dark mb-1"><?= $overall['resolved'] + $overall['closed'] ?></div>
      <div class="text-muted small">
        <span class="text-success fw-bold"><?= $overall['res_rate'] ?>%</span> overall resolution rate
      </div>
    </div>
  </div>

  <!-- Card 4: Average Resolution Time -->
  <div class="col-12 col-sm-6 col-xl-3">
    <div class="dashboard-card p-4 h-100">
      <div class="d-flex align-items-center justify-content-between mb-2">
        <span class="card-metric-title">Avg Resolution Time</span>
        <div class="rounded-circle d-flex align-items-center justify-content-center bg-info-subtle text-info" style="width: 44px; height: 44px; font-size: 1.25rem;">
          <i class="bi bi-stopwatch"></i>
        </div>
      </div>
      <div class="card-metric-value text-dark mb-1">
        <?= formatDuration($overall['avg_res_mins']) ?>
      </div>
      <div class="text-muted small">
        <i class="bi bi-clock-history text-info me-1"></i> From ticket creation to resolved
      </div>
    </div>
  </div>
</div>

<!-- ── CHARTS: TICKET VOLUME BY CATEGORY & PRIORITY ── -->
<div class="row g-4 mb-4">
  <!-- Bar Chart: Volume by Category -->
  <div class="col-12 col-lg-7">
    <div class="dashboard-card p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="section-heading mb-0 fs-6">
          <i class="bi bi-bar-chart-fill text-primary me-2"></i>Ticket Volume by Category
        </h3>
        <span class="small text-muted">Distribution across functional domains</span>
      </div>
      <div style="position: relative; height: 280px;">
        <canvas id="categoryVolumeChart"></canvas>
      </div>
    </div>
  </div>

  <!-- Doughnut Chart: Volume by Priority -->
  <div class="col-12 col-lg-5">
    <div class="dashboard-card p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="section-heading mb-0 fs-6">
          <i class="bi bi-pie-chart-fill text-primary me-2"></i>Volume by Priority
        </h3>
        <span class="small text-muted">Severity distribution</span>
      </div>
      <div style="position: relative; height: 280px;">
        <canvas id="priorityVolumeChart"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- ── TABLE: CATEGORY BREAKDOWN & RESOLUTION TIMES ── -->
<div class="dashboard-card p-4 mb-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h3 class="section-heading mb-1 fs-6">
        <i class="bi bi-layers-half text-primary me-2"></i>Category Performance & Resolution Times
      </h3>
      <p class="text-muted small mb-0">Detailed breakdown of total volume, active load, and average resolution speed per category.</p>
    </div>
  </div>

  <div class="tickets-table-container table-responsive">
    <table class="tickets-table">
      <thead>
        <tr>
          <th>Category Name</th>
          <th style="width: 140px;" class="text-center">Total Tickets</th>
          <th style="width: 130px;" class="text-center">Active Load</th>
          <th style="width: 130px;" class="text-center">Resolved</th>
          <th style="width: 150px;" class="text-center">Resolution Rate</th>
          <th style="width: 180px;">Avg Resolution Time</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categoryData)): ?>
          <tr>
            <td colspan="6" class="text-center py-4 text-muted">No category data available.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($categoryData as $c): ?>
            <?php
              $total = (int)$c['total_count'];
              $resolved = (int)$c['resolved_count'];
              $active = (int)$c['active_count'];
              $rate = ($total > 0) ? round(($resolved / $total) * 100, 1) : 0;
              $avgTime = formatDuration($c['avg_mins']);
            ?>
            <tr>
              <td>
                <span class="fw-bold text-dark"><?= htmlspecialchars($c['category_name']) ?></span>
              </td>
              <td class="text-center fw-semibold"><?= $total ?></td>
              <td class="text-center">
                <?php if ($active > 0): ?>
                  <span class="badge bg-warning-subtle text-warning border border-warning-subtle"><?= $active ?></span>
                <?php else: ?>
                  <span class="text-muted">0</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <?php if ($resolved > 0): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $resolved ?></span>
                <?php else: ?>
                  <span class="text-muted">0</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <div class="d-flex align-items-center justify-content-center gap-2">
                  <div class="progress flex-grow-1" style="height: 6px; max-width: 80px;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= $rate ?>%"></div>
                  </div>
                  <span class="small fw-semibold text-secondary"><?= $rate ?>%</span>
                </div>
              </td>
              <td>
                <span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1">
                  <i class="bi bi-clock me-1"></i> <?= $avgTime ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ── TABLE: STAFF PERFORMANCE & WORKLOAD OVERVIEW ── -->
<div class="dashboard-card p-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div>
      <h3 class="section-heading mb-1 fs-6">
        <i class="bi bi-people-fill text-primary me-2"></i>Staff Workload & Efficiency Report
      </h3>
      <p class="text-muted small mb-0">Overview of ticket allocation, active queues, and average resolution times per technician.</p>
    </div>
  </div>

  <div class="tickets-table-container table-responsive">
    <table class="tickets-table">
      <thead>
        <tr>
          <th>Technician</th>
          <th style="width: 140px;">Role</th>
          <th style="width: 140px;" class="text-center">Total Assigned</th>
          <th style="width: 130px;" class="text-center">Active Queue</th>
          <th style="width: 130px;" class="text-center">Resolved</th>
          <th style="width: 180px;">Avg Resolution Time</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($staffData)): ?>
          <tr>
            <td colspan="6" class="text-center py-4 text-muted">No staff workload data found.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($staffData as $s): ?>
            <?php
              $total = (int)$s['total_assigned'];
              $active = (int)$s['active_tickets'];
              $resolved = (int)$s['resolved_tickets'];
              $avgTime = formatDuration($s['avg_mins']);
            ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="rounded-circle d-flex align-items-center justify-content-center text-white fw-bold" style="width: 32px; height: 32px; background: #2563eb; font-size: 0.8rem;">
                    <?= strtoupper(substr($s['full_name'], 0, 1)) ?>
                  </div>
                  <div>
                    <div class="fw-bold text-dark"><?= htmlspecialchars($s['full_name']) ?></div>
                  </div>
                </div>
              </td>
              <td>
                <span class="badge <?= ($s['role_name'] === 'admin') ? 'bg-primary' : 'bg-secondary' ?>" style="font-size: 0.72rem;">
                  <?= ($s['role_name'] === 'admin') ? 'Administrator' : 'IT Staff' ?>
                </span>
              </td>
              <td class="text-center fw-semibold"><?= $total ?></td>
              <td class="text-center">
                <?php if ($active > 0): ?>
                  <span class="badge bg-warning text-dark fw-bold"><?= $active ?> Active</span>
                <?php else: ?>
                  <span class="text-muted">0</span>
                <?php endif; ?>
              </td>
              <td class="text-center">
                <span class="badge bg-success-subtle text-success border border-success-subtle"><?= $resolved ?></span>
              </td>
              <td>
                <span class="badge bg-light text-dark border px-2 py-1">
                  <i class="bi bi-stopwatch text-primary me-1"></i> <?= $avgTime ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Chart.js Initialization -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    // 1. Category Volume Chart
    const catLabels  = <?= json_encode($catLabels) ?>;
    const catVolumes = <?= json_encode($catVolumes) ?>;
    const catCtx = document.getElementById('categoryVolumeChart');
    if (catCtx && catLabels.length > 0) {
      new Chart(catCtx, {
        type: 'bar',
        data: {
          labels: catLabels,
          datasets: [{
            label: 'Total Tickets',
            data: catVolumes,
            backgroundColor: '#3b82f6',
            borderRadius: 6,
            barThickness: 28
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { display: false }
          },
          scales: {
            y: {
              beginAtZero: true,
              ticks: { precision: 0 }
            }
          }
        }
      });
    }

    // 2. Priority Volume Chart
    const prioLabels  = <?= json_encode($prioLabels) ?>;
    const prioVolumes = <?= json_encode($prioVolumes) ?>;
    const prioColors  = <?= json_encode($prioColors) ?>;
    const prioCtx = document.getElementById('priorityVolumeChart');
    if (prioCtx && prioLabels.length > 0) {
      new Chart(prioCtx, {
        type: 'doughnut',
        data: {
          labels: prioLabels,
          datasets: [{
            data: prioVolumes,
            backgroundColor: prioColors.length ? prioColors : ['#ef4444', '#f59e0b', '#10b981'],
            borderWidth: 2,
            borderColor: '#ffffff'
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: {
              position: 'bottom',
              labels: { boxWidth: 14, padding: 16 }
            }
          },
          cutout: '68%'
        }
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
