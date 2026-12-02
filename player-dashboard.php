<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("location:login.php?auth=required");
    exit;
}

if ($_SESSION['role'] != "player") {
    header("location:admin-dashboard.php");
    exit;
}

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

$currentUserId = (int)$_SESSION['user_id'];
$message = "";
$errorMessage = "";

// ensure that the player has a profile row in the player_profiles table
$sqlCheckProf = "SELECT profile_id, avatar_url, preferred_sports, skill_level, ranking_points, matches_played, bio
                 FROM player_profiles
                 WHERE user_id = ?";
$stmtCheckProf = sqlsrv_query($connect, $sqlCheckProf, [$currentUserId]);
if ($stmtCheckProf == false) {
    die(print_r(sqlsrv_errors(), true));
}
$existingProf = sqlsrv_fetch_array($stmtCheckProf, SQLSRV_FETCH_ASSOC);

if (!$existingProf) {
    $sqlInitProf = "INSERT INTO player_profiles (user_id, avatar_url, preferred_sports, skill_level, ranking_points, matches_played, bio, updated_at)
                    VALUES (?, '', 'Pickleball', 'Beginner', 0, 0, '', GETDATE())";
    $stmtInitProf = sqlsrv_query($connect, $sqlInitProf, [$currentUserId]);
    if ($stmtInitProf == false) {
        die(print_r(sqlsrv_errors(), true));
    }
}

