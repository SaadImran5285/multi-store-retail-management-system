
<?php
session_start();

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    !in_array($_SESSION['role'], ['branch_manager', 'cashier'], true)
) {
    header("Location: ../auth/login.php");
    exit;
}

$fullName = htmlspecialchars($_SESSION['full_name'] ?? 'User', ENT_QUOTES, 'UTF-8');
$branchName = htmlspecialchars($_SESSION['branch'] ?? 'Branch', ENT_QUOTES, 'UTF-8');
$role = $_SESSION['role'];

$isManager = ($role === 'branch_manager');
$roleLabel = $isManager ? 'Branch Manager' : 'Cashier';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo $roleLabel; ?> Dashboard | Multi-Store Retail</title>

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
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 26px;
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
            box-shadow: 0 2px 8px rgba(23,43,77,.04);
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

        .welcome-card {
            background: linear-gradient(120deg, #172b4d, #31547e);
            border-radius: 12px;
            padding: 30px;
            color: white;
            margin-bottom: 28px;
            box-shadow: 0 5px 18px rgba(23,43,77,.10);
        }

        .welcome-card h2 {
            color: white;
            font-size: 23px;
            margin: 0 0 10px;
            padding: 0;
            border: none;
        }

        .welcome-card p {
            color: #dce6f3;
            font-size: 13px;
            margin: 0;
        }

        .section-heading {
            margin: 28px 0 7px;
            color: #172b4d;
            font-size: 19px;
        }

        .section-description {
            margin: 0 0 17px;
            color: #7b8798;
            font-size: 12px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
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
            margin: 0 0 13px;
            font-size: 12px;
            color: #8490a1;
            font-weight: 600;
        }

        .stat-value {
            font-size: 21px;
            font-weight: 700;
            color: #172b4d;
            overflow-wrap: anywhere;
        }

        .stat-card p {
            color: #9aa4b2;
            font-size: 11px;
            margin: 8px 0 0;
        }

        .dashboard-menu {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .module-card {
            display: flex;
            align-items: center;
            gap: 14px;
            background: #fff;
            padding: 18px;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            text-decoration: none;
            color: #26344a;
            transition: .2s;
            min-height: 75px;
        }

        .module-card:hover {
            border-color: #9aabc2;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(23,43,77,.06);
        }

        .module-icon {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #edf2f8;
            color: #29466b;
            border-radius: 9px;
            font-size: 18px;
            flex-shrink: 0;
        }

        .module-card strong {
            display: block;
            font-size: 13px;
            color: #172b4d;
        }

        .module-card small {
            display: block;
            color: #8a96a6;
            font-size: 11px;
            margin-top: 5px;
        }

        .footer {
            border-top: 1px solid #e5eaf0;
            margin-top: 35px;
            padding-top: 18px;
            text-align: center;
            color: #929cab;
            font-size: 11px;
        }

        @media (max-width: 900px) {
            .sidebar {
                width: 220px;
                min-width: 220px;
            }

            .main-content {
                padding: 22px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 650px) {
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

            .stats-grid,
            .dashboard-menu {
                grid-template-columns: 1fr;
            }

            .page-heading h1 {
                font-size: 21px;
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

        <a href="dashboard.php" class="active">
            <span class="menu-icon">▦</span>
            Dashboard
        </a>

        <?php if ($isManager): ?>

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

        <?php else: ?>

            <div class="menu-label">SALES OPERATIONS</div>

            <a href="new_sale.php">
                <span class="menu-icon">＋</span>
                New Sale
            </a>

            <a href="sales_history.php">
                <span class="menu-icon">▤</span>
                Sales History
            </a>

        <?php endif; ?>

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
                <h1><?php echo $roleLabel; ?> Dashboard</h1>

                <p>
                    <?php echo $isManager
                        ? 'Manage and monitor your branch operations.'
                        : 'Manage customer transactions and sales.'; ?>
                </p>
            </div>

            <div class="user-info">
                <strong><?php echo $fullName; ?></strong>
                <span><?php echo $roleLabel; ?></span>
            </div>

        </header>


        <!-- WELCOME -->

        <section class="welcome-card">

            <h2>Welcome, <?php echo $fullName; ?>!</h2>

            <p>
                You are currently working in
                <strong><?php echo $branchName; ?></strong> branch.
                <?php echo $isManager
                    ? 'You can manage and monitor your branch operations from this dashboard.'
                    : 'You can create sales and view your sales history from this dashboard.'; ?>
            </p>

        </section>


        <!-- BRANCH OVERVIEW -->

        <h2 class="section-heading">Branch Overview</h2>

        <p class="section-description">
            Your current branch and account information.
        </p>

        <div class="stats-grid">

            <div class="stat-card">
                <h3>CURRENT BRANCH</h3>
                <div class="stat-value"><?php echo $branchName; ?></div>
                <p>Your assigned branch</p>
            </div>

            <div class="stat-card">
                <h3>USER ROLE</h3>
                <div class="stat-value"><?php echo $roleLabel; ?></div>
                <p>
                    <?php echo $isManager
                        ? 'Branch management access'
                        : 'Sales operations access'; ?>
                </p>
            </div>

            <div class="stat-card">
                <h3>DATABASE STRUCTURE</h3>
                <div class="stat-value">Distributed</div>
                <p>Independent branch database</p>
            </div>

        </div>


        <!-- BRANCH MANAGER MODULES -->

        <?php if ($isManager): ?>

            <h2 class="section-heading">Branch Management</h2>

            <p class="section-description">
                Manage products, categories, inventory and customer records.
            </p>

            <div class="dashboard-menu">

                <a href="product.php" class="module-card">
                    <span class="module-icon">▤</span>
                    <span>
                        <strong>Product Management</strong>
                        <small>Manage branch products</small>
                    </span>
                </a>

                <a href="categories.php" class="module-card">
                    <span class="module-icon">▧</span>
                    <span>
                        <strong>Category Management</strong>
                        <small>Manage product categories</small>
                    </span>
                </a>

                <a href="inventory.php" class="module-card">
                    <span class="module-icon">▣</span>
                    <span>
                        <strong>Inventory Management</strong>
                        <small>Monitor branch stock</small>
                    </span>
                </a>

                <a href="customers.php" class="module-card">
                    <span class="module-icon">♧</span>
                    <span>
                        <strong>Customer Management</strong>
                        <small>Manage customer records</small>
                    </span>
                </a>

            </div>

        <?php endif; ?>


        <!-- SALES MODULES -->

        <h2 class="section-heading">
            <?php echo $isManager ? 'Sales & Reports' : 'Sales Operations'; ?>
        </h2>

        <p class="section-description">
            <?php echo $isManager
                ? 'Manage sales transactions and review branch performance.'
                : 'Create new sales and view previous transactions.'; ?>
        </p>

        <div class="dashboard-menu">

            <a href="new_sale.php" class="module-card">
                <span class="module-icon">＋</span>
                <span>
                    <strong>New Sale</strong>
                    <small>Create a new customer transaction</small>
                </span>
            </a>

            <a href="sales_history.php" class="module-card">
                <span class="module-icon">▤</span>
                <span>
                    <strong>Sales History</strong>
                    <small>View previous sales transactions</small>
                </span>
            </a>

            <?php if ($isManager): ?>

                <a href="reports.php" class="module-card">
                    <span class="module-icon">▥</span>
                    <span>
                        <strong>Branch Reports</strong>
                        <small>Review branch sales performance</small>
                    </span>
                </a>

                <a href="../admin/low_stock.php" class="module-card">
                    <span class="module-icon">⚑</span>
                    <span>
                        <strong>Low Stock Alerts</strong>
                        <small>Monitor products with low stock</small>
                    </span>
                </a>

            <?php endif; ?>

        </div>


        <!-- FOOTER -->

        <footer class="footer">
            Multi-Store Retail Sales Management System
            | <?php echo $roleLabel; ?> Panel
        </footer>

    </main>

</div>

</body>
</html>
