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

$todayDate = date("Y-m-d");

// featured open plays from database
$sqlFeatured = "SELECT TOP 3 session_id, title, venue_name, skill_level, play_date, start_time, end_time, price_per_slot, current_players, max_players, status
                FROM open_play_sessions
                WHERE RTRIM(status) != 'cancelled'
                ORDER BY play_date ASC, start_time ASC";
$stmtFeatured = sqlsrv_query($connect, $sqlFeatured);
if ($stmtFeatured == false) {
    die(print_r(sqlsrv_errors(), true));
}

$featuredPlays = [];
while ($fRow = sqlsrv_fetch_array($stmtFeatured, SQLSRV_FETCH_ASSOC)) {
    $featuredPlays[] = $fRow;
}

// active courts from database
$sqlTopCourts = "SELECT TOP 4 court_id, court_name, sport_type, location_text, surface_type, hourly_rate, description
                 FROM courts
                 WHERE is_active = 1
                 ORDER BY court_id ASC";
$stmtTopCourts = sqlsrv_query($connect, $sqlTopCourts);
if ($stmtTopCourts == false) {
    die(print_r(sqlsrv_errors(), true));
}

$featuredCourts = [];
while ($tcRow = sqlsrv_fetch_array($stmtTopCourts, SQLSRV_FETCH_ASSOC)) {
    $cid = (int)$tcRow['court_id'];
    $bookedToday = 0;
    $peopleToday = 0;
    $bookersToday = "";

    $sqlCnt = "SELECT COUNT(*) AS cnt,
                      COUNT(DISTINCT b.user_id) AS people_cnt,
                      STRING_AGG(ISNULL(u.full_name, 'Player'), ', ') AS bookers_list
               FROM court_bookings b
               LEFT JOIN users u ON b.user_id = u.user_id
               WHERE b.court_id = ?
                 AND CAST(b.booking_date AS DATE) = ?
                 AND RTRIM(b.status) IN ('confirmed', 'pending')";
    $stmtCnt = sqlsrv_query($connect, $sqlCnt, [$cid, $todayDate]);
    if ($stmtCnt != false && ($cntRow = sqlsrv_fetch_array($stmtCnt, SQLSRV_FETCH_ASSOC))) {
        $bookedToday = (int)$cntRow['cnt'];
        $peopleToday = (int)$cntRow['people_cnt'];
        $bookersToday = isset($cntRow['bookers_list']) ? (string)$cntRow['bookers_list'] : "";
    } else {
        $sqlFallback = "SELECT b.user_id, u.full_name
                        FROM court_bookings b
                        LEFT JOIN users u ON b.user_id = u.user_id
                        WHERE b.court_id = ?
                          AND CAST(b.booking_date AS DATE) = ?
                          AND RTRIM(b.status) IN ('confirmed', 'pending')";
        $stmtFallback = sqlsrv_query($connect, $sqlFallback, [$cid, $todayDate]);
        if ($stmtFallback != false) {
            $usersSeen = [];
            $namesSeen = [];
            while ($fbRow = sqlsrv_fetch_array($stmtFallback, SQLSRV_FETCH_ASSOC)) {
                $bookedToday++;
                $usersSeen[(int)$fbRow['user_id']] = true;
                $pname = $fbRow['full_name'] ? (string)$fbRow['full_name'] : "Player";
                if (!in_array($pname, $namesSeen, true)) {
                    $namesSeen[] = $pname;
                }
            }
            $peopleToday = count($usersSeen);
            $bookersToday = implode(", ", $namesSeen);
        }
    }

    $tcRow['booked_today'] = $bookedToday;
    $tcRow['people_today'] = $peopleToday;
    $tcRow['bookers_today'] = $bookersToday;
    $featuredCourts[] = $tcRow;
}

// recent court rentals and bookings from database
$sqlRecentRentals = "SELECT TOP 4 b.booking_id, b.court_id, b.booking_date, b.start_time, b.end_time,
                            b.total_amount, b.status, c.court_name, c.location_text, u.full_name AS player_name
                     FROM court_bookings b
                     INNER JOIN courts c ON b.court_id = c.court_id
                     LEFT JOIN users u ON b.user_id = u.user_id
                     WHERE RTRIM(b.status) IN ('confirmed', 'completed', 'pending')
                     ORDER BY b.booking_date DESC, b.booking_id DESC";
$stmtRecentRentals = sqlsrv_query($connect, $sqlRecentRentals);
if ($stmtRecentRentals == false) {
    die(print_r(sqlsrv_errors(), true));
}

$recentRentals = [];
while ($rrRow = sqlsrv_fetch_array($stmtRecentRentals, SQLSRV_FETCH_ASSOC)) {
    $rrRow['date_str'] = ($rrRow['booking_date'] instanceof DateTime)
        ? $rrRow['booking_date']->format('Y-m-d')
        : (string)$rrRow['booking_date'];
    $rrRow['status_clean'] = strtolower(trim($rrRow['status']));
    $recentRentals[] = $rrRow;
}

