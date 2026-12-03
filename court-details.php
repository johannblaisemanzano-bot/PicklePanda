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

$isLoggedIn = isset($_SESSION['user_id']);
$currentUserId = $isLoggedIn ? (int)$_SESSION['user_id'] : 0;
$currentRole = ($isLoggedIn && isset($_SESSION['role'])) ? $_SESSION['role'] : "";
$isAdmin = ($isLoggedIn && $currentRole == "admin");

$courtId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($courtId <= 0 && isset($_POST['court_id'])) {
    $courtId = (int)$_POST['court_id'];
}

if ($courtId <= 0) {
    header("location:court-rental.php");
    exit;
}

$sqlCourt = "SELECT c.court_id, c.owner_id, c.court_name, c.sport_type, c.location_text,
                    c.surface_type, c.hourly_rate, c.is_active, c.description,
                    u.full_name AS owner_name
             FROM courts c
             LEFT JOIN users u ON c.owner_id = u.user_id
             WHERE c.court_id = ?";
$stmtCourt = sqlsrv_query($connect, $sqlCourt, [$courtId]);
if ($stmtCourt == false) {
    die(print_r(sqlsrv_errors(), true));
}
$court = sqlsrv_fetch_array($stmtCourt, SQLSRV_FETCH_ASSOC);

if (!$court) {
    header("location:court-rental.php");
    exit;
}

$hourlyRate = (float)$court['hourly_rate'];

function loadCourtDateAvailability($connect, $courtId, $dateStr) {
    // load all active bookings and blocked slots
    $sqlSlots = "SELECT booking_id, user_id, start_time, end_time, total_amount, status
                 FROM court_bookings
                 WHERE court_id = ?
                   AND CAST(booking_date AS DATE) = ?
                   AND RTRIM(status) IN ('confirmed', 'pending')
                 ORDER BY start_time ASC";
    $stmtSlots = sqlsrv_query($connect, $sqlSlots, [$courtId, $dateStr]);
    if ($stmtSlots == false) {
        die(print_r(sqlsrv_errors(), true));
    }

    $activeRows = [];
    while ($sr = sqlsrv_fetch_array($stmtSlots, SQLSRV_FETCH_ASSOC)) {
        $sr['status_clean'] = strtolower(trim((string)$sr['status']));
        $sr['start_hour'] = (int)substr((string)$sr['start_time'], 0, 2);
        $sr['end_hour'] = (int)substr((string)$sr['end_time'], 0, 2);
        $activeRows[] = $sr;
    }

    // load blocked slots for the court on that date
    $sqlBlocked = "SELECT blocked_id, start_time, end_time, reason
                   FROM blocked_slots
                   WHERE court_id = ?
                     AND CAST(block_date AS DATE) = ?
                   ORDER BY start_time ASC";
    $stmtBlocked = sqlsrv_query($connect, $sqlBlocked, [$courtId, $dateStr]);
    if ($stmtBlocked == false) {
        die(print_r(sqlsrv_errors(), true));
    }

    $blockedRows = [];
    while ($br = sqlsrv_fetch_array($stmtBlocked, SQLSRV_FETCH_ASSOC)) {
        $br['status_clean'] = "blocked";
        $br['start_hour'] = (int)substr((string)$br['start_time'], 0, 2);
        $br['end_hour'] = (int)substr((string)$br['end_time'], 0, 2);
        $br['reason_clean'] = isset($br['reason']) ? trim((string)$br['reason']) : "";
        $blockedRows[] = $br;
        $activeRows[] = $br;
    }

    $hourlySlots = [];
    for ($h = 6; $h < 22; $h++) {
        $slotStart = sprintf("%02d:00", $h);
        $slotEnd = sprintf("%02d:00", $h + 1);
        $state = "open";

        foreach ($activeRows as $ar) {
            if ($ar['start_hour'] < ($h + 1) && $ar['end_hour'] > $h) {
                if ($ar['status_clean'] == "blocked") {
                    $state = "blocked";
                    break;
                } else {
                    $state = "booked";
                }
            }
        }

        $hourlySlots[] = [
            'label' => $slotStart . " - " . $slotEnd,
            'state' => $state
        ];
    }

    // load all bookings for the date
    $sqlDayAll = "SELECT b.booking_id, b.start_time, b.end_time, b.total_amount, b.status, u.full_name AS player_name
                  FROM court_bookings b
                  LEFT JOIN users u ON b.user_id = u.user_id
                  WHERE b.court_id = ?
                    AND CAST(b.booking_date AS DATE) = ?
                    AND RTRIM(b.status) != 'blocked'
                  ORDER BY b.start_time ASC, b.booking_id DESC";
    $stmtDayAll = sqlsrv_query($connect, $sqlDayAll, [$courtId, $dateStr]);
    if ($stmtDayAll == false) {
        die(print_r(sqlsrv_errors(), true));
    }

    $dayItems = [];
    while ($dr = sqlsrv_fetch_array($stmtDayAll, SQLSRV_FETCH_ASSOC)) {
        $dayItems[] = [
            'start_time' => (string)$dr['start_time'],
            'end_time' => (string)$dr['end_time'],
            'total_amount' => (float)$dr['total_amount'],
            'status' => strtolower(trim((string)$dr['status'])),
            'reason' => "",
            'player_name' => $dr['player_name'] ? (string)$dr['player_name'] : "Player"
        ];
    }

    // append blocked slots to dayItems
    foreach ($blockedRows as $br) {
        $dayItems[] = [
            'start_time' => (string)$br['start_time'],
            'end_time' => (string)$br['end_time'],
            'total_amount' => 0.0,
            'status' => "blocked",
            'reason' => $br['reason_clean'],
            'player_name' => ""
        ];
    }

    usort($dayItems, function ($a, $b) {
        return strcmp($a['start_time'], $b['start_time']);
    });

    return [
        'date' => $dateStr,
        'slots' => $hourlySlots,
        'items' => $dayItems
    ];
}

