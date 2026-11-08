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

// ─────────────────────────────────────────────────────────────
// Handle Admin Actions (Create / Update / Delete)
// ─────────────────────────────────────────────────────────────

// Handle Create Category (Admin Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    if (!$isAdmin) {
        $alertError = 'Access Denied: Only Administrator accounts can create categories.';
    } else {
        $categoryName = trim($_POST['category_name'] ?? '');
        if (empty($categoryName)) {
            $alertError = 'Category name cannot be empty.';
        } else {
            try {
                $ins = $pdo->prepare("INSERT INTO categories (category_name) VALUES (:name)");
                $ins->execute([':name' => $categoryName]);
                $alertSuccess = 'Category "' . htmlspecialchars($categoryName) . '" added successfully!';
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
        $editId   = (int)($_POST['category_id'] ?? 0);
        $editName = trim($_POST['category_name'] ?? '');
        if ($editId <= 0 || empty($editName)) {
            $alertError = 'Invalid category ID or name.';
        } else {
            try {
                $up = $pdo->prepare("UPDATE categories SET category_name = :name WHERE category_id = :id");
                $up->execute([':name' => $editName, ':id' => $editId]);
                $alertSuccess = 'Category updated successfully!';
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
                // Check if associated with tickets
                $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM tickets WHERE category_id = :id");
                $checkStmt->execute([':id' => $delId]);
                $count = (int)$checkStmt->fetchColumn();

                if ($count > 0) {
                    $alertError = "Cannot delete category: it is assigned to $count existing ticket(s).";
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

// Fetch all categories
$categories = [];
try {
    $catStmt = $pdo->query("SELECT c.*, COUNT(t.ticket_id) AS ticket_count 
                            FROM categories c 
                            LEFT JOIN tickets t ON t.category_id = c.category_id 
                            GROUP BY c.category_id 
                            ORDER BY c.category_name ASC");
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">Categories</h1>
    <p class="page-subtitle mb-0">
      <?= $isAdmin ? 'Manage and organize support ticket categories' : 'Browse available support ticket categories' ?>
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

<div class="dashboard-card">
  <div class="table-responsive">
    <table class="tickets-table">
      <thead>
        <tr>
          <th style="width: 80px;">ID</th>
          <th>Category Name</th>
          <th style="width: 170px;">Associated Tickets</th>
          <?php if ($isAdmin): ?>
            <th style="width: 130px;" class="text-end">Actions</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categories)): ?>
          <tr><td colspan="<?= $isAdmin ? 4 : 3 ?>" class="text-center py-4 text-muted">No categories created yet.</td></tr>
        <?php else: ?>
          <?php foreach ($categories as $cat): ?>
            <tr>
              <td class="td-id">#<?= $cat['category_id'] ?></td>
              <td><span class="fw-semibold text-dark"><?= htmlspecialchars($cat['category_name']) ?></span></td>
              <td><span class="badge bg-light text-primary border"><?= $cat['ticket_count'] ?> Tickets</span></td>
              <?php if ($isAdmin): ?>
                <td class="text-end">
                  <!-- Edit Category Button -->
                  <button
                    type="button"
                    class="btn btn-sm btn-light border py-1 px-2 text-primary me-1"
                    title="Edit Category"
                    data-bs-toggle="modal"
                    data-bs-target="#editCategoryModal"
                    data-category-id="<?= $cat['category_id'] ?>"
                    data-category-name="<?= htmlspecialchars($cat['category_name'], ENT_QUOTES) ?>"
                  >
                    <i class="bi bi-pencil"></i>
                  </button>
                  <!-- Delete Category Button -->
                  <a
                    href="index.php?delete=<?= $cat['category_id'] ?>"
                    class="btn btn-sm btn-light border py-1 px-2 text-danger"
                    title="Delete Category"
                    onclick="return confirm('Delete category &quot;<?= htmlspecialchars($cat['category_name']) ?>&quot;?');"
                  >
                    <i class="bi bi-trash"></i>
                  </a>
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
            <label class="form-group-label" for="category_name">Category Name</label>
            <input type="text" class="form-control" id="category_name" name="category_name" placeholder="e.g. Database, Hardware, Telephony" required />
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
            <label class="form-group-label" for="edit_category_name">Category Name</label>
            <input type="text" class="form-control" id="edit_category_name" name="category_name" value="" required />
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
          const button = event.relatedTarget;
          const id = button.getAttribute('data-category-id');
          const name = button.getAttribute('data-category-name');
          document.getElementById('edit_category_id').value = id;
          document.getElementById('edit_category_name').value = name;
        });
      }
    });
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
