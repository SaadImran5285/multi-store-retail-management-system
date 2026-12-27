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

$branchServers = array_keys($branchIds);

$success = '';
$error = '';
$products = [];
$categories = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// HANDLE POST REQUESTS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";

    } else {

        $action = $_POST['action'] ?? '';

        // CHANGE PRODUCT STATUS
        if ($action === 'change_status') {

            $productId = (int)($_POST['product_id'] ?? 0);
            $productType = $_POST['product_type'] ?? '';
            $branch = $_POST['branch'] ?? '';
            $newStatus = $_POST['new_status'] ?? '';

            if (
                $productId <= 0 ||
                !in_array($productType, ['shared', 'local'], true) ||
                !in_array($newStatus, ['active', 'inactive'], true) ||
                ($productType === 'local' && !isset($branchIds[$branch]))
            ) {
                $error = "Invalid product status request.";

            } else {

                $targets = ($productType === 'shared')
                    ? $branchServers
                    : [$branch];

                $connections = [];

                try {

                    foreach ($targets as $server) {
                        $connections[$server] = getConnection($server);
                    }

                    foreach ($connections as $conn) {

                        $stmt = $conn->prepare(
                            "UPDATE products
                             SET status = ?
                             WHERE product_id = ?
                             AND product_type = ?"
                        );

                        $stmt->bind_param(
                            "sis",
                            $newStatus,
                            $productId,
                            $productType
                        );

                        $stmt->execute();

                        if ($stmt->affected_rows === 0) {
                            $check = $conn->prepare(
                                "SELECT product_id FROM products
                                 WHERE product_id = ?
                                 AND product_type = ?"
                            );

                            $check->bind_param(
                                "is",
                                $productId,
                                $productType
                            );

                            $check->execute();
                            $result = $check->get_result();

                            if ($result->num_rows === 0) {
                                throw new Exception("Product not found.");
                            }

                            $check->close();
                        }

                        $stmt->close();
                    }

                    $success = "Product status updated successfully.";

                } catch (Throwable $e) {

                    $error = "Unable to update product status in all selected databases.";

                } finally {

                    foreach ($connections as $conn) {
                        $conn->close();
                    }
                }
            }
        }


        // DELETE PRODUCT
        elseif ($action === 'delete_product') {

            $productId = (int)($_POST['product_id'] ?? 0);
            $productType = $_POST['product_type'] ?? '';
            $branch = $_POST['branch'] ?? '';

            if (
                $productId <= 0 ||
                !in_array($productType, ['shared', 'local'], true) ||
                ($productType === 'local' && !isset($branchIds[$branch]))
            ) {

                $error = "Invalid product selected.";

            } else {

                $targets = ($productType === 'shared')
                    ? $branchServers
                    : [$branch];

                $connections = [];
                $startedTransactions = [];

                try {

                    // Connect to target databases
                    foreach ($targets as $server) {
                        $connections[$server] = getConnection($server);
                    }

                    // Verify product and check sales history
                    foreach ($connections as $server => $conn) {

                        $stmt = $conn->prepare(
                            "SELECT product_id
                             FROM products
                             WHERE product_id = ?
                             AND product_type = ?"
                        );

                        $stmt->bind_param(
                            "is",
                            $productId,
                            $productType
                        );

                        $stmt->execute();
                        $result = $stmt->get_result();

                        if ($result->num_rows === 0) {
                            throw new Exception("Product is missing from " . $server . ".");
                        }

                        $stmt->close();

                        // Do not delete products linked to sales
                        $saleCheck = $conn->prepare(
                            "SELECT COUNT(*) AS total
                             FROM sale_items
                             WHERE product_id = ?"
                        );

                        $saleCheck->bind_param("i", $productId);
                        $saleCheck->execute();

                        $saleResult = $saleCheck->get_result();
                        $saleRow = $saleResult->fetch_assoc();

                        $saleCheck->close();

                        if ((int)$saleRow['total'] > 0) {
                            throw new Exception(
                                "Product has sales history in " . $server . "."
                            );
                        }
                    }

                    // Start transactions
                    foreach ($connections as $server => $conn) {
                        $conn->begin_transaction();
                        $startedTransactions[] = $server;
                    }

                    // Delete inventory first, then product
                    foreach ($connections as $server => $conn) {

                        $inventoryStmt = $conn->prepare(
                            "DELETE FROM inventory
                             WHERE product_id = ?"
                        );

                        $inventoryStmt->bind_param("i", $productId);
                        $inventoryStmt->execute();
                        $inventoryStmt->close();

                        $productStmt = $conn->prepare(
                            "DELETE FROM products
                             WHERE product_id = ?
                             AND product_type = ?"
                        );

                        $productStmt->bind_param(
                            "is",
                            $productId,
                            $productType
                        );

                        $productStmt->execute();

                        if ($productStmt->affected_rows !== 1) {
                            throw new Exception("Product deletion failed.");
                        }

                        $productStmt->close();
                    }

                    // Commit
                    foreach ($connections as $conn) {
                        $conn->commit();
                    }

                    $success = ($productType === 'shared')
                        ? "Shared product deleted from all three branches."
                        : "Local product deleted from " . $branch . " branch.";

                } catch (Throwable $e) {

                    foreach ($startedTransactions as $server) {
                        try {
                            $connections[$server]->rollback();
                        } catch (Throwable $rollbackError) {
                            // Ignore rollback errors
                        }
                    }

                    if (strpos($e->getMessage(), 'sales history') !== false) {
                        $error = $e->getMessage() .
                            " Please deactivate this product instead.";

                    } elseif (strpos($e->getMessage(), 'missing') !== false) {
                        $error = "Product data is inconsistent across branches. Deletion cancelled.";

                    } else {
                        $error = "Unable to delete product. Please check database connections and linked records.";
                    }

                } finally {

                    foreach ($connections as $conn) {
                        $conn->close();
                    }
                }
            }
        }


        // ADD NEW PRODUCT
        elseif ($action === 'add_product') {

            $productName = trim($_POST['product_name'] ?? '');
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $price = (float)($_POST['price'] ?? 0);
            $productType = $_POST['product_type'] ?? '';
            $selectedBranch = $_POST['branch'] ?? '';

            if (
                $productName === '' ||
                $categoryId <= 0 ||
                $price <= 0 ||
                !in_array($productType, ['shared', 'local'], true) ||
                ($productType === 'local' && !isset($branchIds[$selectedBranch]))
            ) {

                $error = "Please enter valid product information.";

            } else {

                $connections = [];
                $startedTransactions = [];

                try {

                    foreach ($branchServers as $server) {
                        $connections[$server] = getConnection($server);
                    }

                    $targetBranches = ($productType === 'shared')
                        ? $branchServers
                        : [$selectedBranch];

                    // Verify category
                    foreach ($targetBranches as $server) {

                        $categoryCheck = $connections[$server]->prepare(
                            "SELECT category_id
                             FROM categories
                             WHERE category_id = ?"
                        );

                        $categoryCheck->bind_param("i", $categoryId);
                        $categoryCheck->execute();

                        $categoryResult = $categoryCheck->get_result();

                        if ($categoryResult->num_rows === 0) {
                            throw new Exception("Category not found.");
                        }

                        $categoryCheck->close();
                    }

                    // Generate common product ID
                    $maxProductId = 0;

                    foreach ($connections as $conn) {

                        $result = $conn->query(
                            "SELECT COALESCE(MAX(product_id), 0) AS max_id
                             FROM products"
                        );

                        $row = $result->fetch_assoc();

                        $maxProductId = max(
                            $maxProductId,
                            (int)$row['max_id']
                        );
                    }

                    $newProductId = $maxProductId + 1;

                    // Start transactions
                    foreach ($targetBranches as $server) {
                        $connections[$server]->begin_transaction();
                        $startedTransactions[] = $server;
                    }

                    // Insert product and initial inventory
                    foreach ($targetBranches as $server) {

                        $conn = $connections[$server];

                        $stmt = $conn->prepare(
                            "INSERT INTO products
                            (product_id, product_name, category_id,
                             product_type, price, status)
                            VALUES (?, ?, ?, ?, ?, 'active')"
                        );

                        $stmt->bind_param(
                            "isisd",
                            $newProductId,
                            $productName,
                            $categoryId,
                            $productType,
                            $price
                        );

                        $stmt->execute();
                        $stmt->close();

                        $branchId = $branchIds[$server];

                        $inventoryStmt = $conn->prepare(
                            "INSERT INTO inventory
                            (product_id, branch_id, quantity)
                            VALUES (?, ?, 0)"
                        );

                        $inventoryStmt->bind_param(
                            "ii",
                            $newProductId,
                            $branchId
                        );

                        $inventoryStmt->execute();
                        $inventoryStmt->close();
                    }

                    foreach ($targetBranches as $server) {
                        $connections[$server]->commit();
                    }

                    $success = "Product added successfully. Product ID: " . $newProductId;

                } catch (Throwable $e) {

                    foreach ($startedTransactions as $server) {
                        try {
                            $connections[$server]->rollback();
                        } catch (Throwable $rollbackError) {
                            // Ignore rollback errors
                        }
                    }

                    $error = "Unable to add product. Please check database connections and category.";

                } finally {

                    foreach ($connections as $conn) {
                        $conn->close();
                    }
                }
            }
        }
    }
}


