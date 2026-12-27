
<?php
session_start();

require_once "../config/connection.php";

// Super Admin Access
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'super_admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branches = [
    'Faisalabad',
    'Lahore',
    'Karachi'
];

$allSales = [];
$branchSummary = [];

$grandTotal = 0;
$grandTransactions = 0;

$errors = [];

foreach ($branches as $branch) {

    $conn = null;
    $stmt = null;

    try {

        $conn = getConnection($branch);

        // Branch-wise Sales Summary
        $summaryResult = $conn->query("
            SELECT
                COUNT(*) AS total_transactions,
                COALESCE(SUM(total_amount), 0) AS total_sales
            FROM sales
        ");

        if (!$summaryResult) {
            throw new Exception("Unable to fetch sales summary.");
        }

        $summary = $summaryResult->fetch_assoc();

        $branchSummary[$branch] = [
            'transactions' => (int)$summary['total_transactions'],
            'sales' => (float)$summary['total_sales']
        ];

        $grandTotal += (float)$summary['total_sales'];
        $grandTransactions += (int)$summary['total_transactions'];

        // Fetch Individual Sales
        $stmt = $conn->prepare("
            SELECT
                s.sale_id,
                s.total_amount,
                s.sale_date,
                s.sync_status,
                u.full_name,
                c.customer_name
            FROM sales s
            INNER JOIN users u ON s.user_id = u.user_id
            LEFT JOIN customers c ON s.customer_id = c.customer_id
            ORDER BY s.sale_date DESC
        ");

        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {

            $row['branch'] = $branch;
            $allSales[] = $row;

        }

    } catch (Throwable $e) {

        $errors[] = $branch . " database is currently unavailable.";

        // Do not show an incomplete summary for a failed branch.
        unset($branchSummary[$branch]);

    } finally {

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

// Recalculate totals from successfully loaded branches
$grandTotal = 0;
$grandTransactions = 0;

foreach ($branchSummary as $summary) {

    $grandTotal += $summary['sales'];
    $grandTransactions += $summary['transactions'];

}

// Sort all branch sales by date
usort($allSales, function ($a, $b) {

    return strtotime($b['sale_date']) <=> strtotime($a['sale_date']);

});

$availableBranches = count($branchSummary);
$totalBranches = count($branches);
$totalRecords = count($allSales);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Combined Reports | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .report-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .report-header h1 {
            margin-bottom: 6px;
        }

        .report-subtitle {
            color: #718096;
            font-size: 14px;
        }

        .admin-badge {
            background: #eaf1fb;
            color: #29466b;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .report-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 20px;
            margin: 25px 0;
        }

        .report-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 23px;
            box-shadow: 0 3px 12px rgba(25, 42, 70, 0.04);
        }

        .report-card .card-label {
            color: #718096;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .report-card h2 {
            color: #172b4d;
            font-size: 25px;
            margin: 0 0 8px;
        }

        .report-card small {
            color: #8a96a8;
            font-size: 12px;
        }

        .report-section {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 22px;
            margin-bottom: 25px;
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
        }

        .section-heading h2 {
            margin: 0 0 6px;
            color: #172b4d;
            font-size: 19px;
        }

        .section-heading p {
            margin: 0;
            color: #718096;
            font-size: 13px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .table-wrapper table {
            width: 100%;
            min-width: 700px;
            border-collapse: collapse;
        }

        .table-wrapper th,
        .table-wrapper td {
            padding: 14px 13px;
            text-align: left;
            border-bottom: 1px solid #edf0f5;
            font-size: 13px;
        }

        .table-wrapper th {
            background: #f7f9fc;
            color: #52627a;
            font-weight: 600;
            white-space: nowrap;
        }

        .table-wrapper td {
            color: #334155;
        }

        .table-wrapper tr:last-child td {
            border-bottom: none;
        }

        .branch-badge {
            display: inline-block;
            background: #edf3fb;
            color: #29466b;
            padding: 6px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            text-transform: capitalize;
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

        .record-count {
            background: #edf3fb;
            color: #29466b;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .empty-state {
            text-align: center !important;
            padding: 35px !important;
            color: #718096 !important;
        }

        .branch-progress {
            height: 7px;
            background: #edf0f5;
            border-radius: 10px;
            overflow: hidden;
            margin-top: 9px;
        }

        .branch-progress-fill {
            height: 100%;
            background: #3975c6;
            border-radius: 10px;
        }

        .page-footer {
            text-align: center;
            color: #8a96a8;
            font-size: 12px;
            padding: 20px 0;
        }

        @media (max-width: 600px) {

            .report-section {
                padding: 14px;
            }

            .report-card {
                padding: 18px;
            }

        }

    </style>

</head>

<body>

<div class="app-layout">

    <!-- Sidebar -->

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

    <a href="/multi-store-retail/admin/users.php" >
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

    <a href="/multi-store-retail/admin/reports.php" class="active">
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
    <!-- Main Content -->
    <main class="main-content">

        <!-- Page Header -->
        <div class="report-header">

            <div>
                <h1>Combined Sales Reports</h1>

                <p class="report-subtitle">
                    Monitor and compare sales performance across all retail branches.
                </p>
            </div>

            <span class="admin-badge">
                Super Admin
            </span>

        </div>

        <!-- Database Errors -->
        <?php foreach ($errors as $error): ?>

            <div class="alert error">
                <?= htmlspecialchars($error) ?>
                Other available branch reports are still displayed.
            </div>

        <?php endforeach; ?>

        <!-- Overall Performance -->
        <div class="report-cards">

            <div class="report-card">

                <p class="card-label">Total Sales Revenue</p>

                <h2>
                    Rs. <?= number_format($grandTotal, 2) ?>
                </h2>

                <small>Combined revenue from available branches</small>

            </div>

            <div class="report-card">

                <p class="card-label">Total Transactions</p>

                <h2>
                    <?= number_format($grandTransactions) ?>
                </h2>

                <small>Total recorded sales invoices</small>

            </div>

            <div class="report-card">

                <p class="card-label">Available Branches</p>

                <h2>
                    <?= $availableBranches ?> / <?= $totalBranches ?>
                </h2>

                <small>Successfully connected databases</small>

            </div>

        </div>

        <!-- Branch Summary -->
        <section class="report-section">

            <div class="section-heading">

                <div>
                    <h2>Branch-wise Sales Summary</h2>

                    <p>
                        Compare revenue and transactions across individual branches.
                    </p>
                </div>

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Branch</th>
                            <th>Total Transactions</th>
                            <th>Total Sales Revenue</th>
                            <th>Revenue Contribution</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($branchSummary)): ?>

                        <?php foreach ($branchSummary as $branch => $summary): ?>

                            <?php
                                $percentage = $grandTotal > 0
                                    ? ($summary['sales'] / $grandTotal) * 100
                                    : 0;
                            ?>

                            <tr>

                                <td>
                                    <span class="branch-badge">
                                        <?= htmlspecialchars($branch) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= number_format($summary['transactions']) ?>
                                </td>

                                <td>
                                    <strong>
                                        Rs. <?= number_format($summary['sales'], 2) ?>
                                    </strong>
                                </td>

                                <td>

                                    <strong>
                                        <?= number_format($percentage, 1) ?>%
                                    </strong>

                                    <div class="branch-progress">

                                        <div
                                            class="branch-progress-fill"
                                            style="width: <?= min(100, max(0, $percentage)) ?>%;">
                                        </div>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <tr>

                            <td><strong>Grand Total</strong></td>

                            <td>
                                <strong>
                                    <?= number_format($grandTransactions) ?>
                                </strong>
                            </td>

                            <td>
                                <strong>
                                    Rs. <?= number_format($grandTotal, 2) ?>
                                </strong>
                            </td>

                            <td><strong>100%</strong></td>

                        </tr>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="empty-state">
                                No branch data is currently available.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- All Transactions -->
        <section class="report-section">

            <div class="section-heading">

                <div>

                    <h2>All Branch Transactions</h2>

                    <p>
                        Combined sales records sorted by transaction date.
                    </p>

                </div>

                <span class="record-count">
                    <?= number_format($totalRecords) ?> Records
                </span>

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Invoice ID</th>
                            <th>Branch</th>
                            <th>Customer</th>
                            <th>Sold By</th>
                            <th>Amount</th>
                            <th>Date</th>
                            <th>Sync Status</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($allSales)): ?>

                        <?php foreach ($allSales as $sale): ?>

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

                                <td>
                                    <strong>
                                        #<?= (int)$sale['sale_id'] ?>
                                    </strong>
                                </td>

                                <td>
                                    <span class="branch-badge">
                                        <?= htmlspecialchars($sale['branch']) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer') ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($sale['full_name'] ?? 'Unknown') ?>
                                </td>

                                <td>
                                    <strong>
                                        Rs. <?= number_format((float)$sale['total_amount'], 2) ?>
                                    </strong>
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
                            <td colspan="7" class="empty-state">
                                No sales records are currently available.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="page-footer">
            Multi-Store Retail Sales Management System
        </footer>

    </main>

</div>

</body>
</html>
