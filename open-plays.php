<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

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

$message = "";
$errorMessage = "";

$isLoggedIn = isset($_SESSION['user_id']);
$currentUserId = $isLoggedIn ? (int)$_SESSION['user_id'] : 0;
$currentRole = ($isLoggedIn && isset($_SESSION['role'])) ? $_SESSION['role'] : "";
$isAdmin = ($isLoggedIn && $currentRole == "admin");

// Handle Create New Open Play (Admin only)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "create_session") {
    if (!$isLoggedIn) {
        header("location:login.php?auth=required");
        exit;
    }

    if (!$isAdmin) {
        $errorMessage = "Only admins can create open play sessions. Players can only join existing open plays.";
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
            $errorMessage = "Please fill in all required open play fields.";
        } elseif ($maxPlayers < 2) {
            $errorMessage = "Maximum players must be at least 2.";
        } elseif ($pricePerSlot < 0) {
            $errorMessage = "Price per slot cannot be negative.";
        } else {
            $sqlInsert = "INSERT INTO open_play_sessions
                          (organizer_id, title, venue_name, location_text, skill_level, play_date, start_time, end_time, price_per_slot, max_players, current_players, status, notes, created_at)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'open', ?, GETDATE())";
            $paramsInsert = [
                $currentUserId,
                $title,
                $venueName,
                $locationText,
                $skillLevel,
                $playDate,
                $startTime,
                $endTime,
                $pricePerSlot,
                $maxPlayers,
                $notes
            ];
            $stmtInsert = sqlsrv_query($connect, $sqlInsert, $paramsInsert);
            if ($stmtInsert == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $message = "Open play session created successfully!";
        }
    }
}

