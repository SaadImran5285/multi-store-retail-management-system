
<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'branch_manager'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];

$message = "";
$error = "";
$categories = [];

// Distributed branch databases
$branchNames = ['Faisalabad', 'Lahore', 'Karachi'];

// CSRF Protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Add Category
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";
    } else {

        $categoryName = trim($_POST['category_name'] ?? '');

        if ($categoryName === '') {

            $error = "Category name is required.";

        } else {

            $connections = [];
            $committed = [];

            try {

                // Connect to all three databases
                foreach ($branchNames as $server) {
                    $connections[$server] = getConnection($server);
                }

                // Check duplicate in every database
                foreach ($connections as $server => $conn) {

                    $check = $conn->prepare(
                        "SELECT category_id
                         FROM categories
                         WHERE LOWER(category_name) = LOWER(?)"
                    );

                    $check->bind_param("s", $categoryName);
                    $check->execute();

                    if ($check->get_result()->fetch_assoc()) {

                        $check->close();

                        throw new Exception(
                            "This category already exists in " . $server . "."
                        );
                    }

                    $check->close();
                }

                // Generate same category ID
                $maxId = 0;

                foreach ($connections as $conn) {

                    $result = $conn->query(
                        "SELECT COALESCE(MAX(category_id), 0) AS max_id
                         FROM categories"
                    );

                    $row = $result->fetch_assoc();

                    $maxId = max($maxId, (int)$row['max_id']);
                }

                $newCategoryId = $maxId + 1;

                // Start transactions
                foreach ($connections as $conn) {
                    $conn->begin_transaction();
                }

                // Insert category in all three databases
                foreach ($connections as $server => $conn) {

                    $stmt = $conn->prepare(
                        "INSERT INTO categories
                         (category_id, category_name)
                         VALUES (?, ?)"
                    );

                    $stmt->bind_param(
                        "is",
                        $newCategoryId,
                        $categoryName
                    );

                    $stmt->execute();
                    $stmt->close();
                }

                // Commit all databases
                foreach ($connections as $server => $conn) {

                    $conn->commit();
                    $committed[] = $server;
                }

                $message = "Category added successfully to all branches.";

            } catch (Throwable $e) {

                // Rollback databases that have not committed
                foreach ($connections as $server => $conn) {

                    if (!in_array($server, $committed, true)) {

                        try {
                            $conn->rollback();
                        } catch (Throwable $ignored) {
                        }
                    }
                }

                $error = $e->getMessage();

            } finally {

                foreach ($connections as $conn) {
                    $conn->close();
                }
            }
        }
    }
}

// Load categories from selected branch
try {

    $conn = getConnection($branch);

    $result = $conn->query(
        "SELECT category_id, category_name
         FROM categories
         ORDER BY category_id DESC"
    );

    while ($row = $result->fetch_assoc()) {
        $categories[] = $row;
    }

    $conn->close();

} catch (Throwable $e) {

    $error = "Unable to load categories from branch database.";
}

$totalCategories = count($categories);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Category Management | Branch Manager</title>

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
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            padding: 20px;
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

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-width: 600px;
        }

        .form-group label {
            font-size: 12px;
            font-weight: 600;
            color: #43516a;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            background: #fff;
            color: #26344a;
            font-size: 13px;
            outline: none;
        }

        .form-group input:focus {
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
            min-width: 500px;
            background: #fff;
        }

        thead {
            background: #f7f9fc;
        }

        th {
            padding: 14px 16px;
            color: #68768b;
            font-size: 11px;
            font-weight: 700;
            text-align: left;
            white-space: nowrap;
            border-bottom: 1px solid #e9edf3;
        }

        td {
            padding: 15px 16px;
            font-size: 12px;
            color: #43516a;
            border-bottom: 1px solid #edf0f4;
        }

        tbody tr:hover {
            background: #fafbfd;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        .category-id {
            font-weight: 600;
            color: #29466b;
        }

        .category-name {
            font-weight: 600;
            color: #172b4d;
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

        @media (max-width: 900px) {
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

        <a href="product.php">
            <span class="menu-icon">▤</span>
            Product Management
        </a>

        <a href="categories.php" class="active">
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
                <h1>Category Management</h1>
                <p>Manage product categories across all branches.</p>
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
            <h2>Category Management</h2>
            <p>
                Current Branch:
                <strong><?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?></strong>
                &nbsp; | &nbsp;
                New categories are distributed to all three branch databases.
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


        <!-- SUMMARY -->

        <div class="stats-grid">

            <div class="stat-card">
                <h3>TOTAL CATEGORIES</h3>
                <div class="stat-value"><?= $totalCategories ?></div>
                <p>Available in your branch database</p>
            </div>

            <div class="stat-card">
                <h3>CONNECTED BRANCHES</h3>
                <div class="stat-value">3</div>
                <p>Faisalabad, Lahore and Karachi</p>
            </div>

            <div class="stat-card">
                <h3>DISTRIBUTION</h3>
                <div class="stat-value">Enabled</div>
                <p>Category insertion across branches</p>
            </div>

        </div>


        <!-- ADD CATEGORY -->

        <h2 class="section-heading">Add New Category</h2>

        <p class="section-description">
            Create a category that will be available across all branch databases.
        </p>

        <section class="content-card">

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-group">

                    <label for="category_name">Category Name</label>

                    <input
                        type="text"
                        id="category_name"
                        name="category_name"
                        placeholder="Enter category name"
                        maxlength="150"
                        required
                    >

                    <span class="form-note">
                        The category will be inserted into Faisalabad, Lahore and Karachi databases.
                    </span>

                </div>

                <button type="submit" class="primary-btn">
                    + Add Category
                </button>

            </form>

        </section>


        <!-- CATEGORY TABLE -->

        <h2 class="section-heading">Available Categories</h2>

        <p class="section-description">
            Categories currently loaded from your assigned branch database.
        </p>

        <section class="table-card">

            <div class="table-header">
                <h2>Branch Category List</h2>
                <p>Total Records: <?= $totalCategories ?></p>
            </div>

            <div class="table-responsive">

                <table>

                    <thead>
                        <tr>
                            <th>Category ID</th>
                            <th>Category Name</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($categories) > 0): ?>

                            <?php foreach ($categories as $category): ?>

                                <tr>

                                    <td class="category-id">
                                        #<?= (int)$category['category_id'] ?>
                                    </td>

                                    <td class="category-name">
                                        <?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="2" class="empty-state">
                                    No categories found in this branch.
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
