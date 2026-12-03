<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("location:login.php?auth=required");
    exit;
}

if ($_SESSION['role'] != "admin") {
    header("location:player-dashboard.php");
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

$currentAdminId = (int)$_SESSION['user_id'];
$currentAdminName = (isset($_SESSION['full_name']) && trim((string)$_SESSION['full_name']) != "")
    ? trim((string)$_SESSION['full_name'])
    : "Admin";

$stmtAdminName = sqlsrv_query($connect, "SELECT full_name FROM users WHERE user_id = ?", [$currentAdminId]);
if ($stmtAdminName != false && ($admRow = sqlsrv_fetch_array($stmtAdminName, SQLSRV_FETCH_ASSOC))) {
    if (!empty(trim((string)$admRow['full_name']))) {
        $currentAdminName = trim((string)$admRow['full_name']);
    }
}

$message = "";
$errorMessage = "";
$pendingDeleteType = "";
$pendingDeleteId = 0;
$pendingDeleteLabel = "";

// verify admin role
function requireAdminSession() {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] != "admin") {
        header("location:login.php?auth=required");
        exit;
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    requireAdminSession();
    $action = trim($_POST['action']);

    // toggle active status or change role of a user
    if ($action == "toggle_user_active") {
        $targetUserId = (int)$_POST['user_id'];
        if ($targetUserId == $currentAdminId) {
            $errorMessage = "You cannot deactivate your own currently logged-in admin account.";
        } else {
            $sqlU = "SELECT user_id, is_active FROM users WHERE user_id = ?";
            $stmtU = sqlsrv_query($connect, $sqlU, [$targetUserId]);
            $uRow = ($stmtU != false) ? sqlsrv_fetch_array($stmtU, SQLSRV_FETCH_ASSOC) : null;
            if (!$uRow) {
                $errorMessage = "User not found.";
            } else {
                $nextActive = ((int)$uRow['is_active'] == 1) ? 0 : 1;
                $sqlUpdU = "UPDATE users SET is_active = ?, updated_at = GETDATE() WHERE user_id = ?";
                sqlsrv_query($connect, $sqlUpdU, [$nextActive, $targetUserId]);
                $message = "User #" . $targetUserId . " status updated to " . ($nextActive == 1 ? "ACTIVE" : "INACTIVE") . ".";
            }
        }
    } elseif ($action == "change_user_role") {
        $targetUserId = (int)$_POST['user_id'];
        $newRole = trim($_POST['new_role']);
        if ($newRole != "player" && $newRole != "admin") {
            $errorMessage = "Invalid role selected.";
        } elseif ($targetUserId == $currentAdminId && $newRole != "admin") {
            $errorMessage = "You cannot remove your own admin role while logged in.";
        } else {
            $sqlRole = "UPDATE users SET role = ?, updated_at = GETDATE() WHERE user_id = ?";
            sqlsrv_query($connect, $sqlRole, [$newRole, $targetUserId]);
            if ($newRole == "player") {
                $sqlChkP = "SELECT profile_id FROM player_profiles WHERE user_id = ?";
                $stmtChkP = sqlsrv_query($connect, $sqlChkP, [$targetUserId]);
                if ($stmtChkP == false || !sqlsrv_fetch_array($stmtChkP, SQLSRV_FETCH_ASSOC)) {
                    sqlsrv_query(
                        $connect,
                        "INSERT INTO player_profiles (user_id, avatar_url, preferred_sports, skill_level, matches_played, bio, updated_at) VALUES (?, '', 'Pickleball', 'Beginner', 0, '', GETDATE())",
                        [$targetUserId]
                    );
                }
            }
            $message = "User #" . $targetUserId . " role updated to " . strtoupper($newRole) . ".";
        }
    }

    // open play management, create, update status, or confirm/delete
    elseif ($action == "admin_create_open_play") {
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
            $errorMessage = "Max players must be at least 2.";
        } else {
            $sqlInsOP = "INSERT INTO open_play_sessions
                         (organizer_id, title, venue_name, location_text, skill_level, play_date, start_time, end_time, price_per_slot, max_players, current_players, status, notes, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'open', ?, GETDATE())";
            $stmtInsOP = sqlsrv_query($connect, $sqlInsOP, [
                $currentAdminId, $title, $venueName, $locationText, $skillLevel,
                $playDate, $startTime, $endTime, $pricePerSlot, $maxPlayers, $notes
            ]);
            if ($stmtInsOP == false) {
                die(print_r(sqlsrv_errors(), true));
            }
            $message = "New open play session created.";
        }
    } elseif ($action == "update_open_play_status") {
        $sessionId = (int)$_POST['session_id'];
        $newStatus = trim($_POST['status']);
        if (!in_array($newStatus, ["open", "full", "cancelled"])) {
            $errorMessage = "Invalid open play status.";
        } else {
            sqlsrv_query($connect, "UPDATE open_play_sessions SET status = ? WHERE session_id = ?", [$newStatus, $sessionId]);
            $message = "Open play #" . $sessionId . " status updated to " . strtoupper($newStatus) . ".";
        }
    } elseif ($action == "prompt_delete_open_play") {
        $sessionId = (int)$_POST['session_id'];
        $stmtOP = sqlsrv_query($connect, "SELECT session_id, title, play_date FROM open_play_sessions WHERE session_id = ?", [$sessionId]);
        $opRow = ($stmtOP != false) ? sqlsrv_fetch_array($stmtOP, SQLSRV_FETCH_ASSOC) : null;
        if (!$opRow) {
            $errorMessage = "Open play session not found.";
        } else {
            $pendingDeleteType = "open_play";
            $pendingDeleteId = (int)$opRow['session_id'];
            $pendingDeleteLabel = "Open Play #" . (int)$opRow['session_id'] . " — " . $opRow['title'] . " (" . $opRow['play_date'] . ")";
        }
    } elseif ($action == "confirm_delete_open_play") {
        $sessionId = (int)$_POST['session_id'];
        if ($sessionId <= 0) {
            $errorMessage = "Invalid open play ID.";
        } else {
            if (sqlsrv_begin_transaction($connect) == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $delParts = sqlsrv_query($connect, "DELETE FROM open_play_participants WHERE session_id = ?", [$sessionId]);
            if ($delParts == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            $delSess = sqlsrv_query($connect, "DELETE FROM open_play_sessions WHERE session_id = ?", [$sessionId]);
            if ($delSess == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            if (sqlsrv_commit($connect) == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $message = "Open play session #" . $sessionId . " and its participant records were permanently deleted.";
        }
    }

    // add courts, toggle active status, or delete courts and add block times
    elseif ($action == "add_court") {
        $courtName = trim($_POST['court_name']);
        $sportType = trim($_POST['sport_type']);
        $locationText = trim($_POST['location_text']);
        $surfaceType = trim($_POST['surface_type']);
        $hourlyRate = (float)$_POST['hourly_rate'];
        $description = trim($_POST['description']);

        if ($courtName == "" || $locationText == "" || $hourlyRate <= 0) {
            $errorMessage = "Please provide a valid court name, location, and positive hourly rate.";
        } else {
            $sqlInsCourt = "INSERT INTO courts (owner_id, court_name, sport_type, location_text, surface_type, hourly_rate, is_active, description, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, 1, ?, GETDATE())";
            $stmtInsCourt = sqlsrv_query($connect, $sqlInsCourt, [
                $currentAdminId, $courtName, $sportType, $locationText, $surfaceType, $hourlyRate, $description
            ]);
            if ($stmtInsCourt == false) {
                die(print_r(sqlsrv_errors(), true));
            }
            $message = "Court '" . htmlspecialchars($courtName) . "' added successfully.";
        }
    } elseif ($action == "toggle_court_active") {
        $courtId = (int)$_POST['court_id'];
        $sqlC = "SELECT court_id, is_active FROM courts WHERE court_id = ?";
        $stmtC = sqlsrv_query($connect, $sqlC, [$courtId]);
        $cRow = ($stmtC != false) ? sqlsrv_fetch_array($stmtC, SQLSRV_FETCH_ASSOC) : null;
        if (!$cRow) {
            $errorMessage = "Court not found.";
        } else {
            $nextActive = ((int)$cRow['is_active'] == 1) ? 0 : 1;
            sqlsrv_query($connect, "UPDATE courts SET is_active = ? WHERE court_id = ?", [$nextActive, $courtId]);
            $message = "Court #" . $courtId . " marked as " . ($nextActive == 1 ? "ACTIVE" : "INACTIVE") . ".";
        }
    } elseif ($action == "prompt_delete_court") {
        $courtId = (int)$_POST['court_id'];
        $stmtC = sqlsrv_query($connect, "SELECT court_id, court_name, location_text FROM courts WHERE court_id = ?", [$courtId]);
        $cRow = ($stmtC != false) ? sqlsrv_fetch_array($stmtC, SQLSRV_FETCH_ASSOC) : null;
        if (!$cRow) {
            $errorMessage = "Court not found.";
        } else {
            $pendingDeleteType = "court";
            $pendingDeleteId = (int)$cRow['court_id'];
            $pendingDeleteLabel = "Court #" . (int)$cRow['court_id'] . " — " . $cRow['court_name'] . " (" . $cRow['location_text'] . ")";
        }
    } elseif ($action == "confirm_delete_court") {
        $courtId = (int)$_POST['court_id'];
        if ($courtId <= 0) {
            $errorMessage = "Invalid court ID.";
        } else {
            if (sqlsrv_begin_transaction($connect) == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $delBlocked = sqlsrv_query($connect, "DELETE FROM blocked_slots WHERE court_id = ?", [$courtId]);
            if ($delBlocked == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            $delBookings = sqlsrv_query($connect, "DELETE FROM court_bookings WHERE court_id = ?", [$courtId]);
            if ($delBookings == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            $delCourt = sqlsrv_query($connect, "DELETE FROM courts WHERE court_id = ?", [$courtId]);
            if ($delCourt == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            if (sqlsrv_commit($connect) == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $message = "Court #" . $courtId . " and its associated bookings/blocked slots were permanently deleted.";
        }
    }

    // block out court hours
    elseif ($action == "block_court_hours") {
        $courtId = (int)$_POST['court_id'];
        $blockDate = trim($_POST['block_date']);
        $startHour = (int)$_POST['start_hour'];
        $endHour = (int)$_POST['end_hour'];
        $reason = trim($_POST['reason']);

        if ($courtId <= 0 || $blockDate == "") {
            $errorMessage = "Please select a court and a date to block.";
        } elseif ($startHour < 6 || $endHour > 22 || $endHour <= $startHour) {
            $errorMessage = "Invalid hour range. Choose hours between 06:00 and 22:00 with end time after start time.";
        } else {
            $startStr = sprintf("%02d:00", $startHour);
            $endStr = sprintf("%02d:00", $endHour);

            if (sqlsrv_begin_transaction($connect) == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $sqlChkBook = "SELECT booking_id
                           FROM court_bookings WITH (UPDLOCK, HOLDLOCK)
                           WHERE court_id = ?
                             AND CAST(booking_date AS DATE) = ?
                             AND RTRIM(status) IN ('confirmed', 'pending')
                             AND start_time < ?
                             AND end_time > ?";
            $stmtChkBook = sqlsrv_query($connect, $sqlChkBook, [$courtId, $blockDate, $endStr, $startStr]);
            if ($stmtChkBook == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            $sqlChkBlk = "SELECT blocked_id
                          FROM blocked_slots WITH (UPDLOCK, HOLDLOCK)
                          WHERE court_id = ?
                            AND CAST(block_date AS DATE) = ?
                            AND start_time < ?
                            AND end_time > ?";
            $stmtChkBlk = sqlsrv_query($connect, $sqlChkBlk, [$courtId, $blockDate, $endStr, $startStr]);
            if ($stmtChkBlk == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            if (sqlsrv_fetch_array($stmtChkBook, SQLSRV_FETCH_ASSOC) || sqlsrv_fetch_array($stmtChkBlk, SQLSRV_FETCH_ASSOC)) {
                sqlsrv_rollback($connect);
                $errorMessage = "Cannot block " . $startStr . " - " . $endStr . " on " . htmlspecialchars($blockDate) . " because it overlaps with an existing booking or block.";
            } else {
                $sqlBlk = "INSERT INTO blocked_slots
                           (court_id, block_date, start_time, end_time, reason, created_by, created_at)
                           VALUES (?, ?, ?, ?, ?, ?, GETDATE())";
                $stmtBlk = sqlsrv_query($connect, $sqlBlk, [
                    $courtId, $blockDate, $startStr, $endStr, $reason, $currentAdminName
                ]);
                if ($stmtBlk == false) {
                    sqlsrv_rollback($connect);
                    die(print_r(sqlsrv_errors(), true));
                }

                if (sqlsrv_commit($connect) == false) {
                    die(print_r(sqlsrv_errors(), true));
                }

                $reasonText = ($reason != "") ? " (" . htmlspecialchars($reason) . ")" : "";
                $message = "Blocked " . $startStr . " - " . $endStr . " on " . htmlspecialchars($blockDate) . $reasonText . " by " . htmlspecialchars($currentAdminName) . ".";
            }
        }
    } elseif ($action == "unblock_court_hours") {
        $blockedId = isset($_POST['blocked_id']) ? (int)$_POST['blocked_id'] : (int)$_POST['booking_id'];
        $stmtUnblk = sqlsrv_query($connect, "DELETE FROM blocked_slots WHERE blocked_id = ?", [$blockedId]);
        if ($stmtUnblk == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $message = "Blocked time slot #" . $blockedId . " removed.";
    }

    // approval, completion, or rejection of court bookings
    elseif ($action == "approve_booking") {
        $bookingId = (int)$_POST['booking_id'];
        sqlsrv_query($connect, "UPDATE court_bookings SET status = 'confirmed' WHERE booking_id = ?", [$bookingId]);
        $message = "Booking #" . $bookingId . " approved (CONFIRMED).";
    } elseif ($action == "complete_booking") {
        $bookingId = (int)$_POST['booking_id'];
        $stmtUpdDone = sqlsrv_query($connect, "UPDATE court_bookings SET status = 'completed' WHERE booking_id = ?", [$bookingId]);
        if ($stmtUpdDone == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $message = "Booking #" . $bookingId . " marked as DONE (COMPLETED) and its time slot is now open again.";
    } elseif ($action == "reject_booking") {
        $bookingId = (int)$_POST['booking_id'];
        sqlsrv_query($connect, "UPDATE court_bookings SET status = 'cancelled' WHERE booking_id = ?", [$bookingId]);
        $message = "Booking #" . $bookingId . " rejected (CANCELLED) and its time slot is open again.";
    }
}

// --- fetch website stats ---
$statUsers = 0;
$statPlayers = 0;
$statSessions = 0;
$statBookings = 0;
$statPendingBookings = 0;
$statRevenue = 0.0;

$r1 = sqlsrv_query($connect, "SELECT COUNT(*) AS cnt FROM users");
if ($r1 && ($row = sqlsrv_fetch_array($r1, SQLSRV_FETCH_ASSOC))) { $statUsers = (int)$row['cnt']; }

$r2 = sqlsrv_query($connect, "SELECT COUNT(*) AS cnt FROM users WHERE role = 'player' AND is_active = 1");
if ($r2 && ($row = sqlsrv_fetch_array($r2, SQLSRV_FETCH_ASSOC))) { $statPlayers = (int)$row['cnt']; }

$r3 = sqlsrv_query($connect, "SELECT COUNT(*) AS cnt FROM open_play_sessions WHERE RTRIM(status) != 'cancelled'");
if ($r3 && ($row = sqlsrv_fetch_array($r3, SQLSRV_FETCH_ASSOC))) { $statSessions = (int)$row['cnt']; }

$r4 = sqlsrv_query($connect, "SELECT COUNT(*) AS cnt FROM court_bookings WHERE RTRIM(status) != 'blocked'");
if ($r4 && ($row = sqlsrv_fetch_array($r4, SQLSRV_FETCH_ASSOC))) { $statBookings = (int)$row['cnt']; }

$r5 = sqlsrv_query($connect, "SELECT COUNT(*) AS cnt FROM court_bookings WHERE RTRIM(status) = 'pending'");
if ($r5 && ($row = sqlsrv_fetch_array($r5, SQLSRV_FETCH_ASSOC))) { $statPendingBookings = (int)$row['cnt']; }

$r6 = sqlsrv_query($connect, "SELECT ISNULL(SUM(total_amount), 0) AS rev FROM court_bookings WHERE RTRIM(status) IN ('confirmed', 'completed')");
if ($r6 && ($row = sqlsrv_fetch_array($r6, SQLSRV_FETCH_ASSOC))) { $statRevenue = (float)$row['rev']; }

// --- fetch users ---
$usersList = [];
$stmtUsers = sqlsrv_query($connect, "SELECT user_id, full_name, email, role, is_active, created_at FROM users ORDER BY user_id ASC");
if ($stmtUsers != false) {
    while ($u = sqlsrv_fetch_array($stmtUsers, SQLSRV_FETCH_ASSOC)) {
        $usersList[] = $u;
    }
}

// --- fetch open play sessions ---
$sessionsList = [];
$stmtSessions = sqlsrv_query($connect, "SELECT session_id, title, venue_name, skill_level, play_date, start_time, end_time, current_players, max_players, status FROM open_play_sessions ORDER BY play_date DESC, session_id DESC");
if ($stmtSessions != false) {
    while ($s = sqlsrv_fetch_array($stmtSessions, SQLSRV_FETCH_ASSOC)) {
        $s['status_clean'] = trim($s['status']);
        $sessionsList[] = $s;
    }
}

// --- fetch courts ---
$courtsList = [];
$stmtCourts = sqlsrv_query($connect, "SELECT court_id, court_name, sport_type, location_text, surface_type, hourly_rate, is_active FROM courts ORDER BY court_id ASC");
if ($stmtCourts != false) {
    while ($c = sqlsrv_fetch_array($stmtCourts, SQLSRV_FETCH_ASSOC)) {
        $courtsList[] = $c;
    }
}

// --- fetch court bookings ---
$bookingsList = [];
$sqlBList = "SELECT b.booking_id, b.court_id, b.user_id, b.booking_date, b.start_time, b.end_time, b.total_amount, b.status,
                    c.court_name, u.full_name AS player_name
             FROM court_bookings b
             LEFT JOIN courts c ON b.court_id = c.court_id
             LEFT JOIN users u ON b.user_id = u.user_id
             WHERE RTRIM(b.status) != 'blocked'
             ORDER BY b.booking_id DESC";
$stmtBList = sqlsrv_query($connect, $sqlBList);
if ($stmtBList != false) {
    while ($b = sqlsrv_fetch_array($stmtBList, SQLSRV_FETCH_ASSOC)) {
        $b['status_clean'] = trim($b['status']);
        $b['date_str'] = ($b['booking_date'] instanceof DateTime) ? $b['booking_date']->format('Y-m-d') : (string)$b['booking_date'];
        $bookingsList[] = $b;
    }
}

// --- fetch blocked hours ---
$blockedList = [];
$sqlBlkList = "SELECT bs.blocked_id, bs.court_id, bs.block_date, bs.start_time, bs.end_time, bs.reason, bs.created_by, c.court_name
               FROM blocked_slots bs
               LEFT JOIN courts c ON bs.court_id = c.court_id
               ORDER BY bs.block_date DESC, bs.start_time ASC";
$stmtBlkList = sqlsrv_query($connect, $sqlBlkList);
if ($stmtBlkList != false) {
    while ($bl = sqlsrv_fetch_array($stmtBlkList, SQLSRV_FETCH_ASSOC)) {
        $bl['date_str'] = ($bl['block_date'] instanceof DateTime) ? $bl['block_date']->format('Y-m-d') : (string)$bl['block_date'];
        $bl['reason_clean'] = isset($bl['reason']) ? trim((string)$bl['reason']) : "";
        $bl['created_by_clean'] = isset($bl['created_by']) ? trim((string)$bl['created_by']) : "";
        $blockedList[] = $bl;
    }
}

// --- build activity logs ---
$activityLogs = [];

$logS = sqlsrv_query($connect, "SELECT TOP 5 session_id, title, status, created_at FROM open_play_sessions ORDER BY created_at DESC");
if ($logS != false) {
    while ($ls = sqlsrv_fetch_array($logS, SQLSRV_FETCH_ASSOC)) {
        $tStr = ($ls['created_at'] instanceof DateTime) ? $ls['created_at']->format('Y-m-d H:i') : (string)$ls['created_at'];
        $activityLogs[] = [
            'sort' => $tStr,
            'text' => "Open Play '" . $ls['title'] . "' [" . strtoupper(trim($ls['status'])) . "]",
            'time' => $tStr
        ];
    }
}

$logB = sqlsrv_query($connect, "SELECT TOP 6 b.booking_id, b.booking_date, b.start_time, b.end_time, b.status, b.created_at, c.court_name FROM court_bookings b LEFT JOIN courts c ON b.court_id = c.court_id WHERE RTRIM(b.status) != 'blocked' ORDER BY b.created_at DESC");
if ($logB != false) {
    while ($lb = sqlsrv_fetch_array($logB, SQLSRV_FETCH_ASSOC)) {
        $tStr = ($lb['created_at'] instanceof DateTime) ? $lb['created_at']->format('Y-m-d H:i') : (string)$lb['created_at'];
        $dStr = ($lb['booking_date'] instanceof DateTime) ? $lb['booking_date']->format('Y-m-d') : (string)$lb['booking_date'];
        $st = strtoupper(trim($lb['status']));
        $activityLogs[] = [
            'sort' => $tStr,
            'text' => "Booking #" . (int)$lb['booking_id'] . " on " . ($lb['court_name'] ? $lb['court_name'] : "Court") . " (" . $dStr . " " . $lb['start_time'] . "-" . $lb['end_time'] . ") [" . $st . "]",
            'time' => $tStr
        ];
    }
}

$logBlk = sqlsrv_query($connect, "SELECT TOP 5 bs.blocked_id, bs.block_date, bs.start_time, bs.end_time, bs.reason, bs.created_by, bs.created_at, c.court_name FROM blocked_slots bs LEFT JOIN courts c ON bs.court_id = c.court_id ORDER BY bs.created_at DESC");
if ($logBlk != false) {
    while ($lbl = sqlsrv_fetch_array($logBlk, SQLSRV_FETCH_ASSOC)) {
        $tStr = ($lbl['created_at'] instanceof DateTime) ? $lbl['created_at']->format('Y-m-d H:i') : (string)$lbl['created_at'];
        $dStr = ($lbl['block_date'] instanceof DateTime) ? $lbl['block_date']->format('Y-m-d') : (string)$lbl['block_date'];
        $rText = (isset($lbl['reason']) && trim((string)$lbl['reason']) != "") ? " — " . trim((string)$lbl['reason']) : "";
        $byText = (isset($lbl['created_by']) && trim((string)$lbl['created_by']) != "") ? " by " . trim((string)$lbl['created_by']) : "";
        $activityLogs[] = [
            'sort' => $tStr,
            'text' => "Blocked hours on " . ($lbl['court_name'] ? $lbl['court_name'] : "Court") . " (" . $dStr . " " . $lbl['start_time'] . "-" . $lbl['end_time'] . ")" . $rText . $byText . " [BLOCKED]",
            'time' => $tStr
        ];
    }
}

usort($activityLogs, function ($a, $b) {
    return strcmp($b['sort'], $a['sort']);
});
$activityLogs = array_slice($activityLogs, 0, 8);

$pageTitle = "Admin Dashboard | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h1>Admin Dashboard</h1>
                <p class="pp-text-muted mb-0">Manage users, open plays, courts, booking approvals, blocked hours, and platform activity.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="open-plays.php" class="btn pp-btn-main btn-sm">Open Plays Feed</a>
                <a href="court-rental.php" class="btn pp-btn-sky btn-sm">Court Rental</a>
                <a href="logout.php" class="btn pp-btn-outline btn-sm">Logout</a>
            </div>
        </div>

        <?php if ($message != "") { ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php } ?>

        <?php if ($errorMessage != "") { ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php } ?>

        <!-- delete confirm panel -->
        <?php if ($pendingDeleteType != "" && $pendingDeleteId > 0) {
            $confirmAction = ($pendingDeleteType == "open_play") ? "confirm_delete_open_play" : "confirm_delete_court";
            $idFieldName = ($pendingDeleteType == "open_play") ? "session_id" : "court_id";
            $warnDetail = ($pendingDeleteType == "open_play")
                ? "Deleting this open play will also remove its participant entries."
                : "Deleting this court will also remove its associated court bookings and blocked slots.";
        ?>
            <div class="pp-card mb-4" style="height: auto; border: 2px solid #dc3545;">
                <h3 class="text-danger">Confirm Deletion</h3>
                <p class="mb-1">Are you sure you want to permanently delete <strong><?php echo htmlspecialchars($pendingDeleteLabel); ?></strong>?</p>
                <p class="pp-text-muted small mb-3"><?php echo $warnDetail; ?></p>
                <form method="post" action="admin-dashboard.php" class="d-flex gap-2">
                    <input type="hidden" name="action" value="<?php echo $confirmAction; ?>">
                    <input type="hidden" name="<?php echo $idFieldName; ?>" value="<?php echo $pendingDeleteId; ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Confirm Delete</button>
                    <a href="admin-dashboard.php" class="btn pp-btn-outline btn-sm">Cancel</a>
                </form>
            </div>
        <?php } ?>

        <!-- website stats -->
        <div class="row g-4 mb-4">
            <div class="col-sm-6 col-lg-2">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Total Users</span>
                    <h2 class="mt-1 mb-0"><?php echo $statUsers; ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Active Players</span>
                    <h2 class="mt-1 mb-0"><?php echo $statPlayers; ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Active Open Plays</span>
                    <h2 class="mt-1 mb-0"><?php echo $statSessions; ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Total Bookings</span>
                    <h2 class="mt-1 mb-0"><?php echo $statBookings; ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Pending Approvals</span>
                    <h2 class="mt-1 mb-0"><?php echo $statPendingBookings; ?></h2>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <div class="pp-card" style="height: auto;">
                    <span class="pp-text-muted small">Confirmed Revenue</span>
                    <h3 class="mt-1 mb-0 pp-price">PHP <?php echo number_format($statRevenue, 0); ?></h3>
                </div>
            </div>
        </div>

        <!-- booking approval, confirms or deletes -->
        <div class="pp-card mb-4" style="height: auto;">
            <h2>Court Booking Approvals, Completion &amp; Rejections</h2>
            <p class="pp-text-muted small mb-3">Marking a reservation as <strong>Done</strong> completes it and opens its time slot for new bookings.</p>
            <?php if (count($bookingsList) == 0) { ?>
                <p class="pp-text-muted small mb-0">No court bookings found.</p>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Court</th>
                                <th>Player</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookingsList as $bk) {
                                $st = $bk['status_clean'];
                                if ($st == "confirmed") {
                                    $badgeClass = "text-bg-success";
                                } elseif ($st == "pending") {
                                    $badgeClass = "text-bg-warning";
                                } elseif ($st == "completed") {
                                    $badgeClass = "text-bg-primary";
                                } else {
                                    $badgeClass = "text-bg-secondary";
                                }
                            ?>
                                <tr>
                                    <td>#<?php echo (int)$bk['booking_id']; ?></td>
                                    <td><?php echo htmlspecialchars($bk['court_name'] ? $bk['court_name'] : "Court"); ?></td>
                                    <td><?php echo htmlspecialchars($bk['player_name'] ? $bk['player_name'] : "Player"); ?></td>
                                    <td><?php echo htmlspecialchars($bk['date_str']); ?></td>
                                    <td><?php echo htmlspecialchars($bk['start_time']) . " - " . htmlspecialchars($bk['end_time']); ?></td>
                                    <td>PHP <?php echo number_format((float)$bk['total_amount'], 2); ?></td>
                                    <td><span class="badge <?php echo $badgeClass; ?>"><?php echo strtoupper(htmlspecialchars($st)); ?></span></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if ($st == "pending") { ?>
                                                <form method="post" action="admin-dashboard.php" class="d-inline">
                                                    <input type="hidden" name="action" value="approve_booking">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int)$bk['booking_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                                </form>
                                            <?php } ?>
                                            <?php if ($st != "completed" && $st != "cancelled") { ?>
                                                <form method="post" action="admin-dashboard.php" class="d-inline">
                                                    <input type="hidden" name="action" value="complete_booking">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int)$bk['booking_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-primary">Done</button>
                                                </form>
                                            <?php } ?>
                                            <?php if ($st != "cancelled" && $st != "completed") { ?>
                                                <form method="post" action="admin-dashboard.php" class="d-inline">
                                                    <input type="hidden" name="action" value="reject_booking">
                                                    <input type="hidden" name="booking_id" value="<?php echo (int)$bk['booking_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Reject</button>
                                                </form>
                                            <?php } ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>

        <!-- block out unavailable hours -->
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <div class="pp-card" style="height: auto;">
                    <h3>Block Unavailable Court Hours</h3>
                    <p class="pp-text-muted small mb-3">Block hours for maintenance, cleaning, or holidays so players cannot book them.</p>
                    <form method="post" action="admin-dashboard.php">
                        <input type="hidden" name="action" value="block_court_hours">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Court</label>
                                <select name="court_id" class="form-select" required>
                                    <?php foreach ($courtsList as $c) { ?>
                                        <option value="<?php echo (int)$c['court_id']; ?>"><?php echo htmlspecialchars($c['court_name']); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Date</label>
                                <input type="date" name="block_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Start Hour</label>
                                <select name="start_hour" class="form-select" required>
                                    <?php for ($h = 6; $h <= 21; $h++) { ?>
                                        <option value="<?php echo $h; ?>"><?php echo sprintf("%02d:00", $h); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">End Hour</label>
                                <select name="end_hour" class="form-select" required>
                                    <?php for ($h = 7; $h <= 22; $h++) { ?>
                                        <option value="<?php echo $h; ?>" <?php echo ($h == 8) ? "selected" : ""; ?>><?php echo sprintf("%02d:00", $h); ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Reason (Maintenance / Holiday)</label>
                                <input type="text" name="reason" class="form-control" placeholder="e.g., Court resurfacing / Holiday">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn pp-btn-main">Block Hours</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="pp-card" style="height: auto;">
                    <h3>Active Blocked Slots</h3>
                    <?php if (count($blockedList) == 0) { ?>
                        <p class="pp-text-muted small mb-0">No court hours are currently blocked.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($blockedList as $bl) { ?>
                                <li class="list-group-item bg-transparent d-flex justify-content-between align-items-center px-0">
                                    <div>
                                        <strong><?php echo htmlspecialchars($bl['court_name'] ? $bl['court_name'] : "Court"); ?></strong><br>
                                        <span class="pp-text-muted small">
                                            <?php echo htmlspecialchars($bl['date_str']); ?> &bull; <?php echo htmlspecialchars($bl['start_time']) . " - " . htmlspecialchars($bl['end_time']); ?>
                                        </span>
                                        <?php if ($bl['reason_clean'] != "") { ?>
                                            <div class="pp-text-muted small">Reason: <?php echo htmlspecialchars($bl['reason_clean']); ?></div>
                                        <?php } ?>
                                        <?php if ($bl['created_by_clean'] != "") { ?>
                                            <div class="pp-text-muted small">Blocked by: <?php echo htmlspecialchars($bl['created_by_clean']); ?></div>
                                        <?php } ?>
                                    </div>
                                    <form method="post" action="admin-dashboard.php" class="d-inline">
                                        <input type="hidden" name="action" value="unblock_court_hours">
                                        <input type="hidden" name="blocked_id" value="<?php echo (int)$bl['blocked_id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Unblock</button>
                                    </form>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- manage court -->
        <div class="row g-4 mb-4">
            <div class="col-lg-5">
                <div class="pp-card" style="height: auto;">
                    <h3>Add New Court</h3>
                    <form method="post" action="admin-dashboard.php">
                        <input type="hidden" name="action" value="add_court">
                        <div class="mb-2">
                            <label class="form-label">Court Name</label>
                            <input type="text" name="court_name" class="form-control" required>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label">Sport</label>
                                <input type="text" name="sport_type" class="form-control" value="Pickleball" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label">Hourly Rate (PHP)</label>
                                <input type="number" name="hourly_rate" class="form-control" value="600" min="1" required>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Location</label>
                            <input type="text" name="location_text" class="form-control" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Surface Type</label>
                            <input type="text" name="surface_type" class="form-control" value="Outdoor Acrylic">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Description</label>
                            <textarea name="description" rows="2" class="form-control"></textarea>
                        </div>
                        <button type="submit" class="btn pp-btn-sky">Add Court</button>
                    </form>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="pp-card" style="height: auto;">
                    <h3>Courts Directory</h3>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Court</th>
                                    <th>Location</th>
                                    <th>Rate</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($courtsList as $c) {
                                    $isAct = ((int)$c['is_active'] == 1);
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($c['court_name']); ?></strong><br>
                                            <span class="pp-text-muted small"><?php echo htmlspecialchars($c['sport_type']); ?> &bull; <?php echo htmlspecialchars($c['surface_type']); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($c['location_text']); ?></td>
                                        <td>PHP <?php echo number_format((float)$c['hourly_rate'], 2); ?></td>
                                        <td>
                                            <span class="badge <?php echo $isAct ? 'text-bg-success' : 'text-bg-secondary'; ?>">
                                                <?php echo $isAct ? "ACTIVE" : "INACTIVE"; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap gap-1">
                                                <form method="post" action="admin-dashboard.php" class="d-inline">
                                                    <input type="hidden" name="action" value="toggle_court_active">
                                                    <input type="hidden" name="court_id" value="<?php echo (int)$c['court_id']; ?>">
                                                    <button type="submit" class="btn btn-sm pp-btn-outline">
                                                        <?php echo $isAct ? "Disable" : "Enable"; ?>
                                                    </button>
                                                </form>
                                                <form method="post" action="admin-dashboard.php" class="d-inline">
                                                    <input type="hidden" name="action" value="prompt_delete_court">
                                                    <input type="hidden" name="court_id" value="<?php echo (int)$c['court_id']; ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- open play management -->
        <div class="pp-card mb-4" style="height: auto;">
            <h2>Open Play Management</h2>
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Title</th>
                            <th>Venue</th>
                            <th>Date &amp; Time</th>
                            <th>Players</th>
                            <th>Status</th>
                            <th>Manage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($sessionsList as $s) {
                            $st = $s['status_clean'];
                        ?>
                            <tr>
                                <td>#<?php echo (int)$s['session_id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($s['title']); ?></strong></td>
                                <td><?php echo htmlspecialchars($s['venue_name']); ?></td>
                                <td><?php echo htmlspecialchars($s['play_date']) . " (" . htmlspecialchars($s['start_time']) . " - " . htmlspecialchars($s['end_time']) . ")"; ?></td>
                                <td><?php echo (int)$s['current_players'] . " / " . (int)$s['max_players']; ?></td>
                                <td><span class="badge <?php echo ($st == 'cancelled') ? 'text-bg-secondary' : 'text-bg-success'; ?>"><?php echo strtoupper(htmlspecialchars($st)); ?></span></td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <a href="open-play-details.php?id=<?php echo (int)$s['session_id']; ?>" class="btn btn-sm pp-btn-outline">Edit</a>
                                        <?php if ($st != "cancelled") { ?>
                                            <form method="post" action="admin-dashboard.php" class="d-inline">
                                                <input type="hidden" name="action" value="update_open_play_status">
                                                <input type="hidden" name="session_id" value="<?php echo (int)$s['session_id']; ?>">
                                                <input type="hidden" name="status" value="cancelled">
                                                <button type="submit" class="btn btn-sm btn-outline-warning">Cancel</button>
                                            </form>
                                        <?php } else { ?>
                                            <form method="post" action="admin-dashboard.php" class="d-inline">
                                                <input type="hidden" name="action" value="update_open_play_status">
                                                <input type="hidden" name="session_id" value="<?php echo (int)$s['session_id']; ?>">
                                                <input type="hidden" name="status" value="open">
                                                <button type="submit" class="btn btn-sm btn-success">Reopen</button>
                                            </form>
                                        <?php } ?>
                                        <form method="post" action="admin-dashboard.php" class="d-inline">
                                            <input type="hidden" name="action" value="prompt_delete_open_play">
                                            <input type="hidden" name="session_id" value="<?php echo (int)$s['session_id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- user management and activity logs -->
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="pp-card" style="height: auto;">
                    <h3>User Management</h3>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Name / Email</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($usersList as $u) {
                                    $uid = (int)$u['user_id'];
                                    $uActive = ((int)$u['is_active'] == 1);
                                ?>
                                    <tr>
                                        <td>#<?php echo $uid; ?></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($u['full_name']); ?></strong><br>
                                            <span class="pp-text-muted small"><?php echo htmlspecialchars($u['email']); ?></span>
                                        </td>
                                        <td>
                                            <form method="post" action="admin-dashboard.php" class="d-flex gap-1">
                                                <input type="hidden" name="action" value="change_user_role">
                                                <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                                <select name="new_role" class="form-select form-select-sm" style="width: auto;">
                                                    <option value="player" <?php echo ($u['role'] == "player") ? "selected" : ""; ?>>player</option>
                                                    <option value="admin" <?php echo ($u['role'] == "admin") ? "selected" : ""; ?>>admin</option>
                                                </select>
                                                <button type="submit" class="btn btn-sm pp-btn-outline">Save</button>
                                            </form>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $uActive ? 'text-bg-success' : 'text-bg-secondary'; ?>">
                                                <?php echo $uActive ? "ACTIVE" : "INACTIVE"; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($uid != $currentAdminId) { ?>
                                                <form method="post" action="admin-dashboard.php" class="d-inline">
                                                    <input type="hidden" name="action" value="toggle_user_active">
                                                    <input type="hidden" name="user_id" value="<?php echo $uid; ?>">
                                                    <button type="submit" class="btn btn-sm <?php echo $uActive ? 'btn-outline-danger' : 'btn-success'; ?>">
                                                        <?php echo $uActive ? "Deactivate" : "Activate"; ?>
                                                    </button>
                                                </form>
                                            <?php } else { ?>
                                                <span class="pp-text-muted small">Current Admin</span>
                                            <?php } ?>
                                        </td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="pp-card" style="height: auto;">
                    <h3>Activity Logs</h3>
                    <?php if (count($activityLogs) == 0) { ?>
                        <p class="pp-text-muted small mb-0">No platform activity logs found yet.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($activityLogs as $log) { ?>
                                <li class="list-group-item bg-transparent px-0">
                                    <div class="small"><?php echo htmlspecialchars($log['text']); ?></div>
                                    <?php if ($log['time'] != "") { ?>
                                        <div class="pp-text-muted small"><?php echo htmlspecialchars($log['time']); ?></div>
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