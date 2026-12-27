
<?php
session_start();

require_once "../config/connection.php";

if (
    !isset($_SESSION['user_id'], $_SESSION['role'], $_SESSION['branch'], $_SESSION['branch_id']) ||
    !in_array($_SESSION['role'], ['branch_manager', 'cashier'], true)
) {
    header("Location: ../auth/login.php");
    exit;
}

$branch = $_SESSION['branch'];
$branchId = (int)$_SESSION['branch_id'];

$conn = getConnection($branch);

$saleId = filter_input(INPUT_GET, 'sale_id', FILTER_VALIDATE_INT);

if (!$saleId || $saleId <= 0) {
    $conn->close();
    die("Invalid invoice request.");
}

// Fetch sale information for this branch only
$stmt = $conn->prepare("
    SELECT
        s.sale_id,
        s.total_amount,
        s.sale_date,
        s.transaction_uuid,
        u.full_name,
        c.customer_name,
        c.phone
    FROM sales s
    INNER JOIN users u
        ON s.user_id = u.user_id
    LEFT JOIN customers c
        ON s.customer_id = c.customer_id
    WHERE s.sale_id = ?
    AND s.branch_id = ?
");

$stmt->bind_param("ii", $saleId, $branchId);
$stmt->execute();

$sale = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sale) {
    $conn->close();
    die("Invoice not found for this branch.");
}

