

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

$message = "";
$error = "";
$categories = [];
$products = [];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

try {
    $conn = getConnection($branch);

    // Handle POST Requests
    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($csrfToken, $_POST['csrf_token'])
        ) {
            throw new Exception("Invalid request. Please refresh the page.");
        }

        // Delete Local Product
        if (($_POST['action'] ?? '') === 'delete_product') {

            $productId = filter_var(
                $_POST['product_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if ($productId === false || $productId < 1) {
                throw new Exception("Invalid product selected.");
            }

            $conn->begin_transaction();

            try {

                $check = $conn->prepare("
                    SELECT p.product_id
                    FROM products p
                    INNER JOIN inventory i
                        ON p.product_id = i.product_id
                    WHERE p.product_id = ?
                      AND p.product_type = 'local'
                      AND i.branch_id = ?
                    FOR UPDATE
                ");

                $check->bind_param("ii", $productId, $branchId);
                $check->execute();

                $product = $check->get_result()->fetch_assoc();
                $check->close();

                if (!$product) {
                    throw new Exception(
                        "You can only delete Local Products belonging to your branch."
                    );
                }

                // Protect products used in sales
                $salesCheck = $conn->prepare("
                    SELECT COUNT(*) AS total
                    FROM sale_items
                    WHERE product_id = ?
                ");

                $salesCheck->bind_param("i", $productId);
                $salesCheck->execute();

                $salesCount = (int) $salesCheck->get_result()->fetch_assoc()['total'];
                $salesCheck->close();

                if ($salesCount > 0) {
                    throw new Exception(
                        "This product is linked to sales history. It cannot be deleted."
                    );
                }

                // Delete branch inventory record
                $deleteInventory = $conn->prepare("
                    DELETE FROM inventory
                    WHERE product_id = ?
                      AND branch_id = ?
                ");

                $deleteInventory->bind_param("ii", $productId, $branchId);
                $deleteInventory->execute();
                $deleteInventory->close();

                // Delete Local Product
                $deleteProduct = $conn->prepare("
                    DELETE FROM products
                    WHERE product_id = ?
                      AND product_type = 'local'
                ");

                $deleteProduct->bind_param("i", $productId);
                $deleteProduct->execute();

                if ($deleteProduct->affected_rows !== 1) {
                    throw new Exception("Product could not be deleted.");
                }

                $deleteProduct->close();

                $conn->commit();

                $message = "Local product deleted successfully.";

            } catch (Throwable $e) {

                $conn->rollback();
                throw $e;
            }
        }

        // Add Local Product
        else {

            $productName = trim($_POST['product_name'] ?? '');

            $categoryId = filter_var(
                $_POST['category_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $price = filter_var(
                $_POST['price'] ?? '',
                FILTER_VALIDATE_FLOAT
            );

            $quantity = filter_var(
                $_POST['quantity'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (
                $productName === '' ||
                $categoryId === false ||
                $categoryId < 1 ||
                $price === false ||
                $price <= 0 ||
                $quantity === false ||
                $quantity < 0
            ) {
                throw new Exception("Please enter valid product details.");
            }

            $conn->begin_transaction();

            try {

                // Check Category
                $check = $conn->prepare("
                    SELECT category_id
                    FROM categories
                    WHERE category_id = ?
                ");

                $check->bind_param("i", $categoryId);
                $check->execute();

                if (!$check->get_result()->fetch_assoc()) {
                    throw new Exception("Invalid category selected.");
                }

                $check->close();

                // Insert Product
                $type = "local";
                $status = "active";

                $stmt = $conn->prepare("
                    INSERT INTO products
                    (product_name, category_id, product_type, price, status)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $stmt->bind_param(
                    "sisds",
                    $productName,
                    $categoryId,
                    $type,
                    $price,
                    $status
                );

                $stmt->execute();

                $productId = $conn->insert_id;
                $stmt->close();

                // Insert Inventory
                $inventory = $conn->prepare("
                    INSERT INTO inventory
                    (product_id, branch_id, quantity)
                    VALUES (?, ?, ?)
                ");

                $inventory->bind_param(
                    "iii",
                    $productId,
                    $branchId,
                    $quantity
                );

                $inventory->execute();
                $inventory->close();

                $conn->commit();

                $message = "Product added successfully.";

            } catch (Throwable $e) {

                $conn->rollback();
                throw $e;
            }
        }
    }

    // Load Categories
    $categoryResult = $conn->query("
        SELECT category_id, category_name
        FROM categories
        ORDER BY category_name
    ");

    while ($row = $categoryResult->fetch_assoc()) {
        $categories[] = $row;
    }

    // Load Branch Products
    $stmt = $conn->prepare("
        SELECT
            p.product_id,
            p.product_name,
            p.product_type,
            p.price,
            c.category_name,
            i.quantity
        FROM products p
        INNER JOIN inventory i
            ON p.product_id = i.product_id
        LEFT JOIN categories c
            ON p.category_id = c.category_id
        WHERE i.branch_id = ?
        ORDER BY p.product_id DESC
    ");

    $stmt->bind_param("i", $branchId);
    $stmt->execute();

    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $products[] = $row;
    }

    $stmt->close();
    $conn->close();

} catch (Throwable $e) {

    $error = $e->getMessage();
}

// Summary calculations
$totalProducts = count($products);
$localProducts = 0;
$sharedProducts = 0;
$totalStock = 0;
$lowStockProducts = 0;
$outOfStockProducts = 0;

foreach ($products as $item) {

    $totalStock += (int) $item['quantity'];

    if ($item['product_type'] === 'local') {
        $localProducts++;
    } else {
        $sharedProducts++;
    }

    if ((int) $item['quantity'] <= 0) {
        $outOfStockProducts++;
    } elseif ((int) $item['quantity'] <= 20) {
        $lowStockProducts++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Product Management | Branch Manager</title>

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

        .content-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            padding: 24px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(23,43,77,.03);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 17px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            font-size: 12px;
            font-weight: 600;
            color: #43516a;
        }

        .form-group input,
        .form-group select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            background: #fff;
            color: #26344a;
            font-size: 13px;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #496b98;
            box-shadow: 0 0 0 3px rgba(73,107,152,.10);
        }

        .form-note {
            font-size: 11px;
            color: #8995a5;
            margin-top: 4px;
        }

        .primary-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #29466b;
            color: #fff;
            border: none;
            border-radius: 7px;
            padding: 11px 20px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            margin-top: 18px;
        }

        .primary-btn:hover {
            background: #172b4d;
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
            min-width: 850px;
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

        .delete-btn {
            background: #fff0f0;
            border: 1px solid #f1caca;
            color: #b43d3d;
            border-radius: 6px;
            padding: 7px 11px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
        }

        .delete-btn:hover {
            background: #b43d3d;
            color: #fff;
        }

        .shared-label {
            color: #8a96a6;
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

            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 450px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .content-card {
                padding: 17px;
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

        <a href="product.php" class="active">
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
                <h1>Product Management</h1>
                <p>Manage products available in your branch.</p>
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
            <h2>Branch Product Management</h2>
            <p>
                Current Branch:
                <strong><?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?></strong>
                &nbsp; | &nbsp;
                Manage local products and monitor shared product stock.
            </p>
        </section>


        <!-- ALERTS -->

        <?php if ($message): ?>
            <div class="alert success">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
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
                <h3>TOTAL PRODUCTS</h3>
                <div class="stat-value"><?= $totalProducts ?></div>
                <p>Products in this branch</p>
            </div>

            <div class="stat-card">
                <h3>LOCAL PRODUCTS</h3>
                <div class="stat-value"><?= $localProducts ?></div>
                <p>Products created by this branch</p>
            </div>

            <div class="stat-card">
                <h3>SHARED PRODUCTS</h3>
                <div class="stat-value"><?= $sharedProducts ?></div>
                <p>Products shared across branches</p>
            </div>

            <div class="stat-card">
                <h3>TOTAL STOCK UNITS</h3>
                <div class="stat-value"><?= number_format($totalStock) ?></div>
                <p>
                    <?= $lowStockProducts ?> low stock /
                    <?= $outOfStockProducts ?> out of stock
                </p>
            </div>

        </div>


        <!-- ADD PRODUCT FORM -->

        <h2 class="section-heading">Add New Local Product</h2>

        <p class="section-description">
            Add a product that belongs to your branch.
        </p>

        <section class="content-card">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-grid">

                    <div class="form-group">
                        <label for="product_name">Product Name</label>

                        <input
                            type="text"
                            id="product_name"
                            name="product_name"
                            placeholder="Enter product name"
                            maxlength="150"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="category_id">Category</label>

                        <select id="category_id" name="category_id" required>
                            <option value="">Select Category</option>

                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int)$category['category_id'] ?>">
                                    <?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="price">Selling Price (Rs.)</label>

                        <input
                            type="number"
                            id="price"
                            name="price"
                            min="0.01"
                            step="0.01"
                            placeholder="Enter product price"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="quantity">Initial Stock Quantity</label>

                        <input
                            type="number"
                            id="quantity"
                            name="quantity"
                            min="0"
                            step="1"
                            placeholder="Enter initial quantity"
                            required
                        >

                        <span class="form-note">
                            Enter 0 if the product currently has no stock.
                        </span>
                    </div>

                </div>

                <button type="submit" class="primary-btn">
                    + Add Local Product
                </button>

            </form>

        </section>


        <!-- PRODUCT TABLE -->

        <h2 class="section-heading">Products Available in This Branch</h2>

        <p class="section-description">
            View local and shared products with their current stock quantities.
        </p>

        <section class="table-card">

            <div class="table-header">
                <h2>Branch Product List</h2>
                <p>
                    Total Records: <?= $totalProducts ?>
                </p>
            </div>

            <div class="table-responsive">

                <table>

                    <thead>
                        <tr>
                            <th>Product ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Product Type</th>
                            <th>Price</th>
                            <th>Stock</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($products) > 0): ?>

                            <?php foreach ($products as $product): ?>

                                <?php
                                $quantity = (int)$product['quantity'];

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

                                $isLocal = ($product['product_type'] === 'local');
                                ?>

                                <tr>

                                    <td>
                                        #<?= (int)$product['product_id'] ?>
                                    </td>

                                    <td>
                                        <span class="product-name">
                                            <?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($product['category_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                    <td>
                                        <span class="type-badge <?= $isLocal ? 'type-local' : 'type-shared' ?>">
                                            <?= htmlspecialchars(ucfirst($product['product_type']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>
                                        Rs. <?= number_format((float)$product['price'], 2) ?>
                                    </td>

                                    <td>
                                        <strong><?= number_format($quantity) ?></strong>
                                        <br>
                                        <span class="stock-badge <?= $stockClass ?>">
                                            <?= $stockLabel ?>
                                        </span>
                                    </td>

                                    <td>

                                        <?php if ($isLocal): ?>

                                            <form
                                                method="POST"
                                                onsubmit="return confirm('Are you sure you want to delete this local product?');"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="action"
                                                    value="delete_product"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="product_id"
                                                    value="<?= (int)$product['product_id'] ?>"
                                                >

                                                <button type="submit" class="delete-btn">
                                                    Delete
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="shared-label">
                                                Protected
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="empty-state">
                                    No products available in this branch.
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
