
<?php
session_start();

require_once "../config/connection.php";

// Access Control: Branch Manager and Cashier
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    !in_array($_SESSION['role'], ['branch_manager', 'cashier'], true)
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];
$branchId = (int)$_SESSION['branch_id'];
$role = $_SESSION['role'];

$conn = getConnection($branch);

// Fetch branch sales
$stmt = $conn->prepare("
    SELECT
        s.sale_id,
        s.total_amount,
        s.sale_date,
        s.sync_status,
        u.full_name,
        c.customer_name
    FROM sales s
    INNER JOIN users u
        ON s.user_id = u.user_id
    LEFT JOIN customers c
        ON s.customer_id = c.customer_id
    WHERE s.branch_id = ?
    ORDER BY s.sale_date DESC
");

$stmt->bind_param("i", $branchId);
$stmt->execute();

$result = $stmt->get_result();

$sales = [];
$totalSales = 0;
$totalRevenue = 0;
$pendingSync = 0;
$completedSync = 0;

while ($row = $result->fetch_assoc()) {

    $sales[] = $row;

    $totalSales++;
    $totalRevenue += (float)$row['total_amount'];

    $status = strtolower(trim($row['sync_status'] ?? ''));

    if ($status === 'pending') {
        $pendingSync++;
    } elseif ($status === 'synced' || $status === 'completed') {
        $completedSync++;
    }
}

$stmt->close();
$conn->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales History | Retail Management System</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f6fa;
            color: #26344a;
            font-family: Arial, Helvetica, sans-serif;
        }

        .app-layout {
            display: flex;
            min-height: 100vh;
        }

        /* SIDEBAR */

        .sidebar {
            width: 255px;
            min-width: 255px;
            background: #172b4d;
            color: #fff;
            padding: 24px 16px;
            display: flex;
            flex-direction: column;
        }

        .sidebar-brand {
            font-size: 20px;
            font-weight: 700;
            letter-spacing: 1px;
            padding: 0 12px 25px;
            border-bottom: 1px solid rgba(255,255,255,.13);
            margin-bottom: 22px;
        }

        .sidebar-brand small {
            display: block;
            color: #b9c8dc;
            font-size: 11px;
            font-weight: 400;
            letter-spacing: .3px;
            margin-top: 6px;
        }

        .menu-label {
            color: #9fb1c9;
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 1px;
            padding: 12px 12px 8px;
        }

        .sidebar a {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #dce5f1;
            text-decoration: none;
            padding: 12px;
            border-radius: 7px;
            font-size: 13px;
            margin-bottom: 4px;
            transition: .2s;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #29466b;
            color: #fff;
        }

        .menu-icon {
            width: 20px;
            text-align: center;
            font-size: 16px;
        }

        .sidebar-bottom {
            margin-top: auto;
            padding-top: 20px;
            border-top: 1px solid rgba(255,255,255,.13);
        }

        .sidebar .logout-link {
            color: #ffc5c5;
        }

        /* MAIN CONTENT */

        .main-content {
            flex: 1;
            min-width: 0;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-heading h1 {
            margin: 0;
            font-size: 25px;
            color: #172b4d;
        }

        .page-heading p {
            margin: 7px 0 0;
            font-size: 13px;
            color: #7b8798;
        }

        .user-info {
            background: #fff;
            border: 1px solid #e6eaf0;
            border-radius: 9px;
            padding: 10px 16px;
            min-width: 160px;
        }

        .user-info strong {
            display: block;
            font-size: 13px;
            color: #172b4d;
        }

        .user-info span {
            display: block;
            font-size: 11px;
            color: #8490a1;
            margin-top: 4px;
        }

        .branch-banner {
            background: linear-gradient(120deg, #172b4d, #31547e);
            border-radius: 11px;
            padding: 20px 24px;
            color: #fff;
            margin-bottom: 24px;
        }

        .branch-banner h2 {
            margin: 0 0 7px;
            color: #fff;
            font-size: 19px;
        }

        .branch-banner p {
            margin: 0;
            color: #dce6f3;
            font-size: 12px;
        }

        /* SUMMARY CARDS */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            padding: 19px;
            box-shadow: 0 2px 8px rgba(23,43,77,.03);
        }

        .stat-card h3 {
            margin: 0 0 12px;
            font-size: 11px;
            color: #8490a1;
            font-weight: 600;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #172b4d;
        }

        .stat-card p {
            color: #929cab;
            font-size: 11px;
            margin: 7px 0 0;
        }

        /* SECTION */

        .section-heading {
            margin: 0 0 7px;
            font-size: 19px;
            color: #172b4d;
        }

        .section-description {
            margin: 0 0 18px;
            font-size: 12px;
            color: #8792a2;
        }

        /* TABLE */

        .table-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(23,43,77,.03);
        }

        .table-header {
            padding: 20px 22px;
            border-bottom: 1px solid #edf0f4;
        }

        .table-header h2 {
            margin: 0;
            font-size: 17px;
            color: #172b4d;
        }

        .table-header p {
            margin: 6px 0 0;
            font-size: 11px;
            color: #8995a5;
        }

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
            background: #fff;
        }

        thead {
            background: #f7f9fc;
        }

        th {
            padding: 14px 13px;
            color: #68768b;
            font-size: 11px;
            font-weight: 700;
            text-align: left;
            white-space: nowrap;
            border-bottom: 1px solid #e9edf3;
        }

        td {
            padding: 14px 13px;
            font-size: 12px;
            color: #43516a;
            border-bottom: 1px solid #edf0f4;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #fafbfd;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .sale-id {
            color: #29466b;
            font-weight: 700;
        }

        .cashier-name {
            font-weight: 600;
            color: #172b4d;
        }

        .amount {
            font-weight: 700;
            color: #172b4d;
            white-space: nowrap;
        }

        .customer-label {
            color: #526078;
        }

        .sync-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        .sync-pending {
            background: #fff5df;
            color: #986b12;
        }

        .sync-completed {
            background: #e8f6ee;
            color: #287447;
        }

        .sync-failed {
            background: #ffebeb;
            color: #b33b3b;
        }

        .sync-other {
            background: #edf1f6;
            color: #58677c;
        }

        .invoice-link {
            display: inline-block;
            background: #eaf1ff;
            color: #315c9a;
            text-decoration: none;
            padding: 8px 11px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
            transition: .2s;
        }

        .invoice-link:hover {
            background: #315c9a;
            color: #fff;
        }

        .empty-state {
            text-align: center;
            padding: 35px 15px;
            color: #8995a5;
            font-size: 13px;
        }

        /* FOOTER */

        .footer {
            border-top: 1px solid #e5eaf0;
            margin-top: 30px;
            padding-top: 18px;
            text-align: center;
            color: #929cab;
            font-size: 11px;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 750px) {
            .app-layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                min-width: 0;
            }

            .sidebar-bottom {
                margin-top: 15px;
            }

            .main-content {
                padding: 18px;
            }
        }

        @media (max-width: 450px) {
            .stats-grid {
                grid-template-columns: 1fr;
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
            <small>Retail Management System</small>
        </div>

        <div class="menu-label">MAIN MENU</div>

        <a href="dashboard.php">
            <span class="menu-icon">▦</span>
            Dashboard
        </a>

        <?php if ($role === 'branch_manager'): ?>

            <div class="menu-label">BRANCH MANAGEMENT</div>

            <a href="product.php">
                <span class="menu-icon">▤</span>
                Product Management
            </a>

            <a href="categories.php">
                <span class="menu-icon">▧</span>
                Category Management
            </a>

            <a href="inventory.php">
                <span class="menu-icon">▣</span>
                Inventory Management
            </a>

            <a href="customers.php">
                <span class="menu-icon">♧</span>
                Customer Management
            </a>

            <div class="menu-label">SALES & REPORTS</div>

        <?php else: ?>

            <div class="menu-label">SALES</div>

        <?php endif; ?>

        <a href="new_sale.php">
            <span class="menu-icon">＋</span>
            New Sale
        </a>

        <a href="sales_history.php" class="active">
            <span class="menu-icon">▤</span>
            Sales History
        </a>

        <?php if ($role === 'branch_manager'): ?>

            <a href="reports.php">
                <span class="menu-icon">▥</span>
                Branch Reports
            </a>

        <?php endif; ?>

        <div class="sidebar-bottom">

            <a href="../auth/logout.php" class="logout-link">
                <span class="menu-icon">⇥</span>
                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main-content">

        <!-- HEADER -->

        <header class="topbar">

            <div class="page-heading">
                <h1>Sales History</h1>
                <p>View all sales transactions recorded in your branch.</p>
            </div>

            <div class="user-info">

                <strong>
                    <?= htmlspecialchars(
                        $_SESSION['full_name'] ?? ucfirst(str_replace('_', ' ', $role)),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </strong>

                <span>
                    <?= htmlspecialchars(
                        ucwords(str_replace('_', ' ', $role)),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </span>

            </div>

        </header>


        <!-- BRANCH INFORMATION -->

        <section class="branch-banner">

            <h2>Branch Sales Overview</h2>

            <p>
                Current Branch:
                <strong>
                    <?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?>
                </strong>

                &nbsp; | &nbsp;

                Sales records are limited to this branch.
            </p>

        </section>


        <!-- SUMMARY CARDS -->

        <div class="stats-grid">

            <div class="stat-card">
                <h3>TOTAL TRANSACTIONS</h3>

                <div class="stat-value">
                    <?= number_format($totalSales) ?>
                </div>

                <p>Total recorded sales</p>
            </div>

            <div class="stat-card">
                <h3>TOTAL SALES REVENUE</h3>

                <div class="stat-value">
                    Rs. <?= number_format($totalRevenue, 2) ?>
                </div>

                <p>Combined transaction amount</p>
            </div>

            <div class="stat-card">
                <h3>PENDING SYNCHRONIZATION</h3>

                <div class="stat-value">
                    <?= number_format($pendingSync) ?>
                </div>

                <p>Transactions awaiting synchronization</p>
            </div>

            <div class="stat-card">
                <h3>COMPLETED SYNCHRONIZATION</h3>

                <div class="stat-value">
                    <?= number_format($completedSync) ?>
                </div>

                <p>Transactions marked as synced or completed</p>
            </div>

        </div>


        <!-- SALES TABLE -->

        <h2 class="section-heading">Sales Transactions</h2>

        <p class="section-description">
            Review transaction details and open the related invoice.
        </p>

        <section class="table-card">

            <div class="table-header">

                <h2>Branch Sales Records</h2>

                <p>
                    Total Records: <?= number_format($totalSales) ?>
                </p>

            </div>

            <div class="table-responsive">

                <table>

                    <thead>

                        <tr>
                            <th>Sale ID</th>
                            <th>Cashier</th>
                            <th>Customer</th>
                            <th>Total Amount</th>
                            <th>Date</th>
                            <th>Sync Status</th>
                            <th>Invoice</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($totalSales > 0): ?>

                            <?php foreach ($sales as $row): ?>

                                <?php
                                $syncStatus = $row['sync_status'] ?? 'Unknown';
                                $normalizedStatus = strtolower(trim($syncStatus));

                                if ($normalizedStatus === 'pending') {
                                    $syncClass = 'sync-pending';
                                } elseif (
                                    $normalizedStatus === 'synced' ||
                                    $normalizedStatus === 'completed'
                                ) {
                                    $syncClass = 'sync-completed';
                                } elseif (
                                    $normalizedStatus === 'failed' ||
                                    $normalizedStatus === 'error'
                                ) {
                                    $syncClass = 'sync-failed';
                                } else {
                                    $syncClass = 'sync-other';
                                }
                                ?>

                                <tr>

                                    <td>
                                        <span class="sale-id">
                                            #<?= (int)$row['sale_id'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="cashier-name">
                                            <?= htmlspecialchars(
                                                $row['full_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="customer-label">
                                            <?= htmlspecialchars(
                                                $row['customer_name'] ?? 'Walk-in Customer',
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="amount">
                                            Rs. <?= number_format(
                                                (float)$row['total_amount'],
                                                2
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars(
                                            $row['sale_date'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>
                                    </td>

                                    <td>
                                        <span class="sync-badge <?= $syncClass ?>">
                                            <?= htmlspecialchars(
                                                $syncStatus,
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <a
                                            class="invoice-link"
                                            href="invoice.php?sale_id=<?= (int)$row['sale_id'] ?>"
                                        >
                                            View Invoice
                                        </a>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="empty-state">
                                    No sales records found in this branch.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <!-- FOOTER -->

        <footer class="footer">
            Multi-Store Retail Sales Management System
            | <?= htmlspecialchars(
                ucwords(str_replace('_', ' ', $role)),
                ENT_QUOTES,
                'UTF-8'
            ) ?> Panel
        </footer>

    </main>

</div>

</body>
</html>
