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

$sessionId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($sessionId <= 0) {
    header("location:open-plays.php");
    exit;
}

$message = "";
$errorMessage = "";

$isLoggedIn = isset($_SESSION['user_id']);
$currentUserId = $isLoggedIn ? (int)$_SESSION['user_id'] : 0;
$currentRole = ($isLoggedIn && isset($_SESSION['role'])) ? $_SESSION['role'] : "";

// fetch session details
$sqlSess = "SELECT s.*, u.full_name AS organizer_name
            FROM open_play_sessions s
            LEFT JOIN users u ON s.organizer_id = u.user_id
            WHERE s.session_id = ?";
$stmtSess = sqlsrv_query($connect, $sqlSess, [$sessionId]);
if ($stmtSess == false) {
    die(print_r(sqlsrv_errors(), true));
}
$session = sqlsrv_fetch_array($stmtSess, SQLSRV_FETCH_ASSOC);

if (!$session) {
    header("location:open-plays.php");
    exit;
}

$canManage = ($isLoggedIn && ($currentRole == "admin" || (int)$session['organizer_id'] == $currentUserId));

// handle joins
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "join_session") {
    if (!$isLoggedIn) {
        header("location:login.php?auth=required");
        exit;
    }

    if ($currentRole == "admin") {
        $errorMessage = "Admins cannot join open plays. You can only manage them.";
    } elseif ($session['status'] != "open") {
        $errorMessage = "This session is not open for joining.";
    } else {
        $sqlDup = "SELECT participant_id FROM open_play_participants WHERE session_id = ? AND user_id = ? AND status = 'joined'";
        $stmtDup = sqlsrv_query($connect, $sqlDup, [$sessionId, $currentUserId]);
        if ($stmtDup == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $dupRow = sqlsrv_fetch_array($stmtDup, SQLSRV_FETCH_ASSOC);

        if ($dupRow) {
            $errorMessage = "You have already joined this open play.";
        } elseif ((int)$session['current_players'] >= (int)$session['max_players']) {
            $errorMessage = "This session has already reached maximum capacity.";
        } else {
            $sqlJoin = "INSERT INTO open_play_participants (session_id, user_id, slots_reserved, status, joined_at)
                        VALUES (?, ?, 1, 'joined', GETDATE())";
            $stmtJoin = sqlsrv_query($connect, $sqlJoin, [$sessionId, $currentUserId]);
            if ($stmtJoin == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $sqlCount = "SELECT COUNT(*) AS total_joined FROM open_play_participants WHERE session_id = ? AND status = 'joined'";
            $stmtCount = sqlsrv_query($connect, $sqlCount, [$sessionId]);
            $countRow = sqlsrv_fetch_array($stmtCount, SQLSRV_FETCH_ASSOC);
            $newCount = (int)$countRow['total_joined'];
            $newStatus = ($newCount >= (int)$session['max_players']) ? "full" : "open";

            $sqlUpd = "UPDATE open_play_sessions SET current_players = ?, status = ? WHERE session_id = ?";
            sqlsrv_query($connect, $sqlUpd, [$newCount, $newStatus, $sessionId]);

            $message = "You joined this open play session!";
        }
    }
}

// handle leave from session (preserve recorded match results if any exist)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "leave_session") {
    if (!$isLoggedIn) {
        header("location:login.php?auth=required");
        exit;
    }

    if ($currentRole == "admin") {
        $errorMessage = "Admins do not participate in open plays.";
    } else {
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
                $stmtLeave = sqlsrv_query(
                    $connect,
                    "UPDATE open_play_participants SET status = 'left' WHERE participant_id = ? AND user_id = ?",
                    [(int)$chkPartRow['participant_id'], $currentUserId]
                );
                if ($stmtLeave == false) {
                    die(print_r(sqlsrv_errors(), true));
                }
            } else {
                $stmtDel = sqlsrv_query(
                    $connect,
                    "DELETE FROM open_play_participants WHERE participant_id = ? AND user_id = ? AND status = 'joined'",
                    [(int)$chkPartRow['participant_id'], $currentUserId]
                );
                if ($stmtDel == false) {
                    die(print_r(sqlsrv_errors(), true));
                }
            }
        }

        $sqlCount = "SELECT COUNT(*) AS total_joined FROM open_play_participants WHERE session_id = ? AND status = 'joined'";
        $stmtCount = sqlsrv_query($connect, $sqlCount, [$sessionId]);
        $countRow = sqlsrv_fetch_array($stmtCount, SQLSRV_FETCH_ASSOC);
        $newCount = (int)$countRow['total_joined'];

        $nextStatus = ($session['status'] == "cancelled") ? "cancelled" : (($newCount >= (int)$session['max_players']) ? "full" : "open");
        $sqlUpd = "UPDATE open_play_sessions SET current_players = ?, status = ? WHERE session_id = ?";
        sqlsrv_query($connect, $sqlUpd, [$newCount, $nextStatus, $sessionId]);

        $message = "You left this open play session.";
    }
}