$message = "";
$errorMessage = "";

$selectedDate = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($_GET['date']))
    ? trim($_GET['date'])
    : date("Y-m-d");
$selectedStartHour = isset($_GET['start_hour']) ? max(6, min(21, (int)$_GET['start_hour'])) : 6;
$selectedEndHour = isset($_GET['end_hour']) ? max(7, min(22, (int)$_GET['end_hour'])) : 7;

// Handle Court Reservation Submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "book_court") {
    if (!$isLoggedIn) {
        header("location:login.php?auth=required");
        exit;
    }

    $bookingDate = trim($_POST['booking_date']);
    $startHour = (int)$_POST['start_hour'];
    $endHour = (int)$_POST['end_hour'];

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
        $selectedDate = $bookingDate;
    }
    $selectedStartHour = $startHour;
    $selectedEndHour = $endHour;

    if ((int)$court['is_active'] != 1) {
        $errorMessage = "This court is currently inactive and cannot be booked.";
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
        $errorMessage = "Please select a valid booking date.";
    } elseif ($startHour < 6 || $endHour > 22 || $endHour <= $startHour) {
        $errorMessage = "Please choose a valid time range between 06:00 and 22:00.";
    } else {
        $startStr = sprintf("%02d:00", $startHour);
        $endStr = sprintf("%02d:00", $endHour);
        $hoursCount = $endHour - $startHour;
        $totalAmount = $hoursCount * $hourlyRate;
        $initialStatus = $isAdmin ? "confirmed" : "pending";

        if (sqlsrv_begin_transaction($connect) == false) {
            die(print_r(sqlsrv_errors(), true));
        }

        // check for overlapping bookings
        $sqlOverlap = "SELECT booking_id, status
                       FROM court_bookings WITH (UPDLOCK, HOLDLOCK)
                       WHERE court_id = ?
                         AND CAST(booking_date AS DATE) = ?
                         AND RTRIM(status) IN ('confirmed', 'pending')
                         AND start_time < ?
                         AND end_time > ?";
        $stmtOverlap = sqlsrv_query($connect, $sqlOverlap, [$courtId, $bookingDate, $endStr, $startStr]);
        if ($stmtOverlap == false) {
            sqlsrv_rollback($connect);
            die(print_r(sqlsrv_errors(), true));
        }

        // check for overlapping blocked slots
        $sqlBlkOverlap = "SELECT blocked_id
                          FROM blocked_slots WITH (UPDLOCK, HOLDLOCK)
                          WHERE court_id = ?
                            AND CAST(block_date AS DATE) = ?
                            AND start_time < ?
                            AND end_time > ?";
        $stmtBlkOverlap = sqlsrv_query($connect, $sqlBlkOverlap, [$courtId, $bookingDate, $endStr, $startStr]);
        if ($stmtBlkOverlap == false) {
            sqlsrv_rollback($connect);
            die(print_r(sqlsrv_errors(), true));
        }

        if (sqlsrv_fetch_array($stmtOverlap, SQLSRV_FETCH_ASSOC) || sqlsrv_fetch_array($stmtBlkOverlap, SQLSRV_FETCH_ASSOC)) {
            sqlsrv_rollback($connect);
            $errorMessage = "Selected time (" . $startStr . " - " . $endStr . ") on " . htmlspecialchars($bookingDate) . " overlaps with an existing reservation or blocked slot.";
        } else {
            $sqlInsBook = "INSERT INTO court_bookings
                           (court_id, user_id, booking_date, start_time, end_time, total_amount, status, created_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, GETDATE())";
            $stmtInsBook = sqlsrv_query($connect, $sqlInsBook, [
                $courtId, $currentUserId, $bookingDate, $startStr, $endStr, $totalAmount, $initialStatus
            ]);
            if ($stmtInsBook == false) {
                sqlsrv_rollback($connect);
                die(print_r(sqlsrv_errors(), true));
            }

            if (sqlsrv_commit($connect) == false) {
                die(print_r(sqlsrv_errors(), true));
            }

            $message = "Court reservation submitted for " . htmlspecialchars($bookingDate) . " (" . $startStr . " - " . $endStr . ") — Total: PHP " . number_format($totalAmount, 2) . ".";
        }
    }
}

