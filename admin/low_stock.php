
<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

if (
    !isset($_SESSION['role']) ||
    !in_array($_SESSION['role'], ['super_admin', 'branch_manager'], true)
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

$lowStockItems = [];
$errors = [];
$threshold = 20;

if ($role === 'super_admin') {

    $branchesToCheck = $allBranches;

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

// Fetch Low Stock Items
foreach ($branchesToCheck as $branchName => $branchId) {

    $conn = null;
    $stmt = null;

    try {

        $conn = getConnection($branchName);

        $stmt = $conn->prepare("
            SELECT
                p.product_id,
                p.product_name,
                p.price,
                i.quantity,
                c.category_name
            FROM inventory i
            INNER JOIN products p
                ON i.product_id = p.product_id
            LEFT JOIN categories c
                ON p.category_id = c.category_id
            WHERE i.branch_id = ?
              AND i.quantity <= ?
              AND p.status = 'active'
            ORDER BY i.quantity ASC
        ");

        $stmt->bind_param("ii", $branchId, $threshold);
        $stmt->execute();

        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $row['branch'] = $branchName;
            $lowStockItems[] = $row;
        }

    } catch (Throwable $e) {

        $errors[] = $branchName . " database is currently unavailable.";

    } finally {

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

// Statistics
$totalAlerts = count($lowStockItems);
$criticalAlerts = 0;

foreach ($lowStockItems as $item) {
    if ((int) $item['quantity'] === 0) {
        $criticalAlerts++;
    }
}

$normalLowStock = $totalAlerts - $criticalAlerts;

$pageTitle = ($role === 'super_admin')
    ? 'Super Admin'
    : 'Branch Manager';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Low Stock Alerts | Retail Management System</title>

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
            font-size: 27px;
            margin-bottom: 6px;
        }

        .page-subtitle {
            color: #718096;
            font-size: 14px;
        }

        .role-label {
            background: #edf3fb;
            color: #29466b;
            padding: 8px 13px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
        }

        .threshold-note {
            padding: 15px 18px;
            background: #f0f5fc;
            border-left: 4px solid #3975c6;
            border-radius: 6px;
            color: #42526e;
            font-size: 13px;
            margin-bottom: 24px;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 28px;
        }

        .summary-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 23px;
            box-shadow: 0 3px 12px rgba(25, 42, 70, 0.04);
        }

        .summary-card p {
            color: #718096;
            font-size: 13px;
            margin: 0 0 12px;
        }

        .summary-card h2 {
            color: #172b4d;
            font-size: 28px;
            margin: 0;
        }

        .summary-card.critical h2 {
            color: #dc2626;
        }

        .summary-card.warning h2 {
            color: #d97706;
        }

        .content-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(25, 42, 70, 0.03);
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
            color: #172b4d;
            font-size: 19px;
            margin-bottom: 6px;
        }

        .record-count {
            background: #edf3fb;
            color: #29466b;
            padding: 7px 11px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .table-wrapper table {
            width: 100%;
            min-width: 800px;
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

        .stock-status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .stock-status.out {
            background: #fee2e2;
            color: #b91c1c;
        }

        .stock-status.low {
            background: #fff3d6;
            color: #a16207;
        }

        .quantity-value {
            font-weight: 700;
            color: #172b4d;
        }

        .branch-label {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 7px;
            background: #eaf0f8;
            color: #29466b;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .empty-state {
            text-align: center !important;
            padding: 40px !important;
            color: #718096 !important;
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

        .back-link {
            display: inline-block;
            margin-top: 22px;
            color: #3975c6;
            font-weight: 600;
            text-decoration: none;
        }

        .back-link:hover {
            text-decoration: underline;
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

            .content-card {
                padding: 15px;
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

            <a href="/multi-store-retail/admin/salehistory.php">
                Sales History
            </a>

            <?php if ($role === 'super_admin'): ?>

                <a href="/multi-store-retail/admin/report.php">
                    Reports & Analytics
                </a>

            <?php endif; ?>

            <a href="/multi-store-retail/admin/low stock.php" class="active">
                Low Stock Alerts
            </a>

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

                <h1>Low Stock Alerts</h1>

                <p class="page-subtitle">
                    Monitor products that require stock replenishment.
                </p>

            </div>

            <span class="role-label">
                <?= htmlspecialchars($pageTitle) ?>
            </span>

        </div>


        <div class="threshold-note">

            <strong>Stock Alert Threshold:</strong>

            Products with available quantity of
            <?= $threshold ?> or less are displayed here.

        </div>


        <!-- DATABASE WARNINGS -->

        <?php foreach ($errors as $error): ?>

            <div class="alert error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endforeach; ?>


        <!-- STATISTICS -->

        <div class="summary-grid">

            <div class="summary-card">

                <p>Total Low Stock Products</p>

                <h2>
                    <?= number_format($totalAlerts) ?>
                </h2>

            </div>


            <div class="summary-card critical">

                <p>Out of Stock</p>

                <h2>
                    <?= number_format($criticalAlerts) ?>
                </h2>

            </div>


            <div class="summary-card warning">

                <p>Low Stock</p>

                <h2>
                    <?= number_format($normalLowStock) ?>
                </h2>

            </div>

        </div>


        <!-- STOCK DETAILS -->

        <div class="content-card">

            <div class="section-heading">

                <div>

                    <h2>Stock Alert Details</h2>

                    <p class="page-subtitle">

                        <?php if ($role === 'super_admin'): ?>

                            Stock alerts across all three retail branches.

                        <?php else: ?>

                            Stock alerts for
                            <?= htmlspecialchars($_SESSION['branch']) ?> branch.

                        <?php endif; ?>

                    </p>

                </div>

                <span class="record-count">
                    <?= number_format($totalAlerts) ?> Records
                </span>

            </div>


            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>

                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Quantity</th>

                            <?php if ($role === 'super_admin'): ?>
                                <th>Branch</th>
                            <?php endif; ?>

                            <th>Status</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if ($totalAlerts > 0): ?>

                        <?php foreach ($lowStockItems as $item): ?>

                            <tr>

                                <td>
                                    <strong>
                                        #<?= (int) $item['product_id'] ?>
                                    </strong>
                                </td>


                                <td>
                                    <?= htmlspecialchars($item['product_name']) ?>
                                </td>


                                <td>
                                    <?= htmlspecialchars($item['category_name'] ?? 'N/A') ?>
                                </td>


                                <td>
                                    Rs. <?= number_format((float) $item['price'], 2) ?>
                                </td>


                                <td>
                                    <span class="quantity-value">
                                        <?= (int) $item['quantity'] ?>
                                    </span>
                                </td>


                                <?php if ($role === 'super_admin'): ?>

                                    <td>

                                        <span class="branch-label">
                                            <?= htmlspecialchars($item['branch']) ?>
                                        </span>

                                    </td>

                                <?php endif; ?>


                                <td>

                                    <?php if ((int) $item['quantity'] === 0): ?>

                                        <span class="stock-status out">
                                            Out of Stock
                                        </span>

                                    <?php else: ?>

                                        <span class="stock-status low">
                                            Low Stock
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>


                    <?php else: ?>

                        <tr>

                            <td
                                colspan="<?= $role === 'super_admin' ? 7 : 6 ?>"
                                class="empty-state">

                                No low stock products found.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>


        <a href="<?= $role === 'super_admin'
            ? '../admin/dashboard.php'
            : '../branch/dashboard.php' ?>"
            class="back-link">

            &larr; Back to Dashboard

        </a>

    </main>

</div>

</body>
</html>
