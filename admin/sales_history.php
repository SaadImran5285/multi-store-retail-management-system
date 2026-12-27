
<?php
session_start();

require_once "../config/connection.php";

// Authentication
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    !in_array($_SESSION['role'], ['super_admin', 'branch_manager', 'cashier'], true)
) {
    header("Location: ../auth/login.php");
    exit;
}

$role = $_SESSION['role'];

$allBranches = [
    'Faisalabad' => 1,
    'Lahore' => 2,
    'Karachi' => 3
];

$selectedBranch = 'All';
$sales = [];
$error = '';
$failedBranches = [];

if ($role === 'super_admin') {

    $selectedBranch = $_GET['branch'] ?? 'All';

    if ($selectedBranch !== 'All' && !isset($allBranches[$selectedBranch])) {
        $selectedBranch = 'All';
    }

    $branchesToCheck = $selectedBranch === 'All'
        ? $allBranches
        : [$selectedBranch => $allBranches[$selectedBranch]];

} else {

    $branch = $_SESSION['branch'] ?? '';
    $branchId = (int) ($_SESSION['branch_id'] ?? 0);

    if (!isset($allBranches[$branch]) || $branchId !== $allBranches[$branch]) {
        http_response_code(403);
        exit("Invalid branch access.");
    }

    $branchesToCheck = [
        $branch => $branchId
    ];
}

