<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("location:login.php?auth=required");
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
$currentRole = isset($_SESSION['role']) ? $_SESSION['role'] : "player";

$message = "";
$errorMessage = "";

// handle booking cancellation request
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && $_POST['action'] == "cancel_booking") {
    $bookingId = (int)$_POST['booking_id'];

    $sqlCheck = "SELECT booking_id, user_id, status FROM court_bookings WHERE booking_id = ?";
    $stmtCheck = sqlsrv_query($connect, $sqlCheck, [$bookingId]);
    $rowCheck = ($stmtCheck != false) ? sqlsrv_fetch_array($stmtCheck, SQLSRV_FETCH_ASSOC) : null;

    if (!$rowCheck) {
        $errorMessage = "Reservation not found.";
    } elseif ($currentRole != "admin" && (int)$rowCheck['user_id'] != $currentUserId) {
        $errorMessage = "You cannot cancel another user's reservation.";
    } elseif (trim($rowCheck['status']) == "cancelled") {
        $errorMessage = "This reservation is already cancelled.";
    } else {
        $sqlCancel = "UPDATE court_bookings SET status = 'cancelled' WHERE booking_id = ?";
        $stmtCancel = sqlsrv_query($connect, $sqlCancel, [$bookingId]);
        if ($stmtCancel == false) {
            die(print_r(sqlsrv_errors(), true));
        }
        $message = "Reservation #" . $bookingId . " has been cancelled.";
    }
}

// fetch user's bookings
if ($currentRole == "admin") {
    $sqlBookings = "SELECT b.booking_id, b.court_id, b.user_id, b.booking_date, b.start_time, b.end_time,
                           b.total_amount, b.status, b.created_at,
                           c.court_name, c.location_text, u.full_name AS renter_name
                    FROM court_bookings b
                    INNER JOIN courts c ON b.court_id = c.court_id
                    LEFT JOIN users u ON b.user_id = u.user_id
                    ORDER BY b.booking_date DESC, b.start_time DESC";
    $stmtBookings = sqlsrv_query($connect, $sqlBookings);
} else {
    $sqlBookings = "SELECT b.booking_id, b.court_id, b.user_id, b.booking_date, b.start_time, b.end_time,
                           b.total_amount, b.status, b.created_at,
                           c.court_name, c.location_text, u.full_name AS renter_name
                    FROM court_bookings b
                    INNER JOIN courts c ON b.court_id = c.court_id
                    LEFT JOIN users u ON b.user_id = u.user_id
                    WHERE b.user_id = ?
                    ORDER BY b.booking_date DESC, b.start_time DESC";
    $stmtBookings = sqlsrv_query($connect, $sqlBookings, [$currentUserId]);
}

if ($stmtBookings == false) {
    die(print_r(sqlsrv_errors(), true));
}

$bookings = [];
while ($b = sqlsrv_fetch_array($stmtBookings, SQLSRV_FETCH_ASSOC)) {
    $b['status_clean'] = trim($b['status']);
    if ($b['booking_date'] instanceof DateTime) {
        $b['booking_date_str'] = $b['booking_date']->format('Y-m-d');
    } else {
        $b['booking_date_str'] = (string)$b['booking_date'];
    }
    $bookings[] = $b;
}

$pageTitle = "My Court Reservations | Pickle Panda";
include "header.php";
?>

<main class="pp-section">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1><?php echo ($currentRole == "admin") ? "All Court Reservations" : "My Court Reservations"; ?></h1>
                <p class="pp-text-muted mb-0">View your reservation history and cancel active bookings if needed.</p>
            </div>
            <a href="court-rental.php" class="btn pp-btn-main btn-sm">Book Another Court</a>
        </div>

        <?php if ($message != "") { ?>
            <div class="alert alert-success"><?php echo $message; ?></div>
        <?php } ?>

        <?php if ($errorMessage != "") { ?>
            <div class="alert alert-danger"><?php echo $errorMessage; ?></div>
        <?php } ?>

        <div class="pp-card">
            <?php if (count($bookings) == 0) { ?>
                <p class="pp-text-muted mb-0">No court reservations found yet.</p>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Court</th>
                                <?php if ($currentRole == "admin") { ?><th>Player</th><?php } ?>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bookings as $bk) { ?>
                                <tr>
                                    <td>#<?php echo (int)$bk['booking_id']; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($bk['court_name']); ?></strong><br>
                                        <span class="pp-text-muted small"><?php echo htmlspecialchars($bk['location_text']); ?></span>
                                    </td>
                                    <?php if ($currentRole == "admin") { ?>
                                        <td><?php echo htmlspecialchars($bk['renter_name'] ? $bk['renter_name'] : "Player"); ?></td>
                                    <?php } ?>
                                    <td><?php echo htmlspecialchars($bk['booking_date_str']); ?></td>
                                    <td><?php echo htmlspecialchars($bk['start_time']) . " - " . htmlspecialchars($bk['end_time']); ?></td>
                                    <td>PHP <?php echo number_format((float)$bk['total_amount'], 2); ?></td>
                                    <td>
                                        <span class="badge <?php echo ($bk['status_clean'] == 'confirmed') ? 'text-bg-success' : 'text-bg-secondary'; ?>">
                                            <?php echo strtoupper(htmlspecialchars($bk['status_clean'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($bk['status_clean'] == 'confirmed') { ?>
                                            <form method="post" action="my-rentals.php" class="d-inline">
                                                <input type="hidden" name="action" value="cancel_booking">
                                                <input type="hidden" name="booking_id" value="<?php echo (int)$bk['booking_id']; ?>">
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
</main>

<?php include "footer.php"; ?>