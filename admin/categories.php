
<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

// Super Admin Access
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'super_admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branches = ['Faisalabad', 'Lahore', 'Karachi'];

$categories = [];
$success = '';
$error = '';

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// HANDLE POST ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please try again.";

    } else {

        $action = $_POST['action'] ?? '';

        // ADD NEW CATEGORY
        if ($action === 'add') {

            $categoryName = trim($_POST['category_name'] ?? '');

            if ($categoryName === '') {

                $error = "Please enter a category name.";

            } else {

                $connections = [];
                $startedTransactions = [];

                try {

                    foreach ($branches as $branch) {
                        $connections[$branch] = getConnection($branch);
                    }

                    // Check duplicate category
                    foreach ($connections as $conn) {

                        $stmt = $conn->prepare(
                            "SELECT category_id
                             FROM categories
                             WHERE category_name = ?
                             LIMIT 1"
                        );

                        $stmt->bind_param("s", $categoryName);
                        $stmt->execute();

                        $result = $stmt->get_result();
                        $exists = $result->num_rows > 0;

                        $stmt->close();

                        if ($exists) {
                            throw new Exception("Category already exists.");
                        }
                    }

                    // Generate common category ID
                    $maxCategoryId = 0;

                    foreach ($connections as $conn) {

                        $result = $conn->query(
                            "SELECT COALESCE(MAX(category_id), 0) AS max_id
                             FROM categories"
                        );

                        $row = $result->fetch_assoc();

                        $maxCategoryId = max(
                            $maxCategoryId,
                            (int)$row['max_id']
                        );
                    }

                    $newCategoryId = $maxCategoryId + 1;

                    // Start transactions
                    foreach ($connections as $branch => $conn) {

                        $conn->begin_transaction();
                        $startedTransactions[] = $branch;
                    }

                    // Insert in all three databases
                    foreach ($connections as $conn) {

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

                    foreach ($connections as $conn) {
                        $conn->commit();
                    }

                    $success = "Category added successfully in all three branches.";

                } catch (Throwable $e) {

                    foreach ($startedTransactions as $branch) {
                        try {
                            $connections[$branch]->rollback();
                        } catch (Throwable $rollbackError) {
                            // Ignore rollback errors
                        }
                    }

                    $error = $e->getMessage() === "Category already exists."
                        ? "This category already exists."
                        : "Unable to add category. Please check database connections.";

                } finally {

                    foreach ($connections as $conn) {
                        $conn->close();
                    }
                }
            }
        }

        // DELETE CATEGORY
        elseif ($action === 'delete') {

            $categoryId = (int)($_POST['category_id'] ?? 0);
            $categoryName = trim($_POST['category_name'] ?? '');

            if ($categoryId <= 0 || $categoryName === '') {

                $error = "Invalid category selected.";

            } else {

                $connections = [];
                $startedTransactions = [];

                try {

                    // Connect to all three databases
                    foreach ($branches as $branch) {
                        $connections[$branch] = getConnection($branch);
                    }

                    // Verify category exists and is consistent
                    foreach ($connections as $branch => $conn) {

                        $stmt = $conn->prepare(
                            "SELECT category_name
                             FROM categories
                             WHERE category_id = ?"
                        );

                        $stmt->bind_param("i", $categoryId);
                        $stmt->execute();

                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();

                        $stmt->close();

                        if (
                            !$row ||
                            $row['category_name'] !== $categoryName
                        ) {
                            throw new Exception(
                                "Category mismatch in " . $branch . " database."
                            );
                        }
                    }

                    // Check linked products in every database
                    foreach ($connections as $branch => $conn) {

                        $stmt = $conn->prepare(
                            "SELECT COUNT(*) AS total
                             FROM products
                             WHERE category_id = ?"
                        );

                        $stmt->bind_param("i", $categoryId);
                        $stmt->execute();

                        $result = $stmt->get_result();
                        $row = $result->fetch_assoc();

                        $stmt->close();

                        if ((int)$row['total'] > 0) {
                            throw new Exception(
                                "Category is being used by products in " . $branch . " branch."
                            );
                        }
                    }

                    // Start transactions
                    foreach ($connections as $branch => $conn) {

                        $conn->begin_transaction();
                        $startedTransactions[] = $branch;
                    }

                    // Delete category from all databases
                    foreach ($connections as $conn) {

                        $stmt = $conn->prepare(
                            "DELETE FROM categories
                             WHERE category_id = ?"
                        );

                        $stmt->bind_param("i", $categoryId);
                        $stmt->execute();

                        if ($stmt->affected_rows !== 1) {
                            throw new Exception("Category deletion failed.");
                        }

                        $stmt->close();
                    }

                    // Commit transactions
                    foreach ($connections as $conn) {
                        $conn->commit();
                    }

                    $success = "Category deleted successfully from all three databases.";

                } catch (Throwable $e) {

                    foreach ($startedTransactions as $branch) {
                        try {
                            $connections[$branch]->rollback();
                        } catch (Throwable $rollbackError) {
                            // Ignore rollback errors
                        }
                    }

                    if (strpos($e->getMessage(), 'Category is being used') === 0) {
                        $error = $e->getMessage() . " Please reassign or remove its products first.";
                    } elseif (strpos($e->getMessage(), 'Category mismatch') === 0) {
                        $error = "Category data is inconsistent across branches. Deletion cancelled.";
                    } else {
                        $error = "Unable to delete category. Please check database connections and linked records.";
                    }

                } finally {

                    foreach ($connections as $conn) {
                        $conn->close();
                    }
                }
            }
        }
    }
}


