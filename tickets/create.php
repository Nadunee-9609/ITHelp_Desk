<?php
// tickets/create.php — Submit a Ticket
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'Submit a Ticket';
$activePage = 'submit_ticket';

$userId   = $currentUser['id'];
$fullName = $currentUser['full_name'];
$userRole = $currentUser['role'];

$alertSuccess = '';
$alertError   = '';
$errors       = [];

// Check for redirect confirmation message
if (isset($_GET['success']) && !empty($_SESSION['submitted_ticket_success'])) {
    $alertSuccess = $_SESSION['submitted_ticket_success'];
    unset($_SESSION['submitted_ticket_success']);
}

// Fetch Categories with default priority
$categories = [];
try {
    $catStmt = $pdo->query("SELECT category_id, category_name, COALESCE(default_priority, 'Medium') AS default_priority FROM categories ORDER BY category_name ASC");
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {
    $categories = [];
}

// Detect JSON / API request (Postman / API clients)
$isJsonBody = is_json_body();
$isApi      = is_api_request();

// Form values sticky state
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isJsonBody) {
    $jsonData       = read_json_input();
    $subjectVal     = trim((string)($jsonData['subject'] ?? ''));
    $descriptionVal = trim((string)($jsonData['description'] ?? ''));
    $categoryIdVal  = (int)($jsonData['category_id'] ?? 0);
    $categoryName   = trim((string)($jsonData['category'] ?? ''));
    $priorityVal    = trim((string)($jsonData['priority'] ?? ''));
} else {
    $subjectVal     = trim((string)($_POST['subject'] ?? ''));
    $descriptionVal = trim((string)($_POST['description'] ?? ''));
    $categoryIdVal  = (int)($_POST['category_id'] ?? 0);
    $categoryName   = trim((string)($_POST['category'] ?? ''));
    $priorityVal    = trim((string)($_POST['priority'] ?? ''));
}

$validPriorities = ['Low', 'Medium', 'High'];
if ($priorityVal !== '') {
    $normalizedPriority = ucfirst(strtolower($priorityVal));
    if (in_array($normalizedPriority, $validPriorities, true)) {
        $priorityVal = $normalizedPriority;
    }
}

