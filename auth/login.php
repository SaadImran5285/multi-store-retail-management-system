
<?php
session_start();

require_once __DIR__ . '/../config/connection.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $branch = $_POST['branch'] ?? '';

    $branchIds = [
        'Faisalabad' => 1,
        'Lahore' => 2,
        'Karachi' => 3
    ];

    if (!array_key_exists($branch, $branchIds)) {

        $error = "Please select a valid branch.";

    } else {

        $branchId = $branchIds[$branch];

        try {

            $conn = getConnection($branch);

            $stmt = $conn->prepare(
                "SELECT user_id, branch_id, full_name, username,
                        password, role
                 FROM users
                 WHERE username = ? AND status = 'active'
                 LIMIT 1"
            );

            $stmt->bind_param("s", $username);
            $stmt->execute();

            $result = $stmt->get_result();
            $user = $result->fetch_assoc();

            if ($user && password_verify($password, $user['password'])) {

                if (
                    $user['role'] !== 'super_admin' &&
                    (int)$user['branch_id'] !== $branchId
                ) {

                    $error = "Invalid branch access.";

                } else {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['branch'] = $branch;
                    $_SESSION['branch_id'] = $user['branch_id'];

                    $stmt->close();
                    $conn->close();

                    if ($user['role'] === 'super_admin') {
                        header("Location: ../admin/dashboard.php");
                    } else {
                        header("Location: ../branch/dashboard.php");
                    }

                    exit;
                }

            } else {

                $error = "Incorrect username or password.";

            }

            $stmt->close();
            $conn->close();

        } catch (Throwable $e) {

            $error = "Unable to connect to selected branch database.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Multi-Store Retail Management</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 25px;

            background:
                radial-gradient(circle at top left, #e4ebf5, transparent 38%),
                linear-gradient(135deg, #f4f6fa, #e9eef5);
        }

        .login-wrapper {
            width: 100%;
            max-width: 440px;
        }

        .login-brand {
            text-align: center;
            margin-bottom: 25px;
        }

        .brand-icon {
            width: 65px;
            height: 65px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;

            background: #172b4d;
            color: white;
            border-radius: 15px;

            font-size: 27px;
            font-weight: 700;

            box-shadow: 0 7px 18px rgba(23,43,77,0.18);
        }

        .login-brand h1 {
            color: #172b4d;
            font-size: 25px;
            margin-bottom: 5px;
        }

        .login-brand p {
            color: #778397;
            font-size: 13px;
        }

        .login-container {
            width: 100%;
            max-width: 100%;
            margin: 0;
            padding: 35px;

            background: white;
            border: 1px solid #e4e9f0;
            border-radius: 13px;

            box-shadow: 0 12px 35px rgba(23,43,77,0.09);
        }

        .login-container h2 {
            text-align: left;
            font-size: 21px;
            margin-bottom: 5px;
        }

        .login-container .login-description {
            text-align: left;
            font-size: 13px;
            margin-bottom: 25px;
        }

        .login-container label {
            margin-bottom: 7px;
        }

        .login-container input,
        .login-container select {
            height: 45px;
            margin-bottom: 19px;
        }

        .login-container button {
            width: 100%;
            height: 46px;
            margin-top: 5px;

            background: #172b4d;
            border: none;
            border-radius: 7px;

            font-size: 14px;
            font-weight: 650;
        }

        .login-container button:hover {
            background: #29466b;
        }

        .login-footer {
            text-align: center;
            margin-top: 22px;
            font-size: 12px;
            color: #8792a3;
        }

        .system-tag {
            display: inline-block;
            margin-top: 10px;
            padding: 5px 12px;

            background: #eaf0f8;
            color: #29466b;

            border-radius: 20px;
            font-size: 11px;
            font-weight: 650;
        }

        @media (max-width: 480px) {

            .login-container {
                padding: 25px 20px;
            }

            .login-brand h1 {
                font-size: 22px;
            }

        }

    </style>

</head>

<body>

    <div class="login-wrapper">

        <!-- BRAND HEADER -->

        <div class="login-brand">

            <div class="brand-icon">
                MS
            </div>

            <h1>Multi-Store Retail</h1>

            <p>Sales & Management System</p>

            <span class="system-tag">
                DISTRIBUTED DATABASE SYSTEM
            </span>

        </div>


        <!-- LOGIN CARD -->

        <div class="login-container">

            <h2>Welcome Back</h2>

            <p class="login-description">
                Sign in to access your management dashboard.
            </p>


            <?php if ($error): ?>

                <div class="error">
                    <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>


            <form method="POST">

                <label for="username">
                    Username
                </label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
                    value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                    autocomplete="username"
                    required
                >


                <label for="password">
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >


                <label for="branch">
                    Select Branch
                </label>

                <select id="branch" name="branch" required>

                    <option value="">Choose your branch</option>

                    <option value="Faisalabad"
                        <?php echo (($_POST['branch'] ?? '') === 'Faisalabad') ? 'selected' : ''; ?>>
                        Faisalabad
                    </option>

                    <option value="Lahore"
                        <?php echo (($_POST['branch'] ?? '') === 'Lahore') ? 'selected' : ''; ?>>
                        Lahore
                    </option>

                    <option value="Karachi"
                        <?php echo (($_POST['branch'] ?? '') === 'Karachi') ? 'selected' : ''; ?>>
                        Karachi
                    </option>

                </select>


                <button type="submit">
                    Sign In to Dashboard
                </button>

            </form>

        </div>


        <!-- FOOTER -->

        <div class="login-footer">

            Secure Branch-Based Access

            <br>

            © <?php echo date('Y'); ?> Multi-Store Retail Management System

        </div>

    </div>

</body>
</html>
