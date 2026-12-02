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
$currentRole = ($isLoggedIn && isset($_SESSION['role'])) ? $_SESSION['role'] : "";
$isAdmin = ($isLoggedIn && $currentRole == "admin");

$selectedDate = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($_GET['date'])))
    ? trim($_GET['date'])
    : date("Y-m-d");

$filterSearch = isset($_GET['q']) ? trim($_GET['q']) : "";

$sqlCourts = "SELECT court_id, court_name, sport_type, location_text, surface_type, hourly_rate, is_active, description
              FROM courts
              WHERE is_active = 1";
$paramsCourts = [];

if ($filterSearch != "") {
    $sqlCourts .= " AND (court_name LIKE ? OR location_text LIKE ? OR surface_type LIKE ?)";
    $likeQ = "%" . $filterSearch . "%";
    $paramsCourts[] = $likeQ;
    $paramsCourts[] = $likeQ;
    $paramsCourts[] = $likeQ;
}

$sqlCourts .= " ORDER BY court_id ASC";
$stmtCourts = sqlsrv_query($connect, $sqlCourts, $paramsCourts);
if ($stmtCourts == false) {
    die(print_r(sqlsrv_errors(), true));
}

$courts = [];
while ($c = sqlsrv_fetch_array($stmtCourts, SQLSRV_FETCH_ASSOC)) {
    $courts[] = $c;
}

// fetch booking stats for the selected date
$bookingStatsByCourt = [];
$sqlBookStats = "SELECT b.court_id,
                        COUNT(*) AS booking_count,
                        COUNT(DISTINCT b.user_id) AS people_count,
                        STRING_AGG(ISNULL(u.full_name, 'Player'), ', ') AS bookers_list
                 FROM court_bookings b
                 LEFT JOIN users u ON b.user_id = u.user_id
                 WHERE CAST(b.booking_date AS DATE) = ?
                   AND RTRIM(b.status) IN ('confirmed', 'pending')
                 GROUP BY b.court_id";
$stmtBookStats = sqlsrv_query($connect, $sqlBookStats, [$selectedDate]);

if ($stmtBookStats != false) {
    while ($bs = sqlsrv_fetch_array($stmtBookStats, SQLSRV_FETCH_ASSOC)) {
        $cid = (int)$bs['court_id'];
        $bookingStatsByCourt[$cid] = [
            'booking_count' => (int)$bs['booking_count'],
            'people_count' => (int)$bs['people_count'],
            'bookers_list' => isset($bs['bookers_list']) ? (string)$bs['bookers_list'] : ""
        ];
    }
} else {
    // fallback: if STRING_AGG is not supported, fetch bookings and aggregate manually
    $sqlFallback = "SELECT b.court_id, b.user_id, u.full_name
                    FROM court_bookings b
                    LEFT JOIN users u ON b.user_id = u.user_id
                    WHERE CAST(b.booking_date AS DATE) = ?
                      AND RTRIM(b.status) IN ('confirmed', 'pending')";
    $stmtFallback = sqlsrv_query($connect, $sqlFallback, [$selectedDate]);
    if ($stmtFallback != false) {
        $tempMap = [];
        while ($fb = sqlsrv_fetch_array($stmtFallback, SQLSRV_FETCH_ASSOC)) {
            $cid = (int)$fb['court_id'];
            $uid = (int)$fb['user_id'];
            $pname = $fb['full_name'] ? (string)$fb['full_name'] : "Player";
            if (!isset($tempMap[$cid])) {
                $tempMap[$cid] = ['count' => 0, 'users' => [], 'names' => []];
            }
            $tempMap[$cid]['count']++;
            $tempMap[$cid]['users'][$uid] = true;
            $tempMap[$cid]['names'][] = $pname;
        }
        foreach ($tempMap as $cid => $info) {
            $bookingStatsByCourt[$cid] = [
                'booking_count' => $info['count'],
                'people_count' => count($info['users']),
                'bookers_list' => implode(", ", array_unique($info['names']))
            ];
        }
    }
}