$resolvedCategoryName = '';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Resolve category name (if provided instead of category_id)
    if ($categoryIdVal <= 0 && $categoryName !== '') {
        foreach ($categories as $cat) {
            if (strcasecmp($cat['category_name'], $categoryName) === 0) {
                $categoryIdVal = (int)$cat['category_id'];
                $resolvedCategoryName = $cat['category_name'];
                break;
            }
        }
        if ($categoryIdVal <= 0) {
            $validCats = array_column($categories, 'category_name');
            $errors['category'] = 'Invalid category "' . $categoryName . '". Valid categories: ' . implode(', ', $validCats) . '.';
        }
    } elseif ($categoryIdVal > 0) {
        $foundCat = false;
        foreach ($categories as $cat) {
            if ((int)$cat['category_id'] === $categoryIdVal) {
                $resolvedCategoryName = $cat['category_name'];
                $foundCat = true;
                break;
            }
        }
        if (!$foundCat) {
            $errors['category_id'] = 'Selected category does not exist.';
            $categoryIdVal = 0;
        }
    }

    // 1. Validation & Highlighting missing required fields
    if (empty($subjectVal)) {
        $errors['subject'] = 'Please enter a ticket subject.';
    } elseif (mb_strlen($subjectVal) > 150) {
        $errors['subject'] = 'Subject must be 150 characters or less.';
    }

    if ($categoryIdVal <= 0 && !isset($errors['category']) && !isset($errors['category_id'])) {
        $errors['category_id'] = 'Please select a category.';
    }

    if (empty($priorityVal) || !in_array($priorityVal, $validPriorities)) {
        $errors['priority'] = 'Please select a priority level (Low, Medium, or High).';
    }

    if (empty($descriptionVal)) {
        $errors['description'] = 'Please provide a description of the issue.';
    }

    if (!empty($errors)) {
        $alertError = 'Please fill in all required fields highlighted in red below.';
        if ($isApi) {
            send_json([
                'status'  => 'failed',
                'message' => reset($errors),
                'errors'  => $errors
            ], 400);
        }
    } else {
        // Handle optional attachment upload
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
                (subject, description, priority, status, created_date, user_id, category_id, attachment)
                VALUES (:subject, :description, :priority, 'Open', NOW(), :user_id, :category_id, :attachment)";
            
            $insertStmt = $pdo->prepare($insertSql);
            $insertStmt->execute([
                ':subject'     => $subjectVal,
                ':description' => $descriptionVal,
                ':priority'    => $priorityVal,
                ':user_id'     => $userId,
                ':category_id' => $categoryIdVal,
                ':attachment'  => $attachmentFilename
            ]);

            $newTicketId = (int)$pdo->lastInsertId();
            $formattedId = format_ticket_code($newTicketId);

            // Log initial status in ticket_history
            try {
                $histStmt = $pdo->prepare(
                    "INSERT INTO ticket_history (ticket_id, old_status, new_status, changed_by, changed_date, notes)
                     VALUES (:ticket_id, NULL, 'Open', :user_id, NOW(), 'Ticket submitted by user')"
                );
                $histStmt->execute([
                    ':ticket_id' => $newTicketId,
                    ':user_id'   => $userId
                ]);
            } catch (PDOException $e) {}

            $_SESSION['last_viewed_ticket'] = $newTicketId;
            $_SESSION['submitted_ticket_success'] = "Your ticket {$formattedId} has been submitted successfully! Our IT support staff will look into it promptly.";

            if ($isApi) {
                send_json([
                    'status'  => 'success',
                    'message' => "Ticket {$formattedId} has been submitted successfully!",
                    'ticket'  => [
                        'ticket_id'   => $newTicketId,
                        'ticket_code' => $formattedId,
                        'subject'     => $subjectVal,
                        'category'    => $resolvedCategoryName,
                        'priority'    => $priorityVal,
                        'status'      => 'Open',
                        'description' => $descriptionVal,
                        'attachment'  => $attachmentFilename
                    ]
                ], 201);
            }

            header('Location: create.php?success=1&id=' . $newTicketId);
            exit;
        } catch (PDOException $e) {
            $alertError = 'Failed to submit ticket: ' . $e->getMessage();
            if ($isApi) {
                send_json([
                    'status'  => 'failed',
                    'message' => $alertError
                ], 500);
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">Submit Ticket</h1>
    <p class="page-subtitle mb-0">Fill in the form below to report a technical issue or request IT service.</p>
  </div>
  <?php if (($userRole ?? '') === 'user'): ?>
    <a href="my_tickets.php" class="btn btn-outline-primary fw-semibold btn-sm px-3">
      <i class="bi bi-ticket-perforated me-1"></i> View My Tickets
    </a>
  <?php endif; ?>
</div>

<!-- Confirmation message appears after submitting -->
<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm py-3 ps-3 mb-4" role="alert" style="border-left: 5px solid #16a34a; padding-right: 3.5rem;">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-check-circle-fill fs-4 text-success"></i>
        <div>
          <strong class="d-block text-dark">Ticket Submitted Successfully!</strong>
          <span class="text-secondary small"><?= htmlspecialchars($alertSuccess) ?></span>
        </div>
      </div>
      <div class="d-flex gap-2">
        <?php if (!empty($_GET['id'])): ?>
          <a href="view.php?id=<?= (int)$_GET['id'] ?>" class="btn btn-sm btn-success fw-semibold">
            <i class="bi bi-eye me-1"></i> View Ticket
          </a>
        <?php endif; ?>
        <a href="my_tickets.php" class="btn btn-sm btn-outline-success fw-semibold">My Tickets</a>
      </div>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close" style="top: 50%; transform: translateY(-50%); right: 0.5rem;"></button>
  </div>
<?php endif; ?>

<!-- Error banner when required fields are missing -->
<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-4" role="alert" style="border-left: 5px solid #dc2626;">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
  </div>
<?php endif; ?>

<div class="submit-card">
  <form method="POST" action="create.php" enctype="multipart/form-data" id="ticketCreateForm" novalidate>

    <!-- Field 1: Subject -->
    <div class="mb-4">
      <label class="form-group-label" for="subject">
        Subject <span class="text-danger">*</span>
      </label>
      <input
        type="text"
        class="form-control-custom <?= isset($errors['subject']) ? 'is-invalid border-danger bg-danger-subtle' : '' ?>"
        id="subject"
        name="subject"
        placeholder="e.g. Cannot connect to office printer / VPN access problem"
        value="<?= htmlspecialchars($subjectVal) ?>"
        required
      />
      <?php if (isset($errors['subject'])): ?>
        <div class="text-danger small mt-1 fw-semibold"><i class="bi bi-exclamation-circle me-1"></i><?= $errors['subject'] ?></div>
      <?php endif; ?>
    </div>

    <!-- Row 2: Category and Priority -->
    <div class="row g-4 mb-4">
      <!-- Field 2: Category (dropdown) -->
      <div class="col-md-6">
        <label class="form-group-label" for="category_id">
          Category <span class="text-danger">*</span>
        </label>
        <select
          class="form-select-custom <?= isset($errors['category_id']) ? 'is-invalid border-danger bg-danger-subtle' : '' ?>"
          id="category_id"
          name="category_id"
          required
        >
          <option value="" disabled <?= ($categoryIdVal <= 0) ? 'selected' : '' ?>>Select Category</option>
          <?php foreach ($categories as $cat): ?>
            <option
              value="<?= $cat['category_id'] ?>"
              data-priority="<?= htmlspecialchars($cat['default_priority']) ?>"
              <?= ($categoryIdVal == $cat['category_id']) ? 'selected' : '' ?>
            >
              <?= htmlspecialchars($cat['category_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['category_id'])): ?>
          <div class="text-danger small mt-1 fw-semibold"><i class="bi bi-exclamation-circle me-1"></i><?= $errors['category_id'] ?></div>
        <?php endif; ?>
      </div>

      <!-- Field 3: Priority (Low/Medium/High) -->
      <div class="col-md-6">
        <label class="form-group-label" for="priority">
          Priority <span class="text-danger">*</span>
        </label>
        <select
          class="form-select-custom <?= isset($errors['priority']) ? 'is-invalid border-danger bg-danger-subtle' : '' ?>"
          id="priority"
          name="priority"
          required
        >
          <option value="" disabled <?= empty($priorityVal) ? 'selected' : '' ?>>Select Priority</option>
          <option value="Low"    <?= ($priorityVal === 'Low')    ? 'selected' : '' ?>>Low</option>
          <option value="Medium" <?= ($priorityVal === 'Medium') ? 'selected' : '' ?>>Medium</option>
          <option value="High"   <?= ($priorityVal === 'High')   ? 'selected' : '' ?>>High</option>
        </select>
        <?php if (isset($errors['priority'])): ?>
          <div class="text-danger small mt-1 fw-semibold"><i class="bi bi-exclamation-circle me-1"></i><?= $errors['priority'] ?></div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Field 4: Description -->
    <div class="mb-4">
      <label class="form-group-label" for="description">
        Description <span class="text-danger">*</span>
      </label>
      <textarea
        class="textarea-custom <?= isset($errors['description']) ? 'is-invalid border-danger bg-danger-subtle' : '' ?>"
        id="description"
        name="description"
        rows="5"
        placeholder="Provide a detailed description of the problem, error messages, and what steps you took..."
        required
      ><?= htmlspecialchars($descriptionVal) ?></textarea>
      <?php if (isset($errors['description'])): ?>
        <div class="text-danger small mt-1 fw-semibold"><i class="bi bi-exclamation-circle me-1"></i><?= $errors['description'] ?></div>
      <?php endif; ?>
    </div>

    <!-- Field 5: Optional Attach File -->
    <div class="mb-4">
      <label class="form-group-label" for="attachment">
        Attach File <span class="text-muted fw-normal">(Optional)</span>
      </label>
      <div class="attachment-box" id="attachmentBox">
        <i class="bi bi-paperclip fs-5 text-primary"></i>
        <span class="attachment-text" id="attachmentText">Click or drag a file to upload (e.g. screenshot, error log, PDF)</span>
        <input type="file" class="attachment-file-input" id="attachment" name="attachment" />
      </div>
      <div id="fileSelectedName" class="small text-muted mt-2 fw-semibold d-none">
        <i class="bi bi-file-earmark-check text-success me-1"></i> Selected file: <span id="fileNameTarget"></span>
      </div>
    </div>

    <!-- Submit Button -->
    <div class="form-actions-row pt-2">
      <a href="../dashboard/index.php" class="btn-cancel">Cancel</a>
      <button type="submit" class="btn-submit-ticket" id="submitTicketBtn">
        <i class="bi bi-send me-1"></i> Submit Ticket
      </button>
    </div>

  </form>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const form            = document.getElementById('ticketCreateForm');
    const categorySelect  = document.getElementById('category_id');
    const prioritySelect  = document.getElementById('priority');
    const subjectInput    = document.getElementById('subject');
    const descTextarea    = document.getElementById('description');
    const attachmentInput = document.getElementById('attachment');
    const fileSelectedDiv = document.getElementById('fileSelectedName');
    const fileNameTarget  = document.getElementById('fileNameTarget');

    // Auto-fill default priority when category changes (if not already set by user)
    if (categorySelect && prioritySelect) {
      categorySelect.addEventListener('change', () => {
        const selectedOption = categorySelect.options[categorySelect.selectedIndex];
        const defaultPriority = selectedOption.getAttribute('data-priority');
        if (defaultPriority && !prioritySelect.value) {
          prioritySelect.value = defaultPriority;
        }
        categorySelect.classList.remove('is-invalid', 'border-danger', 'bg-danger-subtle');
      });
    }

    // Clear invalid highlighting on input
    [subjectInput, descTextarea, prioritySelect].forEach(input => {
      if (input) {
        input.addEventListener('input', () => {
          input.classList.remove('is-invalid', 'border-danger', 'bg-danger-subtle');
        });
        input.addEventListener('change', () => {
          input.classList.remove('is-invalid', 'border-danger', 'bg-danger-subtle');
        });
      }
    });

    // File input label update
    if (attachmentInput && fileSelectedDiv && fileNameTarget) {
      attachmentInput.addEventListener('change', () => {
        if (attachmentInput.files && attachmentInput.files.length > 0) {
          fileNameTarget.textContent = attachmentInput.files[0].name;
          fileSelectedDiv.classList.remove('d-none');
        } else {
          fileSelectedDiv.classList.add('d-none');
        }
      });
    }

    // Client-side validation: Highlight missing required fields
    if (form) {
      form.addEventListener('submit', (e) => {
        let hasError = false;

        if (!subjectInput.value.trim()) {
          subjectInput.classList.add('is-invalid', 'border-danger', 'bg-danger-subtle');
          hasError = true;
        }

        if (!categorySelect.value) {
          categorySelect.classList.add('is-invalid', 'border-danger', 'bg-danger-subtle');
          hasError = true;
        }

        if (!prioritySelect.value) {
          prioritySelect.classList.add('is-invalid', 'border-danger', 'bg-danger-subtle');
          hasError = true;
        }

        if (!descTextarea.value.trim()) {
          descTextarea.classList.add('is-invalid', 'border-danger', 'bg-danger-subtle');
          hasError = true;
        }

        if (hasError) {
          e.preventDefault();
          alert('Please fill in all required fields highlighted in red.');
        }
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
