<?php
// categories/index.php — Help Desk Categories (Admin CRUD, Read-Only for others)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'Categories';
$activePage = 'categories';

$userRole = $currentUser['role'] ?? 'user';
$isAdmin  = ($userRole === 'admin');

$alertSuccess = '';
$alertError   = '';

$allowedPriorities = ['Low', 'Medium', 'High'];

// ─────────────────────────────────────────────────────────────
// Handle Admin Actions (Create / Update / Delete)
// ─────────────────────────────────────────────────────────────

// Handle Create Category (Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    if (!$isAdmin) {
        $alertError = 'Access Denied: Only Administrator accounts can create categories.';
    } else {
        $categoryName    = trim($_POST['category_name'] ?? '');
        $defaultPriority = trim($_POST['default_priority'] ?? 'Medium');

        // Validation of newly created category
        if (empty($categoryName)) {
            $alertError = 'Category name cannot be empty.';
        } elseif (mb_strlen($categoryName) < 2 || mb_strlen($categoryName) > 50) {
            $alertError = 'Category name must be between 2 and 50 characters long.';
        } elseif (!in_array($defaultPriority, $allowedPriorities)) {
            $alertError = 'Invalid default priority selected.';
        } else {
            try {
                // Check for duplicate category name
                $dupStmt = $pdo->prepare("SELECT category_id FROM categories WHERE LOWER(category_name) = LOWER(:name) LIMIT 1");
                $dupStmt->execute([':name' => $categoryName]);
                if ($dupStmt->fetch()) {
                    $alertError = "A category named \"$categoryName\" already exists. Please choose a unique name.";
                } else {
                    $ins = $pdo->prepare("INSERT INTO categories (category_name, default_priority) VALUES (:name, :priority)");
                    $ins->execute([
                        ':name'     => $categoryName,
                        ':priority' => $defaultPriority
                    ]);
                    $alertSuccess = 'Category "' . htmlspecialchars($categoryName) . '" added successfully with default priority ' . htmlspecialchars($defaultPriority) . '!';
                }
            } catch (PDOException $e) {
                $alertError = 'Failed to add category: ' . $e->getMessage();
            }
        }
    }
}

// Handle Update Category (Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update') {
    if (!$isAdmin) {
        $alertError = 'Access Denied: Only Administrator accounts can edit categories.';
    } else {
        $editId          = (int)($_POST['category_id'] ?? 0);
        $editName        = trim($_POST['category_name'] ?? '');
        $editPriority    = trim($_POST['default_priority'] ?? 'Medium');

        if ($editId <= 0 || empty($editName)) {
            $alertError = 'Invalid category ID or name.';
        } elseif (mb_strlen($editName) < 2 || mb_strlen($editName) > 50) {
            $alertError = 'Category name must be between 2 and 50 characters.';
        } elseif (!in_array($editPriority, $allowedPriorities)) {
            $alertError = 'Invalid default priority selected.';
        } else {
            try {
                // Check duplicate name excluding current ID
                $dupStmt = $pdo->prepare("SELECT category_id FROM categories WHERE LOWER(category_name) = LOWER(:name) AND category_id != :id LIMIT 1");
                $dupStmt->execute([':name' => $editName, ':id' => $editId]);
                if ($dupStmt->fetch()) {
                    $alertError = "Another category with the name \"$editName\" already exists.";
                } else {
                    $up = $pdo->prepare("UPDATE categories SET category_name = :name, default_priority = :priority WHERE category_id = :id");
                    $up->execute([
                        ':name'     => $editName,
                        ':priority' => $editPriority,
                        ':id'       => $editId
                    ]);
                    $alertSuccess = 'Category updated successfully!';
                }
            } catch (PDOException $e) {
                $alertError = 'Failed to update category: ' . $e->getMessage();
            }
        }
    }
}

// Handle Delete Category (Admin Only)
if (isset($_GET['delete'])) {
    if (!$isAdmin) {
        $alertError = 'Access Denied: Only Administrator accounts can delete categories.';
    } else {
        $delId = (int)$_GET['delete'];
        if ($delId > 0) {
            try {
                // Check if associated with existing tickets
                $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE category_id = :id");
                $checkStmt->execute([':id' => $delId]);
                $count = (int)$checkStmt->fetchColumn();

                if ($count > 0) {
                    $alertError = "Cannot delete category: it is currently used by $count active ticket(s). Reassign or resolve those tickets first.";
                } else {
                    $del = $pdo->prepare("DELETE FROM categories WHERE category_id = :id");
                    $del->execute([':id' => $delId]);
                    $alertSuccess = 'Category removed successfully!';
                }
            } catch (PDOException $e) {
                $alertError = 'Cannot delete category: ' . $e->getMessage();
            }
        }
    }
}

