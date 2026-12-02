<?php
session_start();

$serverName = "LAPTOP-E8IJUHML\SQLEXPRESS";
$connectionOptions = [
    "Database" => "DLSU",
    "Uid" => "",
    "PWD" => ""
];

$connect = sqlsrv_connect($serverName, $connectionOptions);
if ($connect == false) {
    die(print_r(sqlsrv_errors(), true));
} else {
}

if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] == "admin") {
        header("location:admin-dashboard.php");
        exit;
    } else {
        header("location:player-dashboard.php");
        exit;
    }
}

$errorMsg = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = $_POST['email'];
    $password = $_POST['password'];

    if ($email == "" || $password == "") {
        $errorMsg = "Please enter your email and password.";
    } else {
        $sql = "SELECT user_id, full_name, email, password_hash, role, is_active
                FROM users
                WHERE email = ?";
        $params = [$email];
        $result = sqlsrv_query($connect, $sql, $params);
        if ($result == false) {
            die(print_r(sqlsrv_errors(), true));
        }

        $user = sqlsrv_fetch_array($result);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errorMsg = "Invalid email or password.";
        } elseif ($user['is_active'] != 1) {
            $errorMsg = "Account is inactive.";
        } else {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role'];

            if ($user['role'] == "admin") {
                header("location:admin-dashboard.php");
                exit;
            } else {
                header("location:player-dashboard.php");
                exit;
            }
        }
    }
}

$pageTitle = "Login | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="pp-card">
                    <h1>Login</h1>
                    <p class="pp-text-muted small">Sign in to your Pickle Panda account.</p>

                    <?php if (isset($_GET['auth']) && $_GET['auth'] == "required") { ?>
                        <div class="alert alert-warning">Please log in first to access that page.</div>
                    <?php } ?>

                    <?php if ($errorMsg != "") { ?>
                        <div class="alert alert-danger"><?php echo $errorMsg; ?></div>
                    <?php } ?>

                    <form method="post" action="login.php">
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <button type="submit" class="btn pp-btn-main w-100">Login</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include "footer.php"; ?>