// handle profile update form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "update_profile") {
    $fullName = trim($_POST['full_name']);
    $skillLevel = trim($_POST['skill_level']);
    $preferredSports = trim($_POST['preferred_sports']);
    $bio = trim($_POST['bio']);

    if ($fullName == "") {
        $errorMessage = "Full name cannot be empty.";
    } else {
        $sqlFetchCur = "SELECT avatar_url FROM player_profiles WHERE user_id = ?";
        $stmtFetchCur = sqlsrv_query($connect, $sqlFetchCur, [$currentUserId]);
        $curProfRow = ($stmtFetchCur != false) ? sqlsrv_fetch_array($stmtFetchCur, SQLSRV_FETCH_ASSOC) : null;
        $avatarPath = ($curProfRow && isset($curProfRow['avatar_url'])) ? $curProfRow['avatar_url'] : "";

        $uploadOk = true;

        if (isset($_FILES['avatar']) && isset($_FILES['avatar']['name']) && $_FILES['avatar']['name'] != "") {
            $uploadDir = "uploads/";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $rawName = basename($_FILES['avatar']['name']);
            $cleanName = preg_replace("/[^A-Za-z0-9._-]/", "_", $rawName);
            $ext = strtolower(pathinfo($cleanName, PATHINFO_EXTENSION));
            $allowedExts = ['jpg', 'jpeg', 'png'];

            if (!in_array($ext, $allowedExts, true)) {
                $errorMessage = "Only JPG, JPEG, and PNG images are allowed for profile pictures.";
                $uploadOk = false;
            } else {
                $targetFile = $uploadDir . "player_" . $currentUserId . "_" . time() . "." . $ext;
                $moved = move_uploaded_file($_FILES['avatar']['tmp_name'], $targetFile);
                if ($moved) {
                    $avatarPath = $targetFile;
                } else {
                    $errorMessage = "Failed to upload profile picture.";
                    $uploadOk = false;
                }
            }
        }

        if ($uploadOk) {
            $sqlUpdUser = "UPDATE users SET full_name = ?, updated_at = GETDATE() WHERE user_id = ?";
            $stmtUpdUser = sqlsrv_query($connect, $sqlUpdUser, [$fullName, $currentUserId]);
            if ($stmtUpdUser == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $sqlUpdProf = "UPDATE player_profiles
                           SET avatar_url = ?, preferred_sports = ?, skill_level = ?, bio = ?, updated_at = GETDATE()
                           WHERE user_id = ?";
            $stmtUpdProf = sqlsrv_query($connect, $sqlUpdProf, [$avatarPath, $preferredSports, $skillLevel, $bio, $currentUserId]);
            if ($stmtUpdProf == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $_SESSION['full_name'] = $fullName;
            $message = "Profile updated successfully!";
        }
    }
}

// handle password change form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "change_password") {
    $currentPassword = $_POST['current_password'];
    $newPassword = $_POST['new_password'];
    $confirmNewPassword = $_POST['confirm_new_password'];

    if ($currentPassword == "" || $newPassword == "" || $confirmNewPassword == "") {
        $errorMessage = "Please fill in all password fields.";
    } elseif ($newPassword !== $confirmNewPassword) {
        $errorMessage = "New password and confirm password do not match.";
    } elseif (strlen($newPassword) < 6) {
        $errorMessage = "New password must be at least 6 characters long.";
    } else {
        $sqlPass = "SELECT password_hash FROM users WHERE user_id = ?";
        $stmtPass = sqlsrv_query($connect, $sqlPass, [$currentUserId]);
        if ($stmtPass == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $passRow = sqlsrv_fetch_array($stmtPass, SQLSRV_FETCH_ASSOC);

        if (!$passRow || !password_verify($currentPassword, $passRow['password_hash'])) {
            $errorMessage = "Current password is incorrect.";
        } else {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $sqlUpdPass = "UPDATE users SET password_hash = ?, updated_at = GETDATE() WHERE user_id = ?";
            $stmtUpdPass = sqlsrv_query($connect, $sqlUpdPass, [$newHash, $currentUserId]);
            if ($stmtUpdPass == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $message = "Password changed successfully!";
        }
    }
}

// handle recording match result
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "record_result") {
    $sessionId = (int)$_POST['session_id'];
    $outcome = trim($_POST['outcome']);

    if ($outcome != "won" && $outcome != "lost") {
        $errorMessage = "Invalid match result selected.";
    } else {
        $sqlPart = "SELECT participant_id, match_result
                    FROM open_play_participants
                    WHERE session_id = ? AND user_id = ? AND status = 'joined'";
        $stmtPart = sqlsrv_query($connect, $sqlPart, [$sessionId, $currentUserId]);
        if ($stmtPart == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $partRow = sqlsrv_fetch_array($stmtPart, SQLSRV_FETCH_ASSOC);

        if (!$partRow) {
            $errorMessage = "You are not an active participant in this open play session.";
        } elseif (!empty(trim((string)$partRow['match_result']))) {
            $errorMessage = "You have already recorded a result (" . strtoupper(trim($partRow['match_result'])) . ") for this open play session.";
        } else {
            $sqlUpdPart = "UPDATE open_play_participants
                           SET match_result = ?
                           WHERE participant_id = ? AND user_id = ?";
            $stmtUpdPart = sqlsrv_query($connect, $sqlUpdPart, [$outcome, (int)$partRow['participant_id'], $currentUserId]);
            if ($stmtUpdPart == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $sqlCurStats = "SELECT matches_played FROM player_profiles WHERE user_id = ?";
            $stmtCurStats = sqlsrv_query($connect, $sqlCurStats, [$currentUserId]);
            $curStats = sqlsrv_fetch_array($stmtCurStats, SQLSRV_FETCH_ASSOC);

            $curMatches = $curStats ? (int)$curStats['matches_played'] : 0;
            $newMatches = $curMatches + 1;

            $sqlUpdStats = "UPDATE player_profiles
                            SET matches_played = ?, updated_at = GETDATE()
                            WHERE user_id = ?";
            $stmtUpdStats = sqlsrv_query($connect, $sqlUpdStats, [$newMatches, $currentUserId]);
            if ($stmtUpdStats == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            if ($outcome == "won") {
                $message = "Match recorded as WON. Matches played updated to " . $newMatches . ".";
            } else {
                $message = "Match recorded as LOST. Matches played updated to " . $newMatches . ".";
            }
        }
    }
}

// handle leave game action
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "leave_game") {
    $sessionId = (int)$_POST['session_id'];

    $sqlChkPart = "SELECT participant_id, match_result
                   FROM open_play_participants
                   WHERE session_id = ? AND user_id = ? AND status = 'joined'";
    $stmtChkPart = sqlsrv_query($connect, $sqlChkPart, [$sessionId, $currentUserId]);
    if ($stmtChkPart == false) {
        die(print_r(sqlsrv_errors(), true));
    }
    $chkPartRow = sqlsrv_fetch_array($stmtChkPart, SQLSRV_FETCH_ASSOC);

    if ($chkPartRow) {
        $hasRecordedResult = !empty(trim((string)$chkPartRow['match_result']));
        if ($hasRecordedResult) {
            $sqlLeavePart = "UPDATE open_play_participants
                             SET status = 'left'
                             WHERE participant_id = ? AND user_id = ?";
            $stmtLeavePart = sqlsrv_query($connect, $sqlLeavePart, [(int)$chkPartRow['participant_id'], $currentUserId]);
            if ($stmtLeavePart == false) {
                die(print_r(sqlsrv_errors(), true));
            }
        } else {
            $sqlDelPart = "DELETE FROM open_play_participants
                           WHERE participant_id = ? AND user_id = ? AND status = 'joined'";
            $stmtDelPart = sqlsrv_query($connect, $sqlDelPart, [(int)$chkPartRow['participant_id'], $currentUserId]);
            if ($stmtDelPart == false) {
                die(print_r(sqlsrv_errors(), true));
            }
        }
    }

    $sqlCount = "SELECT COUNT(*) AS total_joined
                 FROM open_play_participants
                 WHERE session_id = ? AND status = 'joined'";
    $stmtCount = sqlsrv_query($connect, $sqlCount, [$sessionId]);
    $countRow = ($stmtCount != false) ? sqlsrv_fetch_array($stmtCount, SQLSRV_FETCH_ASSOC) : ['total_joined' => 0];
    $newCount = (int)$countRow['total_joined'];

    $sqlSess = "SELECT max_players, status FROM open_play_sessions WHERE session_id = ?";
    $stmtSess = sqlsrv_query($connect, $sqlSess, [$sessionId]);
    $sessRow = ($stmtSess != false) ? sqlsrv_fetch_array($stmtSess, SQLSRV_FETCH_ASSOC) : null;

    if ($sessRow) {
        $nextStatus = trim($sessRow['status']);
        if ($nextStatus != "cancelled") {
            $nextStatus = ($newCount >= (int)$sessRow['max_players']) ? "full" : "open";
        }
        $sqlUpdSess = "UPDATE open_play_sessions SET current_players = ?, status = ? WHERE session_id = ?";
        sqlsrv_query($connect, $sqlUpdSess, [$newCount, $nextStatus, $sessionId]);
    }

    $message = "You left the open play session.";
}

// handle cancel court
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "cancel_booking") {
    $bookingId = (int)$_POST['booking_id'];

    $sqlOwnBook = "SELECT booking_id, status FROM court_bookings WHERE booking_id = ? AND user_id = ?";
    $stmtOwnBook = sqlsrv_query($connect, $sqlOwnBook, [$bookingId, $currentUserId]);
    $ownBookRow = ($stmtOwnBook != false) ? sqlsrv_fetch_array($stmtOwnBook, SQLSRV_FETCH_ASSOC) : null;

    if (!$ownBookRow) {
        $errorMessage = "Reservation not found or does not belong to your account.";
    } elseif (trim($ownBookRow['status']) == "cancelled") {
        $errorMessage = "This reservation is already cancelled.";
    } else {
        $sqlCancelBook = "UPDATE court_bookings SET status = 'cancelled' WHERE booking_id = ? AND user_id = ?";
        $stmtCancelBook = sqlsrv_query($connect, $sqlCancelBook, [$bookingId, $currentUserId]);
        if ($stmtCancelBook == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $message = "Court reservation #" . $bookingId . " has been cancelled.";
    }
}

// reload user and profile data after any updates
$sqlUser = "SELECT user_id, full_name, email, role, created_at FROM users WHERE user_id = ?";
$stmtUser = sqlsrv_query($connect, $sqlUser, [$currentUserId]);
$userRow = ($stmtUser != false) ? sqlsrv_fetch_array($stmtUser, SQLSRV_FETCH_ASSOC) : null;

$sqlProf = "SELECT avatar_url, preferred_sports, skill_level, ranking_points, matches_played, bio
            FROM player_profiles
            WHERE user_id = ?";
$stmtProf = sqlsrv_query($connect, $sqlProf, [$currentUserId]);
$profRow = ($stmtProf != false) ? sqlsrv_fetch_array($stmtProf, SQLSRV_FETCH_ASSOC) : null;

$displayName = $userRow ? $userRow['full_name'] : $_SESSION['full_name'];
$displayEmail = $userRow ? $userRow['email'] : $_SESSION['email'];
$avatarUrl = ($profRow && isset($profRow['avatar_url']) && $profRow['avatar_url'] != "") ? $profRow['avatar_url'] : "logo.png";
$skillLevel = ($profRow && isset($profRow['skill_level']) && $profRow['skill_level'] != "") ? $profRow['skill_level'] : "Beginner";
$preferredSports = ($profRow && isset($profRow['preferred_sports']) && $profRow['preferred_sports'] != "") ? $profRow['preferred_sports'] : "Pickleball";
$bioText = ($profRow && isset($profRow['bio'])) ? $profRow['bio'] : "";

// fetch win/loss stats for this player
$sqlWL = "SELECT
            SUM(CASE WHEN LOWER(LTRIM(RTRIM(ISNULL(match_result, '')))) = 'won' THEN 1 ELSE 0 END) AS total_wins,
            SUM(CASE WHEN LOWER(LTRIM(RTRIM(ISNULL(match_result, '')))) = 'lost' THEN 1 ELSE 0 END) AS total_losses
          FROM open_play_participants
          WHERE user_id = ?";
$stmtWL = sqlsrv_query($connect, $sqlWL, [$currentUserId]);
$wlRow = ($stmtWL != false) ? sqlsrv_fetch_array($stmtWL, SQLSRV_FETCH_ASSOC) : null;
$winsCount = ($wlRow && isset($wlRow['total_wins'])) ? (int)$wlRow['total_wins'] : 0;
$lossesCount = ($wlRow && isset($wlRow['total_losses'])) ? (int)$wlRow['total_losses'] : 0;

$recordedTotal = $winsCount + $lossesCount;
$storedMatches = ($profRow && isset($profRow['matches_played'])) ? (int)$profRow['matches_played'] : 0;
$matchesPlayed = ($storedMatches > $recordedTotal) ? $storedMatches : $recordedTotal;

// fetch joined open play sessions for this player
$sqlJoinedGames = "SELECT s.session_id, s.title, s.venue_name, s.location_text, s.skill_level,
                          s.play_date, s.start_time, s.end_time, s.price_per_slot,
                          s.current_players, s.max_players, s.status, p.joined_at, p.match_result
                   FROM open_play_participants p
                   INNER JOIN open_play_sessions s ON p.session_id = s.session_id
                   WHERE p.user_id = ? AND p.status = 'joined'
                   ORDER BY s.play_date ASC, s.start_time ASC";
$stmtJoinedGames = sqlsrv_query($connect, $sqlJoinedGames, [$currentUserId]);
if ($stmtJoinedGames == false) {
    die(print_r(sqlsrv_errors(), true));
}

$joinedGames = [];
$upcomingGames = [];
$todayStr = date("Y-m-d");

while ($jg = sqlsrv_fetch_array($stmtJoinedGames, SQLSRV_FETCH_ASSOC)) {
    $jg['status_clean'] = trim($jg['status']);
    $jg['result_clean'] = isset($jg['match_result']) ? strtolower(trim((string)$jg['match_result'])) : "";
    $joinedGames[] = $jg;
    if ($jg['status_clean'] != "cancelled" && $jg['play_date'] >= $todayStr) {
        $upcomingGames[] = $jg;
    }
}

// fetch user's court bookings
$sqlBookings = "SELECT b.booking_id, b.court_id, b.booking_date, b.start_time, b.end_time,
                       b.total_amount, b.status, b.created_at,
                       c.court_name, c.location_text
                FROM court_bookings b
                INNER JOIN courts c ON b.court_id = c.court_id
                WHERE b.user_id = ?
                ORDER BY b.booking_date DESC, b.start_time DESC";
$stmtBookings = sqlsrv_query($connect, $sqlBookings, [$currentUserId]);
if ($stmtBookings == false) {
    die(print_r(sqlsrv_errors(), true));
}

$myBookings = [];
$activeBookingsCount = 0;
while ($mb = sqlsrv_fetch_array($stmtBookings, SQLSRV_FETCH_ASSOC)) {
    $mb['status_clean'] = trim($mb['status']);
    if ($mb['booking_date'] instanceof DateTime) {
        $mb['booking_date_str'] = $mb['booking_date']->format('Y-m-d');
    } else {
        $mb['booking_date_str'] = (string)$mb['booking_date'];
    }
    if ($mb['created_at'] instanceof DateTime) {
        $mb['created_at_str'] = $mb['created_at']->format('Y-m-d H:i');
    } else {
        $mb['created_at_str'] = (string)$mb['created_at'];
    }
    if ($mb['status_clean'] == "confirmed") {
        $activeBookingsCount++;
    }
    $myBookings[] = $mb;
}

// build recent activities feed with joined open plays and court bookings
$recentActivities = [];
$sqlHistory = "SELECT s.title, s.play_date, p.joined_at, p.match_result, p.status AS part_status
               FROM open_play_participants p
               INNER JOIN open_play_sessions s ON p.session_id = s.session_id
               WHERE p.user_id = ?
               ORDER BY p.joined_at DESC";
$stmtHistory = sqlsrv_query($connect, $sqlHistory, [$currentUserId]);
if ($stmtHistory != false) {
    while ($hg = sqlsrv_fetch_array($stmtHistory, SQLSRV_FETCH_ASSOC)) {
        $joinedStr = ($hg['joined_at'] instanceof DateTime) ? $hg['joined_at']->format('Y-m-d H:i') : (string)$hg['joined_at'];
        $resClean = isset($hg['match_result']) ? strtolower(trim((string)$hg['match_result'])) : "";
        $labelText = "Open play: " . $hg['title'] . " (" . $hg['play_date'] . ")";
        if ($resClean == "won") {
            $labelText .= " — Result: Won";
        } elseif ($resClean == "lost") {
            $labelText .= " — Result: Lost";
        } elseif (trim((string)$hg['part_status']) == 'joined') {
            $labelText = "Joined open play: " . $hg['title'] . " (" . $hg['play_date'] . ")";
        }
        $recentActivities[] = [
            'sort_key' => $joinedStr,
            'label' => $labelText,
            'time' => $joinedStr
        ];
    }
}
foreach ($myBookings as $mb) {
    $recentActivities[] = [
        'sort_key' => $mb['created_at_str'],
        'label' => "Booked " . $mb['court_name'] . " on " . $mb['booking_date_str'] . " (" . $mb['start_time'] . " - " . $mb['end_time'] . ") [" . strtoupper($mb['status_clean']) . "]",
        'time' => $mb['created_at_str']
    ];
}
usort($recentActivities, function ($a, $b) {
    return strcmp($b['sort_key'], $a['sort_key']);
});
$recentActivities = array_slice($recentActivities, 0, 6);

$pageTitle = "Player Dashboard | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h1>Player Dashboard</h1>
                <p class="pp-text-muted mb-0">Welcome back, <strong><?php echo htmlspecialchars($displayName); ?></strong></p>
            </div>
            <div class="d-flex gap-2">
                <a href="open-plays.php" class="btn pp-btn-main btn-sm">Browse Open Plays</a>
                <a href="court-rental.php" class="btn pp-btn-sky btn-sm">Rent a Court</a>
                <a href="logout.php" class="btn pp-btn-outline btn-sm">Logout</a>
            </div>
        </div>

        <?php if ($message != "") { ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php } ?>

        <?php if ($errorMessage != "") { ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php } ?>

        <!-- game stats -->
        <div class="row g-4 mb-4">
            <div class="col-sm-6 col-lg-3">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Joined Games</span>
                    <h2 class="mt-1 mb-0"><?php echo count($joinedGames); ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Upcoming Games</span>
                    <h2 class="mt-1 mb-0"><?php echo count($upcomingGames); ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Confirmed Court Bookings</span>
                    <h2 class="mt-1 mb-0"><?php echo $activeBookingsCount; ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Matches Played (W / L)</span>
                    <h2 class="mt-1 mb-0"><?php echo $matchesPlayed; ?> <span class="small pp-text-muted">(<?php echo $winsCount; ?>W / <?php echo $lossesCount; ?>L)</span></h2>
                </div>
            </div>
        </div>

        <!-- profile overview -->
        <div class="row g-4 mb-4">
            <div class="col-lg-5">
                <div class="pp-card mb-4" style="height: auto;">
                    <h3>My Profile</h3>
                    <div class="d-flex align-items-center gap-3 my-3">
                        <div class="pp-avatar-box" style="width: 110px; height: 110px; border-radius: 50%; overflow: hidden; flex-shrink: 0;">
                            <img src="<?php echo htmlspecialchars($avatarUrl); ?>" alt="Profile Picture" width="110" height="110" class="pp-avatar-img" style="width: 110px; height: 110px; object-fit: cover;">
                        </div>
                        <div>
                            <h4 class="mb-1"><?php echo htmlspecialchars($displayName); ?></h4>
                            <p class="pp-text-muted small mb-2"><?php echo htmlspecialchars($displayEmail); ?></p>
                            <span class="pp-tag-sky"><?php echo htmlspecialchars($skillLevel); ?></span>
                        </div>
                    </div>

                    <div class="p-3 mb-3 rounded border" style="background-color: #E0E7D7;">
                        <div class="d-flex justify-content-between small mb-1">
                            <span>Matches Played:</span>
                            <strong><?php echo $matchesPlayed; ?></strong>
                        </div>
                        <div class="d-flex justify-content-between small mb-0">
                            <span>Win / Loss Record:</span>
                            <strong><?php echo $winsCount; ?>W &ndash; <?php echo $lossesCount; ?>L</strong>
                        </div>
                    </div>

                    <p class="pp-text-muted small mb-1"><strong>Preferred Sports:</strong> <?php echo htmlspecialchars($preferredSports); ?></p>
                    <p class="pp-text-muted small mb-0"><strong>Bio:</strong> <?php echo ($bioText != "") ? htmlspecialchars($bioText) : "No bio added yet."; ?></p>
                </div>

                <!-- change password card -->
                <div class="pp-card" style="height: auto;">
                    <h3>Change Password</h3>
                    <form method="post" action="player-dashboard.php">
                        <input type="hidden" name="action" value="change_password">
                        <div class="mb-3">
                            <label class="form-label">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">New Password</label>
                            <input type="password" name="new_password" class="form-control" minlength="6" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" name="confirm_new_password" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn pp-btn-sky">Update Password</button>
                    </form>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="pp-card" style="height: auto;">
                    <h3>Edit Profile &amp; Profile Picture</h3>
                    <form method="post" action="player-dashboard.php" enctype="multipart/form-data">
                        <input type="hidden" name="action" value="update_profile">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Full Name</label>
                                <input type="text" name="full_name" class="form-control"
                                       value="<?php echo htmlspecialchars($displayName); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Skill Level</label>
                                <select name="skill_level" class="form-select">
                                    <option value="Beginner" <?php echo ($skillLevel == "Beginner") ? "selected" : ""; ?>>Beginner</option>
                                    <option value="Intermediate" <?php echo ($skillLevel == "Intermediate") ? "selected" : ""; ?>>Intermediate</option>
                                    <option value="Advanced" <?php echo ($skillLevel == "Advanced") ? "selected" : ""; ?>>Advanced</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Preferred Sports</label>
                                <input type="text" name="preferred_sports" class="form-control"
                                       value="<?php echo htmlspecialchars($preferredSports); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Profile Picture (JPG, JPEG, PNG)</label>
                                <input type="file" name="avatar" class="form-control" accept=".jpg,.jpeg,.png">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Bio</label>
                                <textarea name="bio" rows="4" class="form-control" placeholder="Tell other players about your play style..."><?php echo htmlspecialchars($bioText); ?></textarea>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn pp-btn-main">Save Profile</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- upcoming games -->
        <div class="row g-4 mb-4">
            <div class="col-lg-5">
                <div class="pp-card" style="height: auto;">
                    <h3>Upcoming Games</h3>
                    <?php if (count($upcomingGames) == 0) { ?>
                        <p class="pp-text-muted small mb-0">No upcoming games scheduled.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($upcomingGames as $ug) { ?>
                                <li class="list-group-item bg-transparent px-0">
                                    <strong><?php echo htmlspecialchars($ug['title']); ?></strong><br>
                                    <span class="pp-text-muted small">
                                        <?php echo htmlspecialchars($ug['venue_name']); ?> &bull; <?php echo htmlspecialchars($ug['play_date']); ?> (<?php echo htmlspecialchars($ug['start_time']); ?> - <?php echo htmlspecialchars($ug['end_time']); ?>)
                                    </span>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="pp-card" style="height: auto;">
                    <h3>Joined Games</h3>
                    <p class="pp-text-muted small mb-3">Record your match outcome after playing: mark whether you <strong>Won</strong> or <strong>Lost</strong>.</p>
                    <?php if (count($joinedGames) == 0) { ?>
                        <p class="pp-text-muted small mb-0">You haven't joined any open plays yet.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($joinedGames as $jg) { ?>
                                <li class="list-group-item bg-transparent d-flex flex-wrap justify-content-between align-items-center px-0 gap-2">
                                    <div>
                                        <strong><?php echo htmlspecialchars($jg['title']); ?></strong>
                                        <span class="badge <?php echo ($jg['status_clean'] == 'cancelled') ? 'text-bg-secondary' : 'text-bg-success'; ?> ms-1">
                                            <?php echo strtoupper(htmlspecialchars($jg['status_clean'])); ?>
                                        </span>
                                        <?php if ($jg['result_clean'] == "won") { ?>
                                            <span class="badge text-bg-primary ms-1">WON</span>
                                        <?php } elseif ($jg['result_clean'] == "lost") { ?>
                                            <span class="badge text-bg-danger ms-1">LOST</span>
                                        <?php } ?>
                                        <br>
                                        <span class="pp-text-muted small">
                                            <?php echo htmlspecialchars($jg['play_date']); ?> &bull; <?php echo htmlspecialchars($jg['start_time']); ?> - <?php echo htmlspecialchars($jg['end_time']); ?> &bull; <?php echo (int)$jg['current_players']; ?>/<?php echo (int)$jg['max_players']; ?>
                                        </span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php if ($jg['result_clean'] == "") { ?>
                                            <form method="post" action="player-dashboard.php" class="d-inline">
                                                <input type="hidden" name="action" value="record_result">
                                                <input type="hidden" name="session_id" value="<?php echo (int)$jg['session_id']; ?>">
                                                <input type="hidden" name="outcome" value="won">
                                                <button type="submit" class="btn btn-sm btn-success">Won</button>
                                            </form>
                                            <form method="post" action="player-dashboard.php" class="d-inline">
                                                <input type="hidden" name="action" value="record_result">
                                                <input type="hidden" name="session_id" value="<?php echo (int)$jg['session_id']; ?>">
                                                <input type="hidden" name="outcome" value="lost">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Lost</button>
                                            </form>
                                        <?php } ?>
                                        <a href="open-play-details.php?id=<?php echo (int)$jg['session_id']; ?>" class="btn btn-sm pp-btn-outline">View</a>
                                        <form method="post" action="player-dashboard.php" class="d-inline">
                                            <input type="hidden" name="action" value="leave_game">
                                            <input type="hidden" name="session_id" value="<?php echo (int)$jg['session_id']; ?>">
                                            <button type="submit" class="btn btn-sm pp-btn-sky">Leave</button>
                                        </form>
                                    </div>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- court reservations -->
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="pp-card" style="height: auto;">
                    <h3>My Court Reservations</h3>
                    <?php if (count($myBookings) == 0) { ?>
                        <p class="pp-text-muted small mb-0">You have no court reservations yet.</p>
                    <?php } else { ?>
                        <div class="table-responsive">
                            <table class="table table-striped align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Court</th>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($myBookings as $mb) { ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($mb['court_name']); ?></strong><br>
                                                <span class="pp-text-muted small"><?php echo htmlspecialchars($mb['location_text']); ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars($mb['booking_date_str']); ?></td>
                                            <td><?php echo htmlspecialchars($mb['start_time']) . " - " . htmlspecialchars($mb['end_time']); ?></td>
                                            <td>PHP <?php echo number_format((float)$mb['total_amount'], 2); ?></td>
                                            <td>
                                                <span class="badge <?php echo ($mb['status_clean'] == 'confirmed') ? 'text-bg-success' : 'text-bg-secondary'; ?>">
                                                    <?php echo strtoupper(htmlspecialchars($mb['status_clean'])); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($mb['status_clean'] == 'confirmed') { ?>
                                                    <form method="post" action="player-dashboard.php" class="d-inline">
                                                        <input type="hidden" name="action" value="cancel_booking">
                                                        <input type="hidden" name="booking_id" value="<?php echo (int)$mb['booking_id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                                    </form>
                                                <?php } else { ?>
                                                    <span class="pp-text-muted small">-</span>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="pp-card" style="height: auto;">
                    <h3>Recent Activities</h3>
                    <?php if (count($recentActivities) == 0) { ?>
                        <p class="pp-text-muted small mb-0">No recent game or booking activities yet.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($recentActivities as $act) { ?>
                                <li class="list-group-item bg-transparent px-0">
                                    <div class="small"><?php echo htmlspecialchars($act['label']); ?></div>
                                    <?php if ($act['time'] != "") { ?>
                                        <div class="pp-text-muted small"><?php echo htmlspecialchars($act['time']); ?></div>
                                    <?php } ?>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
</main>

<?php include "footer.php"; ?>