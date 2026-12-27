
<?php
session_start();

require_once "../config/connection.php";

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'branch_manager'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];
$branchId = (int) $_SESSION['branch_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$conn = getConnection($branch);

$success = "";
$error = "";

// Handle inventory actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';

        $inventoryId = filter_var(
            $_POST['inventory_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if ($inventoryId === false || $inventoryId <= 0) {
            $error = "Invalid inventory record.";

        } elseif ($action === 'update') {

            $quantityInput = $_POST['quantity'] ?? '';

            if (
                filter_var($quantityInput, FILTER_VALIDATE_INT) === false ||
                (int)$quantityInput < 0
            ) {
                $error = "Please enter a valid quantity.";

            } else {

                $quantity = (int)$quantityInput;

                $stmt = $conn->prepare("
                    UPDATE inventory
                    SET quantity = ?
                    WHERE inventory_id = ?
                    AND branch_id = ?
                ");

                $stmt->bind_param(
                    "iii",
                    $quantity,
                    $inventoryId,
                    $branchId
                );

                if ($stmt->execute() && $stmt->affected_rows >= 0) {
                    $success = "Inventory updated successfully.";
                } else {
                    $error = "Unable to update inventory.";
                }

                $stmt->close();
            }

        } elseif ($action === 'delete') {

            $stmt = $conn->prepare("
                DELETE FROM inventory
                WHERE inventory_id = ?
                AND branch_id = ?
                AND quantity = 0
            ");

            $stmt->bind_param(
                "ii",
                $inventoryId,
                $branchId
            );

            if ($stmt->execute() && $stmt->affected_rows === 1) {
                $success = "Zero-stock inventory record deleted successfully.";
            } else {
                $error = "Record cannot be deleted. Only zero-stock records from your branch can be deleted.";
            }

            $stmt->close();

        } else {
            $error = "Invalid action.";
        }
    }
}

// Fetch branch inventory
$stmt = $conn->prepare("
    SELECT
        i.inventory_id,
        p.product_name,
        c.category_name,
        p.product_type,
        p.price,
        i.quantity
    FROM inventory i
    INNER JOIN products p
        ON i.product_id = p.product_id
    LEFT JOIN categories c
        ON p.category_id = c.category_id
    WHERE i.branch_id = ?
    ORDER BY p.product_name ASC
");

$stmt->bind_param("i", $branchId);
$stmt->execute();

$result = $stmt->get_result();

$inventory = [];

$totalRecords = 0;
$totalUnits = 0;
$lowStockCount = 0;
$outOfStockCount = 0;

while ($row = $result->fetch_assoc()) {

    $inventory[] = $row;

    $quantity = (int)$row['quantity'];

    $totalRecords++;
    $totalUnits += $quantity;

    if ($quantity <= 0) {
        $outOfStockCount++;
    } elseif ($quantity <= 20) {
        $lowStockCount++;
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

    <title>Inventory Management | Branch Manager</title>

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
            border: none;
            padding: 0;
        }

        .branch-banner p {
            margin: 0;
            color: #dce6f3;
            font-size: 12px;
        }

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
            font-size: 25px;
            font-weight: 700;
            color: #172b4d;
        }

        .stat-card p {
            color: #929cab;
            font-size: 11px;
            margin: 7px 0 0;
        }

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

        .alert {
            padding: 13px 16px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 20px;
        }

        .alert.success {
            background: #e9f7ef;
            border: 1px solid #b9e5c9;
            color: #236b40;
        }

        .alert.error {
            background: #fff0f0;
            border: 1px solid #f1c2c2;
            color: #a83232;
        }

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
            min-width: 1050px;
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
            padding: 13px;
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

        .product-name {
            font-weight: 600;
            color: #172b4d;
        }

        .type-badge,
        .stock-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        .type-local {
            background: #eaf1ff;
            color: #315c9a;
        }

        .type-shared {
            background: #f0edff;
            color: #6650a4;
        }

        .stock-good {
            background: #e8f6ee;
            color: #287447;
        }

        .stock-low {
            background: #fff5df;
            color: #986b12;
        }

        .stock-out {
            background: #ffebeb;
            color: #b33b3b;
        }

        .inline-form {
            display: flex;
            align-items: center;
            gap: 7px;
            min-width: 180px;
        }

        .inline-form input[type="number"] {
            width: 85px;
            padding: 8px;
            border: 1px solid #dce2eb;
            border-radius: 6px;
            font-size: 12px;
            outline: none;
        }

        .inline-form input[type="number"]:focus {
            border-color: #496b98;
        }

        .update-btn {
            background: #29466b;
            border: none;
            color: #fff;
            border-radius: 6px;
            padding: 8px 11px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }

        .update-btn:hover {
            background: #172b4d;
        }

        .delete-btn {
            background: #fff0f0;
            border: 1px solid #f1caca;
            color: #b43d3d;
            border-radius: 6px;
            padding: 8px 11px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }

        .delete-btn:hover {
            background: #b43d3d;
            color: #fff;
        }

        .restricted-label {
            color: #8995a5;
            font-size: 11px;
        }

        .empty-state {
            text-align: center;
            padding: 35px 15px;
            color: #8995a5;
            font-size: 13px;
        }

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

        <div class="menu-label">BRANCH MANAGEMENT</div>

        <a href="product.php">
            <span class="menu-icon">▤</span>
            Product Management
        </a>

        <a href="categories.php">
            <span class="menu-icon">▧</span>
            Category Management
        </a>

        <a href="inventory.php" class="active">
            <span class="menu-icon">▣</span>
            Inventory Management
        </a>

        <a href="customers.php">
            <span class="menu-icon">♧</span>
            Customer Management
        </a>

        <div class="menu-label">SALES & REPORTS</div>

        <a href="new_sale.php">
            <span class="menu-icon">＋</span>
            New Sale
        </a>

        <a href="sales_history.php">
            <span class="menu-icon">▤</span>
            Sales History
        </a>

        <a href="reports.php">
            <span class="menu-icon">▥</span>
            Branch Reports
        </a>

        <a href="../admin/low_stock.php">
            <span class="menu-icon">⚑</span>
            Low Stock Alerts
        </a>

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
                <h1>Inventory Management</h1>
                <p>Monitor and manage stock available in your branch.</p>
            </div>

            <div class="user-info">
                <strong>
                    <?= htmlspecialchars($_SESSION['full_name'] ?? 'Branch Manager', ENT_QUOTES, 'UTF-8') ?>
                </strong>
                <span>Branch Manager</span>
            </div>

        </header>


        <!-- BRANCH INFORMATION -->

        <section class="branch-banner">
            <h2>Branch Inventory Overview</h2>
            <p>
                Current Branch:
                <strong><?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?></strong>
                &nbsp; | &nbsp;
                Manage stock records belonging to your branch only.
            </p>
        </section>


        <!-- ALERTS -->

        <?php if ($success): ?>
            <div class="alert success">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>


        <!-- SUMMARY CARDS -->

        <div class="stats-grid">

            <div class="stat-card">
                <h3>INVENTORY RECORDS</h3>
                <div class="stat-value"><?= $totalRecords ?></div>
                <p>Products listed in this branch</p>
            </div>

            <div class="stat-card">
                <h3>TOTAL STOCK UNITS</h3>
                <div class="stat-value"><?= number_format($totalUnits) ?></div>
                <p>Total available quantity</p>
            </div>

            <div class="stat-card">
                <h3>LOW STOCK PRODUCTS</h3>
                <div class="stat-value"><?= $lowStockCount ?></div>
                <p>Products with stock from 1 to 20</p>
            </div>

            <div class="stat-card">
                <h3>OUT OF STOCK</h3>
                <div class="stat-value"><?= $outOfStockCount ?></div>
                <p>Products with zero quantity</p>
            </div>

        </div>


        <!-- INVENTORY TABLE -->

        <h2 class="section-heading">Branch Stock</h2>

        <p class="section-description">
            Update stock quantities or remove zero-stock inventory records.
        </p>

        <section class="table-card">

            <div class="table-header">
                <h2>Inventory Records</h2>
                <p>Total Records: <?= $totalRecords ?></p>
            </div>

            <div class="table-responsive">

                <table>

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>Price</th>
                            <th>Current Stock</th>
                            <th>Update Stock</th>
                            <th>Delete</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($inventory) > 0): ?>

                            <?php foreach ($inventory as $row): ?>

                                <?php
                                $quantity = (int)$row['quantity'];

                                if ($quantity <= 0) {
                                    $stockClass = 'stock-out';
                                    $stockLabel = 'Out of Stock';
                                } elseif ($quantity <= 20) {
                                    $stockClass = 'stock-low';
                                    $stockLabel = 'Low Stock';
                                } else {
                                    $stockClass = 'stock-good';
                                    $stockLabel = 'In Stock';
                                }

                                $productType = $row['product_type'] ?? '';
                                ?>

                                <tr>

                                    <td>
                                        <span class="product-name">
                                            <?= htmlspecialchars($row['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($row['category_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <span class="type-badge <?= $productType === 'local' ? 'type-local' : 'type-shared' ?>">
                                            <?= htmlspecialchars(ucfirst($productType), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>
                                        Rs. <?= number_format((float)$row['price'], 2) ?>
                                    </td>

                                    <td>
                                        <strong><?= number_format($quantity) ?></strong>
                                        <br>
                                        <span class="stock-badge <?= $stockClass ?>">
                                            <?= $stockLabel ?>
                                        </span>
                                    </td>

                                    <!-- UPDATE STOCK -->

                                    <td>

                                        <form method="POST" class="inline-form">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="update"
                                            >

                                            <input
                                                type="hidden"
                                                name="inventory_id"
                                                value="<?= (int)$row['inventory_id'] ?>"
                                            >

                                            <input
                                                type="number"
                                                name="quantity"
                                                min="0"
                                                step="1"
                                                value="<?= $quantity ?>"
                                                required
                                            >

                                            <button type="submit" class="update-btn">
                                                Update
                                            </button>

                                        </form>

                                    </td>


                                    <!-- DELETE INVENTORY -->

                                    <td>

                                        <?php if ($quantity === 0): ?>

                                            <form
                                                method="POST"
                                                onsubmit="return confirm('Delete this zero-stock inventory record?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="inventory_id"
                                                    value="<?= (int)$row['inventory_id'] ?>"
                                                >

                                                <button type="submit" class="delete-btn">
                                                    Delete
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="restricted-label">
                                                Not allowed
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="empty-state">
                                    No inventory records found in this branch.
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
            | Branch Manager Panel
        </footer>

    </main>

</div>

</body>
</html>
