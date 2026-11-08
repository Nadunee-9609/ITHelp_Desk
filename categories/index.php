<?php
// categories/index.php — Manage Help Desk Categories (CRUD)
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'Categories';
$activePage = 'categories';

$alertSuccess = '';
$alertError   = '';

// Handle Create Category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create') {
    $categoryName = trim($_POST['category_name'] ?? '');
    if (empty($categoryName)) {
        $alertError = 'Category name cannot be empty.';
    } else {
        try {
            $ins = $pdo->prepare("INSERT INTO categories (category_name) VALUES (:name)");
            $ins->execute([':name' => $categoryName]);
            $alertSuccess = 'Category added successfully!';
        } catch (PDOException $e) {
            $alertError = 'Failed to add category: ' . $e->getMessage();
        }
    }
}

// Handle Delete Category
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    if ($delId > 0) {
        try {
            $del = $pdo->prepare("DELETE FROM categories WHERE category_id = :id");
            $del->execute([':id' => $delId]);
            $alertSuccess = 'Category removed successfully!';
        } catch (PDOException $e) {
            $alertError = 'Cannot delete category while associated with tickets.';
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
    <p class="page-subtitle mb-0">Organize and manage support ticket categories</p>
  </div>
  <button type="button" class="btn btn-primary fw-semibold px-4 py-2" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
    <i class="bi bi-plus-lg me-1"></i> Add Category
  </button>
</div>

<?php if (!empty($alertSuccess)): ?>
  <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
    <?= htmlspecialchars($alertSuccess) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<?php if (!empty($alertError)): ?>
  <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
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
          <th style="width: 150px;">Associated Tickets</th>
          <th style="width: 100px;" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categories)): ?>
          <tr><td colspan="4" class="text-center py-4 text-muted">No categories created yet.</td></tr>
        <?php else: ?>
          <?php foreach ($categories as $cat): ?>
            <tr>
              <td class="td-id">#<?= $cat['category_id'] ?></td>
              <td><span class="fw-semibold text-dark"><?= htmlspecialchars($cat['category_name']) ?></span></td>
              <td><span class="badge bg-light text-primary border"><?= $cat['ticket_count'] ?> Tickets</span></td>
              <td class="text-end">
                <a href="index.php?delete=<?= $cat['category_id'] ?>" class="btn btn-sm btn-light border text-danger" title="Delete Category" onclick="return confirm('Delete category <?= htmlspecialchars($cat['category_name']) ?>?');">
                  <i class="bi bi-trash"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Category Modal -->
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
          <input type="text" class="form-control" id="category_name" name="category_name" placeholder="e.g. Database, Telephony, Account Access" required />
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">Create Category</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
