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

$errorMsg = "";
$successMsg = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $fullname = $_POST['full_name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $confirmPassword = $_POST['confirm_password'];
    $role = $_POST['role'];

    if ($role != "player" && $role != "admin") {
        $role = "player";
    }

    if ($fullname == "" || $email == "" || $password == "" || $confirmPassword == "") {
        $errorMsg = "Please fill in all fields.";
    } elseif ($password !== $confirmPassword) {
        $errorMsg = "Passwords do not match.";
    } else {
        $sqlCheck = "SELECT user_id FROM users WHERE email = ?";
        $paramsCheck = [$email];
        $resultCheck = sqlsrv_query($connect, $sqlCheck, $paramsCheck);
        if ($resultCheck == false) {
            die(print_r(sqlsrv_errors(), true));
        }

        $existing = sqlsrv_fetch_array($resultCheck);

        if ($existing) {
            $errorMsg = "That email is already registered.";
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $sql1 = "INSERT INTO users (full_name, email, password_hash, role, is_active, created_at, updated_at)
                     VALUES (?, ?, ?, ?, 1, GETDATE(), GETDATE())";
            $params1 = [$fullname, $email, $passwordHash, $role];
            $result1 = sqlsrv_query($connect, $sql1, $params1);
            if ($result1 == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $sql2 = "SELECT MAX(user_id) AS NEW_USER_ID FROM users";
            $result2 = sqlsrv_query($connect, $sql2);
            if ($result2 == false) {
                die(print_r(sqlsrv_errors(), true));
            }
            $idArray = sqlsrv_fetch_array($result2);
            $newUserId = $idArray['NEW_USER_ID'];

            if ($role == "player") {
                $sql3 = "INSERT INTO player_profiles (user_id, avatar_url, preferred_sports, skill_level, ranking_points, matches_played, bio, updated_at)
                         VALUES (?, '', 'Pickleball', 'Beginner', 0, 0, '', GETDATE())";
                $params3 = [$newUserId];
                $result3 = sqlsrv_query($connect, $sql3, $params3);
                if ($result3 == false) {
                    die(print_r(sqlsrv_errors(), true));
                }
            }

            $successMsg = "Registration successful! You can now log in.";
        }
    }
}

$pageTitle = "Register | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="pp-card">
                    <h1>Register</h1>
                    <p class="pp-text-muted small">Create your Pickle Panda account.</p>

                    <?php if ($errorMsg != "") { ?>
                        <div class="alert alert-danger"><?php echo $errorMsg; ?></div>
                    <?php } ?>

                    <?php if ($successMsg != "") { ?>
                        <div class="alert alert-success">
                            <?php echo $successMsg; ?> <a href="login.php">Login here</a>
                        </div>
                    <?php } ?>

                    <form method="post" action="register.php">
                        <div class="mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-select">
                                <option value="player">Player</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <button type="submit" class="btn pp-btn-main w-100">Register</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include "footer.php"; ?>