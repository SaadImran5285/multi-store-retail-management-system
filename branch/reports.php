
<?php
session_start();

require_once "../config/connection.php";

if (
    !isset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['branch']) ||
    $_SESSION['role'] !== 'branch_manager'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];
$fullName = $_SESSION['full_name'] ?? 'Branch Manager';

$conn = getConnection($branch);

// Overall Performance
$summary = $conn->query("
    SELECT
        COUNT(*) AS total_sales,
        COALESCE(SUM(total_amount), 0) AS total_revenue
    FROM sales
")->fetch_assoc();

// Today's Performance
$today = $conn->query("
    SELECT
        COUNT(*) AS today_sales,
        COALESCE(SUM(total_amount), 0) AS today_revenue
    FROM sales
    WHERE DATE(sale_date) = CURDATE()
")->fetch_assoc();

// Monthly Performance
$month = $conn->query("
    SELECT
        COUNT(*) AS month_sales,
        COALESCE(SUM(total_amount), 0) AS month_revenue
    FROM sales
    WHERE YEAR(sale_date) = YEAR(CURDATE())
    AND MONTH(sale_date) = MONTH(CURDATE())
")->fetch_assoc();

// Recent Sales
$recentSales = $conn->query("
    SELECT
        s.sale_id,
        s.total_amount,
        s.sale_date,
        u.full_name
    FROM sales s
    INNER JOIN users u
        ON s.user_id = u.user_id
    ORDER BY s.sale_date DESC
    LIMIT 10
");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Branch Reports | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f6fa;
            font-family: Arial, sans-serif;
            color: #1e293b;
        }

        /* Main Layout */
        .layout {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: 245px;
            min-width: 245px;
            background: #172b4d;
            color: #ffffff;
            padding: 25px 16px;
            flex-shrink: 0;
        }

        .brand {
            font-size: 21px;
            font-weight: bold;
            color: #ffffff;
            padding: 0 12px 25px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.15);
            margin-bottom: 22px;
        }

        .sidebar p {
            color: #aebed3;
            font-size: 12px;
            text-transform: uppercase;
            font-weight: 600;
            letter-spacing: 0.5px;
            padding: 0 12px;
            margin-bottom: 10px;
        }

        .sidebar a {
            display: block;
            color: #bdcbe0;
            text-decoration: none;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 5px;
            font-size: 14px;
            transition: background 0.2s ease, color 0.2s ease;
        }

        .sidebar a:hover {
            background: #29466b;
            color: #ffffff;
        }

        .sidebar a.active {
            background: #29466b;
            color: #ffffff;
            font-weight: 600;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            min-width: 0;
            padding: 28px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .topbar h1 {
            margin: 0 0 7px;
            font-size: 25px;
            color: #1e293b;
        }

        .muted {
            color: #64748b;
            font-size: 14px;
        }

        .user-info {
            color: #475569;
            font-size: 14px;
        }

        /* Branch Banner */
        .branch-banner {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #4f46e5;
            border-radius: 10px;
            padding: 17px 20px;
            margin-bottom: 25px;
        }

        .branch-banner strong {
            color: #312e81;
        }

        /* Section Headings */
        .section-heading {
            font-size: 19px;
            margin: 28px 0 15px;
            color: #172554;
        }

        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .stat-card {
            background: #ffffff;
            padding: 22px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            min-width: 0;
        }

        .stat-card span {
            color: #64748b;
            font-size: 13px;
        }

        .stat-card h2 {
            margin: 12px 0 0;
            font-size: 25px;
            color: #172554;
            overflow-wrap: anywhere;
        }

        .stat-card .description {
            display: block;
            margin-top: 8px;
            color: #94a3b8;
            font-size: 12px;
        }

        /* Recent Sales Section */
        .report-section {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 22px;
            margin-top: 25px;
        }

        .report-section h2 {
            font-size: 19px;
            margin: 0 0 7px;
            color: #172554;
        }

        /* Table */
        .table-wrapper {
            width: 100%;
            overflow-x: auto;
            margin-top: 18px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }

        th,
        td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
            font-weight: 600;
        }

        td {
            color: #334155;
        }

        tr:hover td {
            background: #fafbff;
        }

        .empty-state {
            text-align: center;
            color: #64748b;
            padding: 25px;
        }

        .sale-id {
            font-weight: bold;
            color: #3730a3;
        }

        .amount {
            font-weight: bold;
            color: #166534;
        }

        /* Responsive Design */
        @media (max-width: 900px) {
            .sidebar {
                width: 210px;
                min-width: 210px;
            }

            .main-content {
                padding: 20px;
            }
        }

        @media (max-width: 650px) {
            .layout {
                flex-direction: column;
            }

            .sidebar {
                width: 100%;
                min-width: 100%;
            }

            .main-content {
                padding: 16px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

</head>

<body>

<div class="layout">

    <!-- Sidebar -->
    <aside class="sidebar">

        <div class="brand">
            Multi-Store Retail
        </div>

        <p>Branch Management</p>

        <a href="dashboard.php">Dashboard</a>

        <a href="product.php">Product Management</a>

        <a href="categories.php">Categories</a>

        <a href="inventory.php">Inventory</a>

        <a href="customers.php">Customers</a>

        <a href="new_sale.php">New Sale</a>

        <a href="sales_history.php">Sales History</a>

        <a href="reports.php" class="active">Reports</a>

    </aside>

    <!-- Main Content -->
    <main class="main-content">

        <div class="topbar">

            <div>
                <h1>Branch Sales Reports</h1>

                <div class="muted">
                    Monitor your branch sales and revenue performance.
                </div>
            </div>

            <div class="user-info">
                Welcome,
                <strong>
                    <?php echo htmlspecialchars($fullName); ?>
                </strong>
            </div>

        </div>

        <!-- Branch Information -->
        <div class="branch-banner">

            Current Branch:

            <strong>
                <?php echo htmlspecialchars($branch); ?>
            </strong>

        </div>

        <!-- Overall Performance -->
        <h2 class="section-heading">
            Overall Performance
        </h2>

        <div class="stats-grid">

            <div class="stat-card">

                <span>Total Transactions</span>

                <h2>
                    <?php echo number_format((int)$summary['total_sales']); ?>
                </h2>

                <span class="description">
                    All recorded sales
                </span>

            </div>

            <div class="stat-card">

                <span>Total Revenue</span>

                <h2>
                    Rs. <?php echo number_format((float)$summary['total_revenue'], 2); ?>
                </h2>

                <span class="description">
                    Total sales amount
                </span>

            </div>

        </div>

        <!-- Today's Performance -->
        <h2 class="section-heading">
            Today's Performance
        </h2>

        <div class="stats-grid">

            <div class="stat-card">

                <span>Today's Transactions</span>

                <h2>
                    <?php echo number_format((int)$today['today_sales']); ?>
                </h2>

                <span class="description">
                    Sales recorded today
                </span>

            </div>

            <div class="stat-card">

                <span>Today's Revenue</span>

                <h2>
                    Rs. <?php echo number_format((float)$today['today_revenue'], 2); ?>
                </h2>

                <span class="description">
                    Revenue generated today
                </span>

            </div>

        </div>

        <!-- Monthly Performance -->
        <h2 class="section-heading">
            This Month's Performance
        </h2>

        <div class="stats-grid">

            <div class="stat-card">

                <span>Monthly Transactions</span>

                <h2>
                    <?php echo number_format((int)$month['month_sales']); ?>
                </h2>

                <span class="description">
                    Sales recorded this month
                </span>

            </div>

            <div class="stat-card">

                <span>Monthly Revenue</span>

                <h2>
                    Rs. <?php echo number_format((float)$month['month_revenue'], 2); ?>
                </h2>

                <span class="description">
                    Revenue generated this month
                </span>

            </div>

        </div>

        <!-- Recent Sales -->
        <section class="report-section">

            <h2>Recent Sales</h2>

            <p class="muted">
                Latest 10 transactions recorded at this branch.
            </p>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Sale ID</th>
                            <th>Cashier / User</th>
                            <th>Total Amount</th>
                            <th>Date</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if ($recentSales && $recentSales->num_rows > 0): ?>

                            <?php while ($sale = $recentSales->fetch_assoc()): ?>

                                <tr>

                                    <td class="sale-id">
                                        #<?php echo (int)$sale['sale_id']; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($sale['full_name']); ?>
                                    </td>

                                    <td class="amount">
                                        Rs. <?php echo number_format((float)$sale['total_amount'], 2); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($sale['sale_date']); ?>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="4" class="empty-state">
                                    No sales records found for this branch.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>

<?php
$conn->close();
?>