// handle join open play
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "join_session") {
    if (!$isLoggedIn) {
        header("location:login.php?auth=required");
        exit;
    }

    if ($isAdmin) {
        $errorMessage = "Admins cannot join open plays. You can only manage them.";
    } else {
        $sessionId = (int)$_POST['session_id'];

        $sqlSession = "SELECT session_id, max_players, current_players, status
                       FROM open_play_sessions
                       WHERE session_id = ?";
        $stmtSession = sqlsrv_query($connect, $sqlSession, [$sessionId]);
        if ($stmtSession == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $sessionRow = sqlsrv_fetch_array($stmtSession, SQLSRV_FETCH_ASSOC);

        if (!$sessionRow) {
            $errorMessage = "Open play session not found.";
        } elseif (trim($sessionRow['status']) != "open") {
            $errorMessage = "This open play session is not open for joining.";
        } else {
            $sqlDup = "SELECT participant_id
                       FROM open_play_participants
                       WHERE session_id = ? AND user_id = ? AND status = 'joined'";
            $stmtDup = sqlsrv_query($connect, $sqlDup, [$sessionId, $currentUserId]);
            if ($stmtDup == false) {
                die(print_r(sqlsrv_errors(), true));
            }
            $dupRow = sqlsrv_fetch_array($stmtDup, SQLSRV_FETCH_ASSOC);

            if ($dupRow) {
                $errorMessage = "You have already joined this open play session.";
            } elseif ((int)$sessionRow['current_players'] >= (int)$sessionRow['max_players']) {
                $errorMessage = "This open play session has already reached its maximum capacity.";
            } else {
                $sqlJoin = "INSERT INTO open_play_participants (session_id, user_id, slots_reserved, status, joined_at)
                            VALUES (?, ?, 1, 'joined', GETDATE())";
                $stmtJoin = sqlsrv_query($connect, $sqlJoin, [$sessionId, $currentUserId]);
                if ($stmtJoin == false) {
                    die(print_r(sqlsrv_errors(), true));
                }

                $sqlCount = "SELECT COUNT(*) AS total_joined
                             FROM open_play_participants
                             WHERE session_id = ? AND status = 'joined'";
                $stmtCount = sqlsrv_query($connect, $sqlCount, [$sessionId]);
                if ($stmtCount == false) {
                    die(print_r(sqlsrv_errors(), true));
                }
                $countRow = sqlsrv_fetch_array($stmtCount, SQLSRV_FETCH_ASSOC);
                $newCount = (int)$countRow['total_joined'];

                $newStatus = ($newCount >= (int)$sessionRow['max_players']) ? "full" : "open";

                $sqlUpdate = "UPDATE open_play_sessions
                              SET current_players = ?, status = ?
                              WHERE session_id = ?";
                $stmtUpdate = sqlsrv_query($connect, $sqlUpdate, [$newCount, $newStatus, $sessionId]);
                if ($stmtUpdate == false) {
                    die(print_r(sqlsrv_errors(), true));
                }

                // Ensure player profile exists without tallying points
                $sqlProfCheck = "SELECT profile_id FROM player_profiles WHERE user_id = ?";
                $stmtProfCheck = sqlsrv_query($connect, $sqlProfCheck, [$currentUserId]);
                $profCheckRow = ($stmtProfCheck != false) ? sqlsrv_fetch_array($stmtProfCheck, SQLSRV_FETCH_ASSOC) : null;

                if (!$profCheckRow) {
                    $sqlInsProf = "INSERT INTO player_profiles (user_id, avatar_url, preferred_sports, skill_level, ranking_points, matches_played, bio, updated_at)
                                   VALUES (?, '', 'Pickleball', 'Beginner', 0, 0, '', GETDATE())";
                    sqlsrv_query($connect, $sqlInsProf, [$currentUserId]);
                }

                $message = "You joined the open play session!";
            }
        }
    }
}

// handle leave open play
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "leave_session") {
    if (!$isLoggedIn) {
        header("location:login.php?auth=required");
        exit;
    }

    if ($isAdmin) {
        $errorMessage = "Admins do not participate in open plays.";
    } else {
        $sessionId = (int)$_POST['session_id'];

        $sqlChkLeave = "SELECT participant_id, match_result
                        FROM open_play_participants
                        WHERE session_id = ? AND user_id = ? AND status = 'joined'";
        $stmtChkLeave = sqlsrv_query($connect, $sqlChkLeave, [$sessionId, $currentUserId]);
        if ($stmtChkLeave == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $chkLeaveRow = sqlsrv_fetch_array($stmtChkLeave, SQLSRV_FETCH_ASSOC);

        if ($chkLeaveRow) {
            $cleanResult = strtolower(trim((string)$chkLeaveRow['match_result']));
            if ($cleanResult === 'won' || $cleanResult === 'lost') {
                $sqlLeave = "UPDATE open_play_participants
                             SET status = 'left'
                             WHERE participant_id = ? AND user_id = ?";
                $stmtLeave = sqlsrv_query($connect, $sqlLeave, [(int)$chkLeaveRow['participant_id'], $currentUserId]);
            } else {
                $sqlLeave = "DELETE FROM open_play_participants
                             WHERE participant_id = ? AND user_id = ? AND status = 'joined'";
                $stmtLeave = sqlsrv_query($connect, $sqlLeave, [(int)$chkLeaveRow['participant_id'], $currentUserId]);
            }
            if ($stmtLeave == false) {
                die(print_r(sqlsrv_errors(), true));
            }
        }

        $sqlCount = "SELECT COUNT(*) AS total_joined
                     FROM open_play_participants
                     WHERE session_id = ? AND status = 'joined'";
        $stmtCount = sqlsrv_query($connect, $sqlCount, [$sessionId]);
        if ($stmtCount == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $countRow = sqlsrv_fetch_array($stmtCount, SQLSRV_FETCH_ASSOC);
        $newCount = (int)$countRow['total_joined'];

        $sqlSess = "SELECT max_players, status FROM open_play_sessions WHERE session_id = ?";
        $stmtSess = sqlsrv_query($connect, $sqlSess, [$sessionId]);
        if ($stmtSess == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $sessRow = sqlsrv_fetch_array($stmtSess, SQLSRV_FETCH_ASSOC);

        if ($sessRow) {
            $nextStatus = trim($sessRow['status']);
            if ($nextStatus != "cancelled") {
                $nextStatus = ($newCount >= (int)$sessRow['max_players']) ? "full" : "open";
            }
            $sqlUpd = "UPDATE open_play_sessions
                       SET current_players = ?, status = ?
                       WHERE session_id = ?";
            $stmtUpd = sqlsrv_query($connect, $sqlUpd, [$newCount, $nextStatus, $sessionId]);
            if ($stmtUpd == false) {
                die(print_r(sqlsrv_errors(), true));
            }
        }

        $message = "You left the open play session.";
    }
}

// handle refresh feed action
if (isset($_GET['refresh']) && $_GET['refresh'] == "1") {
    $message = "Open plays feed refreshed. Cancelled sessions have been removed from the feed.";
}

// search and filter inputs
$searchKeyword = isset($_GET['search']) ? trim($_GET['search']) : "";
$filterSkill = isset($_GET['skill_level']) ? trim($_GET['skill_level']) : "";
$filterDate = isset($_GET['play_date']) ? trim($_GET['play_date']) : "";

$sqlList = "SELECT s.session_id, s.organizer_id, s.title, s.venue_name, s.location_text,
                   s.skill_level, s.play_date, s.start_time, s.end_time,
                   s.price_per_slot, s.max_players, s.current_players, s.status,
                   u.full_name AS organizer_name
            FROM open_play_sessions s
            LEFT JOIN users u ON s.organizer_id = u.user_id
            WHERE RTRIM(s.status) != 'cancelled'";
$paramsList = [];

if ($searchKeyword != "") {
    $sqlList .= " AND (s.title LIKE ? OR s.venue_name LIKE ? OR s.location_text LIKE ?)";
    $likeWord = "%" . $searchKeyword . "%";
    $paramsList[] = $likeWord;
    $paramsList[] = $likeWord;
    $paramsList[] = $likeWord;
}

if ($filterSkill != "" && $filterSkill != "All") {
    $sqlList .= " AND s.skill_level = ?";
    $paramsList[] = $filterSkill;
}

if ($filterDate != "") {
    $sqlList .= " AND s.play_date = ?";
    $paramsList[] = $filterDate;
}

$sqlList .= " ORDER BY s.play_date ASC, s.start_time ASC";

$stmtList = sqlsrv_query($connect, $sqlList, $paramsList);
if ($stmtList == false) {
    die(print_r(sqlsrv_errors(), true));
}

$sessions = [];
while ($row = sqlsrv_fetch_array($stmtList, SQLSRV_FETCH_ASSOC)) {
    $row['status_clean'] = trim($row['status']);
    $sessions[] = $row;
}

// track which sessions the current user has joined
$joinedSessionIds = [];
if ($isLoggedIn && !$isAdmin) {
    $sqlJoined = "SELECT session_id
                  FROM open_play_participants
                  WHERE user_id = ? AND status = 'joined'";
    $stmtJoined = sqlsrv_query($connect, $sqlJoined, [$currentUserId]);
    if ($stmtJoined == false) {
        die(print_r(sqlsrv_errors(), true));
    }
    while ($jRow = sqlsrv_fetch_array($stmtJoined, SQLSRV_FETCH_ASSOC)) {
        $joinedSessionIds[] = (int)$jRow['session_id'];
    }
}

// build refresh feed URL
$refreshParams = ['refresh' => '1'];
if ($searchKeyword != "") {
    $refreshParams['search'] = $searchKeyword;
}
if ($filterSkill != "" && $filterSkill != "All") {
    $refreshParams['skill_level'] = $filterSkill;
}
if ($filterDate != "") {
    $refreshParams['play_date'] = $filterDate;
}
$refreshFeedUrl = "open-plays.php?" . http_build_query($refreshParams);

$pageTitle = "Open Plays | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h1>Open Plays</h1>
                <p class="pp-text-muted mb-0">
                    <?php if ($isAdmin) { ?>
                        Manage open play sessions and refresh the feed to remove cancelled games.
                    <?php } else { ?>
                        Browse available open play sessions and join games.
                    <?php } ?>
                </p>
            </div>
            <a href="<?php echo htmlspecialchars($refreshFeedUrl); ?>" class="btn pp-btn-sky btn-sm">Refresh Feed</a>
        </div>

        <?php if ($message != "") { ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php } ?>

        <?php if ($errorMessage != "") { ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php } ?>

        <!-- Search & Filter Form -->
        <div class="pp-card mb-4" style="height: auto;">
            <form method="get" action="open-plays.php" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Search Title, Venue, or Location</label>
                    <input type="text" name="search" class="form-control"
                           placeholder="e.g., ALAB, Imus, Sunrise"
                           value="<?php echo htmlspecialchars($searchKeyword); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Skill Level</label>
                    <select name="skill_level" class="form-select">
                        <option value="All" <?php echo ($filterSkill == "" || $filterSkill == "All") ? "selected" : ""; ?>>All Levels</option>
                        <option value="Beginner" <?php echo ($filterSkill == "Beginner") ? "selected" : ""; ?>>Beginner</option>
                        <option value="Intermediate" <?php echo ($filterSkill == "Intermediate") ? "selected" : ""; ?>>Intermediate</option>
                        <option value="Advanced" <?php echo ($filterSkill == "Advanced") ? "selected" : ""; ?>>Advanced</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date</label>
                    <input type="date" name="play_date" class="form-control"
                           value="<?php echo htmlspecialchars($filterDate); ?>">
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn pp-btn-main w-100">Filter</button>
                    <a href="open-plays.php" class="btn pp-btn-outline">Reset</a>
                </div>
            </form>
        </div>

        <!-- open play listings -->
        <div class="row g-4 mb-5">
            <?php if (count($sessions) == 0) { ?>
                <div class="col-12">
                    <div class="pp-card" style="height: auto;">
                        <h3>No Active Open Plays Found</h3>
                        <p class="pp-text-muted mb-0">Try changing your search or filter, or refresh the feed.</p>
                    </div>
                </div>
            <?php } else { ?>
                <?php foreach ($sessions as $sess) {
                    $sid = (int)$sess['session_id'];
                    $currP = (int)$sess['current_players'];
                    $maxP = (int)$sess['max_players'];
                    $isJoined = in_array($sid, $joinedSessionIds);
                    $isFull = ($currP >= $maxP);
                ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="pp-portrait-card">
                            <div class="pp-portrait-top">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="pp-tag-lilac"><?php echo htmlspecialchars($sess['skill_level']); ?></span>
                                    <span class="pp-tag-sky"><?php echo strtoupper(htmlspecialchars($sess['status_clean'])); ?></span>
                                </div>
                                <h3 class="mt-2 mb-0"><?php echo htmlspecialchars($sess['title']); ?></h3>
                            </div>
                            <div class="pp-portrait-body">
                                <div>
                                    <p class="pp-text-muted small mb-1"><strong>Venue:</strong> <?php echo htmlspecialchars($sess['venue_name']); ?></p>
                                    <p class="pp-text-muted small mb-1"><strong>Location:</strong> <?php echo htmlspecialchars($sess['location_text']); ?></p>
                                    <p class="pp-text-muted small mb-1"><strong>Date:</strong> <?php echo htmlspecialchars($sess['play_date']); ?></p>
                                    <p class="pp-text-muted small mb-1"><strong>Time:</strong> <?php echo htmlspecialchars($sess['start_time']); ?> - <?php echo htmlspecialchars($sess['end_time']); ?></p>
                                    <p class="pp-text-muted small mb-1"><strong>Host:</strong> <?php echo htmlspecialchars($sess['organizer_name'] ? $sess['organizer_name'] : "Admin"); ?></p>
                                    <p class="pp-text-muted small mb-3"><strong>Players:</strong> <?php echo $currP; ?> / <?php echo $maxP; ?></p>
                                </div>

                                <div>
                                    <p class="pp-price mb-3">PHP <?php echo number_format((int)$sess['price_per_slot'], 2); ?></p>

                                    <div class="d-flex flex-wrap gap-2">
                                        <a href="open-play-details.php?id=<?php echo $sid; ?>" class="btn pp-btn-outline btn-sm">Details</a>

                                        <?php if (!$isAdmin) { ?>
                                            <?php if ($isJoined) { ?>
                                                <form method="post" action="open-plays.php" class="d-inline">
                                                    <input type="hidden" name="action" value="leave_session">
                                                    <input type="hidden" name="session_id" value="<?php echo $sid; ?>">
                                                    <button type="submit" class="btn pp-btn-sky btn-sm">Leave Game</button>
                                                </form>
                                            <?php } elseif ($isFull) { ?>
                                                <button type="button" class="btn btn-secondary btn-sm" disabled>Full</button>
                                            <?php } else { ?>
                                                <form method="post" action="open-plays.php" class="d-inline">
                                                    <input type="hidden" name="action" value="join_session">
                                                    <input type="hidden" name="session_id" value="<?php echo $sid; ?>">
                                                    <button type="submit" class="btn pp-btn-main btn-sm">Join Game</button>
                                                </form>
                                            <?php } ?>
                                        <?php } else { ?>
                                            <a href="open-play-details.php?id=<?php echo $sid; ?>" class="btn pp-btn-main btn-sm">Manage</a>
                                        <?php } ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            <?php } ?>
        </div>

        <!-- admin-only create open plays -->
        <?php if ($isAdmin) { ?>
            <div class="pp-card" style="height: auto;">
                <h2>Create an Open Play (Admin)</h2>
                <p class="pp-text-muted small mb-3">Post a new open play session for players to join.</p>
                <form method="post" action="open-plays.php">
                    <input type="hidden" name="action" value="create_session">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Session Title</label>
                            <input type="text" name="title" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Venue Name</label>
                            <input type="text" name="venue_name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Location</label>
                            <input type="text" name="location_text" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Skill Level</label>
                            <select name="skill_level" class="form-select">
                                <option value="Beginner">Beginner</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date</label>
                            <input type="date" name="play_date" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Start Time</label>
                            <input type="text" name="start_time" class="form-control" placeholder="e.g., 6:00 AM" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">End Time</label>
                            <input type="text" name="end_time" class="form-control" placeholder="e.g., 9:00 AM" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Price per Slot (PHP)</label>
                            <input type="number" name="price_per_slot" class="form-control" value="200" min="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Max Players</label>
                            <input type="number" name="max_players" class="form-control" value="8" min="2" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes (Optional)</label>
                            <textarea name="notes" rows="2" class="form-control" placeholder="Paddle rules, rotation format, parking info..."></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn pp-btn-main">Create Open Play</button>
                        </div>
                    </div>
                </form>
            </div>
        <?php } ?>
    </div>
</main>

<?php include "footer.php"; ?>