// Fetch invoice items
$stmt = $conn->prepare("
    SELECT
        p.product_name,
        si.quantity,
        si.unit_price,
        si.subtotal
    FROM sale_items si
    INNER JOIN products p
        ON si.product_id = p.product_id
    WHERE si.sale_id = ?
");

$stmt->bind_param("i", $saleId);
$stmt->execute();

$items = $stmt->get_result();
$itemCount = $items->num_rows;

$fullName = $_SESSION['full_name'] ?? 'User';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Invoice #<?php echo (int)$sale['sale_id']; ?> | Multi-Store Retail</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            background: #f1f5f9;
            font-family: Arial, sans-serif;
            color: #1e293b;
        }

        .invoice-box {
            background: #fff;
            max-width: 850px;
            margin: 10px auto;
            padding: 40px;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(15, 23, 42, .05);
        }

        .invoice-header {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding-bottom: 25px;
            border-bottom: 2px solid #1e293b;
        }

        .brand-name {
            font-size: 23px;
            font-weight: bold;
            color: #172554;
            margin-bottom: 8px;
        }

        .invoice-heading {
            font-size: 30px;
            font-weight: bold;
            margin: 0 0 10px;
            color: #172554;
        }

        .invoice-meta {
            text-align: right;
        }

        .invoice-meta p,
        .invoice-header p {
            margin: 7px 0;
            color: #64748b;
            font-size: 13px;
        }

        .section-title {
            font-size: 16px;
            margin: 25px 0 12px;
            color: #172554;
        }

        .customer-info {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 16px;
        }

        .customer-info p {
            margin: 6px 0;
            font-size: 14px;
            color: #475569;
        }

        .customer-info strong {
            color: #1e293b;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            min-width: 500px;
        }

        th, td {
            padding: 14px 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            font-size: 13px;
        }

        th {
            background: #f8fafc;
            color: #475569;
            font-weight: 600;
        }

        td {
            color: #334155;
        }

        .text-right {
            text-align: right;
        }

        .invoice-total {
            display: flex;
            justify-content: flex-end;
            margin-top: 22px;
        }

        .total-box {
            background: #eef2ff;
            border-radius: 8px;
            padding: 17px 22px;
            min-width: 240px;
            text-align: right;
        }

        .total-box span {
            display: block;
            color: #475569;
            font-size: 13px;
            margin-bottom: 7px;
        }

        .total-box strong {
            color: #312e81;
            font-size: 22px;
        }

        .thank-you {
            text-align: center;
            margin-top: 35px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
            color: #64748b;
            font-size: 14px;
        }

        .invoice-actions {
            text-align: center;
            margin: 25px auto;
        }

        .btn {
            display: inline-block;
            padding: 11px 20px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
            margin: 5px;
        }

        .btn-primary {
            background: #3730a3;
            color: #fff;
        }

        .btn-primary:hover {
            background: #312e81;
        }

        .btn-secondary {
            background: #e2e8f0;
            color: #334155;
        }

        .btn-secondary:hover {
            background: #cbd5e1;
        }

        @media (max-width: 600px) {
            body {
                padding: 10px;
            }

            .invoice-box {
                padding: 20px;
            }

            .invoice-header {
                flex-direction: column;
            }

            .invoice-meta {
                text-align: left;
            }

            .invoice-heading {
                font-size: 25px;
            }
        }

        @media print {
            @page {
                margin: 15mm;
            }

            body {
                background: #fff;
                padding: 0;
            }

            .invoice-box {
                max-width: 100%;
                margin: 0;
                padding: 10px;
                border: none;
                border-radius: 0;
                box-shadow: none;
            }

            .invoice-actions {
                display: none !important;
            }

            .customer-info,
            .total-box,
            th {
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>

<div class="invoice-box">

    <div class="invoice-header">

        <div>
            <div class="brand-name">Multi-Store Retail</div>
            <h1 class="invoice-heading">INVOICE</h1>

            <p>
                <strong><?php echo htmlspecialchars($branch); ?> Branch</strong>
            </p>
        </div>

        <div class="invoice-meta">
            <h3>Invoice #<?php echo (int)$sale['sale_id']; ?></h3>

            <p>
                <strong>Date:</strong>
                <?php echo htmlspecialchars($sale['sale_date']); ?>
            </p>

            <p>
                <strong>Cashier:</strong>
                <?php echo htmlspecialchars($sale['full_name']); ?>
            </p>
        </div>

    </div>

    <h3 class="section-title">Customer Information</h3>

    <div class="customer-info">
        <p>
            <strong>Name:</strong>
            <?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer'); ?>
        </p>

        <p>
            <strong>Phone:</strong>
            <?php echo htmlspecialchars($sale['phone'] ?? 'N/A'); ?>
        </p>
    </div>

    <h3 class="section-title">Purchased Items</h3>

    <div class="table-wrapper">
        <table>

            <thead>
                <tr>
                    <th>Product</th>
                    <th>Quantity</th>
                    <th>Unit Price</th>
                    <th class="text-right">Subtotal</th>
                </tr>
            </thead>

            <tbody>

                <?php if ($itemCount > 0): ?>

                    <?php while ($item = $items->fetch_assoc()): ?>

                        <tr>
                            <td>
                                <?php echo htmlspecialchars($item['product_name']); ?>
                            </td>

                            <td>
                                <?php echo (int)$item['quantity']; ?>
                            </td>

                            <td>
                                Rs. <?php echo number_format((float)$item['unit_price'], 2); ?>
                            </td>

                            <td class="text-right">
                                Rs. <?php echo number_format((float)$item['subtotal'], 2); ?>
                            </td>
                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4" style="text-align:center;">
                            No invoice items found.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>
    </div>

    <div class="invoice-total">
        <div class="total-box">
            <span>Grand Total</span>
            <strong>
                Rs. <?php echo number_format((float)$sale['total_amount'], 2); ?>
            </strong>
        </div>
    </div>

    <div class="thank-you">
        <strong>Thank you for shopping with us!</strong>
        <p>We appreciate your business.</p>
    </div>

</div>

<div class="invoice-actions">

    <button class="btn btn-primary" onclick="window.print()">
        Print Invoice
    </button>

    <a href="sales_history.php" class="btn btn-secondary">
        Back to Sales History
    </a>

    <a href="dashboard.php" class="btn btn-secondary">
        Back to Dashboard
    </a>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>
