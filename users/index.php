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
$engineerDesignations = ['Network', 'Application/Bug', 'Hardware'];

// ─────────────────────────────────────────────────────────────
// 1. Handle Create User
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_user') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $roleId   = (int)($_POST['role_id'] ?? 3);
    $designation = trim($_POST['designation'] ?? '');
    $status   = in_array($_POST['status'] ?? '', ['Active', 'Inactive']) ? $_POST['status'] : 'Active';

    if (empty($fullName) || empty($email) || empty($password)) {
        $alertError = 'All fields are required to register a new user.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $alertError = 'Please provide a valid email address.';
    } elseif (strlen($password) < 6) {
        $alertError = 'Password must be at least 6 characters.';
    } elseif ($roleId === 4 && !in_array($designation, $engineerDesignations, true)) {
        $alertError = 'Please select an Engineer designation.';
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
                    "INSERT INTO users (full_name, email, password, role_id, status, designation, created_at)
                     VALUES (:name, :email, :pass, :role_id, :status, :designation, NOW())"
                );
                $ins->execute([
                    ':name'    => $fullName,
                    ':email'   => $email,
                    ':pass'    => $hash,
                    ':role_id' => $roleId,
                    ':status'  => $status,
                    ':designation' => ($roleId === 4) ? $designation : null
                ]);
                $alertSuccess = "User account for \"$fullName\" created successfully!";
            }
        } catch (PDOException $e) {
            $alertError = 'Failed to create user: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// 2. Handle Update User
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user') {
    $editUserId = (int)($_POST['user_id'] ?? 0);
    $fullName   = trim($_POST['full_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $roleId     = (int)($_POST['role_id'] ?? 3);
    $status     = in_array($_POST['status'] ?? '', ['Active', 'Inactive']) ? $_POST['status'] : 'Active';

    if ($editUserId <= 0 || empty($fullName) || empty($email)) {
        $alertError = 'User ID, name, and email cannot be empty.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $alertError = 'Please provide a valid email address.';
    } else {
        // Prevent logged-in admin from deactivating their own account
        if ($editUserId === (int)$currentUser['id'] && $status === 'Inactive') {
            $alertError = 'You cannot deactivate your own logged-in administrator account!';
        } else {
            try {
                // Check for email collision with other user
                $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = :email AND user_id != :id LIMIT 1");
                $chk->execute([':email' => $email, ':id' => $editUserId]);
                if ($chk->fetch()) {
                    $alertError = 'Email address is already used by another account.';
                } else {
                    $up = $pdo->prepare(
                        "UPDATE users SET full_name = :name, email = :email, role_id = :role_id, status = :status 
                         WHERE user_id = :id"
                    );
                    $up->execute([
                        ':name'    => $fullName,
                        ':email'   => $email,
                        ':role_id' => $roleId,
                        ':status'  => $status,
                        ':id'      => $editUserId
                    ]);
                    $alertSuccess = 'User profile updated successfully!';
                }
            } catch (PDOException $e) {
                $alertError = 'Failed to update user: ' . $e->getMessage();
            }
        }
    }
}

// ─────────────────────────────────────────────────────────────
// 3. Handle Toggle Deactivate / Activate
// ─────────────────────────────────────────────────────────────
if (isset($_GET['toggle_status']) && isset($_GET['id'])) {
    $targetId  = (int)$_GET['id'];
    $newStatus = ($_GET['toggle_status'] === 'deactivate') ? 'Inactive' : 'Active';

    if ($targetId === (int)$currentUser['id']) {
        $alertError = 'You cannot deactivate your own logged-in administrator account!';
    } elseif ($targetId > 0) {
        try {
            $tog = $pdo->prepare("UPDATE users SET status = :status WHERE user_id = :id");
            $tog->execute([':status' => $newStatus, ':id' => $targetId]);
            $actionLabel = ($newStatus === 'Inactive') ? 'deactivated' : 'activated';
            $alertSuccess = "User account has been $actionLabel successfully.";
        } catch (PDOException $e) {
            $alertError = 'Failed to update user status: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// 4. Handle Reset Password
// ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_password') {
    $targetId    = (int)($_POST['user_id'] ?? 0);
    $newPassword = $_POST['new_password'] ?? '';

    if ($targetId <= 0 || empty($newPassword)) {
        $alertError = 'Target user and new password are required.';
    } elseif (strlen($newPassword) < 6) {
        $alertError = 'New password must be at least 6 characters long.';
    } else {
        try {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $rst = $pdo->prepare("UPDATE users SET password = :pass WHERE user_id = :id");
            $rst->execute([':pass' => $hash, ':id' => $targetId]);
            $alertSuccess = 'Password for the user has been reset successfully!';
        } catch (PDOException $e) {
            $alertError = 'Failed to reset password: ' . $e->getMessage();
        }
    }
}

// ─────────────────────────────────────────────────────────────
// 5. Handle Delete User
// ─────────────────────────────────────────────────────────────
if (isset($_GET['delete'])) {
    $delId = (int)$_GET['delete'];
    if ($delId === (int)$currentUser['id']) {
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
// 6. Fetch Roles & Users List
// ─────────────────────────────────────────────────────────────
$roles = [
    ['role_id' => 3, 'role_name' => 'user',     'display_name' => 'User'],
    ['role_id' => 2, 'role_name' => 'it_staff', 'display_name' => 'IT Staff'],
    ['role_id' => 4, 'role_name' => 'engineer', 'display_name' => 'Engineer'],
    ['role_id' => 1, 'role_name' => 'admin',    'display_name' => 'Admin']
];

$usersList = [];
try {
    $usersStmt = $pdo->query(
        "SELECT u.user_id, u.full_name, u.email, u.role_id, COALESCE(u.status, 'Active') AS status, u.created_at, r.role_name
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
    <p class="page-subtitle mb-0">Manage User, IT Staff, Engineer, and Admin roles, account statuses, and credentials.</p>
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

<div class="dashboard-card p-4">
  <div class="table-responsive">
    <table class="tickets-table" id="usersTable">
      <thead>
        <tr>
          <th>Name</th>
          <th>Email</th>
          <th style="width: 140px;">Role</th>
          <th style="width: 130px;">Status</th>
          <th style="width: 140px;" class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($usersList)): ?>
          <tr><td colspan="5" class="text-center py-4 text-muted">No users found.</td></tr>
        <?php else: ?>
          <?php foreach ($usersList as $u): ?>
            <?php
              $rName = strtolower($u['role_name'] ?? 'user');
              $badgeClass = 'bg-secondary text-white';
              $roleDisplay = 'User';
              if ($rName === 'admin')    { $badgeClass = 'bg-danger text-white'; $roleDisplay = 'Admin'; }
              if ($rName === 'it_staff') { $badgeClass = 'bg-primary text-white'; $roleDisplay = 'IT Staff'; }
              if ($rName === 'engineer') { $badgeClass = 'bg-info text-dark'; $roleDisplay = 'Engineer'; }
              if ($rName === 'user')     { $badgeClass = 'bg-light text-dark border'; $roleDisplay = 'User'; }

              $isActive = ($u['status'] === 'Active');
            ?>
            <tr>
              <td>
                <div class="fw-bold text-dark"><?= htmlspecialchars($u['full_name']) ?></div>
                <?php if ($u['user_id'] === $currentUser['id']): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size: 0.65rem;">Logged In Admin</span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($u['email']) ?></td>
              <td>
                <span class="badge <?= $badgeClass ?> px-2 py-1" style="font-size: 0.75rem; letter-spacing: 0.3px;">
                  <?= htmlspecialchars($roleDisplay) ?>
                </span>
              </td>
              <td>
                <?php if ($isActive): ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1">
                    <i class="bi bi-check-circle-fill me-1"></i> Active
                  </span>
                <?php else: ?>
                  <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">
                    <i class="bi bi-dash-circle-fill me-1"></i> Inactive
                  </span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <div class="btn-group btn-group-sm" role="group" aria-label="User actions">
                  <!-- Deactivate / Activate Button -->
                  <?php if ($u['user_id'] !== $currentUser['id']): ?>
                    <?php if ($isActive): ?>
                      <a
                        href="index.php?toggle_status=deactivate&id=<?= $u['user_id'] ?>"
                        class="btn btn-outline-warning px-2"
                        title="Deactivate User"
                        onclick="return confirm('Deactivate <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>? They will not be able to log in.');"
                      >
                        <i class="bi bi-pause-circle"></i>
                      </a>
                    <?php else: ?>
                      <a
                        href="index.php?toggle_status=activate&id=<?= $u['user_id'] ?>"
                        class="btn btn-outline-success px-2"
                        title="Activate User"
                        onclick="return confirm('Activate <?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>?');"
                      >
                        <i class="bi bi-play-circle"></i>
                      </a>
                    <?php endif; ?>
                  <?php else: ?>
                    <button class="btn btn-outline-secondary px-2 disabled" title="Cannot deactivate yourself">
                      <i class="bi bi-pause-circle"></i>
                    </button>
                  <?php endif; ?>

                  <!-- Reset Password Button -->
                  <button
                    type="button"
                    class="btn btn-outline-secondary px-2"
                    title="Reset Password"
                    data-bs-toggle="modal"
                    data-bs-target="#resetPasswordModal"
                    data-user-id="<?= $u['user_id'] ?>"
                    data-full-name="<?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>"
                  >
                    <i class="bi bi-key"></i>
                  </button>
                </div>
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
          <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-person-plus me-1"></i> Add User</h5>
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
              <option value="3" selected>User</option>
              <option value="2">IT Staff</option>
              <option value="4">Engineer</option>
              <option value="1">Admin</option>
            </select>
          </div>

          <div class="mb-3 d-none" id="addDesignationGroup">
            <label class="form-group-label" for="add_designation">Designation</label>
            <select class="form-select" id="add_designation" name="designation">
              <option value="">Select Designation</option>
              <?php foreach ($engineerDesignations as $designationOption): ?>
                <option value="<?= htmlspecialchars($designationOption) ?>"><?= htmlspecialchars($designationOption) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="add_status">Status</label>
            <select class="form-select" id="add_status" name="status" required>
              <option value="Active" selected>Active</option>
              <option value="Inactive">Inactive</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="add_password">Initial Password</label>
            <div class="input-group">
              <input type="password" class="form-control" id="add_password" name="password" placeholder="At least 6 characters" required />
              <button type="button" class="btn btn-outline-secondary" id="toggleAddPassword" aria-label="Show password" aria-pressed="false">
                <i class="bi bi-eye" id="addPasswordEyeIcon" aria-hidden="true"></i>
              </button>
            </div>
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold">Create User</button>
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
              <option value="3">User</option>
              <option value="2">IT Staff</option>
              <option value="4">Engineer</option>
              <option value="1">Admin</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-group-label" for="edit_status">Account Status</label>
            <select class="form-select" id="edit_status" name="status" required>
              <option value="Active">Active</option>
              <option value="Inactive">Inactive</option>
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

<!-- ══════════════════════════════════════════
     MODAL: RESET PASSWORD
══════════════════════════════════════════ -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <form method="POST" action="index.php">
        <input type="hidden" name="action" value="reset_password" />
        <input type="hidden" id="reset_user_id" name="user_id" value="" />
        <div class="modal-header bg-warning text-dark">
          <h5 class="modal-title fs-6 fw-bold"><i class="bi bi-key-fill me-1"></i> Reset User Password</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-4">
          <p class="small text-muted mb-3">
            Assign a new password for <strong id="reset_user_name" class="text-dark">User</strong>.
          </p>
          <div class="mb-3">
            <label class="form-group-label" for="reset_new_password">New Password</label>
            <input type="password" class="form-control" id="reset_new_password" name="new_password" placeholder="Enter at least 6 characters" required />
          </div>
        </div>
        <div class="modal-footer bg-light">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-warning btn-sm px-3 fw-bold">Reset Password</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const addRoleSelect = document.getElementById('add_role_id');
    const designationGroup = document.getElementById('addDesignationGroup');
    const designationSelect = document.getElementById('add_designation');

    const toggleEngineerDesignation = () => {
      const isEngineer = addRoleSelect.value === '4';
      designationGroup.classList.toggle('d-none', !isEngineer);
      designationSelect.required = isEngineer;
      if (!isEngineer) {
        designationSelect.value = '';
      }
    };

    addRoleSelect.addEventListener('change', toggleEngineerDesignation);
    toggleEngineerDesignation();

    const addPasswordInput = document.getElementById('add_password');
    const addPasswordToggle = document.getElementById('toggleAddPassword');
    const addPasswordEyeIcon = document.getElementById('addPasswordEyeIcon');
    addPasswordToggle.addEventListener('click', () => {
      const showPassword = addPasswordInput.type === 'password';
      addPasswordInput.type = showPassword ? 'text' : 'password';
      addPasswordEyeIcon.className = showPassword ? 'bi bi-eye-slash' : 'bi bi-eye';
      addPasswordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
      addPasswordToggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
    });

    // Edit User Modal population
    const editModal = document.getElementById('editUserModal');
    if (editModal) {
      editModal.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        const id     = button.getAttribute('data-user-id');
        const name   = button.getAttribute('data-full-name');
        const email  = button.getAttribute('data-email');
        const roleId = button.getAttribute('data-role-id');
        const status = button.getAttribute('data-status') || 'Active';

        document.getElementById('edit_user_id').value   = id;
        document.getElementById('edit_full_name').value = name;
        document.getElementById('edit_email').value     = email;
        document.getElementById('edit_role_id').value   = roleId;
        document.getElementById('edit_status').value    = status;
      });
    }

    // Reset Password Modal population
    const resetModal = document.getElementById('resetPasswordModal');
    if (resetModal) {
      resetModal.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        const id     = button.getAttribute('data-user-id');
        const name   = button.getAttribute('data-full-name');

        document.getElementById('reset_user_id').value     = id;
        document.getElementById('reset_user_name').textContent = name;
        document.getElementById('reset_new_password').value = '';
      });
    }
  });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
