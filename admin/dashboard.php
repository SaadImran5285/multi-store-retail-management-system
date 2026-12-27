
<?php
session_start();

// Super Admin Authentication
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'super_admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

$adminName = htmlspecialchars(
    $_SESSION['full_name'] ?? 'Administrator',
    ENT_QUOTES,
    'UTF-8'
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Super Admin Dashboard | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        /* Dashboard Header */

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .dashboard-header h1 {
            margin-bottom: 6px;
        }

        .dashboard-header p {
            color: #718096;
            font-size: 14px;
        }

        .admin-profile {
            display: flex;
            align-items: center;
            gap: 12px;
            background: #fff;
            border: 1px solid #e5eaf1;
            padding: 11px 16px;
            border-radius: 10px;
        }

        .profile-avatar {
            width: 40px;
            height: 40px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #eaf1fb;
            color: #29466b;
            border-radius: 50%;
            font-weight: 700;
            font-size: 17px;
        }

        .profile-details strong {
            display: block;
            color: #172b4d;
            font-size: 13px;
        }

        .profile-details span {
            display: block;
            color: #8290a3;
            font-size: 11px;
            margin-top: 3px;
        }

        /* Welcome Section */

        .welcome-panel {
            background: #172b4d;
            padding: 32px;
            border-radius: 13px;
            color: #fff;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }

        .welcome-panel h2 {
            color: #fff;
            border: none;
            padding: 0;
            margin: 0 0 10px;
            font-size: 25px;
        }

        .welcome-panel p {
            color: #dce6f3;
            margin: 0;
            font-size: 14px;
            line-height: 1.7;
            max-width: 650px;
        }

        .welcome-tag {
            display: inline-block;
            margin-top: 20px;
            background: rgba(255,255,255,0.12);
            color: #fff;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        /* Section Styling */

        .dashboard-section {
            margin-bottom: 32px;
        }

        .section-intro {
            margin-bottom: 18px;
        }

        .section-intro h2 {
            color: #172b4d;
            font-size: 19px;
            margin-bottom: 6px;
        }

        .section-intro p {
            color: #718096;
            font-size: 13px;
        }

        /* Overview Cards */

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 18px;
        }

        .overview-card {
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 11px;
            padding: 22px;
            box-shadow: 0 3px 12px rgba(25,42,70,0.04);
        }

        .overview-card p {
            color: #718096;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .overview-card h3 {
            color: #172b4d;
            font-size: 23px;
            margin-bottom: 8px;
        }

        .overview-card small {
            color: #8a96a8;
            font-size: 12px;
        }

        /* Module Cards */

        .module-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 17px;
        }

        .module-card {
            display: block;
            text-decoration: none;
            background: #fff;
            border: 1px solid #e5eaf1;
            border-radius: 11px;
            padding: 21px;
            transition: 0.2s ease;
        }

        .module-card:hover {
            transform: translateY(-3px);
            border-color: #b9cce5;
            box-shadow: 0 6px 18px rgba(25,42,70,0.07);
        }

        .module-icon {
            width: 42px;
            height: 42px;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #edf3fb;
            color: #29466b;
            border-radius: 9px;
            font-size: 19px;
            margin-bottom: 15px;
        }

        .module-card h3 {
            color: #172b4d;
            font-size: 15px;
            margin-bottom: 7px;
        }

        .module-card p {
            color: #8290a3;
            font-size: 12px;
            line-height: 1.6;
            margin: 0;
        }

        .module-arrow {
            display: block;
            color: #3975c6;
            font-size: 12px;
            font-weight: 600;
            margin-top: 16px;
        }

        /* Responsive */

        @media (max-width: 600px) {

            .welcome-panel {
                padding: 23px;
            }

            .welcome-panel h2 {
                font-size: 21px;
            }

            .admin-profile {
                width: 100%;
            }

            .module-grid,
            .overview-grid {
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

            <div style="font-size:12px;font-weight:400;color:#bdcbe0;">
                Retail Management
            </div>

        </div>

        <p class="sidebar-label">MAIN MENU</p>

        <a href="dashboard.php" class="active">
            Dashboard
        </a>

        <p class="sidebar-label">MANAGEMENT</p>

        <a href="branches.php">Branch Management</a>
        <a href="/multi-store-retail/admin/users.php">
    User Management
</a>
        <a href="products.php">Product Management</a>
        <a href="categories.php">Category Management</a>
        <a href="inventory.php">Inventory Management</a>
        <a href="customers.php">Customer Management</a>

        <p class="sidebar-label">SALES & REPORTS</p>

        <a href="sales_history.php">Sales History</a>
        <a href="reports.php">Combined Reports</a>
        <a href="low_stock.php">Low Stock Alerts</a>

        <p class="sidebar-label">ACCOUNT</p>

        <a href="../auth/logout.php" class="logout-link">
            Logout
        </a>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <!-- HEADER -->

        <div class="dashboard-header">

            <div>

                <h1>Super Admin Dashboard</h1>

                <p>
                    Centralized management and monitoring of all retail branches.
                </p>

            </div>

            <div class="admin-profile">

                <div class="profile-avatar">
                    <?= strtoupper(substr($_SESSION['full_name'] ?? 'A', 0, 1)) ?>
                </div>

                <div class="profile-details">

                    <strong><?= $adminName ?></strong>

                    <span>Super Administrator</span>

                </div>

            </div>

        </div>

        <!-- WELCOME PANEL -->

        <section class="welcome-panel">

            <h2>Welcome Back, <?= $adminName ?>!</h2>

            <p>
                Manage your complete retail network from one centralized
                dashboard. Monitor branch operations, manage users,
                products, inventory and review sales performance.
            </p>

            <span class="welcome-tag">
                CENTRALIZED ADMINISTRATION
            </span>

        </section>

        <!-- SYSTEM OVERVIEW -->

        <section class="dashboard-section">

            <div class="section-intro">

                <h2>System Overview</h2>

                <p>
                    Overview of your multi-branch retail management system.
                </p>

            </div>

            <div class="overview-grid">

                <div class="overview-card">

                    <p>Branch Network</p>

                    <h3>03 Branches</h3>

                    <small>Faisalabad, Lahore & Karachi</small>

                </div>

                <div class="overview-card">

                    <p>Database Architecture</p>

                    <h3>Distributed</h3>

                    <small>Independent branch databases</small>

                </div>

                <div class="overview-card">

                    <p>Administrative Access</p>

                    <h3>Full Access</h3>

                    <small>Super Administrator privileges</small>

                </div>

            </div>

        </section>

        <!-- MANAGEMENT MODULES -->

        <section class="dashboard-section">

            <div class="section-intro">

                <h2>Management Modules</h2>

                <p>
                    Manage the core records and operations of your retail network.
                </p>

            </div>

            <div class="module-grid">

                <a href="branches.php" class="module-card">

                    <div class="module-icon">⌂</div>

                    <h3>Branch Management</h3>

                    <p>
                        Manage branch information and monitor the branch network.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="users.php" class="module-card">

                    <div class="module-icon">♙</div>

                    <h3>User Management</h3>

                    <p>
                        Create and manage Super Admin, Branch Manager and Cashier accounts.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="products.php" class="module-card">

                    <div class="module-icon">▣</div>

                    <h3>Product Management</h3>

                    <p>
                        Manage products and maintain product information across the system.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="categories.php" class="module-card">

                    <div class="module-icon">▤</div>

                    <h3>Category Management</h3>

                    <p>
                        Organize and manage product categories.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="inventory.php" class="module-card">

                    <div class="module-icon">▦</div>

                    <h3>Inventory Management</h3>

                    <p>
                        Monitor and manage branch inventory records.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="customers.php" class="module-card">

                    <div class="module-icon">♧</div>

                    <h3>Customer Management</h3>

                    <p>
                        View and manage customer records across branches.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

            </div>

        </section>

        <!-- SALES & REPORTS -->

        <section class="dashboard-section">

            <div class="section-intro">

                <h2>Sales & Reports</h2>

                <p>
                    Review transactions, combined sales performance and stock alerts.
                </p>

            </div>

            <div class="module-grid">

                <a href="sales_history.php" class="module-card">

                    <div class="module-icon">▧</div>

                    <h3>Sales History</h3>

                    <p>
                        Review sales transactions and invoice records from branches.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="reports.php" class="module-card">

                    <div class="module-icon">▥</div>

                    <h3>Combined Sales Reports</h3>

                    <p>
                        Compare branch-wise sales revenue and overall transactions.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

                <a href="low_stock.php" class="module-card">

                    <div class="module-icon">!</div>

                    <h3>Low Stock Alerts</h3>

                    <p>
                        Identify products that require inventory replenishment.
                    </p>

                    <span class="module-arrow">Open Module →</span>

                </a>

            </div>

        </section>

        <!-- FOOTER -->

        <footer class="page-footer">

            Multi-Store Retail Sales Management System
            | Super Admin Panel

        </footer>

    </main>

</div>

</body>
</html>
