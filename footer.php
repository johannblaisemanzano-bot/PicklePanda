<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$footerLoggedIn = isset($_SESSION['user_id']) && isset($_SESSION['role']);
$footerRole = $footerLoggedIn ? $_SESSION['role'] : "";
$footerCurrentFile = basename($_SERVER['PHP_SELF']);
$hideFooterDashboards = ($footerCurrentFile == 'login.php' || $footerCurrentFile == 'register.php');
?>
    <style>
        .pp-footer {
            background-color: #E0E7D7;
            border-top: 2px solid #B7C396;
            color: #4a4d47;
            padding: 40px 0 24px;
            margin-top: 40px;
        }

        .pp-footer-brand {
            color: #222420;
            font-weight: 800;
            letter-spacing: 0.8px;
            font-size: 1.05rem;
        }

        .pp-footer-heading {
            color: #222420;
            font-weight: 700;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 2px solid #B7C396;
            display: inline-block;
        }

        .pp-footer-links {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .pp-footer-links li {
            margin-bottom: 7px;
        }

        .pp-footer-links a {
            color: #4a4d47;
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 600;
            transition: color 0.15s ease, transform 0.15s ease;
            display: inline-block;
        }

        .pp-footer-links a:hover {
            color: #222420;
            transform: translateX(3px);
        }

        .pp-footer-divider {
            border-top: 1px solid rgba(34, 36, 32, 0.14);
            margin-top: 28px;
            padding-top: 16px;
            font-size: 0.85rem;
            color: #5b5e57;
        }
    </style>

    <footer class="pp-footer">
        <div class="container">
            <div class="row g-4 align-items-start">
                <div class="col-md-5">
                    <div class="d-flex align-items-center mb-2">
                        <img src="logo.png" alt="Pickle Panda Logo" width="34" height="34" class="pp-logo-footer">
                        <span class="pp-footer-brand">PICKLE PANDA</span>
                    </div>
                    <p class="pp-text-muted small mb-0">
                        Pickle Panda sports community where players connect, join open games, and book courts.
                    </p>
                </div>

                <div class="col-6 col-md-3">
                    <h5 class="pp-footer-heading">Pages</h5>
                    <ul class="pp-footer-links">
                        <li><a href="index.php">Home</a></li>
                        <li><a href="open-plays.php">Open Plays</a></li>
                        <li><a href="court-rental.php">Court Rental</a></li>
                    </ul>
                </div>

                <div class="col-6 col-md-4">
                    <h5 class="pp-footer-heading">Portals</h5>
                    <ul class="pp-footer-links">
                        <?php if (!$footerLoggedIn) { ?>
                            <li><a href="login.php">Login</a></li>
                            <li><a href="register.php">Register</a></li>
                        <?php } ?>
                        <?php if (!$hideFooterDashboards && (!$footerLoggedIn || $footerRole == "player")) { ?>
                            <li><a href="player-dashboard.php">Player Dashboard</a></li>
                        <?php } ?>
                        <?php if (!$hideFooterDashboards && (!$footerLoggedIn || $footerRole == "admin")) { ?>
                            <li><a href="admin-dashboard.php">Admin Dashboard</a></li>
                        <?php } ?>
                        <?php if ($footerLoggedIn) { ?>
                            <li><a href="logout.php">Logout</a></li>
                        <?php } ?>
                    </ul>
                </div>
            </div>

            <div class="pp-footer-divider d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Pickle Panda &mdash; Play Together</span>
                <span>Open Plays &bull; Court Rentals &bull; Community</span>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>