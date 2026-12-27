
<?php
session_start();

require_once "../config/connection.php";

// Branch Manager Access Only
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'branch_manager'
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$conn = getConnection($branch);

$success = "";
$error = "";

// Add Customer
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $customerName = trim($_POST['customer_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if ($customerName === '') {

            $error = "Customer name is required.";

        } elseif (strlen($customerName) > 100) {

            $error = "Customer name cannot exceed 100 characters.";

        } elseif (strlen($phone) > 20) {

            $error = "Phone number cannot exceed 20 characters.";

        } else {

            $stmt = $conn->prepare("
                INSERT INTO customers (customer_name, phone)
                VALUES (?, ?)
            ");

            $stmt->bind_param("ss", $customerName, $phone);

            if ($stmt->execute()) {
                $success = "Customer added successfully.";
            } else {
                $error = "Unable to add customer.";
            }

            $stmt->close();
        }
    }
}

// Fetch Branch Customers
$result = $conn->query("
    SELECT customer_id, customer_name, phone
    FROM customers
    ORDER BY customer_id DESC
");

$customers = [];

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $customers[] = $row;
    }
}

$totalCustomers = count($customers);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Management | Branch Manager</title>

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

        /* ALERTS */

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

        /* SUMMARY */

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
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
            font-size: 26px;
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

        /* FORM */

        .form-card,
        .table-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(23,43,77,.03);
            margin-bottom: 28px;
        }

        .card-header {
            padding: 20px 22px;
            border-bottom: 1px solid #edf0f4;
        }

        .card-header h2 {
            margin: 0;
            font-size: 17px;
            color: #172b4d;
        }

        .card-header p {
            margin: 6px 0 0;
            font-size: 11px;
            color: #8995a5;
        }

        .customer-form {
            padding: 22px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            color: #526078;
            font-size: 12px;
            font-weight: 600;
        }

        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            font-size: 13px;
            outline: none;
        }

        .form-group input:focus {
            border-color: #496b98;
            box-shadow: 0 0 0 2px rgba(73,107,152,.08);
        }

        .form-note {
            color: #8995a5;
            font-size: 10px;
            margin-top: 4px;
        }

        .form-actions {
            margin-top: 20px;
        }

        .submit-btn {
            background: #29466b;
            color: #fff;
            border: none;
            padding: 12px 20px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: #172b4d;
        }

        /* TABLE */

        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
            background: #fff;
        }

        thead {
            background: #f7f9fc;
        }

        th {
            padding: 14px 18px;
            color: #68768b;
            font-size: 11px;
            font-weight: 700;
            text-align: left;
            white-space: nowrap;
            border-bottom: 1px solid #e9edf3;
        }

        td {
            padding: 14px 18px;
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

        .customer-name {
            font-weight: 600;
            color: #172b4d;
        }

        .customer-id {
            color: #7d8ba0;
            font-weight: 600;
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

        <a href="inventory.php">
            <span class="menu-icon">▣</span>
            Inventory Management
        </a>

        <a href="customers.php" class="active">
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
                <h1>Customer Management</h1>
                <p>Add and view customers registered in your branch.</p>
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

            <h2>Branch Customer Overview</h2>

            <p>
                Current Branch:
                <strong><?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?></strong>
                &nbsp; | &nbsp;
                Manage customers belonging to your branch.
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


        <!-- SUMMARY -->

        <div class="stats-grid">

            <div class="stat-card">
                <h3>TOTAL CUSTOMERS</h3>

                <div class="stat-value">
                    <?= number_format($totalCustomers) ?>
                </div>

                <p>Customers registered in this branch</p>
            </div>

            <div class="stat-card">
                <h3>BRANCH LOCATION</h3>

                <div class="stat-value" style="font-size:21px;">
                    <?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?>
                </div>

                <p>Customer database for this branch</p>
            </div>

        </div>


        <!-- ADD CUSTOMER -->

        <h2 class="section-heading">Add New Customer</h2>

        <p class="section-description">
            Enter customer details to register a new customer.
        </p>

        <section class="form-card">

            <div class="card-header">
                <h2>Customer Information</h2>
                <p>Fields marked as required must be completed.</p>
            </div>

            <form method="POST" class="customer-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                >

                <div class="form-grid">

                    <div class="form-group">

                        <label for="customer_name">
                            Customer Name *
                        </label>

                        <input
                            type="text"
                            id="customer_name"
                            name="customer_name"
                            placeholder="Enter customer name"
                            maxlength="100"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="phone">
                            Phone Number
                        </label>

                        <input
                            type="text"
                            id="phone"
                            name="phone"
                            placeholder="Enter phone number"
                            maxlength="20"
                        >

                        <span class="form-note">
                            Phone number is optional.
                        </span>

                    </div>

                </div>

                <div class="form-actions">

                    <button type="submit" class="submit-btn">
                        + Add Customer
                    </button>

                </div>

            </form>

        </section>


        <!-- CUSTOMER LIST -->

        <h2 class="section-heading">Customer List</h2>

        <p class="section-description">
            All customers registered in your current branch.
        </p>

        <section class="table-card">

            <div class="card-header">

                <h2>Registered Customers</h2>

                <p>
                    Total Customers: <?= number_format($totalCustomers) ?>
                </p>

            </div>

            <div class="table-responsive">

                <table>

                    <thead>
                        <tr>
                            <th>Customer ID</th>
                            <th>Customer Name</th>
                            <th>Phone Number</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if ($totalCustomers > 0): ?>

                            <?php foreach ($customers as $row): ?>

                                <tr>

                                    <td>
                                        <span class="customer-id">
                                            #<?= (int)$row['customer_id'] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="customer-name">
                                            <?= htmlspecialchars($row['customer_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($row['phone'] ?? '', ENT_QUOTES, 'UTF-8') ?: 'Not provided' ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="3" class="empty-state">
                                    No customers found in this branch.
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
