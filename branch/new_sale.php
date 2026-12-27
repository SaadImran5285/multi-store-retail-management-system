
<?php
session_start();

require_once "../config/connection.php";

// Access Control: Branch Manager and Cashier
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    !in_array($_SESSION['role'], ['branch_manager', 'cashier'], true)
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];
$branchId = (int)$_SESSION['branch_id'];
$userId = (int)$_SESSION['user_id'];
$role = $_SESSION['role'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$conn = getConnection($branch);

$success = "";
$error = "";

// Fetch available products from current branch
$productStmt = $conn->prepare("
    SELECT
        p.product_id,
        p.product_name,
        p.price,
        i.quantity
    FROM products p
    INNER JOIN inventory i
        ON p.product_id = i.product_id
    WHERE i.branch_id = ?
      AND i.quantity > 0
      AND p.status = 'active'
    ORDER BY p.product_name
");

$productStmt->bind_param("i", $branchId);
$productStmt->execute();

$products = $productStmt->get_result();

// Fetch customers from current branch
$customerResult = $conn->query("
    SELECT customer_id, customer_name
    FROM customers
    ORDER BY customer_name
");

$customers = [];

if ($customerResult) {
    while ($customer = $customerResult->fetch_assoc()) {
        $customers[] = $customer;
    }
}

// Process Sale
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($csrfToken, $_POST['csrf_token'])
    ) {
        $error = "Invalid request. Please refresh the page.";

    } else {

        $productId = filter_var(
            $_POST['product_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $quantity = filter_var(
            $_POST['quantity'] ?? '',
            FILTER_VALIDATE_INT
        );

        $customerInput = $_POST['customer_id'] ?? '';

        $customerId = null;

        if ($customerInput !== '') {
            $customerId = filter_var(
                $customerInput,
                FILTER_VALIDATE_INT
            );
        }

        if (
            $productId === false ||
            $productId <= 0 ||
            $quantity === false ||
            $quantity <= 0
        ) {
            $error = "Please enter valid product and quantity.";

        } elseif (
            $customerInput !== '' &&
            ($customerId === false || $customerId <= 0)
        ) {
            $error = "Please select a valid customer.";

        } else {

            try {

                $conn->begin_transaction();

                // Lock stock row to prevent overselling
                $stockStmt = $conn->prepare("
                    SELECT
                        i.quantity,
                        p.price,
                        p.product_name
                    FROM inventory i
                    INNER JOIN products p
                        ON i.product_id = p.product_id
                    WHERE i.product_id = ?
                      AND i.branch_id = ?
                      AND p.status = 'active'
                    FOR UPDATE
                ");

                $stockStmt->bind_param(
                    "ii",
                    $productId,
                    $branchId
                );

                $stockStmt->execute();

                $stock = $stockStmt->get_result()->fetch_assoc();

                $stockStmt->close();

                if (!$stock) {
                    throw new Exception(
                        "Product is not available in this branch."
                    );
                }

                if ($quantity > (int)$stock['quantity']) {
                    throw new Exception(
                        "Insufficient stock available."
                    );
                }

                // Validate selected customer
                if ($customerId !== null) {

                    $customerStmt = $conn->prepare("
                        SELECT customer_id
                        FROM customers
                        WHERE customer_id = ?
                    ");

                    $customerStmt->bind_param(
                        "i",
                        $customerId
                    );

                    $customerStmt->execute();

                    $customer = $customerStmt
                        ->get_result()
                        ->fetch_assoc();

                    $customerStmt->close();

                    if (!$customer) {
                        throw new Exception(
                            "Invalid customer selected."
                        );
                    }
                }

                $price = (float)$stock['price'];
                $total = $price * $quantity;

                // Generate unique transaction UUID
                $uuid = sprintf(
                    '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    random_int(0, 65535),
                    random_int(0, 65535),
                    random_int(0, 65535),
                    random_int(0, 65535),
                    random_int(0, 65535),
                    random_int(0, 65535),
                    random_int(0, 65535),
                    random_int(0, 65535)
                );

                // Insert sale
                $saleStmt = $conn->prepare("
                    INSERT INTO sales
                    (
                        transaction_uuid,
                        branch_id,
                        user_id,
                        customer_id,
                        total_amount
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $saleStmt->bind_param(
                    "siiid",
                    $uuid,
                    $branchId,
                    $userId,
                    $customerId,
                    $total
                );

                $saleStmt->execute();

                $saleId = $conn->insert_id;

                $saleStmt->close();

                // Insert sale item
                $itemStmt = $conn->prepare("
                    INSERT INTO sale_items
                    (
                        sale_id,
                        product_id,
                        quantity,
                        unit_price,
                        subtotal
                    )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $itemStmt->bind_param(
                    "iiidd",
                    $saleId,
                    $productId,
                    $quantity,
                    $price,
                    $total
                );

                $itemStmt->execute();
                $itemStmt->close();

                // Reduce branch stock
                $updateStmt = $conn->prepare("
                    UPDATE inventory
                    SET quantity = quantity - ?
                    WHERE product_id = ?
                      AND branch_id = ?
                      AND quantity >= ?
                ");

                $updateStmt->bind_param(
                    "iiii",
                    $quantity,
                    $productId,
                    $branchId,
                    $quantity
                );

                $updateStmt->execute();

                if ($updateStmt->affected_rows !== 1) {
                    throw new Exception(
                        "Stock update failed."
                    );
                }

                $updateStmt->close();

                // Add synchronization log
                $logStmt = $conn->prepare("
                    INSERT INTO sync_log
                    (
                        transaction_uuid,
                        source_branch_id,
                        sync_status
                    )
                    VALUES (?, ?, 'pending')
                ");

                $logStmt->bind_param(
                    "si",
                    $uuid,
                    $branchId
                );

                $logStmt->execute();
                $logStmt->close();

                // Commit transaction
                $conn->commit();

                header(
                    "Location: invoice.php?sale_id=" . $saleId
                );

                exit;

            } catch (Throwable $e) {

                $conn->rollback();

                $error = $e->getMessage();
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>New Sale | Retail Management System</title>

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

        .alert.error {
            background: #fff0f0;
            border: 1px solid #f1c2c2;
            color: #a83232;
        }

        /* SALE FORM */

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

        .sale-card {
            background: #fff;
            border: 1px solid #e8edf3;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(23,43,77,.03);
            max-width: 850px;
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

        .sale-form {
            padding: 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-bottom: 20px;
        }

        .form-group label {
            color: #526078;
            font-size: 12px;
            font-weight: 600;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #dce2eb;
            border-radius: 7px;
            background: #fff;
            color: #34445e;
            font-size: 13px;
            outline: none;
        }

        .form-group select:focus,
        .form-group input:focus {
            border-color: #496b98;
            box-shadow: 0 0 0 2px rgba(73,107,152,.08);
        }

        .form-note {
            color: #8995a5;
            font-size: 10px;
        }

        .submit-btn {
            width: 100%;
            background: #29466b;
            color: #fff;
            border: none;
            padding: 13px 20px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: .2s;
        }

        .submit-btn:hover {
            background: #172b4d;
        }

        .submit-btn:disabled {
            background: #9aa8b9;
            cursor: not-allowed;
        }

        .empty-products {
            background: #fff5df;
            border: 1px solid #f0dfb6;
            color: #8c681b;
            padding: 15px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 18px;
        }

        .info-note {
            background: #eef4fb;
            border: 1px solid #d7e4f3;
            color: #426083;
            padding: 13px 15px;
            border-radius: 8px;
            font-size: 11px;
            line-height: 1.6;
            margin-top: 20px;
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

        <?php if ($role === 'branch_manager'): ?>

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

        <?php else: ?>

            <div class="menu-label">SALES</div>

        <?php endif; ?>

        <a href="new_sale.php" class="active">
            <span class="menu-icon">＋</span>
            New Sale
        </a>

        <a href="sales_history.php">
            <span class="menu-icon">▤</span>
            Sales History
        </a>

        <?php if ($role === 'branch_manager'): ?>

            <a href="reports.php">
                <span class="menu-icon">▥</span>
                Branch Reports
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
                <h1>New Sale</h1>
                <p>Create a new sales transaction for your branch.</p>
            </div>

            <div class="user-info">

                <strong>
                    <?= htmlspecialchars(
                        $_SESSION['full_name'] ?? ucfirst(str_replace('_', ' ', $role)),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </strong>

                <span>
                    <?= htmlspecialchars(ucwords(str_replace('_', ' ', $role))) ?>
                </span>

            </div>

        </header>


        <!-- BRANCH INFORMATION -->

        <section class="branch-banner">

            <h2>Sales Counter</h2>

            <p>
                Current Branch:
                <strong>
                    <?= htmlspecialchars($branch, ENT_QUOTES, 'UTF-8') ?>
                </strong>

                &nbsp; | &nbsp;

                Create sales using products available in this branch.
            </p>

        </section>


        <!-- ERROR MESSAGE -->

        <?php if ($error): ?>

            <div class="alert error">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>


        <!-- SALE FORM -->

        <h2 class="section-heading">Create New Transaction</h2>

        <p class="section-description">
            Select a product, enter quantity and optionally select a customer.
        </p>


        <?php if ($products->num_rows > 0): ?>

            <section class="sale-card">

                <div class="card-header">

                    <h2>Sale Information</h2>

                    <p>
                        Complete the information below to process the sale.
                    </p>

                </div>

                <form method="POST" class="sale-form" id="saleForm">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
                    >


                    <!-- PRODUCT -->

                    <div class="form-group">

                        <label for="product_id">
                            Select Product *
                        </label>

                        <select
                            name="product_id"
                            id="product_id"
                            required
                        >

                            <option value="">Choose Product</option>

                            <?php while ($product = $products->fetch_assoc()): ?>

                                <option
                                    value="<?= (int)$product['product_id'] ?>"
                                    data-stock="<?= (int)$product['quantity'] ?>"
                                >
                                    <?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>
                                    | Rs. <?= number_format((float)$product['price'], 2) ?>
                                    | Stock: <?= (int)$product['quantity'] ?>
                                </option>

                            <?php endwhile; ?>

                        </select>

                        <span class="form-note">
                            Only active products with available stock are displayed.
                        </span>

                    </div>


                    <!-- QUANTITY -->

                    <div class="form-group">

                        <label for="quantity">
                            Quantity *
                        </label>

                        <input
                            type="number"
                            name="quantity"
                            id="quantity"
                            min="1"
                            step="1"
                            placeholder="Enter quantity"
                            required
                        >

                        <span class="form-note" id="stockInfo">
                            Select a product to see its available stock.
                        </span>

                    </div>


                    <!-- CUSTOMER -->

                    <div class="form-group">

                        <label for="customer_id">
                            Customer (Optional)
                        </label>

                        <select
                            name="customer_id"
                            id="customer_id"
                        >

                            <option value="">
                                Walk-in Customer
                            </option>

                            <?php foreach ($customers as $customer): ?>

                                <option value="<?= (int)$customer['customer_id'] ?>">
                                    <?= htmlspecialchars(
                                        $customer['customer_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <span class="form-note">
                            Select an existing customer or leave blank for a walk-in sale.
                        </span>

                    </div>


                    <!-- SUBMIT -->

                    <button
                        type="submit"
                        class="submit-btn"
                        id="submitSale"
                    >
                        Complete Sale
                    </button>


                    <div class="info-note">
                        <strong>Note:</strong>
                        Once the sale is completed, the system will save the
                        transaction, update branch stock and create a
                        synchronization log entry. You will then be redirected
                        to the invoice page.
                    </div>

                </form>

            </section>

        <?php else: ?>

            <div class="empty-products">
                No active products with available stock were found in this branch.
                Please check the branch inventory before creating a sale.
            </div>

        <?php endif; ?>


        <!-- FOOTER -->

        <footer class="footer">
            Multi-Store Retail Sales Management System
            | <?= htmlspecialchars(ucwords(str_replace('_', ' ', $role)), ENT_QUOTES, 'UTF-8') ?> Panel
        </footer>

    </main>

</div>


<!-- STOCK VALIDATION -->

<script>

    const productSelect = document.getElementById('product_id');
    const quantityInput = document.getElementById('quantity');
    const stockInfo = document.getElementById('stockInfo');
    const saleForm = document.getElementById('saleForm');

    if (productSelect && quantityInput) {

        productSelect.addEventListener('change', function () {

            const selectedOption =
                productSelect.options[productSelect.selectedIndex];

            const stock = parseInt(
                selectedOption.dataset.stock || '0'
            );

            if (productSelect.value !== '') {

                quantityInput.max = stock;

                stockInfo.textContent =
                    'Available stock: ' + stock + ' units';

            } else {

                quantityInput.removeAttribute('max');

                stockInfo.textContent =
                    'Select a product to see its available stock.';
            }

            quantityInput.value = '';
        });


        quantityInput.addEventListener('input', function () {

            const maxStock = parseInt(
                quantityInput.max || '0'
            );

            const enteredQuantity = parseInt(
                quantityInput.value || '0'
            );

            if (
                maxStock > 0 &&
                enteredQuantity > maxStock
            ) {
                quantityInput.setCustomValidity(
                    'Quantity cannot exceed available stock.'
                );
            } else {
                quantityInput.setCustomValidity('');
            }
        });

    }


    if (saleForm) {

        saleForm.addEventListener('submit', function (event) {

            if (!saleForm.checkValidity()) {
                event.preventDefault();
                saleForm.reportValidity();
                return;
            }

            const submitButton =
                document.getElementById('submitSale');

            submitButton.disabled = true;
            submitButton.textContent = 'Processing Sale...';

        });

    }

</script>

</body>
</html>

<?php
$productStmt->close();
$conn->close();
?>