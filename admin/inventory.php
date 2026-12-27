<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

// Super Admin Access Only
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

$branches = array_keys($branchIds);

$success = '';
$error = '';
$inventory = [];
$branchErrors = [];

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle Inventory Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';
        $branch = $_POST['branch'] ?? '';
        $productId = (int)($_POST['product_id'] ?? 0);

        if (!isset($branchIds[$branch]) || $productId <= 0) {

            $error = "Please select a valid branch and product.";

        } else {

            $branchId = $branchIds[$branch];
            $conn = null;

            try {

                $conn = getConnection($branch);

                if ($action === 'update') {

                    $quantity = filter_var(
                        $_POST['quantity'] ?? null,
                        FILTER_VALIDATE_INT
                    );

                    if (
                        $quantity === false ||
                        $quantity === null ||
                        $quantity < 0
                    ) {

                        $error = "Please enter a valid stock quantity.";

                    } else {

                        $checkStmt = $conn->prepare("
                            SELECT inventory_id
                            FROM inventory
                            WHERE product_id = ?
                            AND branch_id = ?
                            LIMIT 1
                        ");

                        $checkStmt->bind_param(
                            "ii",
                            $productId,
                            $branchId
                        );

                        $checkStmt->execute();

                        $checkResult = $checkStmt->get_result();

                        if ($checkResult->num_rows === 0) {

                            $error = "Product or inventory record not found.";

                        } else {

                            $updateStmt = $conn->prepare("
                                UPDATE inventory
                                SET quantity = ?
                                WHERE product_id = ?
                                AND branch_id = ?
                            ");

                            $updateStmt->bind_param(
                                "iii",
                                $quantity,
                                $productId,
                                $branchId
                            );

                            if ($updateStmt->execute()) {

                                $success = "Inventory updated successfully for " .
                                    $branch . " branch.";

                            } else {

                                $error = "Unable to update inventory.";
                            }

                            $updateStmt->close();
                        }

                        $checkStmt->close();
                    }

                } elseif ($action === 'delete') {

                    // Delete only zero-stock inventory records
                    $deleteStmt = $conn->prepare("
                        DELETE FROM inventory
                        WHERE product_id = ?
                        AND branch_id = ?
                        AND quantity = 0
                    ");

                    $deleteStmt->bind_param(
                        "ii",
                        $productId,
                        $branchId
                    );

                    if (
                        $deleteStmt->execute() &&
                        $deleteStmt->affected_rows === 1
                    ) {

                        $success = "Zero-stock inventory record deleted successfully from " .
                            $branch . " branch.";

                    } else {

                        $error = "Deletion not allowed. Only zero-stock inventory records can be deleted.";
                    }

                    $deleteStmt->close();

                } else {

                    $error = "Invalid inventory action.";
                }

            } catch (Throwable $e) {

                $error = "Unable to process inventory action. Please check the selected branch database.";

            } finally {

                if ($conn instanceof mysqli) {
                    $conn->close();
                }
            }
        }
    }
}

// Fetch Inventory From All Branches
foreach ($branches as $branchName) {

    $conn = null;

    try {

        $conn = getConnection($branchName);

        $branchId = $branchIds[$branchName];

        $stmt = $conn->prepare("
            SELECT
                i.inventory_id,
                i.product_id,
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

        while ($row = $result->fetch_assoc()) {

            $row['branch_name'] = $branchName;

            $inventory[] = $row;
        }

        $stmt->close();

    } catch (Throwable $e) {

        $branchErrors[] = $branchName;

        $error = $error ?: "Unable to load inventory from " .
            $branchName . " database.";

    } finally {

        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

// Inventory Statistics
$totalRecords = count($inventory);
$totalStock = 0;
$outOfStock = 0;
$inStock = 0;

foreach ($inventory as $item) {

    $quantity = (int)$item['quantity'];

    $totalStock += $quantity;

    if ($quantity === 0) {
        $outOfStock++;
    } else {
        $inStock++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory Management | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin: 0 0 7px;
            color: #172B4D;
        }

        .page-subtitle {
            color: #718096;
            margin: 0;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: #fff;
            padding: 21px;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(23, 43, 77, 0.06);
            border: 1px solid #EDF0F5;
        }

        .stat-card p {
            margin: 0 0 12px;
            color: #718096;
            font-size: 13px;
            font-weight: 600;
        }

        .stat-card h2 {
            margin: 0;
            color: #172B4D;
            font-size: 27px;
        }

        .stat-card.success h2 {
            color: #21844A;
        }

        .stat-card.warning h2 {
            color: #D97706;
        }

        .content-card {
            background: #fff;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 14px rgba(23, 43, 77, 0.06);
            margin-bottom: 25px;
        }

        .content-card h2 {
            color: #172B4D;
            font-size: 19px;
            margin: 0 0 20px;
        }

        .inventory-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #344563;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            box-sizing: border-box;
        }

        .form-submit {
            grid-column: 1 / -1;
        }

        .form-submit button {
            min-height: 43px;
        }

        .info-note {
            background: #F0F5FC;
            border-left: 4px solid #3975C6;
            color: #42526E;
            padding: 13px 16px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .table-wrapper table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
        }

        .table-wrapper th,
        .table-wrapper td {
            padding: 14px 13px;
            text-align: left;
            border-bottom: 1px solid #E9EDF3;
            vertical-align: middle;
        }

        .table-wrapper th {
            background: #F4F6FA;
            color: #344563;
            font-size: 13px;
            font-weight: 700;
        }

        .table-wrapper td {
            color: #4A5568;
            font-size: 13px;
        }

        .table-wrapper tbody tr:hover {
            background: #F8FAFD;
        }

        .branch-label,
        .type-label,
        .stock-label {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .branch-label {
            background: #EAF1FC;
            color: #315D9B;
        }

        .type-shared {
            background: #E9E5FA;
            color: #6552A3;
        }

        .type-local {
            background: #E2F4F1;
            color: #23796B;
        }

        .stock-available {
            background: #E7F6EC;
            color: #21844A;
        }

        .stock-empty {
            background: #FDE8E8;
            color: #C53030;
        }

        .action-form {
            display: inline-block;
            margin: 3px;
        }

        .action-button {
            border: none;
            border-radius: 6px;
            padding: 8px 11px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
        }

        .delete-button {
            background: #DC3545;
            color: #fff;
        }

        .delete-button:hover {
            background: #B52A37;
        }

        .restricted-text {
            color: #8993A4;
            font-size: 12px;
        }

        .empty-state {
            text-align: center !important;
            padding: 30px !important;
            color: #8993A4 !important;
        }

        .branch-warning {
            background: #FFF8E6;
            border-left: 4px solid #D97706;
            color: #805B13;
            padding: 12px 16px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        @media (max-width: 1000px) {

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {

            .stats-grid,
            .inventory-form {
                grid-template-columns: 1fr;
            }

            .content-card {
                padding: 17px;
            }

            .form-submit {
                grid-column: auto;
            }

            .form-submit button {
                width: 100%;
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

        <a href="/multi-store-retail/admin/users.php">
            <span>♙</span> User Management
        </a>

        <a href="/multi-store-retail/admin/products.php">
            <span>▤</span> Product Management
        </a>

        <a href="/multi-store-retail/admin/categories.php">
            <span>▧</span> Category Management
        </a>

        <a href="/multi-store-retail/admin/inventory.php" class="active">
            <span>▣</span> Inventory Management
        </a>

        <a href="/multi-store-retail/admin/customers.php">
            <span>♧</span> Customer Management
        </a>

        <p style="color:#aebed3; font-size:11px; padding:12px 12px 5px;">
            SALES &amp; REPORTS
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

            <h1>Inventory Management</h1>

            <p class="page-subtitle">
                Monitor and manage stock levels across Faisalabad, Lahore and Karachi branches.
            </p>

        </div>


        <!-- ALERTS -->

        <?php if ($success): ?>

            <div class="success">
                <?= htmlspecialchars($success) ?>
            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <?php if (!empty($branchErrors)): ?>

            <div class="branch-warning">
                Inventory data could not be loaded from:
                <?= htmlspecialchars(implode(', ', $branchErrors)) ?>.
                Other available branch records are displayed below.
            </div>

        <?php endif; ?>


        <!-- INVENTORY STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <p>Total Inventory Records</p>

                <h2><?= number_format($totalRecords) ?></h2>

            </div>


            <div class="stat-card success">

                <p>Total Units in Stock</p>

                <h2><?= number_format($totalStock) ?></h2>

            </div>


            <div class="stat-card warning">

                <p>Out of Stock Records</p>

                <h2><?= number_format($outOfStock) ?></h2>

            </div>


            <div class="stat-card">

                <p>Records with Available Stock</p>

                <h2><?= number_format($inStock) ?></h2>

            </div>

        </div>


        <!-- UPDATE STOCK -->

        <div class="content-card">

            <h2>Update Stock Quantity</h2>

            <div class="info-note">
                Select the branch and enter the Product ID to update its inventory quantity.
                Stock quantity cannot be negative.
            </div>

            <form method="POST" class="inventory-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >

                <input type="hidden" name="action" value="update">


                <div class="form-group">

                    <label for="branch">Select Branch</label>

                    <select name="branch" id="branch" required>

                        <option value="">Choose Branch</option>

                        <?php foreach ($branches as $branchName): ?>

                            <option value="<?= htmlspecialchars($branchName) ?>">
                                <?= htmlspecialchars($branchName) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label for="product_id">Product ID</label>

                    <input
                        type="number"
                        name="product_id"
                        id="product_id"
                        placeholder="Enter product ID"
                        min="1"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="quantity">New Stock Quantity</label>

                    <input
                        type="number"
                        name="quantity"
                        id="quantity"
                        placeholder="Enter stock quantity"
                        min="0"
                        step="1"
                        required
                    >

                </div>


                <div class="form-submit">

                    <button type="submit">
                        Update Inventory
                    </button>

                </div>

            </form>

        </div>


        <!-- BRANCH INVENTORY RECORDS -->

        <div class="content-card">

            <h2>Branch Inventory Records</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Product Type</th>
                            <th>Price</th>
                            <th>Quantity</th>
                            <th>Branch</th>
                            <th>Delete</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php if (!empty($inventory)): ?>

                            <?php foreach ($inventory as $item): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$item['product_id'] ?>
                                    </td>


                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($item['product_name']) ?>
                                        </strong>
                                    </td>


                                    <td>
                                        <?= htmlspecialchars($item['category_name'] ?? 'N/A') ?>
                                    </td>


                                    <td>

                                        <span class="type-label <?= $item['product_type'] === 'shared' ? 'type-shared' : 'type-local' ?>">

                                            <?= htmlspecialchars(ucfirst($item['product_type'])) ?>

                                        </span>

                                    </td>


                                    <td>
                                        Rs. <?= number_format((float)$item['price'], 2) ?>
                                    </td>


                                    <td>

                                        <?php if ((int)$item['quantity'] === 0): ?>

                                            <span class="stock-label stock-empty">
                                                0 - Out of Stock
                                            </span>

                                        <?php else: ?>

                                            <span class="stock-label stock-available">
                                                <?= number_format((int)$item['quantity']) ?> Units
                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <td>

                                        <span class="branch-label">
                                            <?= htmlspecialchars($item['branch_name']) ?>
                                        </span>

                                    </td>


                                    <td>

                                        <?php if ((int)$item['quantity'] === 0): ?>

                                            <form
                                                method="POST"
                                                class="action-form"
                                                onsubmit="return confirm('Delete this zero-stock inventory record from <?= htmlspecialchars($item['branch_name'], ENT_QUOTES) ?> branch?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                                >

                                                <input type="hidden" name="action" value="delete">

                                                <input
                                                    type="hidden"
                                                    name="branch"
                                                    value="<?= htmlspecialchars($item['branch_name']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="product_id"
                                                    value="<?= (int)$item['product_id'] ?>"
                                                >

                                                <button type="submit" class="action-button delete-button">
                                                    Delete
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="restricted-text">
                                                Not allowed (Stock above 0)
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="8" class="empty-state">
                                    No inventory records found.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

</body>
</html>