// Fetch all categories with ticket counts
$categories = [];
try {
    $catStmt = $pdo->query("SELECT c.*, COALESCE(c.default_priority, 'Medium') AS default_priority, COUNT(t.ticket_id) AS ticket_count 
                            FROM categories c 
                            LEFT JOIN tickets t ON t.category_id = c.category_id 
                            GROUP BY c.category_id 
                            ORDER BY c.category_name ASC");
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {
    $categories = [];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">Categories</h1>
    <p class="page-subtitle mb-0">
      <?= $isAdmin ? 'Configure support ticket categories, default priorities, and routing' : 'Browse available support ticket categories' ?>
    </p>
  </div>
  <?php if ($isAdmin): ?>
    <button type="button" class="btn btn-primary fw-semibold px-4 py-2" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
      <i class="bi bi-plus-lg me-1"></i> Add Category
    </button>
  <?php endif; ?>
</div>

<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
    <i class="bi bi-shield-x me-2"></i>
    <?= htmlspecialchars($alertError) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="dashboard-card p-4">
  <div class="table-responsive">
    <table class="tickets-table">
      <thead>
        <tr>
          <th style="width: 80px;">ID</th>
          <th>Category Name</th>
          <th style="width: 170px;">Default Priority</th>
          <th style="width: 170px;">Associated Tickets</th>
          <?php if ($isAdmin): ?>
            <th style="width: 140px;" class="text-end">Actions</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categories)): ?>
          <tr><td colspan="<?= $isAdmin ? 5 : 4 ?>" class="text-center py-4 text-muted">No categories created yet.</td></tr>
        <?php else: ?>
          <?php foreach ($categories as $cat): ?>
            <?php
              $prio = $cat['default_priority'] ?? 'Medium';
              $prioClass = 'bg-secondary text-white';
              if ($prio === 'High')   $prioClass = 'bg-danger text-white';
              if ($prio === 'Medium') $prioClass = 'bg-warning text-dark';
              if ($prio === 'Low')    $prioClass = 'bg-info text-dark';
            ?>
            <tr>
              <td class="td-id">#<?= $cat['category_id'] ?></td>
              <td><span class="fw-semibold text-dark"><?= htmlspecialchars($cat['category_name']) ?></span></td>
              <td>
                <span class="badge <?= $prioClass ?> px-2 py-1" style="font-size: 0.75rem;">
                  <?= htmlspecialchars($prio) ?>
                </span>
              </td>
              <td><span class="badge bg-light text-primary border"><?= $cat['ticket_count'] ?> Tickets</span></td>
              <?php if ($isAdmin): ?>
                <td class="text-end">
                  <div class="btn-group btn-group-sm" role="group" aria-label="Category actions">
                    <!-- Edit Category Button -->
                    <button
                      type="button"
                      class="btn btn-outline-primary px-2"
                      title="Edit Category"
                      data-bs-toggle="modal"
                      data-bs-target="#editCategoryModal"
                      data-category-id="<?= $cat['category_id'] ?>"
                      data-category-name="<?= htmlspecialchars($cat['category_name'], ENT_QUOTES) ?>"
                      data-default-priority="<?= htmlspecialchars($prio, ENT_QUOTES) ?>"
                    >
                      <i class="bi bi-pencil"></i>
                    </button>
                    <!-- Delete Category Button -->
                    <a
                      href="index.php?delete=<?= $cat['category_id'] ?>"
                      class="btn btn-outline-danger px-2"
                      title="Delete Category"
                      onclick="return confirm('Delete category &quot;<?= htmlspecialchars($cat['category_name']) ?>&quot;?');"
                    >
                      <i class="bi bi-trash"></i>
                    </a>
                  </div>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($isAdmin): ?>
  <!-- ══════════════════════════════════════════
       ADMIN MODAL: ADD CATEGORY
  ══════════════════════════════════════════ -->
  <div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <form method="POST" action="index.php">
          <input type="hidden" name="action" value="create" />
          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-tag me-1"></i> Add New Category</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body p-4">
            <div class="mb-3">
              <label class="form-group-label" for="category_name">Category Name</label>
              <input type="text" class="form-control" id="category_name" name="category_name" placeholder="e.g. Database, Hardware, Network, Billing" required />
              <small class="text-muted">Must be between 2 and 50 characters, unique across categories.</small>
            </div>

            <div class="mb-3">
              <label class="form-group-label" for="default_priority">Default Priority</label>
              <select class="form-select" id="default_priority" name="default_priority" required>
                <option value="Low">Low</option>
                <option value="Medium" selected>Medium</option>
                <option value="High">High</option>
              </select>
              <small class="text-muted">This priority is automatically suggested when users file a ticket in this category.</small>
            </div>
          </div>
          <div class="modal-footer bg-light">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">Create Category</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- ══════════════════════════════════════════
       ADMIN MODAL: EDIT CATEGORY
  ══════════════════════════════════════════ -->
  <div class="modal fade" id="editCategoryModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 shadow">
        <form method="POST" action="index.php">
          <input type="hidden" name="action" value="update" />
          <input type="hidden" id="edit_category_id" name="category_id" value="" />
          <div class="modal-header bg-primary text-white">
            <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-pencil-square me-1"></i> Edit Category</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body p-4">
            <div class="mb-3">
              <label class="form-group-label" for="edit_category_name">Category Name</label>
              <input type="text" class="form-control" id="edit_category_name" name="category_name" value="" required />
            </div>

            <div class="mb-3">
              <label class="form-group-label" for="edit_default_priority">Default Priority</label>
              <select class="form-select" id="edit_default_priority" name="default_priority" required>
                <option value="Low">Low</option>
                <option value="Medium">Medium</option>
                <option value="High">High</option>
              </select>
            </div>
          </div>
          <div class="modal-footer bg-light">
            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">Save Changes</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const editModal = document.getElementById('editCategoryModal');
      if (editModal) {
        editModal.addEventListener('show.bs.modal', (event) => {
          const button   = event.relatedTarget;
          const id       = button.getAttribute('data-category-id');
          const name     = button.getAttribute('data-category-name');
          const priority = button.getAttribute('data-default-priority') || 'Medium';

          document.getElementById('edit_category_id').value        = id;
          document.getElementById('edit_category_name').value      = name;
          document.getElementById('edit_default_priority').value  = priority;
        });
      }
    });
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
