<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

if (!isset($pageTitle)) {
    $pageTitle = "Pickle Panda | Play Together";
}

$loggedIn = isset($_SESSION['user_id']) && isset($_SESSION['role']);
# get user's role and name if nag log in
$role = $loggedIn ? $_SESSION['role'] : "";
$name = ($loggedIn && isset($_SESSION['full_name'])) ? $_SESSION['full_name'] : "";
$currentFile = basename($_SERVER['PHP_SELF']);
$hideDashboardsOnAuthPage = ($currentFile == 'login.php' || $currentFile == 'register.php');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $pageTitle; ?></title>
    <link rel="icon" type="image/png" href="logo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <style>
        .pp-navbar {
            padding: 10px 0;
            box-shadow: 0 2px 10px rgba(34, 36, 32, 0.08);
        }

        .pp-navbar .navbar-brand {
            color: #222420;
            font-weight: 800;
            font-size: 1.15rem;
            letter-spacing: 1.2px;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .pp-navbar .navbar-nav {
            gap: 8px;
        }

        .pp-navbar .nav-item {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .pp-navbar .nav-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            white-space: nowrap;
            flex-shrink: 0;
            color: #222420 !important;
            font-weight: 700;
            font-size: 0.9rem;
            padding: 7px 16px !important;
            border-radius: 999px;
            background-color: rgba(254, 254, 254, 0.72);
            border: 1px solid rgba(34, 36, 32, 0.16);
            transition: all 0.18s ease;
        }

        .pp-navbar .nav-link:hover {
            background-color: #FEFEFE;
            color: #222420 !important;
            border-color: #222420;
            transform: translateY(-1px);
            box-shadow: 0 3px 8px rgba(34, 36, 32, 0.12);
        }

        .pp-navbar .nav-link.pp-nav-active {
            background-color: #222420;
            color: #FEFEFE !important;
            border-color: #222420;
            box-shadow: 0 3px 8px rgba(34, 36, 32, 0.18);
        }

        .pp-user-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            white-space: nowrap;
            flex-shrink: 0;
            background-color: #E0E7D7;
            color: #222420;
            border: 1px solid #9aa779;
            padding: 6px 14px;
            border-radius: 999px;
        }

        .pp-navbar .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            white-space: nowrap;
            flex-shrink: 0;
        }

        @media (max-width: 991.98px) {
            .pp-navbar .navbar-collapse {
                padding-top: 14px;
                padding-bottom: 6px;
            }

            .pp-navbar .navbar-nav {
                margin-right: 0 !important;
                gap: 8px;
                align-items: center;
            }

            .pp-navbar .nav-item,
            .pp-navbar .nav-link {
                width: 100%;
                max-width: 240px;
            }

            .pp-nav-actions {
                flex-wrap: wrap;
                margin-top: 10px !important;
                padding-top: 10px;
                border-top: 1px solid rgba(34, 36, 32, 0.14);
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <header>
        <nav class="navbar navbar-expand-lg navbar-light pp-navbar">
            <div class="container">
                <a class="navbar-brand d-inline-flex align-items-center" href="index.php">
                    <img src="logo.png" alt="Pickle Panda Logo" width="38" height="38" class="pp-logo-nav">
                    <span>PICKLE PANDA</span>
                </a>

                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="mainNav">
                    <ul class="navbar-nav ms-auto me-3 align-items-lg-center">
                        <li class="nav-item">
                            <a class="nav-link <?php echo ($currentFile == 'index.php') ? 'pp-nav-active' : ''; ?>" href="index.php">Home</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo ($currentFile == 'open-plays.php' || $currentFile == 'open-play-details.php') ? 'pp-nav-active' : ''; ?>" href="open-plays.php">Open Plays</a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?php echo ($currentFile == 'court-rental.php' || $currentFile == 'court-details.php' || $currentFile == 'my-rentals.php') ? 'pp-nav-active' : ''; ?>" href="court-rental.php">Court Rental</a>
                        </li>
                        <?php if ($loggedIn && !$hideDashboardsOnAuthPage && $role == "player") { ?>
                            <li class="nav-item">
                                <a class="nav-link <?php echo ($currentFile == 'player-dashboard.php') ? 'pp-nav-active' : ''; ?>" href="player-dashboard.php">Player Dashboard</a>
                            </li>
                        <?php } ?>
                        <?php if ($loggedIn && !$hideDashboardsOnAuthPage && $role == "admin") { ?>
                            <li class="nav-item">
                                <a class="nav-link <?php echo ($currentFile == 'admin-dashboard.php') ? 'pp-nav-active' : ''; ?>" href="admin-dashboard.php">Admin Dashboard</a>
                            </li>
                        <?php } ?>
                    </ul>
                    <div class="d-flex align-items-center justify-content-center gap-2 mt-2 mt-lg-0 pp-nav-actions">
                        <?php if ($loggedIn) { ?>
                            <span class="small fw-bold pp-user-pill"><?php echo htmlspecialchars($name); ?></span>
                            <a href="logout.php" class="btn pp-btn-outline btn-sm">Logout</a>
                        <?php } else { ?>
                            <a href="login.php" class="btn pp-btn-outline btn-sm">Login</a>
                            <a href="register.php" class="btn pp-btn-main btn-sm">Register</a>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </nav>
    </header>