<?php
// users/index.php — Admin User Management Page
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../config/db.php';

$pageTitle  = 'User Management';
$activePage = 'users';

// Strict Admin Gatekeeper
$userRole = $currentUser['role'] ?? 'user';
if ($userRole !== 'admin') {
    header('Location: ../dashboard/index.php');
    exit;
}

$alertSuccess = '';
$alertError   = '';

// ─────────────────────────────────────────────────────────────
// Handle Create User
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_user') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $roleId   = (int)($_POST['role_id'] ?? 3);

    if (empty($fullName) || empty($email) || empty($password)) {
        $alertError = 'All fields are required to register a new user.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $alertError = 'Please provide a valid email address.';
    } elseif (strlen($password) < 6) {
        $alertError = 'Password must be at least 6 characters.';
    } else {
        try {
            // Check for existing email
            $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = :email LIMIT 1");
            $chk->execute([':email' => $email]);
            if ($chk->fetch()) {
                $alertError = 'Email address is already in use by another account.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins  = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password, role_id, created_at) 
                     VALUES (:name, :email, :pass, :role_id, NOW())"
                );
                $ins->execute([
                    ':name'    => $fullName,
                    ':email'   => $email,
                    ':pass'    => $hash,
                    ':role_id' => $roleId
                ]);
                $alertSuccess = "User account for $fullName created successfully!";
            }
        } catch (PDOException $e) {
            $alertError = 'Failed to create user: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// Handle Update User
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user') {
    $editUserId = (int)($_POST['user_id'] ?? 0);
    $fullName   = trim($_POST['full_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $roleId     = (int)($_POST['role_id'] ?? 3);
    $newPass    = $_POST['password'] ?? '';

    if ($editUserId <= 0 || empty($fullName) || empty($email)) {
        $alertError = 'User ID, name, and email cannot be empty.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $alertError = 'Please provide a valid email address.';
    } else {
        try {
            // Check for email collision with other user
            $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :id LIMIT 1");
            $chk->execute([':email' => $email, ':id' => $editUserId]);
            if ($chk->fetch()) {
                $alertError = 'Email address is already used by another account.';
            } else {
                if (!empty($newPass)) {
                    if (strlen($newPass) < 6) {
                        $alertError = 'New password must be at least 6 characters long.';
                    } else {
                        $hash = password_hash($newPass, PASSWORD_DEFAULT);
                        $up = $pdo->prepare(
                            "UPDATE users SET full_name = :name, email = :email, role_id = :role_id, password = :pass 
                             WHERE user_id = :id"
                        );
                        $up->execute([
                            ':name'    => $fullName,
                            ':email'   => $email,
                            ':role_id' => $roleId,
                            ':pass'    => $hash,
                            ':id'      => $editUserId
                        ]);
                        $alertSuccess = 'User profile and password updated successfully!';
                    }
                } else {
                    $up = $pdo->prepare(
                        "UPDATE users SET full_name = :name, email = :email, role_id = :role_id 
                         WHERE user_id = :id"
                    );
                    $up->execute([
                        ':name'    => $fullName,
                        ':email'   => $email,
                        ':role_id' => $roleId,
                        ':id'      => $editUserId
                    ]);
                    $alertSuccess = 'User profile updated successfully!';
                }
            }
        } catch (PDOException $e) {
            $alertError = 'Failed to update user: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// Handle Delete User
// ─────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    if ($delId === $currentUser['id']) {
        $alertError = 'You cannot delete your own logged-in admin account!';
    } elseif ($delId > 0) {
        try {
            $del = $pdo->prepare("DELETE FROM users WHERE user_id = :id");
            $del->execute([':id' => $delId]);
            $alertSuccess = 'User account deleted successfully!';
        } catch (PDOException $e) {
            $alertError = 'Failed to delete user: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// Fetch Roles & Users List
// ─────────────────────────────────────────────────────────────
$roles = [];
try {
    $rolesStmt = $pdo->query("SELECT * FROM roles ORDER BY role_id ASC");
    $roles = $rolesStmt->fetchAll();
} catch (PDOException $e) {
    $roles = [
        ['role_id' => 1, 'role_name' => 'admin'],
        ['role_id' => 2, 'role_name' => 'it_staff'],
        ['role_id' => 3, 'role_name' => 'user'],
    ];
}

$usersList = [];
try {
    $usersStmt = $pdo->query(
        "SELECT u.user_id, u.full_name, u.email, u.role_id, u.created_at, r.role_name,
                (SELECT COUNT(*) FROM tickets t WHERE t.user_id = u.user_id) AS tickets_count
         FROM users u
         LEFT JOIN roles r ON r.role_id = u.role_id
         ORDER BY u.user_id ASC"
    );
    $usersList = $usersStmt->fetchAll();
} catch (PDOException $e) {
    $usersList = [];
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h1 class="page-title mb-1">User Management</h1>
    <p class="page-subtitle mb-0">Create, manage, and configure staff and client user accounts</p>
  </div>
  <button type="button" class="btn btn-primary fw-semibold px-4 py-2" data-bs-toggle="modal" data-bs-target="#addUserModal">
    <i class="bi bi-person-plus me-1"></i> Add User
  </button>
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
          <th style="width: 70px;">ID</th>
          <th>Name</th>
          <th>Email Address</th>
          <th style="width: 140px;">Role</th>
          <th style="width: 130px;">Tickets Filed</th>
          <th style="width: 150px;">Created Date</th>
          <th style="width: 110px;" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($usersList)): ?>
          <tr><td colspan="7" class="text-center py-4 text-muted">No users found.</td></tr>
        <?php else: ?>
          <?php foreach ($usersList as $u): ?>
            <?php
              $rName = strtolower($u['role_name'] ?? 'user');
              $badgeClass = 'bg-secondary text-white';
              if ($rName === 'admin')    $badgeClass = 'bg-danger text-white';
              if ($rName === 'it_staff') $badgeClass = 'bg-primary text-white';
              if ($rName === 'user')     $badgeClass = 'bg-light text-dark border';
            ?>
            <tr>
              <td class="td-id">#<?= $u['user_id'] ?></td>
              <td>
                <div class="fw-bold text-dark"><?= htmlspecialchars($u['full_name']) ?></div>
                <?php if ($u['user_id'] === $currentUser['id']): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.65rem;">You</span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td>
                <span class="badge <?= $badgeClass ?> px-2 py-1 text-uppercase" style="font-size: 0.72rem; letter-spacing: 0.3px;">
                  <?= htmlspecialchars($u['role_name'] ?? 'user') ?>
                </span>
              </td>
              <td>
                <span class="badge bg-light text-primary border"><?= (int)$u['tickets_count'] ?> Tickets</span>
              </td>
              <td class="small text-muted"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
              <td class="text-end">
                <!-- Edit User Modal Trigger -->
                <button
                  type="button"
                  class="btn btn-sm btn-light border py-1 px-2 text-primary me-1"
                  title="Edit User"
                  data-bs-toggle="modal"
                  data-bs-target="#editUserModal"
                  data-user-id="<?= $u['user_id'] ?>"
                  data-full-name="<?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>"
                  data-email="<?= htmlspecialchars($u['email'], ENT_QUOTES) ?>"
                  data-role-id="<?= $u['role_id'] ?>"
                >
                  <i class="bi bi-pencil"></i>
                </button>

                <!-- Delete User (Forbidden for logged-in user) -->
                <?php if ($u['user_id'] !== $currentUser['id']): ?>
                  <a
                    href="index.php?delete=<?= $u['user_id'] ?>"
                    class="btn btn-sm btn-light border py-1 px-2 text-danger"
                    title="Delete User"
                    onclick="return confirm('Delete account for <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?');"
                  >
                    <i class="bi bi-trash"></i>
                  </a>
                <?php else: ?>
                  <button class="btn btn-sm btn-light border py-1 px-2 text-muted" disabled title="Cannot delete yourself">
                    <i class="bi bi-trash"></i>
                  </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══════════════════════════════════════════
     MODAL: ADD NEW USER
══════════════════════════════════════════ -->
<div class="modal fade" id="addUserModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <form method="POST" action="index.php">
        <input type="hidden" name="action" value="create_user" />
        <div class="modal-header bg-primary text-white">
          <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-person-plus me-1"></i> Add New User</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <div class="mb-3">
            <label class="form-group-label" for="add_full_name">Full Name</label>
            <input type="text" class="form-control" id="add_full_name" name="full_name" placeholder="e.g. John Doe" required />
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="add_email">Email Address</label>
            <input type="email" class="form-control" id="add_email" name="email" placeholder="e.g. john@helpdesk.com" required />
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="add_role_id">Role</label>
            <select class="form-select" id="add_role_id" name="role_id" required>
              <?php foreach ($roles as $r): ?>
                <option value="<?= $r['role_id'] ?>" <?= ($r['role_name'] === 'user') ? 'selected' : '' ?>>
                  <?= strtoupper($r['role_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="add_password">Temporary Password</label>
            <input type="password" class="form-control" id="add_password" name="password" placeholder="At least 6 characters" required />
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">Create Account</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════════
     MODAL: EDIT USER
══════════════════════════════════════════ -->
<div class="modal fade" id="editUserModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <form method="POST" action="index.php">
        <input type="hidden" name="action" value="update_user" />
        <input type="hidden" id="edit_user_id" name="user_id" value="" />
        <div class="modal-header bg-primary text-white">
          <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-pencil-square me-1"></i> Edit User Account</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <div class="mb-3">
            <label class="form-group-label" for="edit_full_name">Full Name</label>
            <input type="text" class="form-control" id="edit_full_name" name="full_name" value="" required />
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="edit_email">Email Address</label>
            <input type="email" class="form-control" id="edit_email" name="email" value="" required />
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="edit_role_id">Role</label>
            <select class="form-select" id="edit_role_id" name="role_id" required>
              <?php foreach ($roles as $r): ?>
                <option value="<?= $r['role_id'] ?>">
                  <?= strtoupper($r['role_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="edit_password">New Password (leave empty to keep current)</label>
            <input type="password" class="form-control" id="edit_password" name="password" placeholder="Leave blank to preserve password" />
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
    const editModal = document.getElementById('editUserModal');
    if (editModal) {
      editModal.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        const id     = button.getAttribute('data-user-id');
        const name   = button.getAttribute('data-full-name');
        const email  = button.getAttribute('data-email');
        const roleId = button.getAttribute('data-role-id');

        document.getElementById('edit_user_id').value   = id;
        document.getElementById('edit_full_name').value = name;
        document.getElementById('edit_email').value     = email;
        document.getElementById('edit_role_id').value   = roleId;
        document.getElementById('edit_password').value  = '';
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