// LOAD CATEGORIES
try {

    $categoryConn = getConnection('Faisalabad');

    $categoryResult = $categoryConn->query(
        "SELECT category_id, category_name
         FROM categories
         ORDER BY category_name ASC"
    );

    while ($row = $categoryResult->fetch_assoc()) {
        $categories[] = $row;
    }

    $categoryConn->close();

} catch (Throwable $e) {

    $error = $error ?: "Unable to load product categories.";
}


// FETCH PRODUCTS FROM ALL BRANCH DATABASES
foreach ($branchServers as $server) {

    try {

        $conn = getConnection($server);

        $result = $conn->query(
            "SELECT
                p.product_id,
                p.product_name,
                c.category_name,
                p.product_type,
                p.price,
                p.status
             FROM products p
             INNER JOIN categories c
             ON p.category_id = c.category_id
             ORDER BY p.product_id DESC"
        );

        while ($row = $result->fetch_assoc()) {

            $row['branch_name'] = $server;
            $products[] = $row;
        }

        $conn->close();

    } catch (Throwable $e) {

        $error = $error ?: "Unable to load products from " . $server . " database.";
    }
}


// PRODUCT STATISTICS
$totalProducts = count($products);
$activeProducts = 0;
$inactiveProducts = 0;
$sharedProducts = 0;
$localProducts = 0;

