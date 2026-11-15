<?php
// tickets/create.php — Submit a Ticket
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'Submit a Ticket';
$activePage = 'tickets';

$userId   = $currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'];

$alertError = '';

// Fetch Categories with default priority
$categories = [];
try {
    $catStmt = $pdo->query("SELECT category_id, category_name, COALESCE(default_priority, 'Medium') AS default_priority FROM categories ORDER BY category_name ASC");
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {}

// Fetch Assignees
$assignees = [];
try {
    $assigneeStmt = $pdo->query(
        "SELECT user_id, full_name, email FROM users WHERE role_id IN (1, 2) ORDER BY full_name ASC"
    );
    $assignees = $assigneeStmt->fetchAll();
} catch (PDOException $e) {}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $callerName  = trim($_POST['caller'] ?? $fullName);
    $categoryId  = (int)($_POST['category_id'] ?? 0);
    $state       = trim($_POST['state'] ?? 'Open');
    $priority    = trim($_POST['priority'] ?? '');
    $assignedTo  = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
    $description = trim($_POST['description'] ?? '');

    $validPriorities = ['Low', 'Medium', 'High'];
    $validStates     = ['Open', 'Assigned', 'In Progress', 'Resolved', 'Closed'];

    if (!in_array($priority, $validPriorities)) {
        $alertError = 'Please select a valid Priority level.';
    } elseif ($categoryId <= 0) {
        $alertError = 'Please select a valid Category.';
    } elseif (!in_array($state, $validStates)) {
        $state = 'Open';
    } elseif (empty($description)) {
        $alertError = 'Please provide a description of the issue.';
    } else {
        $firstLine = strtok($description, "\r\n");
        $subject = mb_substr($firstLine, 0, 80);

        // Handle attachment upload
        $attachmentFilename = null;
        if (!empty($_FILES['attachment']['name'])) {
            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $origName = basename($_FILES['attachment']['name']);
            $fileExt = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $newFileName = time() . '_' . bin2hex(random_bytes(4)) . '.' . $fileExt;
            $targetPath = $uploadDir . $newFileName;

            if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetPath)) {
                $attachmentFilename = $newFileName;
            }
        }

        try {
            $insertSql = "INSERT INTO tickets 
                (subject, description, priority, status, created_date, user_id, category_id, staff_id, attachment)
                VALUES (:subject, :description, :priority, :status, NOW(), :user_id, :category_id, :staff_id, :attachment)";
            
            $insertStmt = $pdo->prepare($insertSql);
            $insertStmt->execute([
                ':subject'     => $subject,
                ':description' => $description,
                ':priority'    => $priority,
                ':status'      => $state,
                ':user_id'     => $userId,
                ':category_id' => $categoryId,
                ':staff_id'    => $assignedTo,
                ':attachment'  => $attachmentFilename
            ]);

            header('Location: ../dashboard/index.php?created=1');
            exit;
        } catch (PDOException $e) {
            $alertError = 'Failed to submit ticket: ' . $e->getMessage();
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<h1 class="page-title">Submit a Ticket</h1>
<p class="page-subtitle">Create a new support request</p>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<div class="submit-card">
  <form method="POST" action="create.php" enctype="multipart/form-data">

    <!-- Row 1: Caller, Category, State -->
    <div class="row g-4 mb-4">
      <div class="col-md-4">
        <label class="form-group-label" for="caller">Caller</label>
        <input
          type="text"
          class="form-control-custom"
          id="caller"
          name="caller"
          placeholder="Enter caller name"
          value="<?= htmlspecialchars($fullName) ?>"
          required
        />
      </div>

      <div class="col-md-4">
        <label class="form-group-label" for="category_id">Category</label>
        <select class="form-select-custom" id="category_id" name="category_id" required>
          <option value="" disabled selected>Select category</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat['category_id'] ?>" data-priority="<?= htmlspecialchars($cat['default_priority']) ?>">
              <?= htmlspecialchars($cat['category_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-group-label" for="state">State</label>
        <select class="form-select-custom" id="state" name="state" required>
          <option value="" disabled>Select state</option>
          <option value="Open" selected>Open</option>
          <option value="Assigned">Assigned</option>
          <option value="In Progress">In Progress</option>
          <option value="Resolved">Resolved</option>
          <option value="Closed">Closed</option>
        </select>
      </div>
    </div>

    <!-- Row 2: Priority, Assigned to -->
    <div class="row g-4 mb-4">
      <div class="col-md-4">
        <label class="form-group-label" for="priority">Priority</label>
        <select class="form-select-custom" id="priority" name="priority" required>
          <option value="" disabled selected>Select priority</option>
          <option value="Low">Low</option>
          <option value="Medium">Medium</option>
          <option value="High">High</option>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-group-label" for="assigned_to">Assigned to</label>
        <select class="form-select-custom" id="assigned_to" name="assigned_to">
          <option value="" selected>Select assignee</option>
          <?php foreach ($assignees as $staff): ?>
            <option value="<?= $staff['user_id'] ?>">
              <?= htmlspecialchars($staff['full_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <!-- Row 3: Description -->
    <div class="mb-4">
      <label class="form-group-label" for="description">Description</label>
      <textarea
        class="textarea-custom"
        id="description"
        name="description"
        placeholder="Describe the issue, expected behavior, and any relevant context."
        required
      ></textarea>
    </div>

    <!-- Row 4: Attachment -->
    <div class="mb-4">
      <label class="form-group-label">Attachment</label>
      <div class="attachment-box" id="attachmentBox">
        <i class="bi bi-paperclip"></i>
        <span class="attachment-text" id="attachmentText">Upload file</span>
        <input type="file" class="attachment-file-input" id="attachment" name="attachment" />
      </div>
    </div>

    <!-- Row 5: Action Buttons -->
    <div class="form-actions-row">
      <a href="../dashboard/index.php" class="btn-cancel">Cancel</a>
      <button type="submit" class="btn-submit-ticket">Submit Ticket</button>
    </div>

  </form>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const categorySelect = document.getElementById('category_id');
    const prioritySelect = document.getElementById('priority');

    if (categorySelect && prioritySelect) {
      categorySelect.addEventListener('change', () => {
        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        const defaultPriority = selectedOption.getAttribute('data-priority');
        if (defaultPriority) {
          prioritySelect.value = defaultPriority;
        }
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