$pageTitle = "Pickle Panda | Play Together";
include "header.php";
?>

<style>
    .pp-booked-badge-active {
        background-color: #BA9A91;
        color: #FEFEFE;
        border: 1px solid #222420;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.78rem;
    }

    .pp-booked-badge-empty {
        background-color: rgba(254, 254, 254, 0.78);
        color: #222420;
        border: 1px solid rgba(34, 36, 32, 0.25);
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.78rem;
    }

    .pp-booked-summary-active {
        background-color: rgba(186, 154, 145, 0.18);
        border-left: 3px solid #BA9A91;
        padding: 6px 10px;
        border-radius: 6px;
        color: #222420;
    }
</style>

<main>
    <section class="pp-hero">
        <div class="container">
            <div class="row align-items-center g-4">
                <div class="col-lg-7">
                    <span class="pp-tag-lilac mb-2">PLAY TOGETHER</span>
                    <h1 class="mt-2">Find Courts, Join Open Plays, and Play Together</h1>
                    <p class="lead my-3">
                        Connect with other players, join open games, and reserve courts in one panda-themed community page!
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <a href="open-plays.php" class="btn pp-btn-main">Open Plays</a>
                        <a href="court-rental.php" class="btn pp-btn-sky">Court Rental</a>
                        <a href="register.php" class="btn pp-btn-outline">Register</a>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="pp-card" style="height: auto;">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            <img src="logo.png" alt="Pickle Panda Logo" class="pp-logo-hero">
                            <div>
                                <h3 class="mb-0">Pickle Panda Crew</h3>
                                <span class="pp-tag-sky mt-1">PLAY TOGETHER</span>
                            </div>
                        </div>
                        <p class="pp-text-muted small">
                            Built for players (or pandas) looking for pickleball games and court rentals, and for administrators managing schedules and courts.
                        </p>
                        <ul class="pp-text-muted small mb-0">
                            <li>Open Play listings and slot sign-ups</li>
                            <li>Court rental schedule and booking</li>
                            <li>Player dashboard, and history</li>
                            <li>Admin controls for courts and open plays</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="pp-section">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2>Featured Open Plays</h2>
                <a href="open-plays.php" class="btn pp-btn-outline btn-sm">See All Open Plays</a>
            </div>
            <div class="row g-4">
                <?php if (count($featuredPlays) == 0) { ?>
                    <div class="col-12">
                        <div class="pp-card" style="height: auto;">
                            <h3>No Open Plays Scheduled Yet</h3>
                            <p class="pp-text-muted small mb-0">Create an open play session on the Open Plays page to feature it here.</p>
                        </div>
                    </div>
                <?php } else { ?>
                    <?php foreach ($featuredPlays as $fp) { ?>
                        <div class="col-md-4">
                            <div class="pp-portrait-card">
                                <div class="pp-portrait-top">
                                    <span class="pp-tag-lilac"><?php echo htmlspecialchars($fp['skill_level']); ?></span>
                                    <h3 class="mt-2 mb-0"><?php echo htmlspecialchars($fp['title']); ?></h3>
                                </div>
                                <div class="pp-portrait-body">
                                    <div>
                                        <p class="pp-text-muted small mb-1">Venue: <?php echo htmlspecialchars($fp['venue_name']); ?></p>
                                        <p class="pp-text-muted small mb-1">Date: <?php echo htmlspecialchars($fp['play_date']); ?></p>
                                        <p class="pp-text-muted small mb-1">Time: <?php echo htmlspecialchars($fp['start_time']); ?> - <?php echo htmlspecialchars($fp['end_time']); ?></p>
                                        <p class="pp-text-muted small mb-3">Players: <?php echo (int)$fp['current_players']; ?> / <?php echo (int)$fp['max_players']; ?></p>
                                    </div>
                                    <div>
                                        <p class="pp-price mb-3">PHP <?php echo number_format((int)$fp['price_per_slot'], 2); ?></p>
                                        <a href="open-play-details.php?id=<?php echo (int)$fp['session_id']; ?>" class="btn pp-btn-main btn-sm">Go to Open Play</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                <?php } ?>
            </div>
        </div>
    </section>

    <section class="pp-section-alt">
        <div class="container">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2>Court Listings &amp; Rentals</h2>
                <a href="court-rental.php" class="btn pp-btn-sky btn-sm">See Court Rental</a>
            </div>
            <div class="row g-4 mb-5">
                <?php if (count($featuredCourts) == 0) { ?>
                    <div class="col-12">
                        <div class="pp-card" style="height: auto;">
                            <h3>No Courts Listed Yet</h3>
                            <p class="pp-text-muted small mb-0">Add courts from the Admin Dashboard to display them here.</p>
                        </div>
                    </div>
                <?php } else { ?>
                    <?php foreach ($featuredCourts as $fc) {
                        $bToday = (int)$fc['booked_today'];
                        $pToday = (int)$fc['people_today'];
                        $descText = isset($fc['description']) ? trim((string)$fc['description']) : "";
                    ?>
                        <div class="col-md-6">
                            <div class="pp-portrait-card">
                                <div class="pp-portrait-top-rose">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="pp-tag-sky"><?php echo htmlspecialchars($fc['sport_type']); ?></span>
                                        <span class="<?php echo ($bToday > 0) ? 'pp-booked-badge-active' : 'pp-booked-badge-empty'; ?>">
                                            <?php echo $bToday; ?> booked today
                                        </span>
                                    </div>
                                    <h3 class="mt-2 mb-0"><?php echo htmlspecialchars($fc['court_name']); ?></h3>
                                </div>
                                <div class="pp-portrait-body">
                                    <div>
                                        <p class="pp-text-muted small mb-1"><strong>Location:</strong> <?php echo htmlspecialchars($fc['location_text']); ?></p>
                                        <p class="pp-text-muted small mb-1"><strong>Surface:</strong> <?php echo htmlspecialchars($fc['surface_type']); ?></p>
                                        <?php if ($descText != "") { ?>
                                            <p class="pp-text-muted small mb-2"><?php echo htmlspecialchars($descText); ?></p>
                                        <?php } ?>
                                        <?php if ($bToday > 0) { ?>
                                            <p class="small mb-2 pp-booked-summary-active">
                                                <strong>Booked by <?php echo $pToday; ?> <?php echo ($pToday == 1) ? "person" : "people"; ?> today:</strong>
                                                <span><?php echo htmlspecialchars($fc['bookers_today']); ?></span>
                                            </p>
                                        <?php } else { ?>
                                            <p class="pp-text-muted small mb-2"><strong>Bookings today:</strong> None yet</p>
                                        <?php } ?>
                                    </div>
                                    <div>
                                        <p class="pp-price mb-3">PHP <?php echo number_format((float)$fc['hourly_rate'], 2); ?> / hr</p>
                                        <a href="court-details.php?id=<?php echo (int)$fc['court_id']; ?>&date=<?php echo urlencode($todayDate); ?>" class="btn pp-btn-main btn-sm">
                                            Rent Court
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                <?php } ?>
            </div>

            <!-- Recent Confirmed Court Rentals on Homepage -->
            <div class="pp-card" style="height: auto;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="mb-0">Recent Court Rentals</h3>
                    <a href="court-rental.php" class="btn pp-btn-outline btn-sm">Book a Slot</a>
                </div>
                <?php if (count($recentRentals) == 0) { ?>
                    <p class="pp-text-muted small mb-0">No confirmed court rentals yet.</p>
                <?php } else { ?>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Court</th>
                                    <th>Booked By</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Total</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentRentals as $rr) {
                                    $stClean = $rr['status_clean'];
                                    if ($stClean == 'confirmed' || $stClean == 'completed') {
                                        $badgeCls = 'text-bg-success';
                                    } elseif ($stClean == 'pending') {
                                        $badgeCls = 'text-bg-warning';
                                    } else {
                                        $badgeCls = 'text-bg-secondary';
                                    }
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($rr['court_name']); ?></strong><br>
                                            <span class="pp-text-muted small"><?php echo htmlspecialchars($rr['location_text']); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($rr['player_name'] ? $rr['player_name'] : "Player"); ?></td>
                                        <td><?php echo htmlspecialchars($rr['date_str']); ?></td>
                                        <td><?php echo htmlspecialchars($rr['start_time']) . " - " . htmlspecialchars($rr['end_time']); ?></td>
                                        <td>PHP <?php echo number_format((float)$rr['total_amount'], 2); ?></td>
                                        <td><span class="badge <?php echo $badgeCls; ?>"><?php echo strtoupper(htmlspecialchars($stClean)); ?></span></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                <?php } ?>
            </div>
        </div>
    </section>

    <section class="pp-section">
        <div class="container">
            <h2 class="mb-4">About Pickle Panda</h2>
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="pp-card" style="height: auto;">
                        <h3>Open Games</h3>
                        <p class="pp-text-muted small mb-0">
                            Join scheduled open play games with other players and see available slots.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="pp-card" style="height: auto;">
                        <h3>Court Rentals</h3>
                        <p class="pp-text-muted small mb-0">
                            Search courts, pick a date, and reserve time slots with live availability.
                        </p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="pp-card" style="height: auto;">
                        <h3>Community &amp; Management</h3>
                        <p class="pp-text-muted small mb-0">
                            Track your matches played, wins and losses as a player, or manage courts and sessions as an admin.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<?php include "footer.php"; ?>