foreach ($products as $product) {

    if ($product['status'] === 'active') {
        $activeProducts++;
    } else {
        $inactiveProducts++;
    }

    if ($product['product_type'] === 'shared') {
        $sharedProducts++;
    } else {
        $localProducts++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Product Management | Multi-Store Retail</title>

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

        .product-form {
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

        .branch-field {
            display: none;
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
        .status-label {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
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

        .status-active {
            background: #E7F6EC;
            color: #21844A;
        }

        .status-inactive {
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

        .status-button {
            background: #EAF1FC;
            color: #315D9B;
        }

        .status-button:hover {
            background: #D8E5F8;
        }

        .delete-button {
            background: #DC3545;
            color: #fff;
        }

        .delete-button:hover {
            background: #B52A37;
        }

        .empty-state {
            text-align: center !important;
            padding: 30px !important;
            color: #8993A4 !important;
        }

        @media (max-width: 1000px) {

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {

            .stats-grid,
            .product-form {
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

    <a href="/multi-store-retail/admin/products.php" class="active">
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

            <h1>Product Management</h1>

            <p class="page-subtitle">
                Manage shared and branch-specific products across your retail network.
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


        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">
                <p>Total Product Records</p>
                <h2><?= $totalProducts ?></h2>
            </div>

            <div class="stat-card success">
                <p>Active Product Records</p>
                <h2><?= $activeProducts ?></h2>
            </div>

            <div class="stat-card warning">
                <p>Inactive Product Records</p>
                <h2><?= $inactiveProducts ?></h2>
            </div>

            <div class="stat-card">
                <p>Shared Product Records</p>
                <h2><?= $sharedProducts ?></h2>
            </div>

        </div>


        <!-- ADD PRODUCT -->

        <div class="content-card">

            <h2>Add New Product</h2>

            <div class="info-note">
                <strong>Shared Product:</strong>
                Available across Faisalabad, Lahore and Karachi.

                <br>

                <strong>Local Product:</strong>
                Available only in the selected branch.
            </div>

            <form method="POST" class="product-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >

                <input type="hidden" name="action" value="add_product">


                <div class="form-group">

                    <label>Product Name</label>

                    <input
                        type="text"
                        name="product_name"
                        placeholder="Enter product name"
                        maxlength="150"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Category</label>

                    <select name="category_id" required>

                        <option value="">Select Category</option>

                        <?php foreach ($categories as $category): ?>

                            <option value="<?= (int)$category['category_id'] ?>">
                                <?= htmlspecialchars($category['category_name']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Product Price (Rs.)</label>

                    <input
                        type="number"
                        name="price"
                        placeholder="Enter product price"
                        min="0.01"
                        step="0.01"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Product Type</label>

                    <select name="product_type" id="product_type" required>

                        <option value="">Select Product Type</option>

                        <option value="shared">
                            Shared Product (All Branches)
                        </option>

                        <option value="local">
                            Local Product (One Branch)
                        </option>

                    </select>

                </div>


                <div class="form-group branch-field" id="branch_field">

                    <label>Select Branch</label>

                    <select name="branch" id="branch">

                        <option value="">Choose Branch</option>

                        <option value="Faisalabad">Faisalabad</option>

                        <option value="Lahore">Lahore</option>

                        <option value="Karachi">Karachi</option>

                    </select>

                </div>


                <div class="form-submit">

                    <button type="submit">
                        + Add Product
                    </button>

                </div>

            </form>

        </div>


        <!-- REGISTERED PRODUCTS -->

        <div class="content-card">

            <h2>Registered Products</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>Price</th>
                            <th>Database Branch</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (!empty($products)): ?>

                            <?php foreach ($products as $product): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$product['product_id'] ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= htmlspecialchars($product['product_name']) ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($product['category_name']) ?>
                                    </td>

                                    <td>

                                        <span class="type-label <?= $product['product_type'] === 'shared' ? 'type-shared' : 'type-local' ?>">

                                            <?= htmlspecialchars(ucfirst($product['product_type'])) ?>

                                        </span>

                                    </td>

                                    <td>
                                        Rs. <?= number_format((float)$product['price'], 2) ?>
                                    </td>

                                    <td>

                                        <span class="branch-label">
                                            <?= htmlspecialchars($product['branch_name']) ?>
                                        </span>

                                    </td>

                                    <td>

                                        <span class="status-label <?= $product['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">

                                            <?= htmlspecialchars(ucfirst($product['status'])) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <!-- CHANGE STATUS -->

                                        <form
                                            method="POST"
                                            class="action-form"
                                            onsubmit="return confirm('Are you sure you want to change product status?');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input type="hidden" name="action" value="change_status">

                                            <input
                                                type="hidden"
                                                name="product_id"
                                                value="<?= (int)$product['product_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="product_type"
                                                value="<?= htmlspecialchars($product['product_type']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="branch"
                                                value="<?= htmlspecialchars($product['branch_name']) ?>"
                                            >

                                            <?php if ($product['status'] === 'active'): ?>

                                                <input type="hidden" name="new_status" value="inactive">

                                                <button type="submit" class="action-button status-button">
                                                    Deactivate
                                                </button>

                                            <?php else: ?>

                                                <input type="hidden" name="new_status" value="active">

                                                <button type="submit" class="action-button status-button">
                                                    Activate
                                                </button>

                                            <?php endif; ?>

                                        </form>


                                        <!-- DELETE PRODUCT -->

                                        <form
                                            method="POST"
                                            class="action-form"
                                            onsubmit="return confirm('Permanently delete this product? This action affects the selected branch or all three branches.');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input type="hidden" name="action" value="delete_product">

                                            <input
                                                type="hidden"
                                                name="product_id"
                                                value="<?= (int)$product['product_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="product_type"
                                                value="<?= htmlspecialchars($product['product_type']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="branch"
                                                value="<?= htmlspecialchars($product['branch_name']) ?>"
                                            >

                                            <button type="submit" class="action-button delete-button">
                                                Delete
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="8" class="empty-state">
                                    No products found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>


<script>

const productType = document.getElementById('product_type');
const branchField = document.getElementById('branch_field');
const branchSelect = document.getElementById('branch');

function updateBranchField() {

    if (productType.value === 'local') {

        branchField.style.display = 'block';
        branchSelect.required = true;

    } else {

        branchField.style.display = 'none';
        branchSelect.required = false;
        branchSelect.value = '';

    }
}

productType.addEventListener('change', updateBranchField);

updateBranchField();

</script>

</body>
</html>