// Fetch Sales
foreach ($branchesToCheck as $branchName => $branchId) {

    $conn = null;
    $stmt = null;

    try {

        $conn = getConnection($branchName);

        $stmt = $conn->prepare("
            SELECT
                s.sale_id,
                s.transaction_uuid,
                s.total_amount,
                s.sale_date,
                s.sync_status,
                u.full_name,
                c.customer_name
            FROM sales s
            INNER JOIN users u ON s.user_id = u.user_id
            LEFT JOIN customers c ON s.customer_id = c.customer_id
            WHERE s.branch_id = ?
            ORDER BY s.sale_id DESC
        ");

        $stmt->bind_param("i", $branchId);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $row['branch_name'] = $branchName;
            $sales[] = $row;
        }

    } catch (Throwable $e) {

        $failedBranches[] = $branchName;

    } finally {

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

// Sort sales by date
usort($sales, function ($a, $b) {
    return strtotime($b['sale_date']) <=> strtotime($a['sale_date']);
});

// Summary
$totalSales = count($sales);
$totalRevenue = array_sum(array_column($sales, 'total_amount'));

$pendingSales = 0;
$syncedSales = 0;

foreach ($sales as $sale) {
    $status = strtolower($sale['sync_status'] ?? '');

    if ($status === 'pending') {
        $pendingSales++;
    } elseif ($status === 'synced') {
        $syncedSales++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales History | Retail Management System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .app-layout {
            display: flex;
            min-height: 100vh;
            background: #f5f7fb;
        }

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 30px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header h1 {
            color: #172b4d;
            margin-bottom: 5px;
            font-size: 27px;
        }

        .page-subtitle {
            color: #718096;
            font-size: 14px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin: 25px 0;
        }

        .summary-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(25, 42, 70, 0.04);
        }

        .summary-card p {
            color: #718096;
            font-size: 13px;
            margin: 0 0 12px;
        }

        .summary-card h2 {
            color: #172b4d;
            font-size: 24px;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .filter-card,
        .table-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 22px;
            box-shadow: 0 3px 12px rgba(25, 42, 70, 0.03);
        }

        .filter-card form {
            max-width: 350px;
        }

        .filter-card label {
            display: block;
            margin-bottom: 9px;
            font-weight: 600;
            color: #334155;
            font-size: 13px;
        }

        .filter-card select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #dce3ed;
            border-radius: 7px;
            background: #fff;
            color: #334155;
        }

        .table-card h2 {
            color: #172b4d;
            font-size: 19px;
            margin-bottom: 7px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
            margin-top: 20px;
        }

        .table-wrapper table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
        }

        .table-wrapper th,
        .table-wrapper td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #edf0f5;
            font-size: 13px;
        }

        .table-wrapper th {
            color: #52627a;
            background: #f7f9fc;
            font-weight: 600;
            white-space: nowrap;
        }

        .table-wrapper td {
            color: #334155;
        }

        .table-wrapper tr:hover td {
            background: #fafbfe;
        }

        .table-wrapper tr:last-child td {
            border-bottom: none;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: capitalize;
            white-space: nowrap;
        }

        .status-pending {
            background: #fff4dc;
            color: #9a6700;
        }

        .status-synced {
            background: #e5f7ed;
            color: #187443;
        }

        .status-failed {
            background: #fde8e8;
            color: #b42318;
        }

        .status-default {
            background: #edf1f7;
            color: #52627a;
        }

        .branch-label {
            display: inline-block;
            background: #edf3fb;
            color: #29466b;
            padding: 5px 9px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .invoice-id {
            font-weight: 700;
            color: #3975c6;
        }

        .amount-text {
            font-weight: 700;
            color: #187443;
            white-space: nowrap;
        }

        .empty-state {
            text-align: center !important;
            padding: 40px !important;
            color: #718096 !important;
        }

        .back-link {
            display: inline-block;
            margin-top: 10px;
            color: #3975c6;
            font-weight: 600;
            text-decoration: none;
        }

        .back-link:hover {
            text-decoration: underline;
        }

        .alert.error {
            background: #fff0f0;
            border: 1px solid #f5cccc;
            color: #a12626;
            padding: 13px 16px;
            border-radius: 8px;
            margin-bottom: 12px;
            font-size: 13px;
        }

        @media (max-width: 1100px) {
            .summary-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .main-content {
                padding: 18px;
            }

            .summary-grid {
                grid-template-columns: 1fr;
            }

            .filter-card,
            .table-card {
                padding: 16px;
            }
        }

    </style>
</head>

<body>

<div class="app-layout">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-header">
            <h2>MULTI-STORE</h2>
            <span>Retail Management</span>
        </div>

        <div class="sidebar-menu">

            <p class="menu-heading">MAIN MENU</p>

            <a href="/multi-store-retail/admin/dashboard.php">
                Dashboard
            </a>

            <?php if ($role === 'super_admin'): ?>

                <p class="menu-heading">MANAGEMENT</p>

                <a href="/multi-store-retail/admin/branches.php">
                    Branch Management
                </a>

                <a href="/multi-store-retail/admin/users.php">
                    User Management
                </a>

                <a href="/multi-store-retail/admin/products.php">
                    Product Management
                </a>

                <a href="/multi-store-retail/admin/categories.php">
                    Category Management
                </a>

                <a href="/multi-store-retail/admin/inventory.php">
                    Inventory Management
                </a>

                <a href="/multi-store-retail/admin/customers.php">
                    Customer Management
                </a>

            <?php endif; ?>

            <p class="menu-heading">SALES & REPORTS</p>

            <a href="/multi-store-retail/admin/salehistory.php" class="active">
                Sales History
            </a>

            <?php if ($role === 'super_admin'): ?>

                <a href="/multi-store-retail/admin/reports.php">
                    Reports & Analytics
                </a>

                <a href="/multi-store-retail/admin/low_stock.php">
                    Low Stock Alerts
                </a>

            <?php endif; ?>

            <p class="menu-heading">ACCOUNT</p>

            <a href="/multi-store-retail/auth/logout.php">
                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="page-header">

            <div>
                <h1>Sales History</h1>

                <p class="page-subtitle">
                    View and monitor sales transactions across your retail network.
                </p>
            </div>

        </div>


        <!-- BRANCH FILTER -->

        <?php if ($role === 'super_admin'): ?>

            <div class="filter-card">

                <form method="GET">

                    <label for="branch">Filter Sales by Branch</label>

                    <select name="branch" id="branch" onchange="this.form.submit()">

                        <option value="All"
                            <?= $selectedBranch === 'All' ? 'selected' : '' ?>>
                            All Branches
                        </option>

                        <?php foreach ($allBranches as $name => $id): ?>

                            <option
                                value="<?= htmlspecialchars($name) ?>"
                                <?= $selectedBranch === $name ? 'selected' : '' ?>>

                                <?= htmlspecialchars($name) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </form>

            </div>

        <?php else: ?>

            <div class="filter-card">

                <strong>Current Branch:</strong>

                <span class="branch-label">
                    <?= htmlspecialchars($_SESSION['branch']) ?>
                </span>

            </div>

        <?php endif; ?>


        <!-- DATABASE WARNINGS -->

        <?php foreach ($failedBranches as $failedBranch): ?>

            <div class="alert error">

                <?= htmlspecialchars($failedBranch) ?> database is currently unavailable.
                Other available branch records are displayed.

            </div>

        <?php endforeach; ?>


        <!-- STATISTICS -->

        <div class="summary-grid">

            <div class="summary-card">

                <p>Total Transactions</p>

                <h2><?= number_format($totalSales) ?></h2>

            </div>

            <div class="summary-card">

                <p>Total Sales Revenue</p>

                <h2>
                    Rs. <?= number_format((float)$totalRevenue, 2) ?>
                </h2>

            </div>

            <div class="summary-card">

                <p>Synced Transactions</p>

                <h2><?= number_format($syncedSales) ?></h2>

            </div>

            <div class="summary-card">

                <p>Pending Transactions</p>

                <h2><?= number_format($pendingSales) ?></h2>

            </div>

        </div>


        <!-- SALES TABLE -->

        <div class="table-card">

            <h2>

                <?= $role === 'super_admin'
                    ? ($selectedBranch === 'All'
                        ? 'All Branches Sales'
                        : htmlspecialchars($selectedBranch) . ' Sales')
                    : 'Branch Sales History' ?>

            </h2>

            <p class="page-subtitle">
                Complete record of sales transactions.
            </p>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>Invoice ID</th>

                            <?php if ($role === 'super_admin'): ?>
                                <th>Branch</th>
                            <?php endif; ?>

                            <th>Transaction ID</th>
                            <th>Customer</th>
                            <th>Sold By</th>
                            <th>Total Amount</th>
                            <th>Date</th>
                            <th>Sync Status</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if (!empty($sales)): ?>

                        <?php foreach ($sales as $sale): ?>

                            <?php

                                $status = strtolower($sale['sync_status'] ?? '');

                                if ($status === 'pending') {
                                    $statusClass = 'status-pending';
                                } elseif ($status === 'synced') {
                                    $statusClass = 'status-synced';
                                } elseif ($status === 'failed') {
                                    $statusClass = 'status-failed';
                                } else {
                                    $statusClass = 'status-default';
                                }

                            ?>

                            <tr>

                                <td class="invoice-id">
                                    #<?= (int)$sale['sale_id'] ?>
                                </td>


                                <?php if ($role === 'super_admin'): ?>

                                    <td>

                                        <span class="branch-label">
                                            <?= htmlspecialchars($sale['branch_name']) ?>
                                        </span>

                                    </td>

                                <?php endif; ?>


                                <td>
                                    <?= htmlspecialchars($sale['transaction_uuid'] ?? '') ?>
                                </td>


                                <td>
                                    <?= htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer') ?>
                                </td>


                                <td>
                                    <?= htmlspecialchars($sale['full_name'] ?? 'Unknown') ?>
                                </td>


                                <td class="amount-text">

                                    Rs. <?= number_format((float)$sale['total_amount'], 2) ?>

                                </td>


                                <td>
                                    <?= htmlspecialchars($sale['sale_date']) ?>
                                </td>


                                <td>

                                    <span class="status-badge <?= $statusClass ?>">

                                        <?= htmlspecialchars(ucfirst($status ?: 'Unknown')) ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>

                            <td colspan="<?= $role === 'super_admin' ? 8 : 7 ?>"
                                class="empty-state">

                                No sales records found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <!-- BACK LINK -->

        <?php if ($role === 'super_admin'): ?>

            <a href="dashboard.php" class="back-link">
                &larr; Back to Admin Dashboard
            </a>

        <?php else: ?>

            <a href="../branch/dashboard.php" class="back-link">
                &larr; Back to Branch Dashboard
            </a>

        <?php endif; ?>

    </main>

</div>

</body>
</html>