$availability = loadCourtDateAvailability($connect, $courtId, $selectedDate);
$hourlySlots = $availability['slots'];
$dayItems = $availability['items'];
$validHours = ($selectedEndHour > $selectedStartHour) ? ($selectedEndHour - $selectedStartHour) : 0;
$computedTotal = $validHours * $hourlyRate;

$pageTitle = htmlspecialchars($court['court_name']) . " | Court Rental";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <a href="court-rental.php" class="btn pp-btn-outline btn-sm">Back to Courts</a>
            <?php if ($isLoggedIn) { ?>
                <a href="<?php echo $isAdmin ? 'admin-dashboard.php' : 'player-dashboard.php'; ?>" class="btn pp-btn-sky btn-sm">
                    <?php echo $isAdmin ? 'Admin Dashboard' : 'My Reservations'; ?>
                </a>
            <?php } ?>
        </div>

        <?php if ($message != "") { ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php } ?>

        <?php if ($errorMessage != "") { ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php } ?>

        <div class="row g-4 mb-4">
            <!-- court details card -->
            <div class="col-lg-5">
                <div class="pp-card" style="height: auto;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="pp-tag-lilac"><?php echo htmlspecialchars($court['sport_type']); ?></span>
                        <span class="badge <?php echo ((int)$court['is_active'] == 1) ? 'text-bg-success' : 'text-bg-secondary'; ?>">
                            <?php echo ((int)$court['is_active'] == 1) ? "ACTIVE" : "INACTIVE"; ?>
                        </span>
                    </div>
                    <h1 class="h2 mb-2"><?php echo htmlspecialchars($court['court_name']); ?></h1>
                    <p class="pp-text-muted small mb-1"><strong>Location:</strong> <?php echo htmlspecialchars($court['location_text']); ?></p>
                    <p class="pp-text-muted small mb-1"><strong>Surface:</strong> <?php echo htmlspecialchars($court['surface_type']); ?></p>
                    <p class="pp-text-muted small mb-3"><strong>Host / Manager:</strong> <?php echo htmlspecialchars($court['owner_name'] ? $court['owner_name'] : "Admin"); ?></p>
                    <?php if (!empty($court['description'])) { ?>
                        <p class="pp-text-muted small mb-3"><?php echo htmlspecialchars($court['description']); ?></p>
                    <?php } ?>
                    <p class="pp-price mb-0">PHP <?php echo number_format($hourlyRate, 2); ?> / hour</p>
                </div>
            </div>

            <!-- reserve this court card-->
            <div class="col-lg-7">
                <div class="pp-card" style="height: auto;">
                    <h2>Reserve This Court</h2>
                    <?php if (!$isLoggedIn) { ?>
                        <p class="pp-text-muted mb-3">Please log in to reserve a court time slot.</p>
                        <a href="login.php" class="btn pp-btn-main btn-sm">Login to Reserve</a>
                    <?php } else { ?>
                        <form method="post" action="court-details.php?id=<?php echo $courtId; ?>">
                            <input type="hidden" name="action" value="book_court">
                            <input type="hidden" name="court_id" value="<?php echo $courtId; ?>">

                            <div class="mb-3">
                                <label class="form-label" for="bookingDateInput">Booking Date</label>
                                <input type="date" id="bookingDateInput" name="booking_date" class="form-control"
                                       value="<?php echo htmlspecialchars($selectedDate); ?>" required>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label" for="startHourSelect">Start Time</label>
                                    <select id="startHourSelect" name="start_hour" class="form-select" required>
                                        <?php for ($h = 6; $h <= 21; $h++) { ?>
                                            <option value="<?php echo $h; ?>" <?php echo ($selectedStartHour == $h) ? "selected" : ""; ?>>
                                                <?php echo sprintf("%02d:00", $h); ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="endHourSelect">End Time</label>
                                    <select id="endHourSelect" name="end_hour" class="form-select" required>
                                        <?php for ($h = 7; $h <= 22; $h++) { ?>
                                            <option value="<?php echo $h; ?>" <?php echo ($selectedEndHour == $h) ? "selected" : ""; ?>>
                                                <?php echo sprintf("%02d:00", $h); ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                </div>
                            </div>

                            <div class="p-3 mb-3 rounded border" style="background-color: #E0E7D7;">
                                <?php if ($validHours > 0) { ?>
                                    <div class="small">
                                        <?php echo (int)$hourlyRate; ?>/hour x <?php echo $validHours; ?> <?php echo ($validHours == 1) ? "hour" : "hours"; ?>
                                    </div>
                                    <div class="fw-bold">
                                        Total: PHP <?php echo number_format($computedTotal, 0); ?>
                                    </div>
                                <?php } else { ?>
                                    <div class="small text-danger">End time must be later than start time.</div>
                                    <div class="fw-bold">Total: 0</div>
                                <?php } ?>
                            </div>

                            <button type="submit" class="btn pp-btn-main w-100">Confirm Court Booking</button>
                        </form>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- date selector -->
        <div class="pp-card mb-4" style="height: auto;">
            <form method="get" action="court-details.php" class="row g-3 align-items-end">
                <input type="hidden" name="id" value="<?php echo $courtId; ?>">
                <div class="col-sm-6 col-md-4">
                    <label class="form-label" for="viewDateInput">Check Availability for Date</label>
                    <input type="date" id="viewDateInput" name="date" class="form-control"
                           value="<?php echo htmlspecialchars($selectedDate); ?>" required>
                </div>
                <div class="col-sm-6 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn pp-btn-sky">View Date</button>
                    <a href="court-details.php?id=<?php echo $courtId; ?>" class="btn pp-btn-outline">Today</a>
                </div>
            </form>
        </div>

        <!-- hourly availability + reservation and blocks -->
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="pp-card" style="height: auto;">
                    <h3>Hourly Availability (<?php echo htmlspecialchars($selectedDate); ?>)</h3>
                    <p class="pp-text-muted small mb-3">Green = Open, Red = Booked, Dark = Blocked (Maintenance/Holiday)</p>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($hourlySlots as $sl) {
                            if ($sl['state'] == "blocked") {
                                $badgeClass = "text-bg-dark";
                                $stateLabel = "Blocked";
                            } elseif ($sl['state'] == "booked") {
                                $badgeClass = "text-bg-danger";
                                $stateLabel = "Booked";
                            } else {
                                $badgeClass = "text-bg-success";
                                $stateLabel = "Open";
                            }
                        ?>
                            <span class="badge <?php echo $badgeClass; ?> p-2">
                                <?php echo htmlspecialchars($sl['label']); ?> (<?php echo $stateLabel; ?>)
                            </span>
                        <?php } ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="pp-card" style="height: auto;">
                    <h3>Reservations &amp; Blocks on <?php echo htmlspecialchars($selectedDate); ?></h3>
                    <?php if (count($dayItems) == 0) { ?>
                        <p class="pp-text-muted small mb-0">No reservations or blocked hours on this date.</p>
                    <?php } else { ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($dayItems as $di) {
                                $st = $di['status'];
                                if ($st == "blocked") {
                                    $stBadge = "text-bg-dark";
                                } elseif ($st == "confirmed") {
                                    $stBadge = "text-bg-success";
                                } elseif ($st == "completed") {
                                    $stBadge = "text-bg-primary";
                                } elseif ($st == "pending") {
                                    $stBadge = "text-bg-warning";
                                } else {
                                    $stBadge = "text-bg-secondary";
                                }
                            ?>
                                <li class="list-group-item bg-transparent d-flex justify-content-between align-items-center px-0">
                                    <div>
                                        <strong><?php echo htmlspecialchars($di['start_time']); ?> - <?php echo htmlspecialchars($di['end_time']); ?></strong>
                                        <?php if ($st != "blocked") { ?>
                                            <span class="pp-text-muted small">
                                                (<?php echo htmlspecialchars($di['player_name']); ?> &bull; PHP <?php echo number_format($di['total_amount'], 2); ?>)
                                            </span>
                                        <?php } elseif ($di['reason'] != "") { ?>
                                            <span class="pp-text-muted small">
                                                (<?php echo htmlspecialchars($di['reason']); ?>)
                                            </span>
                                        <?php } ?>
                                    </div>
                                    <span class="badge <?php echo $stBadge; ?>"><?php echo strtoupper(htmlspecialchars($st)); ?></span>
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