// FETCH CATEGORIES FROM ALL BRANCHES
foreach ($branches as $branch) {

    try {

        $conn = getConnection($branch);

        $result = $conn->query(
            "SELECT category_id, category_name
             FROM categories
             ORDER BY category_id ASC"
        );

        while ($row = $result->fetch_assoc()) {

            $row['branch_name'] = $branch;
            $categories[] = $row;
        }

        $conn->close();

    } catch (Throwable $e) {

        $error = $error ?: "Unable to load categories from " . $branch . " database.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Category Management | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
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

        .category-form {
            display: flex;
            align-items: end;
            gap: 15px;
            flex-wrap: wrap;
        }

        .category-form .form-group {
            flex: 1;
            min-width: 220px;
        }

        .category-form label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #344563;
        }

        .category-form input {
            width: 100%;
            box-sizing: border-box;
        }

        .category-form button {
            min-height: 43px;
            white-space: nowrap;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        .table-wrapper table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .table-wrapper th,
        .table-wrapper td {
            padding: 14px 16px;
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
            font-size: 14px;
        }

        .table-wrapper tbody tr:hover {
            background: #F8FAFD;
        }

        .branch-label {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: #EAF1FC;
            color: #315D9B;
            font-size: 12px;
            font-weight: 600;
        }

        .delete-button {
            background: #DC3545;
            color: white;
            border: none;
            border-radius: 6px;
            padding: 8px 13px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
        }

        .delete-button:hover {
            background: #B52A37;
        }

        .action-form {
            display: inline-block;
            margin: 0;
        }

        .empty-state {
            text-align: center !important;
            padding: 30px !important;
            color: #8993A4 !important;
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

        @media (max-width: 600px) {
            .content-card {
                padding: 17px;
            }

            .category-form {
                align-items: stretch;
                flex-direction: column;
            }

            .category-form button {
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

    <a href="/multi-store-retail/admin/users.php" >
        <span>♙</span> User Management
    </a>

    <a href="/multi-store-retail/admin/products.php">
        <span>▤</span> Product Management
    </a>

    <a href="/multi-store-retail/admin/categories.php" class="active">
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

            <div>
                <h1>Category Management</h1>

                <p class="page-subtitle">
                    Manage product categories across all retail branches.
                </p>
            </div>

        </div>


        <!-- MESSAGES -->
        <?php if ($success): ?>
            <div class="success">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>


        <!-- ADD CATEGORY -->
        <div class="content-card">

            <h2>Add New Category</h2>

            <div class="info-note">
                <strong>Shared Categories:</strong>
                A new category will be added to Faisalabad, Lahore and Karachi databases.
            </div>

            <form method="POST" class="category-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <input type="hidden" name="action" value="add">

                <div class="form-group">

                    <label for="category_name">
                        Category Name
                    </label>

                    <input
                        type="text"
                        id="category_name"
                        name="category_name"
                        placeholder="Enter category name"
                        maxlength="100"
                        required
                    >

                </div>

                <button type="submit">
                    + Add Category
                </button>

            </form>

        </div>


        <!-- CATEGORY TABLE -->
        <div class="content-card">

            <h2>Registered Categories</h2>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Category ID</th>
                            <th>Category Name</th>
                            <th>Database Branch</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($categories)): ?>

                        <?php foreach ($categories as $category): ?>

                            <tr>

                                <td>
                                    #<?php echo (int)$category['category_id']; ?>
                                </td>

                                <td>
                                    <strong>
                                        <?php echo htmlspecialchars($category['category_name']); ?>
                                    </strong>
                                </td>

                                <td>
                                    <span class="branch-label">
                                        <?php echo htmlspecialchars($category['branch_name']); ?>
                                    </span>
                                </td>

                                <td>

                                    <form
                                        method="POST"
                                        class="action-form"
                                        onsubmit="return confirm('This category will be deleted from all three branch databases. Continue?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                        >

                                        <input type="hidden" name="action" value="delete">

                                        <input
                                            type="hidden"
                                            name="category_id"
                                            value="<?php echo (int)$category['category_id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="category_name"
                                            value="<?php echo htmlspecialchars($category['category_name']); ?>"
                                        >

                                        <button type="submit" class="delete-button">
                                            Delete
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="empty-state">
                                No categories found.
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