// handle edit session, admin only
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "edit_session") {
    if (!$canManage) {
        $errorMessage = "You are not authorized to edit this open play session.";
    } else {
        $title = trim($_POST['title']);
        $venueName = trim($_POST['venue_name']);
        $locationText = trim($_POST['location_text']);
        $skillLevel = trim($_POST['skill_level']);
        $playDate = trim($_POST['play_date']);
        $startTime = trim($_POST['start_time']);
        $endTime = trim($_POST['end_time']);
        $pricePerSlot = (int)$_POST['price_per_slot'];
        $maxPlayers = (int)$_POST['max_players'];
        $notes = trim($_POST['notes']);

        if ($title == "" || $venueName == "" || $locationText == "" || $playDate == "" || $startTime == "" || $endTime == "") {
            $errorMessage = "Please fill in all required fields.";
        } elseif ($maxPlayers < (int)$session['current_players']) {
            $errorMessage = "Max players cannot be lower than current joined players (" . (int)$session['current_players'] . ").";
        } else {
            $nextStatus = $session['status'];
            if ($nextStatus != "cancelled") {
                $nextStatus = ((int)$session['current_players'] >= $maxPlayers) ? "full" : "open";
            }

            $sqlEdit = "UPDATE open_play_sessions
                        SET title = ?, venue_name = ?, location_text = ?, skill_level = ?,
                            play_date = ?, start_time = ?, end_time = ?, price_per_slot = ?,
                            max_players = ?, status = ?, notes = ?
                        WHERE session_id = ?";
            $paramsEdit = [
                $title, $venueName, $locationText, $skillLevel,
                $playDate, $startTime, $endTime, $pricePerSlot,
                $maxPlayers, $nextStatus, $notes, $sessionId
            ];
            $stmtEdit = sqlsrv_query($connect, $sqlEdit, $paramsEdit);
            if ($stmtEdit == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $message = "Open play session updated!";
        }
    }
}

// handle cancel session
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "cancel_session") {
    if (!$canManage) {
        $errorMessage = "You are not authorized to cancel this open play session.";
    } else {
        $sqlCancel = "UPDATE open_play_sessions SET status = 'cancelled' WHERE session_id = ?";
        $stmtCancel = sqlsrv_query($connect, $sqlCancel, [$sessionId]);
        if ($stmtCancel == false) {
            die(print_r(sqlsrv_errors(), true));
        }

        $message = "Open play session has been cancelled.";
    }
}

// reload latest session deets
$stmtSess = sqlsrv_query($connect, $sqlSess, [$sessionId]);
$session = sqlsrv_fetch_array($stmtSess, SQLSRV_FETCH_ASSOC);
$canManage = ($isLoggedIn && ($currentRole == "admin" || (int)$session['organizer_id'] == $currentUserId));

// Fetch joined players along with their profile picture from player_profiles
$sqlParts = "SELECT p.participant_id, p.user_id, p.joined_at, u.full_name, u.email, pp.avatar_url
             FROM open_play_participants p
             INNER JOIN users u ON p.user_id = u.user_id
             LEFT JOIN player_profiles pp ON p.user_id = pp.user_id
             WHERE p.session_id = ? AND p.status = 'joined'
             ORDER BY p.joined_at ASC";
$stmtParts = sqlsrv_query($connect, $sqlParts, [$sessionId]);
if ($stmtParts == false) {
    die(print_r(sqlsrv_errors(), true));
}

$participants = [];
$userIsJoined = false;
while ($pRow = sqlsrv_fetch_array($stmtParts, SQLSRV_FETCH_ASSOC)) {
    $rawAvatar = isset($pRow['avatar_url']) ? trim((string)$pRow['avatar_url']) : "";
    $pRow['avatar_display'] = ($rawAvatar != "" && file_exists($rawAvatar)) ? $rawAvatar : "logo.png";
    $participants[] = $pRow;
    if ($isLoggedIn && (int)$pRow['user_id'] == $currentUserId) {
        $userIsJoined = true;
    }
}

$currP = (int)$session['current_players'];
$maxP = (int)$session['max_players'];
$isFull = ($currP >= $maxP);
$isCancelled = ($session['status'] == "cancelled");

