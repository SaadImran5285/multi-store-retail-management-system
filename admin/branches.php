
<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

if (
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'super_admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branches = [];
$error = '';
$success = '';

$serverNames = [
    1 => 'Faisalabad',
    2 => 'Lahore',
    3 => 'Karachi'
];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ACTIVATE / DEACTIVATE BRANCH
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";

    } else {

        $branchId = (int)($_POST['branch_id'] ?? 0);
        $action = $_POST['action'] ?? '';

        if (
            !isset($serverNames[$branchId]) ||
            !in_array($action, ['activate', 'deactivate'], true)
        ) {
            $error = "Invalid branch or action selected.";

        } else {

            $connections = [];
            $transactionsStarted = [];

            try {

                foreach ($serverNames as $name) {
                    $connections[$name] = getConnection($name);
                }

                foreach ($connections as $name => $conn) {
                    $conn->begin_transaction();
                    $transactionsStarted[] = $name;
                }

                $newStatus = ($action === 'activate')
                    ? 'active'
                    : 'inactive';

                foreach ($connections as $name => $conn) {

                    $stmt = $conn->prepare(
                        "UPDATE branches
                         SET status = ?
                         WHERE branch_id = ?"
                    );

                    $stmt->bind_param("si", $newStatus, $branchId);
                    $stmt->execute();

                    if ($stmt->affected_rows === 0) {

                        $check = $conn->prepare(
                            "SELECT branch_id
                             FROM branches
                             WHERE branch_id = ?"
                        );

                        $check->bind_param("i", $branchId);
                        $check->execute();

                        $result = $check->get_result();

                        if ($result->num_rows === 0) {
                            throw new Exception(
                                "Branch missing from " . $name . " database."
                            );
                        }

                        $check->close();
                    }

                    $stmt->close();
                }

                foreach ($connections as $name => $conn) {
                    $conn->commit();
                }

                $success = "Branch status updated successfully across all three databases.";

            } catch (Throwable $e) {

                foreach ($transactionsStarted as $name) {
                    try {
                        $connections[$name]->rollback();
                    } catch (Throwable $rollbackError) {
                        // Continue cleanup
                    }
                }

                $error = "Unable to update all branch databases. Please check that all three servers are running.";

            } finally {

                foreach ($connections as $conn) {
                    $conn->close();
                }
            }
        }
    }
}

// FETCH BRANCHES FROM FAISALABAD DATABASE
try {

    $conn = getConnection('Faisalabad');

    $result = $conn->query(
        "SELECT branch_id, branch_name, city, status
         FROM branches
         ORDER BY branch_id"
    );

    while ($row = $result->fetch_assoc()) {

        $row['server_name'] =
            $serverNames[$row['branch_id']] ?? 'Unknown';

        $branches[] = $row;
    }

    $conn->close();

} catch (Throwable $e) {

    $error = $error ?: "Unable to load branch information.";
}

// SUMMARY COUNTS
$totalBranches = count($branches);
$activeBranches = 0;
$inactiveBranches = 0;

foreach ($branches as $branch) {
    if ($branch['status'] === 'active') {
        $activeBranches++;
    } else {
        $inactiveBranches++;
    }
}