$pageTitle = "Court Rental | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h1>Court Rental</h1>
                <p class="pp-text-muted mb-0">Check daily court bookings across all players and reserve your preferred time slot.</p>
            </div>
            <?php if ($isLoggedIn) { ?>
                <a href="<?php echo $isAdmin ? 'admin-dashboard.php' : 'player-dashboard.php'; ?>" class="btn pp-btn-sky btn-sm">
                    <?php echo $isAdmin ? 'Admin Dashboard' : 'My Reservations'; ?>
                </a>
            <?php } ?>
        </div>

        <!-- date and search bar -->
        <div class="pp-card mb-4" style="height: auto;">
            <form method="get" action="court-rental.php" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="rentalDate">Date</label>
                    <input type="date" id="rentalDate" name="date" class="form-control"
                           value="<?php echo htmlspecialchars($selectedDate); ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="rentalSearch">Search Court or Location</label>
                    <input type="text" id="rentalSearch" name="q" class="form-control"
                           placeholder="e.g., Panda, Dasmarinas, Indoor"
                           value="<?php echo htmlspecialchars($filterSearch); ?>">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn pp-btn-main w-100">Apply</button>
                    <a href="court-rental.php" class="btn pp-btn-outline">Reset</a>
                </div>
            </form>
        </div>

        <!-- courts grid -->
        <div class="row g-4">
            <?php if (count($courts) == 0) { ?>
                <div class="col-12">
                    <div class="pp-card" style="height: auto;">
                        <h3>No Courts Found</h3>
                        <p class="pp-text-muted mb-0">Try adjusting your date or search filter.</p>
                    </div>
                </div>
            <?php } else { ?>
                <?php foreach ($courts as $c) {
                    $cid = (int)$c['court_id'];
                    $stats = isset($bookingStatsByCourt[$cid])
                        ? $bookingStatsByCourt[$cid]
                        : ['booking_count' => 0, 'people_count' => 0, 'bookers_list' => ''];
                    $bCount = (int)$stats['booking_count'];
                    $pCount = (int)$stats['people_count'];
                    $bookersStr = $stats['bookers_list'];
                ?>
                    <div class="col-md-6">
                        <div class="pp-portrait-card">
                            <div class="pp-portrait-top">
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="pp-tag-lilac"><?php echo htmlspecialchars($c['sport_type']); ?></span>
                                    <span class="badge <?php echo ($bCount > 0) ? 'text-bg-warning' : 'text-bg-secondary'; ?>">
                                        <?php echo $bCount; ?> booked on <?php echo htmlspecialchars($selectedDate); ?>
                                    </span>
                                </div>
                                <h3 class="mt-2 mb-0"><?php echo htmlspecialchars($c['court_name']); ?></h3>
                            </div>

                            <div class="pp-portrait-body">
                                <div>
                                    <p class="pp-text-muted small mb-1"><strong>Location:</strong> <?php echo htmlspecialchars($c['location_text']); ?></p>
                                    <p class="pp-text-muted small mb-1"><strong>Surface:</strong> <?php echo htmlspecialchars($c['surface_type']); ?></p>
                                    <?php if (!empty($c['description'])) { ?>
                                        <p class="pp-text-muted small mb-2"><?php echo htmlspecialchars($c['description']); ?></p>
                                    <?php } ?>
                                    <?php if ($bCount > 0) { ?>
                                        <p class="small mb-2">
                                            <strong>Booked by <?php echo $pCount; ?> <?php echo ($pCount == 1) ? "person" : "people"; ?>:</strong>
                                            <span class="pp-text-muted"><?php echo htmlspecialchars($bookersStr); ?></span>
                                        </p>
                                    <?php } else { ?>
                                        <p class="pp-text-muted small mb-2"><strong>Bookings on <?php echo htmlspecialchars($selectedDate); ?>:</strong> None yet</p>
                                    <?php } ?>
                                </div>

                                <div>
                                    <p class="pp-price mb-3">PHP <?php echo number_format((float)$c['hourly_rate'], 2); ?> / hour</p>
                                    <a href="court-details.php?id=<?php echo $cid; ?>&amp;date=<?php echo urlencode($selectedDate); ?>" class="btn pp-btn-main btn-sm">
                                        Select Date &amp; Book
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            <?php } ?>
        </div>
    </div>
</main>

<?php include "footer.php"; ?>