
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
    'Faisalabad' => 1,
    'Lahore' => 2,
    'Karachi' => 3
];

$message = "";
$error = "";
$customers = [];

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Handle Customer Actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? '';
        $branch = $_POST['branch'] ?? '';

        if (!isset($branches[$branch])) {

            $error = "Please select a valid branch.";

        } else {

            try {

                $conn = getConnection($branch);

                // Add Customer
                if ($action === 'add') {

                    $customerName = trim($_POST['customer_name'] ?? '');
                    $phone = trim($_POST['phone'] ?? '');

                    if ($customerName === "") {

                        $error = "Customer name is required.";

                    } else {

                        $stmt = $conn->prepare("
                            INSERT INTO customers (customer_name, phone)
                            VALUES (?, ?)
                        ");

                        $stmt->bind_param("ss", $customerName, $phone);

                        if ($stmt->execute()) {
                            $message = "Customer added successfully.";
                        } else {
                            $error = "Unable to add customer.";
                        }

                        $stmt->close();
                    }

                // Delete Customer
                } elseif ($action === 'delete') {

                    $customerId = filter_var(
                        $_POST['customer_id'] ?? '',
                        FILTER_VALIDATE_INT
                    );

                    if ($customerId === false || $customerId < 1) {

                        $error = "Invalid customer selected.";

                    } else {

                        // Check whether customer has sales history
                        $check = $conn->prepare("
                            SELECT sale_id
                            FROM sales
                            WHERE customer_id = ?
                            LIMIT 1
                        ");

                        $check->bind_param("i", $customerId);
                        $check->execute();

                        $salesResult = $check->get_result();

                        if ($salesResult->num_rows > 0) {

                            $error = "This customer has sales history and cannot be deleted. Sales records must be protected.";

                        } else {

                            $check->close();

                            $delete = $conn->prepare("
                                DELETE FROM customers
                                WHERE customer_id = ?
                            ");

                            $delete->bind_param("i", $customerId);

                            if (
                                $delete->execute() &&
                                $delete->affected_rows === 1
                            ) {
                                $message = "Customer deleted successfully from " . $branch . " branch.";
                            } else {
                                $error = "Customer not found or could not be deleted.";
                            }

                            $delete->close();
                            $check = null;
                        }

                        if ($check instanceof mysqli_stmt) {
                            $check->close();
                        }
                    }

                } else {

                    $error = "Invalid customer action.";
                }

                $conn->close();

            } catch (Throwable $e) {

                $error = "Unable to process customer request. The customer may be linked to existing records.";

                if (isset($conn)) {
                    $conn->close();
                }
            }
        }
    }
}

// Fetch Customers From All Branches
foreach ($branches as $branchName => $branchId) {

    try {

        $conn = getConnection($branchName);

        $result = $conn->query("
            SELECT customer_id, customer_name, phone
            FROM customers
            ORDER BY customer_id DESC
        ");

        while ($row = $result->fetch_assoc()) {
            $row['branch'] = $branchName;
            $customers[] = $row;
        }

        $conn->close();

    } catch (Throwable $e) {
        // Continue if one branch is unavailable
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Management | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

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

    <a href="/multi-store-retail/admin/categories.php">
        <span>▧</span> Category Management
    </a>

    <a href="/multi-store-retail/admin/inventory.php">
        <span>▣</span> Inventory Management
    </a>

    <a href="/multi-store-retail/admin/customers.php" class="active">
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
                <h1>Customer Management</h1>
                <p>Manage customer records across all retail branches.</p>
            </div>

            <span class="status-badge">Super Admin</span>

        </div>

        <!-- ALERTS -->

        <?php if ($message): ?>
            <div class="alert success">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- CUSTOMER SUMMARY -->

        <section class="content-section">

            <div class="dashboard-menu">

                <div class="menu-card">
                    <h3>Total Customers</h3>
                    <h2><?= number_format(count($customers)) ?></h2>
                    <p>Across available branches</p>
                </div>

                <div class="menu-card">
                    <h3>Faisalabad</h3>
                    <h2>
                        <?= count(array_filter($customers, fn($c) => $c['branch'] === 'Faisalabad')) ?>
                    </h2>
                    <p>Branch customers</p>
                </div>

                <div class="menu-card">
                    <h3>Lahore & Karachi</h3>
                    <h2>
                        <?= count(array_filter($customers, fn($c) => in_array($c['branch'], ['Lahore', 'Karachi']))) ?>
                    </h2>
                    <p>Combined customers</p>
                </div>

            </div>

        </section>

        <!-- ADD CUSTOMER -->

        <section class="content-section">

            <div class="section-heading">
                <div>
                    <h2>Add New Customer</h2>
                    <p>Create a customer record in the selected branch database.</p>
                </div>
            </div>

            <div class="content-card">

                <div class="info-note">
                    <strong>Branch-specific records:</strong>
                    Each customer is saved only in the selected branch database.
                </div>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                    >

                    <input type="hidden" name="action" value="add">

                    <div class="form-grid">

                        <div class="form-group">

                            <label>Customer Name</label>

                            <input
                                type="text"
                                name="customer_name"
                                placeholder="Enter customer name"
                                maxlength="100"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label>Phone Number</label>

                            <input
                                type="text"
                                name="phone"
                                placeholder="Enter phone number"
                            >

                        </div>

                        <div class="form-group">

                            <label>Select Branch</label>

                            <select name="branch" required>

                                <option value="">Select Branch</option>

                                <option value="Faisalabad">Faisalabad</option>
                                <option value="Lahore">Lahore</option>
                                <option value="Karachi">Karachi</option>

                            </select>

                        </div>

                    </div>

                    <div class="form-actions">
                        <button type="submit">+ Add Customer</button>
                    </div>

                </form>

            </div>

        </section>

        <!-- CUSTOMER RECORDS -->

        <section class="content-section">

            <div class="section-heading">

                <div>
                    <h2>All Customers</h2>
                    <p>Customer records retrieved from all available branch databases.</p>
                </div>

                <span class="record-count">
                    <?= number_format(count($customers)) ?> Records
                </span>

            </div>

            <div class="content-card">

                <div class="table-container">

                    <table>

                        <thead>
                            <tr>
                                <th>Customer ID</th>
                                <th>Customer Name</th>
                                <th>Phone Number</th>
                                <th>Branch</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (count($customers) > 0): ?>

                            <?php foreach ($customers as $customer): ?>

                                <tr>

                                    <td>
                                        <strong>#<?= (int)$customer['customer_id'] ?></strong>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($customer['customer_name']) ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($customer['phone'] ?? '') ?: '—' ?>
                                    </td>

                                    <td>
                                        <span class="badge">
                                            <?= htmlspecialchars($customer['branch']) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Are you sure you want to delete this customer? Customers with sales history cannot be deleted.');"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                                            >

                                            <input type="hidden" name="action" value="delete">

                                            <input
                                                type="hidden"
                                                name="customer_id"
                                                value="<?= (int)$customer['customer_id'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="branch"
                                                value="<?= htmlspecialchars($customer['branch']) ?>"
                                            >

                                            <button type="submit" class="btn-danger">
                                                Delete
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" class="empty-state">
                                    No customers found.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

        <footer class="page-footer">
            Multi-Store Retail Sales Management System
        </footer>

    </main>

</div>

</body>
</html>