$pageTitle = htmlspecialchars($session['title']) . " | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <a href="open-plays.php" class="btn pp-btn-outline btn-sm mb-3">Back to Open Plays</a>

        <?php if ($message != "") { ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php } ?>

        <?php if ($errorMessage != "") { ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php } ?>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="pp-card">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="pp-tag-lilac"><?php echo htmlspecialchars($session['skill_level']); ?></span>
                        <span class="pp-tag-sky"><?php echo strtoupper(htmlspecialchars($session['status'])); ?></span>
                    </div>
                    <h1><?php echo htmlspecialchars($session['title']); ?></h1>
                    <p class="pp-text-muted small mb-3">Hosted by: <strong><?php echo htmlspecialchars($session['organizer_name'] ? $session['organizer_name'] : "Host"); ?></strong></p>

                    <p class="mb-1"><strong>Venue:</strong> <?php echo htmlspecialchars($session['venue_name']); ?></p>
                    <p class="mb-1"><strong>Location:</strong> <?php echo htmlspecialchars($session['location_text']); ?></p>
                    <p class="mb-1"><strong>Date:</strong> <?php echo htmlspecialchars($session['play_date']); ?></p>
                    <p class="mb-1"><strong>Time:</strong> <?php echo htmlspecialchars($session['start_time']); ?> - <?php echo htmlspecialchars($session['end_time']); ?></p>
                    <p class="mb-1"><strong>Players:</strong> <?php echo $currP; ?> / <?php echo $maxP; ?></p>
                    <p class="pp-price my-3">PHP <?php echo number_format((int)$session['price_per_slot'], 2); ?></p>

                    <?php if ($session['notes'] != "") { ?>
                        <p class="pp-text-muted small mb-3"><strong>Notes:</strong> <?php echo htmlspecialchars($session['notes']); ?></p>
                    <?php } ?>

                    <div class="d-flex flex-wrap gap-2">
                        <?php if (!$isCancelled && $currentRole != "admin") { ?>
                            <?php if ($userIsJoined) { ?>
                                <form method="post" action="open-play-details.php?id=<?php echo $sessionId; ?>">
                                    <input type="hidden" name="action" value="leave_session">
                                    <button type="submit" class="btn pp-btn-sky">Leave Game</button>
                                </form>
                            <?php } elseif ($isFull) { ?>
                                <button type="button" class="btn btn-secondary" disabled>Session Full</button>
                            <?php } else { ?>
                                <form method="post" action="open-play-details.php?id=<?php echo $sessionId; ?>">
                                    <input type="hidden" name="action" value="join_session">
                                    <button type="submit" class="btn pp-btn-main">Join Game</button>
                                </form>
                            <?php } ?>
                        <?php } ?>

                        <?php if ($canManage && !$isCancelled) { ?>
                            <form method="post" action="open-play-details.php?id=<?php echo $sessionId; ?>">
                                <input type="hidden" name="action" value="cancel_session">
                                <button type="submit" class="btn btn-outline-danger">Cancel Session</button>
                            </form>
                        <?php } ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="pp-card">
                    <h3>Joined Players (<?php echo count($participants); ?> / <?php echo $maxP; ?>)</h3>
                    <?php if (count($participants) == 0) { ?>
                        <p class="pp-text-muted small mb-0">No players have joined yet.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($participants as $part) { ?>
                                <li class="list-group-item bg-transparent d-flex align-items-center gap-3 px-0">
                                    <img src="<?php echo htmlspecialchars($part['avatar_display']); ?>"
                                         alt="<?php echo htmlspecialchars($part['full_name']); ?>"
                                         width="42"
                                         height="42"
                                         style="width: 42px; height: 42px; border-radius: 50%; object-fit: cover; flex-shrink: 0; border: 1px solid rgba(34, 36, 32, 0.25);">
                                    <strong><?php echo htmlspecialchars($part['full_name']); ?></strong>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </div>
            </div>
        </div>

        <?php if ($canManage) { ?>
            <div class="pp-card mt-4">
                <h3>Edit Open Play Session</h3>
                <form method="post" action="open-play-details.php?id=<?php echo $sessionId; ?>">
                    <input type="hidden" name="action" value="edit_session">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Session Title</label>
                            <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($session['title']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Venue Name</label>
                            <input type="text" name="venue_name" class="form-control" value="<?php echo htmlspecialchars($session['venue_name']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Location</label>
                            <input type="text" name="location_text" class="form-control" value="<?php echo htmlspecialchars($session['location_text']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Skill Level</label>
                            <select name="skill_level" class="form-select">
                                <option value="Beginner" <?php echo ($session['skill_level'] == "Beginner") ? "selected" : ""; ?>>Beginner</option>
                                <option value="Intermediate" <?php echo ($session['skill_level'] == "Intermediate") ? "selected" : ""; ?>>Intermediate</option>
                                <option value="Advanced" <?php echo ($session['skill_level'] == "Advanced") ? "selected" : ""; ?>>Advanced</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date</label>
                            <input type="date" name="play_date" class="form-control" value="<?php echo htmlspecialchars($session['play_date']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Start Time</label>
                            <input type="text" name="start_time" class="form-control" value="<?php echo htmlspecialchars($session['start_time']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">End Time</label>
                            <input type="text" name="end_time" class="form-control" value="<?php echo htmlspecialchars($session['end_time']); ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Price per Slot (PHP)</label>
                            <input type="number" name="price_per_slot" class="form-control" value="<?php echo (int)$session['price_per_slot']; ?>" min="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Max Players</label>
                            <input type="number" name="max_players" class="form-control" value="<?php echo (int)$session['max_players']; ?>" min="<?php echo (int)$session['current_players']; ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="2" class="form-control"><?php echo htmlspecialchars($session['notes']); ?></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn pp-btn-main">Save Changes</button>
                        </div>
                    </div>
                </form>
            </div>
        <?php } ?>
    </div>
</main>

<?php include "footer.php"; ?>