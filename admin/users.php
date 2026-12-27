
<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

// Super Admin Access
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'super_admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branchIds = [
    'Faisalabad' => 1,
    'Lahore' => 2,
    'Karachi' => 3
];

$success = '';
$error = '';
$users = [];

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";

    } else {

        $action = $_POST['action'] ?? '';

        // CREATE USER
        if ($action === 'create') {

            $fullName = trim($_POST['full_name'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $branch = $_POST['branch'] ?? '';
            $role = $_POST['role'] ?? '';

            if (
                $fullName === '' ||
                $username === '' ||
                $password === '' ||
                !isset($branchIds[$branch]) ||
                !in_array($role, ['branch_manager', 'cashier'], true)
            ) {
                $error = "Please enter all required information.";

            } elseif (strlen($password) < 6) {

                $error = "Password must contain at least 6 characters.";

            } else {

                try {

                    $conn = getConnection($branch);
                    $branchId = $branchIds[$branch];

                    $hashedPassword = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $stmt = $conn->prepare(
                        "INSERT INTO users
                        (branch_id, full_name, username, password, role, status)
                        VALUES (?, ?, ?, ?, ?, 'active')"
                    );

                    $stmt->bind_param(
                        "issss",
                        $branchId,
                        $fullName,
                        $username,
                        $hashedPassword,
                        $role
                    );

                    $stmt->execute();

                    $stmt->close();
                    $conn->close();

                    $success = "User created successfully in " . $branch . " branch.";

                } catch (Throwable $e) {

                    $error = "Unable to create user. Username may already exist.";

                    if (isset($stmt)) {
                        $stmt->close();
                    }

                    if (isset($conn)) {
                        $conn->close();
                    }
                }
            }
        }

        // ACTIVATE / DEACTIVATE / DELETE USER
        elseif (in_array($action, ['activate', 'deactivate', 'delete'], true)) {

            $userId = (int)($_POST['user_id'] ?? 0);
            $branch = $_POST['branch'] ?? '';

            if ($userId <= 0 || !isset($branchIds[$branch])) {

                $error = "Invalid user or branch selected.";

            } else {

                try {

                    $conn = getConnection($branch);

                    if ($action === 'activate' || $action === 'deactivate') {

                        $newStatus = ($action === 'activate') ? 'active' : 'inactive';

                        $stmt = $conn->prepare(
                            "UPDATE users
                             SET status = ?
                             WHERE user_id = ?
                             AND role != 'super_admin'"
                        );

                        $stmt->bind_param("si", $newStatus, $userId);
                        $stmt->execute();

                        if ($stmt->affected_rows > 0) {
                            $success = "User status updated successfully.";
                        } else {
                            $error = "User not found or status was already unchanged.";
                        }

                        $stmt->close();

                    } elseif ($action === 'delete') {

                        $stmt = $conn->prepare(
                            "DELETE FROM users
                             WHERE user_id = ?
                             AND role != 'super_admin'"
                        );

                        $stmt->bind_param("i", $userId);
                        $stmt->execute();

                        if ($stmt->affected_rows > 0) {
                            $success = "User permanently deleted successfully.";
                        } else {
                            $error = "User not found or cannot be deleted.";
                        }

                        $stmt->close();
                    }

                    $conn->close();

                } catch (Throwable $e) {

                    $error = "This user cannot be permanently deleted because sales records may be linked. Please deactivate the account instead.";

                    if (isset($stmt)) {
                        $stmt->close();
                    }

                    if (isset($conn)) {
                        $conn->close();
                    }
                }
            }
        }
    }
}

// FETCH USERS FROM ALL BRANCH DATABASES
foreach ($branchIds as $branchName => $branchId) {

    try {

        $conn = getConnection($branchName);

        $result = $conn->query(
            "SELECT user_id, full_name, username, role, status
             FROM users
             WHERE role != 'super_admin'
             ORDER BY user_id DESC"
        );

        while ($row = $result->fetch_assoc()) {

            $row['branch_name'] = $branchName;
            $users[] = $row;
        }

        $conn->close();

    } catch (Throwable $e) {

        $error = $error ?: "Unable to load users from " . $branchName . " database.";
    }
}

// User Statistics
$totalUsers = count($users);
$totalManagers = count(array_filter($users, fn($u) => $u['role'] === 'branch_manager'));
$totalCashiers = count(array_filter($users, fn($u) => $u['role'] === 'cashier'));

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>User Management | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .action-form {
            display: inline-block;
            margin: 3px;
        }

        .action-button {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            color: white;
            font-size: 12px;
            font-weight: 600;
        }

        .activate-btn {
            background: #15803d;
        }

        .deactivate-btn {
            background: #d97706;
        }

        .delete-btn {
            background: #dc2626;
        }

        .activate-btn:hover {
            background: #166534;
        }

        .deactivate-btn:hover {
            background: #b45309;
        }

        .delete-btn:hover {
            background: #b91c1c;
        }

        .status-active {
            color: #15803d;
            font-weight: 600;
        }

        .status-inactive {
            color: #dc2626;
            font-weight: 600;
        }

        .role-label {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: #eaf1fc;
            color: #315d9b;
            font-size: 12px;
            font-weight: 600;
        }

        .branch-label {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: #f0f2f5;
            color: #42526e;
            font-size: 12px;
            font-weight: 600;
        }

        .info-note {
            background: #f0f5fc;
            border-left: 4px solid #3975c6;
            color: #42526e;
            padding: 13px 16px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .password-note {
            font-size: 12px;
            color: #718096;
            margin-top: 6px;
        }

        @media (max-width: 700px) {
            .action-form {
                margin: 2px 0;
            }
        }
    </style>

</head>

<body>

<div class="app-layout">

    <!-- SIDEBAR -->

<aside class="sidebar">

    <div class="sidebar-brand">
        MULTI-STORE
        <div style="font-size:12px; font-weight:400; color:#bdcbe0;">
            Retail Management
        </div>
    </div>

    <p style="color:#aebed3; font-size:11px; padding:0 12px;">
        MAIN MENU
    </p>

    <a href="/multi-store-retail/admin/dashboard.php">
        <span>▦</span> Dashboard
    </a>

    <p style="color:#aebed3; font-size:11px; padding:12px 12px 5px;">
        MANAGEMENT
    </p>

    <a href="/multi-store-retail/admin/branches.php">
        <span>▣</span> Branch Management
    </a>

    <a href="/multi-store-retail/admin/users.php" class="active">
        <span>♙</span> User Management
    </a>

    <a href="/multi-store-retail/admin/products.php">
        <span>▤</span> Product Management
    </a>

    <a href="/multi-store-retail/admin/categories.php">
        <span>▧</span> Category Management
    </a>

    <a href="/multi-store-retail/admin/inventory.php">
        <span>▣</span> Inventory Management
    </a>

    <a href="/multi-store-retail/admin/customers.php">
        <span>♧</span> Customer Management
    </a>

    <p style="color:#aebed3; font-size:11px; padding:12px 12px 5px;">
        SALES & REPORTS
    </p>

    <a href="/multi-store-retail/admin/sales_history.php">
        <span>▤</span> Sales History
    </a>

    <a href="/multi-store-retail/admin/reports.php">
        <span>▥</span> Combined Reports
    </a>

    <a href="/multi-store-retail/admin/low_stock.php">
        <span>⚑</span> Low Stock Alerts
    </a>

    <div style="margin-top:35px; border-top:1px solid rgba(255,255,255,0.15); padding-top:15px;">
        <a href="/multi-store-retail/auth/logout.php">
            <span>⇥</span> Logout
        </a>
    </div>

</aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="page-header">

            <div>
                <h1>User Management</h1>
                <p>Create and manage Branch Managers and Cashiers across all branches.</p>
            </div>

            <span class="status-badge">Super Admin</span>

        </div>

        <!-- ALERTS -->

        <?php if ($success): ?>
            <div class="alert success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- USER STATISTICS -->

        <section class="content-section">

            <div class="dashboard-menu">

                <div class="menu-card">
                    <h3>Total Users</h3>
                    <h2><?= number_format($totalUsers) ?></h2>
                    <p>Registered branch accounts</p>
                </div>

                <div class="menu-card">
                    <h3>Branch Managers</h3>
                    <h2><?= number_format($totalManagers) ?></h2>
                    <p>Branch management accounts</p>
                </div>

                <div class="menu-card">
                    <h3>Cashiers</h3>
                    <h2><?= number_format($totalCashiers) ?></h2>
                    <p>Sales operator accounts</p>
                </div>

            </div>

        </section>

        <!-- CREATE USER -->

        <section class="content-section">

            <div class="section-heading">
                <div>
                    <h2>Create New User</h2>
                    <p>Register a Branch Manager or Cashier in a selected branch.</p>
                </div>
            </div>

            <div class="content-card">

                <div class="info-note">
                    <strong>Account permissions:</strong>
                    You can create Branch Manager and Cashier accounts.
                    Super Admin accounts are managed separately.
                </div>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                    >

                    <input type="hidden" name="action" value="create">

                    <div class="form-grid">

                        <div class="form-group">

                            <label>Full Name</label>

                            <input
                                type="text"
                                name="full_name"
                                placeholder="Enter full name"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Username</label>

                            <input
                                type="text"
                                name="username"
                                placeholder="Enter username"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Password</label>

                            <input
                                type="password"
                                name="password"
                                placeholder="Minimum 6 characters"
                                minlength="6"
                                required
                            >

                            <p class="password-note">
                                Password must contain at least 6 characters.
                            </p>

                        </div>

                        <div class="form-group">

                            <label>Select Branch</label>

                            <select name="branch" required>

                                <option value="">Choose Branch</option>
                                <option value="Faisalabad">Faisalabad</option>
                                <option value="Lahore">Lahore</option>
                                <option value="Karachi">Karachi</option>

                            </select>

                        </div>

                        <div class="form-group">

                            <label>Select Role</label>

                            <select name="role" required>

                                <option value="">Choose Role</option>
                                <option value="branch_manager">Branch Manager</option>
                                <option value="cashier">Cashier</option>

                            </select>

                        </div>

                    </div>

                    <div class="form-actions">
                        <button type="submit">+ Create User</button>
                    </div>

                </form>

            </div>

        </section>

        <!-- REGISTERED USERS -->

        <section class="content-section">

            <div class="section-heading">

                <div>
                    <h2>Registered Users</h2>
                    <p>Manage user accounts from all three branch databases.</p>
                </div>

                <span class="record-count">
                    <?= number_format($totalUsers) ?> Records
                </span>

            </div>

            <div class="content-card">

                <div class="table-container">

                    <table>

                        <thead>
                            <tr>
                                <th>User ID</th>
                                <th>Full Name</th>
                                <th>Username</th>
                                <th>Branch</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!empty($users)): ?>

                            <?php foreach ($users as $user): ?>

                                <tr>

                                    <td>
                                        <strong>#<?= (int)$user['user_id'] ?></strong>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($user['full_name']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($user['username']) ?>
                                    </td>

                                    <td>
                                        <span class="branch-label">
                                            <?= htmlspecialchars($user['branch_name']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="role-label">
                                            <?= htmlspecialchars(
                                                ucwords(str_replace('_', ' ', $user['role']))
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="<?= $user['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">
                                            <?= htmlspecialchars(ucfirst($user['status'])) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <?php if ($user['status'] === 'active'): ?>

                                            <form method="POST" class="action-form">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                                >

                                                <input type="hidden" name="action" value="deactivate">

                                                <input
                                                    type="hidden"
                                                    name="user_id"
                                                    value="<?= (int)$user['user_id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="branch"
                                                    value="<?= htmlspecialchars($user['branch_name']) ?>"
                                                >

                                                <button type="submit" class="action-button deactivate-btn">
                                                    Deactivate
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <form method="POST" class="action-form">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                                >

                                                <input type="hidden" name="action" value="activate">

                                                <input
                                                    type="hidden"
                                                    name="user_id"
                                                    value="<?= (int)$user['user_id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="branch"
                                                    value="<?= htmlspecialchars($user['branch_name']) ?>"
                                                >

                                                <button type="submit" class="action-button activate-btn">
                                                    Activate
                                                </button>

                                            </form>

                                        <?php endif; ?>

                                        <form
                                            method="POST"
                                            class="action-form"
                                            onsubmit="return confirm('Are you sure you want to permanently delete this user?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input type="hidden" name="action" value="delete">

                                            <input
                                                type="hidden"
                                                name="user_id"
                                                value="<?= (int)$user['user_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="branch"
                                                value="<?= htmlspecialchars($user['branch_name']) ?>"
                                            >

                                            <button type="submit" class="action-button delete-btn">
                                                Delete
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="empty-state">
                                    No registered users found.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

        <footer class="page-footer">
            Multi-Store Retail Sales Management System
        </footer>

    </main>

</div>

</body>
</html>