$adminName = htmlspecialchars($_SESSION['full_name'] ?? 'Administrator');
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Branch Management | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .branch-table-wrapper {
            width: 100%;
            overflow-x: auto;
            border-radius: 9px;
        }

        .branch-table-wrapper table {
            min-width: 750px;
        }

        .branch-status {
            display: inline-block;
            padding: 5px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
        }

        .branch-status.active {
            color: #168653;
            background: #e8f5ee;
        }

        .branch-status.inactive {
            color: #d64545;
            background: #fff0f0;
        }

        .branch-action-form {
            display: inline-block;
            margin: 0;
        }

        .branch-action-button {
            min-width: 95px;
            padding: 8px 12px;
            font-size: 12px;
        }

        .branch-action-button.activate {
            background: #168653;
            border-color: #168653;
        }

        .branch-action-button.activate:hover {
            background: #116b42;
        }

        .branch-action-button.deactivate {
            background: #bd8421;
            border-color: #bd8421;
        }

        .branch-action-button.deactivate:hover {
            background: #996a18;
        }

        .branch-info {
            padding: 17px 20px;
            margin-top: 25px;
            background: #edf4ff;
            border: 1px solid #d6e5fa;
            border-radius: 9px;
            color: #29466b;
            font-size: 13px;
        }

        .branch-info strong {
            color: #172b4d;
        }

        .back-link {
            display: inline-block;
            margin-top: 22px;
            padding: 10px 17px;
            background: #172b4d;
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
        }

        .back-link:hover {
            background: #29466b;
            color: white;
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

        <a href="dashboard.php">
            <span>▦</span> Dashboard
        </a>

        <p style="color:#aebed3; font-size:11px; padding:12px 12px 5px;">
            MANAGEMENT
        </p>

        <a href="branches.php" class="active">
            <span>▣</span> Branch Management
        </a>

        <!-- FIXED USER MANAGEMENT LINK -->
        <a href="users.php">
            <span>♙</span> User Management
        </a>

        <a href="products.php">
            <span>▤</span> Product Management
        </a>

        <a href="categories.php">
            <span>▧</span> Category Management
        </a>

        <a href="inventory.php">
            <span>▣</span> Inventory Management
        </a>

        <a href="customers.php">
            <span>♧</span> Customer Management
        </a>

        <p style="color:#aebed3; font-size:11px; padding:12px 12px 5px;">
            SALES & REPORTS
        </p>

        <a href="sales_history.php">
            <span>▤</span> Sales History
        </a>

        <a href="reports.php">
            <span>▥</span> Combined Reports
        </a>

        <a href="low_stock.php">
            <span>⚑</span> Low Stock Alerts
        </a>

        <div style="margin-top:35px; border-top:1px solid rgba(255,255,255,0.15); padding-top:15px;">
            <a href="../auth/logout.php">
                <span>⇥</span> Logout
            </a>
        </div>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main-content">

        <!-- PAGE HEADER -->

        <div class="page-header">

            <div>
                <h1>Branch Management</h1>

                <p class="page-subtitle">
                    Manage and monitor all registered retail branches.
                </p>
            </div>

            <div style="
                background:white;
                padding:10px 16px;
                border:1px solid #e4e9f0;
                border-radius:8px;
            ">
                <strong style="color:#172b4d;">
                    <?php echo $adminName; ?>
                </strong>

                <div style="font-size:12px; color:#778397;">
                    Super Administrator
                </div>
            </div>

        </div>


        <!-- ALERTS -->

        <?php if ($success): ?>

            <div class="success">
                <?php echo htmlspecialchars($success); ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>


        <!-- SUMMARY CARDS -->

        <h2 style="margin-top:0;">
            Branch Overview
        </h2>

        <div class="stats-grid">

            <div class="stat-card">
                <h3>Total Branches</h3>

                <div class="stat-value">
                    <?php echo $totalBranches; ?>
                </div>

                <p style="font-size:12px; margin:5px 0 0;">
                    Registered locations
                </p>
            </div>

            <div class="stat-card">
                <h3>Active Branches</h3>

                <div class="stat-value" style="color:#168653;">
                    <?php echo $activeBranches; ?>
                </div>

                <p style="font-size:12px; margin:5px 0 0;">
                    Currently marked active
                </p>
            </div>

            <div class="stat-card">
                <h3>Inactive Branches</h3>

                <div class="stat-value" style="color:#d64545;">
                    <?php echo $inactiveBranches; ?>
                </div>

                <p style="font-size:12px; margin:5px 0 0;">
                    Currently marked inactive
                </p>
            </div>

        </div>


        <!-- BRANCH TABLE -->

        <div style="
            display:flex;
            justify-content:space-between;
            align-items:center;
            flex-wrap:wrap;
            gap:10px;
            margin-top:32px;
        ">

            <div>
                <h2 style="margin:0; padding:0; border:none;">
                    Registered Branches
                </h2>

                <p style="font-size:13px; margin:5px 0 0;">
                    View branch details and manage branch status.
                </p>
            </div>

            <span style="
                background:#eaf0f8;
                color:#29466b;
                padding:7px 12px;
                border-radius:20px;
                font-size:12px;
                font-weight:650;
            ">
                <?php echo $totalBranches; ?> Branches
            </span>

        </div>


        <div class="branch-table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Branch ID</th>
                        <th>Branch Name</th>
                        <th>City</th>
                        <th>Database Server</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($branches)): ?>

                    <?php foreach ($branches as $branch): ?>

                        <tr>

                            <td>
                                #<?php echo (int)$branch['branch_id']; ?>
                            </td>

                            <td>
                                <strong>
                                    <?php echo htmlspecialchars($branch['branch_name']); ?>
                                </strong>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($branch['city']); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($branch['server_name']); ?>
                            </td>

                            <td>

                                <span class="branch-status <?php echo $branch['status'] === 'active' ? 'active' : 'inactive'; ?>">
                                    <?php echo htmlspecialchars(ucfirst($branch['status'])); ?>
                                </span>

                            </td>

                            <td>

                                <form
                                    method="POST"
                                    class="branch-action-form"
                                    onsubmit="return confirm('Are you sure you want to change this branch status?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="branch_id"
                                        value="<?php echo (int)$branch['branch_id']; ?>"
                                    >

                                    <?php if ($branch['status'] === 'active'): ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="deactivate"
                                        >

                                        <button
                                            type="submit"
                                            class="branch-action-button deactivate"
                                        >
                                            Deactivate
                                        </button>

                                    <?php else: ?>

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="activate"
                                        >

                                        <button
                                            type="submit"
                                            class="branch-action-button activate"
                                        >
                                            Activate
                                        </button>

                                    <?php endif; ?>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" style="text-align:center; padding:25px;">
                            No branches found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>


        <!-- INFORMATION -->

        <div class="branch-info">
            <strong>System Information:</strong>
            Branch status updates are applied to all three branch databases.
            Branch records are retained to protect existing users, inventory
            and sales history.
        </div>


        <a href="dashboard.php" class="back-link">
            ← Back to Dashboard
        </a>


        <hr>

        <p style="text-align:center; font-size:12px; margin-bottom:0;">
            Multi-Store Retail Sales Management System | Branch Management
        </p>

    </main>

</div>

</body>
</html>
