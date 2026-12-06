<?php
	// Staff dashboard. Every number on this page is a query on hotel_db.
	// Which sections appear depends on the logged-in staff member's role (see auth.php).
	require 'auth.php';
	$staff = require_staff();
	include('conn.php');

	// ---------- small query helpers ----------
	function q_all($sql, $types = '', ...$params) {
		global $connection;
		$stmt = mysqli_prepare($connection, $sql);
		if ($types !== '') {
			mysqli_stmt_bind_param($stmt, $types, ...$params);
		}
		mysqli_stmt_execute($stmt);
		return mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
	}
	function q_one($sql, $types = '', ...$params) {
		$rows = q_all($sql, $types, ...$params);
		return $rows[0] ?? null;
	}
	function q_val($sql, $types = '', ...$params) {
		$row = q_one($sql, $types, ...$params);
		return $row ? reset($row) : null;
	}
	function peso($amount) {
		return '₱' . number_format((float) $amount, 2);
	}
	function pct($part, $whole) {
		return $whole > 0 ? round($part / $whole * 100, 1) : 0;
	}

	// horizontal bar list: one bar per row. Longest bar = largest value,
	// unless a fixed scale is given (100 for percentages, 5 for star ratings)
	function bars($rows, $labelKey, $valueKey, $format, $fixedMax = null) {
		$max = 0;
		foreach ($rows as $r) { $max = max($max, (float) $r[$valueKey]); }
		if ($fixedMax !== null) { $max = $fixedMax; }
		$html = '<div class="bars">';
		foreach ($rows as $r) {
			$value = (float) $r[$valueKey];
			$width = ($max > 0 && $value > 0) ? max(1, $value / $max * 100) : 0;
			$shown = $format($value);
			$html .= '<div class="bar-row" title="' . e($r[$labelKey]) . ': ' . e($shown) . '">'
				. '<span class="bar-label">' . e($r[$labelKey]) . '</span>'
				. '<span class="bar-track"><span class="bar-fill" style="width:' . $width . '%"></span></span>'
				. '<span class="bar-value">' . e($shown) . '</span>'
				. '</div>';
		}
		return $html . '</div>';
	}

	// ---------- dates ----------
	$today    = date('Y-m-d');
	$tomorrow = date('Y-m-d', strtotime('+1 day'));
	$month    = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])) ? $_GET['month'] : date('Y-m');
	$monthStart = $month . '-01';
	$nextMonth  = date('Y-m-d', strtotime($monthStart . ' +1 month'));
	$daysInMonth = (int) date('t', strtotime($monthStart));
	$monthLabel = date('F Y', strtotime($monthStart));

	$totalRooms = (int) q_val("SELECT COUNT(*) FROM room");
	$maintenanceRooms = (int) q_val("SELECT COUNT(*) FROM room WHERE status = 'maintenance'");

	// rooms booked for tonight (a booking holds its rooms from check-in up to, not including, check-out)
	$bookedTonight = (int) q_val(
		"SELECT COALESCE(SUM(num_rooms), 0) FROM booking
		 WHERE status IN ('confirmed', 'checked-in') AND check_in_date <= ? AND check_out_date > ?",
		"ss", $today, $today);
	$freeTonight = max(0, $totalRooms - $maintenanceRooms - $bookedTonight);

	// bookings with guest, room type, amount paid and assigned room numbers
	$BOOKING_SELECT = "
		SELECT b.booking_id, b.reference_no, b.status, b.check_in_date, b.check_out_date,
		       b.num_guests, b.num_rooms, b.total_amount, b.created_at,
		       g.full_name, g.email, g.mobile_number, rt.name AS room_name,
		       COALESCE(p.paid, 0) AS paid,
		       (SELECT GROUP_CONCAT(r.room_number ORDER BY r.room_number SEPARATOR ', ')
		          FROM booking_room br JOIN room r ON r.room_id = br.room_id
		         WHERE br.booking_id = b.booking_id) AS room_numbers
		FROM booking b
		JOIN guest g      ON g.guest_id = b.guest_id
		JOIN room_type rt ON rt.room_type_id = b.room_type_id
		LEFT JOIN (SELECT booking_id, SUM(amount) AS paid FROM payment GROUP BY booking_id) p
		       ON p.booking_id = b.booking_id";

	// ---------- TODAY ----------
	if (can('today')) {
		$arrivals = q_all("$BOOKING_SELECT WHERE b.status = 'confirmed' AND b.check_in_date = ? ORDER BY g.full_name", "s", $today);
		$lateArrivals = q_all("$BOOKING_SELECT WHERE b.status = 'confirmed' AND b.check_in_date < ? ORDER BY b.check_in_date", "s", $today);
		$departures = q_all("$BOOKING_SELECT WHERE b.status = 'checked-in' AND b.check_out_date <= ? ORDER BY b.check_out_date, g.full_name", "s", $today);
		$inHouseGuests = (int) q_val("SELECT COALESCE(SUM(num_guests), 0) FROM booking WHERE status = 'checked-in'");
		$newInquiries = (int) q_val("SELECT COUNT(*) FROM inquiry WHERE status = 'new'");
	}

	// ---------- ALL BOOKINGS (searchable) ----------
	if (can('bookings')) {
		$search = trim($_GET['q'] ?? '');
		$statusFilter = $_GET['status'] ?? 'all';
		if (!in_array($statusFilter, ['all', 'confirmed', 'checked-in', 'completed', 'cancelled'], true)) {
			$statusFilter = 'all';
		}
		$like = '%' . $search . '%';
		$bookings = q_all(
			"$BOOKING_SELECT
			 WHERE (? = '' OR b.reference_no LIKE ? OR g.full_name LIKE ?)
			   AND (? = 'all' OR b.status = ?)
			 ORDER BY b.check_in_date DESC, b.booking_id DESC
			 LIMIT 50",
			"sssss", $search, $like, $like, $statusFilter, $statusFilter);
	}

	// ---------- MONEY (selected month, by check-in date, cancelled bookings excluded) ----------
	if (can('money')) {
		$money = q_one(
			"SELECT COUNT(*) AS bookings, COALESCE(SUM(total_amount), 0) AS revenue, COALESCE(AVG(total_amount), 0) AS avg_value
			 FROM booking WHERE status <> 'cancelled' AND check_in_date >= ? AND check_in_date < ?",
			"ss", $monthStart, $nextMonth);
		$revenueByType = q_all(
			"SELECT rt.name, COALESCE(SUM(b.total_amount), 0) AS revenue
			 FROM room_type rt
			 LEFT JOIN booking b ON b.room_type_id = rt.room_type_id AND b.status <> 'cancelled'
			                    AND b.check_in_date >= ? AND b.check_in_date < ?
			 GROUP BY rt.room_type_id ORDER BY revenue DESC",
			"ss", $monthStart, $nextMonth);
		$addonRevenue = q_all(
			"SELECT a.name, COALESCE(SUM(ba.line_total), 0) AS revenue, COUNT(ba.booking_id) AS times
			 FROM addon a
			 LEFT JOIN booking_addon ba ON ba.addon_id = a.addon_id
			       AND ba.booking_id IN (SELECT booking_id FROM booking WHERE status <> 'cancelled'
			                             AND check_in_date >= ? AND check_in_date < ?)
			 GROUP BY a.addon_id ORDER BY revenue DESC",
			"ss", $monthStart, $nextMonth);
		$addonTotal = array_sum(array_column($addonRevenue, 'revenue'));
		$collected = q_all(
			"SELECT method, SUM(amount) AS amount FROM payment
			 WHERE paid_at >= ? AND paid_at < ? GROUP BY method ORDER BY amount DESC",
			"ss", $monthStart, $nextMonth);
		$collectedTotal = array_sum(array_column($collected, 'amount'));
		$unpaid = q_all(
			"$BOOKING_SELECT
			 WHERE b.status IN ('confirmed', 'checked-in', 'completed') AND b.total_amount - COALESCE(p.paid, 0) > 0
			 ORDER BY b.check_in_date LIMIT 10");
		$outstanding = (float) q_val(
			"SELECT COALESCE(SUM(b.total_amount - COALESCE(p.paid, 0)), 0)
			 FROM booking b LEFT JOIN (SELECT booking_id, SUM(amount) AS paid FROM payment GROUP BY booking_id) p
			   ON p.booking_id = b.booking_id
			 WHERE b.status IN ('confirmed', 'checked-in', 'completed') AND b.total_amount - COALESCE(p.paid, 0) > 0");

		// booking trends
		$statusCounts = q_all(
			"SELECT s.status, COUNT(b.booking_id) AS n
			 FROM (SELECT 'confirmed' AS status UNION ALL SELECT 'checked-in' UNION ALL SELECT 'completed' UNION ALL SELECT 'cancelled') s
			 LEFT JOIN booking b ON b.status = s.status AND b.check_in_date >= ? AND b.check_in_date < ?
			 GROUP BY s.status ORDER BY FIELD(s.status, 'confirmed', 'checked-in', 'completed', 'cancelled')",
			"ss", $monthStart, $nextMonth);
		$monthBookingCount = array_sum(array_column($statusCounts, 'n'));
		$cancelledCount = 0;
		foreach ($statusCounts as $s) { if ($s['status'] === 'cancelled') { $cancelledCount = (int) $s['n']; } }
		$trends = q_one(
			"SELECT AVG(DATEDIFF(check_out_date, check_in_date)) AS avg_stay,
			        AVG(DATEDIFF(check_in_date, DATE(created_at))) AS avg_lead
			 FROM booking WHERE status <> 'cancelled' AND check_in_date >= ? AND check_in_date < ?",
			"ss", $monthStart, $nextMonth);

		// new bookings per day, last 14 days (days with no bookings filled in as 0)
		$from14 = date('Y-m-d', strtotime('-13 days'));
		$perDay = [];
		foreach (q_all("SELECT DATE(created_at) AS d, COUNT(*) AS n FROM booking WHERE created_at >= ? GROUP BY DATE(created_at)", "s", $from14) as $r) {
			$perDay[$r['d']] = (int) $r['n'];
		}
		$daily = [];
		for ($i = 13; $i >= 0; $i--) {
			$d = date('Y-m-d', strtotime("-$i days"));
			$daily[] = ['date' => $d, 'n' => $perDay[$d] ?? 0];
		}
		$dailyMax = max(1, max(array_column($daily, 'n')));
	}

	// ---------- OCCUPANCY (selected month) ----------
	if (can('occupancy')) {
		// nights each booking spends inside the selected month, per room type
		$occupancy = q_all(
			"SELECT rt.name,
			        (SELECT COUNT(*) FROM room r WHERE r.room_type_id = rt.room_type_id) AS rooms,
			        COALESCE(SUM(b.num_rooms * GREATEST(0, DATEDIFF(LEAST(b.check_out_date, ?), GREATEST(b.check_in_date, ?)))), 0) AS nights_sold,
			        COALESCE(SUM((b.room_subtotal + b.weekend_surcharge)
			                      / (b.num_rooms * DATEDIFF(b.check_out_date, b.check_in_date))
			                      * b.num_rooms * GREATEST(0, DATEDIFF(LEAST(b.check_out_date, ?), GREATEST(b.check_in_date, ?)))), 0) AS room_revenue
			 FROM room_type rt
			 LEFT JOIN booking b ON b.room_type_id = rt.room_type_id AND b.status <> 'cancelled'
			                    AND b.check_in_date < ? AND b.check_out_date > ?
			 GROUP BY rt.room_type_id ORDER BY rt.room_type_id",
			"ssssss", $nextMonth, $monthStart, $nextMonth, $monthStart, $nextMonth, $monthStart);
		$nightsAvailable = $totalRooms * $daysInMonth;
		$nightsSold = array_sum(array_column($occupancy, 'nights_sold'));
		$roomRevenue = array_sum(array_column($occupancy, 'room_revenue'));
		$occupancyRate = pct($nightsSold, $nightsAvailable);
		$adr = $nightsSold > 0 ? $roomRevenue / $nightsSold : 0;
		$revpar = $nightsAvailable > 0 ? $roomRevenue / $nightsAvailable : 0;
		foreach ($occupancy as &$o) {
			$o['rate'] = pct($o['nights_sold'], $o['rooms'] * $daysInMonth);
		}
		unset($o);
	}

	// ---------- GUESTS & REVIEWS ----------
	if (can('guests')) {
		$ratingSummary = q_one("SELECT COUNT(*) AS n, COALESCE(AVG(rating), 0) AS avg FROM review WHERE is_published = 1");
		$ratingBreakdown = q_all(
			"SELECT CONCAT(s.stars, ' ★') AS label, COUNT(r.review_id) AS n
			 FROM (SELECT 5 AS stars UNION ALL SELECT 4 UNION ALL SELECT 3 UNION ALL SELECT 2 UNION ALL SELECT 1) s
			 LEFT JOIN review r ON r.rating = s.stars AND r.is_published = 1
			 GROUP BY s.stars ORDER BY s.stars DESC");
		$ratingByType = q_all(
			"SELECT rt.name, COUNT(r.review_id) AS n, COALESCE(AVG(r.rating), 0) AS avg
			 FROM room_type rt LEFT JOIN review r ON r.room_type_id = rt.room_type_id AND r.is_published = 1
			 GROUP BY rt.room_type_id ORDER BY avg DESC");
		$latestReviews = q_all(
			"SELECT r.review_id, r.reviewer_name, r.traveler_type, r.rating, r.message, r.created_at, r.is_published, rt.name AS room_name
			 FROM review r LEFT JOIN room_type rt ON rt.room_type_id = r.room_type_id
			 ORDER BY r.created_at DESC LIMIT 8");
		$guestCount = (int) q_val("SELECT COUNT(*) FROM guest");
		$repeatGuests = (int) q_val(
			"SELECT COUNT(*) FROM (SELECT guest_id FROM booking WHERE status <> 'cancelled'
			                       GROUP BY guest_id HAVING COUNT(*) > 1) x");
	}

	// ---------- INQUIRIES ----------
	if (can('inquiries')) {
		$inquiries = q_all(
			"SELECT i.inquiry_id, i.sender_name, i.email, i.topic, i.message, i.status, i.created_at, s.full_name AS handler
			 FROM inquiry i LEFT JOIN staff s ON s.staff_id = i.handled_by
			 ORDER BY FIELD(i.status, 'new', 'replied', 'closed'), i.created_at DESC LIMIT 20");
		$inquiryTopics = q_all(
			"SELECT REPLACE(topic, '_', ' ') AS topic, COUNT(*) AS n FROM inquiry GROUP BY topic ORDER BY n DESC");
	}

	// ---------- ROOM BOARD ----------
	if (can('rooms')) {
		$rooms = q_all(
			"SELECT r.room_id, r.room_number, r.floor, r.status, rt.name AS type_name,
			        (SELECT CONCAT(b.reference_no, ' · ', g.full_name)
			           FROM booking_room br JOIN booking b ON b.booking_id = br.booking_id
			           JOIN guest g ON g.guest_id = b.guest_id
			          WHERE br.room_id = r.room_id AND b.status = 'checked-in' LIMIT 1) AS occupant
			 FROM room r JOIN room_type rt ON rt.room_type_id = r.room_type_id
			 ORDER BY r.floor, r.room_number");
		$roomsByFloor = [];
		foreach ($rooms as $r) { $roomsByFloor[$r['floor']][] = $r; }
		$roomStatusCounts = ['available' => 0, 'occupied' => 0, 'maintenance' => 0];
		foreach ($rooms as $r) { $roomStatusCounts[$r['status']]++; }
	}

	// ---------- KITCHEN (breakfast headcount) ----------
	if (can('kitchen')) {
		// breakfast is served the morning after each night; a guest gets it if the
		// room type includes breakfast or the booking has the breakfast add-on
		$BREAKFAST_SQL = "
			SELECT b.reference_no, g.full_name, b.num_guests, rt.name AS room_name,
			       IF(rt.breakfast_included = 1, 'Included with room', 'Breakfast add-on') AS reason
			FROM booking b
			JOIN guest g ON g.guest_id = b.guest_id
			JOIN room_type rt ON rt.room_type_id = b.room_type_id
			WHERE b.status IN ('confirmed', 'checked-in')
			  AND b.check_in_date <= ? AND b.check_out_date > ?
			  AND (rt.breakfast_included = 1 OR EXISTS (
			        SELECT 1 FROM booking_addon ba JOIN addon a ON a.addon_id = ba.addon_id
			         WHERE ba.booking_id = b.booking_id AND a.code = 'breakfast'))
			ORDER BY g.full_name";
		$yesterday = date('Y-m-d', strtotime('-1 day'));
		$breakfastToday = q_all($BREAKFAST_SQL, "ss", $yesterday, $yesterday);
		$breakfastTomorrow = q_all($BREAKFAST_SQL, "ss", $today, $today);
	}

	$messages = [
		'checked-in'  => ['success', 'Guest checked in and rooms assigned.'],
		'completed'   => ['success', 'Guest checked out. Their rooms are available again.'],
		'cancelled'   => ['warning', 'Booking cancelled.'],
		'payment'     => ['success', 'Payment recorded.'],
		'room'        => ['success', 'Room status updated.'],
		'inquiry'     => ['success', 'Inquiry status updated.'],
		'review'      => ['success', 'Review visibility updated.'],
	];
	$errors = [
		'no_rooms'     => 'Not enough available rooms of that type to check this guest in. Free up or repair a room first.',
		'bad_status'   => 'That booking can no longer be changed this way (its status changed). Refresh and try again.',
		'bad_amount'   => 'Enter a payment amount greater than zero and no more than the balance.',
		'occupied'     => 'An occupied room can only be freed by checking its guest out.',
		'not_allowed'  => 'Your role cannot do that.',
		'failed'       => 'Something went wrong and nothing was changed.',
	];

	$sections = [
		'today'     => ['Today', 'bi-sun'],
		'bookings'  => ['Bookings', 'bi-journal-text'],
		'money'     => ['Revenue', 'bi-cash-stack'],
		'occupancy' => ['Occupancy', 'bi-building'],
		'guests'    => ['Guests', 'bi-star'],
		'inquiries' => ['Inquiries', 'bi-envelope'],
		'rooms'     => ['Rooms', 'bi-grid-3x3-gap'],
		'kitchen'   => ['Kitchen', 'bi-cup-hot'],
	];
	$roleLabel = ucwords(str_replace('_', ' ', $staff['role']));
	$statusIcons = ['available' => 'bi-check-circle', 'occupied' => 'bi-person-fill', 'maintenance' => 'bi-tools'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Staff Dashboard | Vicentenium Hotel</title>
	<link rel="stylesheet" href="vendor/bootstrap/bootstrap.min.css">
	<link rel="stylesheet" href="vendor/bootstrap-icons/bootstrap-icons.min.css">
	<link rel="stylesheet" href="css/style.css">
	<style>
		body { background: #faf7f0; }
		html { scroll-padding-top: 120px; }
		.admin-bar { background: #0f1e3d; position: sticky; top: 0; z-index: 1020; }
		.admin-bar .nav-link { color: rgba(255,255,255,.75); font-size: 14px; padding: 6px 10px; border-radius: 6px; }
		.admin-bar .nav-link:hover { color: #fff; background: rgba(255,255,255,.08); }
		.dash-section { scroll-margin-top: 120px; }
		.panel { background: #fff; border-radius: 10px; box-shadow: 0 4px 14px rgba(15,30,61,.08); padding: 20px; height: 100%; }
		.panel h3 { font-size: 1.05rem; margin-bottom: 12px; }
		.stat-box .fs-3 { line-height: 1.1; }
		.stat-note { font-size: 12px; color: #6b7280; }
		.alert-row { border-left: 4px solid #b45309; }

		/* bar charts: thin bars, rounded data end, value printed at the end */
		.bars { display: flex; flex-direction: column; gap: 8px; }
		.bar-row { display: grid; grid-template-columns: minmax(90px, 38%) 1fr auto; align-items: center; gap: 10px; font-size: 13px; }
		.bar-label { color: #374151; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
		.bar-track { height: 10px; background: #eef0f4; border-radius: 4px; overflow: hidden; }
		.bar-fill { display: block; height: 100%; background: #1e3566; border-radius: 0 4px 4px 0; }
		.bar-row:hover .bar-fill { background: #0f1e3d; }
		.bar-value { font-variant-numeric: tabular-nums; color: #1f2937; font-weight: 600; min-width: 60px; text-align: right; }

		.cols { display: flex; align-items: flex-end; gap: 4px; height: 120px; border-bottom: 1px solid #d1d5db; }
		.col-bar { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; height: 100%; }
		.col-bar span { display: block; background: #1e3566; border-radius: 4px 4px 0 0; min-height: 2px; }
		.col-bar:hover span { background: #0f1e3d; }
		.col-labels { display: flex; gap: 4px; font-size: 11px; color: #6b7280; margin-top: 4px; }
		.col-labels span { flex: 1; text-align: center; }

		/* room board */
		.room-tile { border-radius: 8px; padding: 8px 10px; font-size: 13px; border: 1px solid transparent; min-height: 92px; }
		.room-available { background: #ecfdf5; border-color: #a7f3d0; }
		.room-occupied { background: #eff6ff; border-color: #bfdbfe; }
		.room-maintenance { background: #fef3c7; border-color: #fcd34d; }
		.room-tile .num { font-weight: 700; font-size: 15px; color: #0f1e3d; }
		.room-tile .occupant { font-size: 11px; color: #374151; }
		.legend-chip { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; margin-right: 14px; }
		.legend-chip i { font-size: 14px; }
		.table-sm td, .table-sm th { font-size: 13px; }
		.hidden-review { opacity: .55; }
	</style>
</head>
<body>

	<header class="admin-bar py-2">
		<div class="container-xl d-flex flex-wrap align-items-center gap-2">
			<a href="index.php" class="text-decoration-none me-2">
				<span class="brand-title fw-bold">Vicentenium</span>
				<span class="gold-text small ms-1">Staff</span>
			</a>
			<nav class="d-flex flex-wrap gap-1 flex-grow-1" aria-label="Dashboard sections">
				<?php foreach ($sections as $key => $info): if (!can($key)) continue; ?>
					<a class="nav-link" href="#<?php echo $key; ?>"><i class="bi <?php echo $info[1]; ?> me-1"></i><?php echo $info[0]; ?></a>
				<?php endforeach; ?>
			</nav>
			<span class="text-white small me-2"><i class="bi bi-person-circle me-1"></i><?php echo e($staff['name']); ?> · <?php echo e($roleLabel); ?></span>
			<a href="logout.php" class="btn btn-outline-light btn-sm"><i class="bi bi-box-arrow-right me-1"></i>Log out</a>
		</div>
	</header>

	<main class="container-xl py-4">

		<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
			<div>
				<span class="gold-text text-uppercase small fw-semibold">Staff Portal</span>
				<h1 class="h3 mb-0">Good <?php echo (int) date('G') < 12 ? 'morning' : ((int) date('G') < 18 ? 'afternoon' : 'evening'); ?>, <?php echo e($staff['name']); ?></h1>
				<div class="small text-muted"><?php echo date('l, F j, Y'); ?></div>
			</div>
			<?php if (can('money') || can('occupancy')): ?>
				<form method="GET" class="d-flex align-items-center gap-2">
					<label for="month" class="small fw-semibold text-muted">Report month</label>
					<input type="month" id="month" name="month" value="<?php echo e($month); ?>" class="form-control form-control-sm" style="width:auto">
					<button class="btn btn-navy btn-sm">Show</button>
				</form>
			<?php endif; ?>
		</div>

		<?php if (isset($_GET['msg'], $messages[$_GET['msg']])): ?>
			<div class="alert alert-<?php echo $messages[$_GET['msg']][0]; ?> alert-dismissible fade show" role="alert">
				<?php echo $messages[$_GET['msg']][1]; ?>
				<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
			</div>
		<?php elseif (isset($_GET['error'], $errors[$_GET['error']])): ?>
			<div class="alert alert-danger alert-dismissible fade show" role="alert">
				<?php echo $errors[$_GET['error']]; ?>
				<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
			</div>
		<?php endif; ?>

		<?php
			// one reusable booking row action block: check in / check out / cancel / record payment
			function booking_actions($b) {
				$balance = $b['total_amount'] - $b['paid'];
				$html = '<div class="d-flex flex-wrap gap-1 justify-content-end">';
				$form = function ($to, $label, $class, $confirm = '') use ($b) {
					// handled by the update_booking_status branch in process.php
					return '<form method="POST" action="process.php" class="d-inline"' . ($confirm ? ' onsubmit="return confirm(\'' . $confirm . '\')"' : '') . '>'
						. csrf_field()
						. '<input type="hidden" name="refCode" value="' . e($b['reference_no']) . '">'
						. '<input type="hidden" name="status" value="' . $to . '">'
						. '<button name="update_booking_status" class="btn btn-sm ' . $class . '">' . $label . '</button></form>';
				};
				if ($b['status'] === 'confirmed') {
					$html .= $form('checked-in', '<i class="bi bi-box-arrow-in-right me-1"></i>Check in', 'btn-navy');
					$html .= $form('cancelled', 'Cancel', 'btn-outline-danger', 'Cancel booking ' . e($b['reference_no']) . '?');
				} elseif ($b['status'] === 'checked-in') {
					$html .= $form('completed', '<i class="bi bi-box-arrow-right me-1"></i>Check out', 'btn-gold');
				}
				if ($b['status'] !== 'cancelled' && $balance > 0) {
					$html .= '<form method="POST" action="admin_actions.php" class="d-inline-flex gap-1">'
						. csrf_field()
						. '<input type="hidden" name="action" value="record_payment">'
						. '<input type="hidden" name="booking_id" value="' . (int) $b['booking_id'] . '">'
						. '<input type="number" name="amount" step="0.01" min="0.01" max="' . number_format($balance, 2, '.', '') . '" value="' . number_format($balance, 2, '.', '') . '" class="form-control form-control-sm" style="width:110px" aria-label="Payment amount">'
						. '<select name="method" class="form-select form-select-sm" style="width:auto" aria-label="Payment method">'
						. '<option value="cash">Cash</option><option value="gcash">GCash</option><option value="card">Card</option></select>'
						. '<button class="btn btn-sm btn-outline-navy">Pay</button></form>';
				}
				return $html . '</div>';
			}

			function booking_table($rows, $empty) {
				if (!$rows) {
					return '<p class="text-muted small mb-0">' . $empty . '</p>';
				}
				$html = '<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>'
					. '<th>Ref</th><th>Guest</th><th>Room</th><th>Stay</th><th class="text-end">Total</th><th class="text-end">Balance</th><th>Status</th><th class="text-end">Actions</th>'
					. '</tr></thead><tbody>';
				foreach ($rows as $b) {
					$balance = max(0, $b['total_amount'] - $b['paid']);
					$html .= '<tr>'
						. '<td class="fw-semibold text-nowrap">' . e($b['reference_no']) . '</td>'
						. '<td>' . e($b['full_name']) . '<div class="stat-note">' . e($b['mobile_number']) . ' · ' . (int) $b['num_guests'] . ' guest/s</div></td>'
						. '<td>' . e($b['room_name']) . ' × ' . (int) $b['num_rooms']
						. ($b['room_numbers'] ? '<div class="stat-note">Room ' . e($b['room_numbers']) . '</div>' : '') . '</td>'
						. '<td class="text-nowrap">' . date('M j', strtotime($b['check_in_date'])) . ' – ' . date('M j', strtotime($b['check_out_date'])) . '</td>'
						. '<td class="text-end">' . peso($b['total_amount']) . '</td>'
						. '<td class="text-end ' . ($balance > 0 && $b['status'] !== 'cancelled' ? 'text-danger fw-semibold' : 'text-muted') . '">' . ($b['status'] === 'cancelled' ? '—' : peso($balance)) . '</td>'
						. '<td><span class="status-label status-' . e($b['status']) . '">' . e(str_replace('-', ' ', $b['status'])) . '</span></td>'
						. '<td>' . booking_actions($b) . '</td>'
						. '</tr>';
				}
				return $html . '</tbody></table></div>';
			}
		?>

		<?php if (can('today')): ?>
		<!-- ================= TODAY ================= -->
		<section id="today" class="dash-section mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-sun gold-text me-2"></i>Today at a glance</h2>
			<div class="row g-3 mb-3">
				<?php
					$cards = [
						[count($arrivals), 'Arrivals today', count($lateArrivals) ? count($lateArrivals) . ' overdue from earlier days' : 'Confirmed, not yet checked in'],
						[count($departures), 'Departures due', 'Checked in, leaving today or overdue'],
						[$inHouseGuests, 'In-house guests', 'Currently checked in'],
						[$freeTonight . ' / ' . $totalRooms, 'Rooms free tonight', $bookedTonight . ' booked · ' . $maintenanceRooms . ' in maintenance'],
						[$newInquiries, 'New inquiries', 'Waiting for a reply'],
					];
					foreach ($cards as $c):
				?>
					<div class="col-6 col-md-4 col-xl">
						<div class="stat-box p-3 h-100">
							<div class="fs-3 fw-bold navy-text"><?php echo e($c[0]); ?></div>
							<div class="small fw-semibold"><?php echo $c[1]; ?></div>
							<div class="stat-note"><?php echo e($c[2]); ?></div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="row g-3">
				<div class="col-12">
					<div class="panel">
						<h3><i class="bi bi-box-arrow-in-right me-1"></i>Arriving today</h3>
						<?php echo booking_table($arrivals, 'No arrivals scheduled for today.'); ?>
						<?php if ($lateArrivals): ?>
							<h3 class="mt-4 text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Overdue arrivals (possible no-shows)</h3>
							<?php echo booking_table($lateArrivals, ''); ?>
						<?php endif; ?>
					</div>
				</div>
				<div class="col-12">
					<div class="panel">
						<h3><i class="bi bi-box-arrow-right me-1"></i>Departing today</h3>
						<?php echo booking_table($departures, 'No checked-in guests are due to leave today.'); ?>
					</div>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('bookings')): ?>
		<!-- ================= ALL BOOKINGS ================= -->
		<section id="bookings" class="dash-section mb-5">
			<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
				<h2 class="h4 mb-0"><i class="bi bi-journal-text gold-text me-2"></i>All bookings</h2>
				<form method="GET" action="admin.php#bookings" class="d-flex gap-2 flex-wrap">
					<input type="hidden" name="month" value="<?php echo e($month); ?>">
					<input type="search" name="q" value="<?php echo e($search); ?>" class="form-control form-control-sm" style="width:200px" placeholder="Search ref or guest" aria-label="Search bookings">
					<select name="status" class="form-select form-select-sm" style="width:auto" aria-label="Filter by status">
						<?php foreach (['all' => 'All statuses', 'confirmed' => 'Confirmed', 'checked-in' => 'Checked in', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $val => $label): ?>
							<option value="<?php echo $val; ?>" <?php echo $statusFilter === $val ? 'selected' : ''; ?>><?php echo $label; ?></option>
						<?php endforeach; ?>
					</select>
					<button class="btn btn-navy btn-sm">Filter</button>
				</form>
			</div>
			<div class="panel">
				<?php echo booking_table($bookings, 'No bookings match.'); ?>
				<?php if (count($bookings) === 50): ?><div class="stat-note mt-2">Showing the 50 most recent matches. Narrow the search to see others.</div><?php endif; ?>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('money')): ?>
		<!-- ================= REVENUE ================= -->
		<section id="money" class="dash-section mb-5">
			<h2 class="h4 mb-1"><i class="bi bi-cash-stack gold-text me-2"></i>Revenue · <?php echo e($monthLabel); ?></h2>
			<p class="stat-note mb-3">Counted by check-in date. Cancelled bookings are excluded.</p>
			<div class="row g-3 mb-3">
				<?php
					$cards = [
						[peso($money['revenue']), 'Booked revenue', $money['bookings'] . ' bookings'],
						[peso($money['avg_value']), 'Average booking value', 'Per booking'],
						[peso($addonTotal), 'Add-on revenue', pct($addonTotal, $money['revenue']) . '% of revenue'],
						[peso($collectedTotal), 'Payments collected', 'Received this month'],
						[peso($outstanding), 'Unpaid balance', 'All active bookings'],
					];
					foreach ($cards as $c):
				?>
					<div class="col-6 col-md-4 col-xl">
						<div class="stat-box p-3 h-100">
							<div class="fs-4 fw-bold navy-text"><?php echo e($c[0]); ?></div>
							<div class="small fw-semibold"><?php echo $c[1]; ?></div>
							<div class="stat-note"><?php echo e($c[2]); ?></div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<div class="row g-3">
				<div class="col-lg-6">
					<div class="panel">
						<h3>Revenue by room type</h3>
						<?php echo bars($revenueByType, 'name', 'revenue', 'peso'); ?>
					</div>
				</div>
				<div class="col-lg-6">
					<div class="panel">
						<h3>Add-on revenue</h3>
						<?php echo bars($addonRevenue, 'name', 'revenue', 'peso'); ?>
					</div>
				</div>
				<div class="col-lg-6">
					<div class="panel">
						<h3>Payments by method</h3>
						<?php if ($collected): ?>
							<?php echo bars(array_map(function ($r) { $r['method'] = $r['method'] === 'gcash' ? 'GCash' : ucfirst($r['method']); return $r; }, $collected), 'method', 'amount', 'peso'); ?>
						<?php else: ?>
							<p class="text-muted small mb-0">No payments recorded this month. Use <strong>Pay</strong> on a booking to record one.</p>
						<?php endif; ?>
					</div>
				</div>
				<div class="col-lg-6">
					<div class="panel">
						<h3>Largest unpaid balances</h3>
						<?php if ($unpaid): ?>
							<table class="table table-sm mb-0">
								<thead><tr><th>Ref</th><th>Guest</th><th>Check-in</th><th class="text-end">Balance</th></tr></thead>
								<tbody>
								<?php foreach ($unpaid as $u): ?>
									<tr>
										<td><?php echo e($u['reference_no']); ?></td>
										<td><?php echo e($u['full_name']); ?></td>
										<td><?php echo date('M j', strtotime($u['check_in_date'])); ?></td>
										<td class="text-end text-danger fw-semibold"><?php echo peso($u['total_amount'] - $u['paid']); ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						<?php else: ?>
							<p class="text-muted small mb-0">Every active booking is fully paid.</p>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<h3 class="h5 mt-4 mb-3">Booking trends · <?php echo e($monthLabel); ?></h3>
			<div class="row g-3">
				<div class="col-6 col-md-3"><div class="stat-box p-3 h-100"><div class="fs-4 fw-bold navy-text"><?php echo $monthBookingCount; ?></div><div class="small fw-semibold">Bookings</div><div class="stat-note">Checking in this month</div></div></div>
				<div class="col-6 col-md-3"><div class="stat-box p-3 h-100"><div class="fs-4 fw-bold navy-text"><?php echo pct($cancelledCount, $monthBookingCount); ?>%</div><div class="small fw-semibold">Cancellation rate</div><div class="stat-note"><?php echo $cancelledCount; ?> cancelled</div></div></div>
				<div class="col-6 col-md-3"><div class="stat-box p-3 h-100"><div class="fs-4 fw-bold navy-text"><?php echo $trends['avg_stay'] !== null ? round($trends['avg_stay'], 1) : '—'; ?></div><div class="small fw-semibold">Average stay (nights)</div><div class="stat-note">Per booking</div></div></div>
				<div class="col-6 col-md-3"><div class="stat-box p-3 h-100"><div class="fs-4 fw-bold navy-text"><?php echo $trends['avg_lead'] !== null ? round($trends['avg_lead']) : '—'; ?></div><div class="small fw-semibold">Lead time (days)</div><div class="stat-note">Booked this far ahead</div></div></div>
				<div class="col-lg-5">
					<div class="panel">
						<h3>Bookings by status</h3>
						<?php echo bars(array_map(function ($r) { $r['status'] = ucfirst(str_replace('-', ' ', $r['status'])); return $r; }, $statusCounts), 'status', 'n', function ($v) { return (string) (int) $v; }); ?>
					</div>
				</div>
				<div class="col-lg-7">
					<div class="panel">
						<h3>New bookings per day · last 14 days</h3>
						<div class="cols" role="img" aria-label="New bookings per day over the last 14 days, <?php echo array_sum(array_column($daily, 'n')); ?> in total">
							<?php foreach ($daily as $d): ?>
								<div class="col-bar" title="<?php echo date('M j', strtotime($d['date'])); ?>: <?php echo $d['n']; ?> booking<?php echo $d['n'] === 1 ? '' : 's'; ?>">
									<span style="height: <?php echo $d['n'] / $dailyMax * 100; ?>%"></span>
								</div>
							<?php endforeach; ?>
						</div>
						<div class="col-labels">
							<?php foreach ($daily as $i => $d): ?>
								<span><?php echo $i % 2 === 0 ? date('j', strtotime($d['date'])) : ''; ?></span>
							<?php endforeach; ?>
						</div>
						<div class="stat-note mt-1"><?php echo array_sum(array_column($daily, 'n')); ?> bookings made in the last 14 days. Hover a bar for its date.</div>
					</div>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('occupancy')): ?>
		<!-- ================= OCCUPANCY ================= -->
		<section id="occupancy" class="dash-section mb-5">
			<h2 class="h4 mb-1"><i class="bi bi-building gold-text me-2"></i>Occupancy · <?php echo e($monthLabel); ?></h2>
			<p class="stat-note mb-3">A room-night is one room for one night. <?php echo $totalRooms; ?> rooms × <?php echo $daysInMonth; ?> days = <?php echo number_format($nightsAvailable); ?> room-nights available.</p>
			<div class="row g-3">
				<div class="col-md-4"><div class="stat-box p-3 h-100"><div class="fs-3 fw-bold navy-text"><?php echo $occupancyRate; ?>%</div><div class="small fw-semibold">Occupancy rate</div><div class="stat-note"><?php echo number_format($nightsSold); ?> of <?php echo number_format($nightsAvailable); ?> room-nights sold</div></div></div>
				<div class="col-md-4"><div class="stat-box p-3 h-100"><div class="fs-3 fw-bold navy-text"><?php echo peso($adr); ?></div><div class="small fw-semibold">ADR · average daily rate</div><div class="stat-note">Room revenue ÷ room-nights sold</div></div></div>
				<div class="col-md-4"><div class="stat-box p-3 h-100"><div class="fs-3 fw-bold navy-text"><?php echo peso($revpar); ?></div><div class="small fw-semibold">RevPAR</div><div class="stat-note">Room revenue ÷ room-nights available</div></div></div>
				<div class="col-lg-7">
					<div class="panel">
						<h3>Occupancy by room type</h3>
						<?php echo bars($occupancy, 'name', 'rate', function ($v) { return $v . '%'; }, 100); ?>
					</div>
				</div>
				<div class="col-lg-5">
					<div class="panel">
						<h3>Detail</h3>
						<table class="table table-sm mb-0">
							<thead><tr><th>Room type</th><th class="text-end">Rooms</th><th class="text-end">Nights sold</th><th class="text-end">Room revenue</th></tr></thead>
							<tbody>
							<?php foreach ($occupancy as $o): ?>
								<tr><td><?php echo e($o['name']); ?></td><td class="text-end"><?php echo (int) $o['rooms']; ?></td><td class="text-end"><?php echo (int) $o['nights_sold']; ?></td><td class="text-end"><?php echo peso($o['room_revenue']); ?></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('guests')): ?>
		<!-- ================= GUESTS & REVIEWS ================= -->
		<section id="guests" class="dash-section mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-star gold-text me-2"></i>Guest satisfaction</h2>
			<div class="row g-3">
				<div class="col-6 col-md-3"><div class="stat-box p-3 h-100"><div class="fs-3 fw-bold navy-text"><?php echo number_format($ratingSummary['avg'], 1); ?> <span class="star-rating fs-5">★</span></div><div class="small fw-semibold">Average rating</div><div class="stat-note"><?php echo (int) $ratingSummary['n']; ?> published reviews</div></div></div>
				<div class="col-6 col-md-3"><div class="stat-box p-3 h-100"><div class="fs-3 fw-bold navy-text"><?php echo $guestCount; ?></div><div class="small fw-semibold">Guests on record</div><div class="stat-note"><?php echo $repeatGuests; ?> repeat guest<?php echo $repeatGuests === 1 ? '' : 's'; ?></div></div></div>
				<div class="col-md-6">
					<div class="panel">
						<h3>Rating breakdown</h3>
						<?php echo bars($ratingBreakdown, 'label', 'n', function ($v) { return (string) (int) $v; }); ?>
					</div>
				</div>
				<div class="col-lg-5">
					<div class="panel">
						<h3>Average rating by room type</h3>
						<?php echo bars($ratingByType, 'name', 'avg', function ($v) { return $v > 0 ? number_format($v, 1) . ' ★' : 'No reviews'; }, 5); ?>
					</div>
				</div>
				<div class="col-lg-7">
					<div class="panel">
						<h3>Latest reviews</h3>
						<?php if (!$latestReviews): ?><p class="text-muted small mb-0">No reviews yet.</p><?php endif; ?>
						<?php foreach ($latestReviews as $r): ?>
							<div class="d-flex gap-3 py-2 border-bottom <?php echo $r['is_published'] ? '' : 'hidden-review'; ?>">
								<div class="flex-grow-1">
									<div class="small"><strong><?php echo e($r['reviewer_name']); ?></strong>
										<span class="star-rating"><?php echo str_repeat('★', (int) $r['rating']) . str_repeat('☆', 5 - (int) $r['rating']); ?></span>
										<span class="stat-note">· <?php echo e(ucfirst($r['traveler_type'])); ?> · <?php echo e($r['room_name'] ?? '—'); ?> · <?php echo date('M j', strtotime($r['created_at'])); ?></span>
										<?php if (!$r['is_published']): ?><span class="badge text-bg-secondary ms-1">Hidden</span><?php endif; ?>
									</div>
									<div class="small"><?php echo e($r['message']); ?></div>
								</div>
								<form method="POST" action="admin_actions.php" class="flex-shrink-0">
									<?php echo csrf_field(); ?>
									<input type="hidden" name="action" value="review_publish">
									<input type="hidden" name="review_id" value="<?php echo (int) $r['review_id']; ?>">
									<input type="hidden" name="publish" value="<?php echo $r['is_published'] ? 0 : 1; ?>">
									<button class="btn btn-sm <?php echo $r['is_published'] ? 'btn-outline-secondary' : 'btn-outline-navy'; ?>">
										<?php echo $r['is_published'] ? '<i class="bi bi-eye-slash me-1"></i>Hide' : '<i class="bi bi-eye me-1"></i>Publish'; ?>
									</button>
								</form>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('inquiries')): ?>
		<!-- ================= INQUIRIES ================= -->
		<section id="inquiries" class="dash-section mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-envelope gold-text me-2"></i>Inquiries</h2>
			<div class="row g-3">
				<div class="col-lg-8">
					<div class="panel">
						<?php if (!$inquiries): ?><p class="text-muted small mb-0">No inquiries yet.</p><?php else: ?>
						<div class="table-responsive">
						<table class="table table-sm align-middle mb-0">
							<thead><tr><th>From</th><th>Topic</th><th>Message</th><th>Received</th><th>Status</th></tr></thead>
							<tbody>
							<?php foreach ($inquiries as $i): ?>
								<tr class="<?php echo $i['status'] === 'new' ? 'table-warning' : ''; ?>">
									<td><?php echo e($i['sender_name']); ?><div class="stat-note"><a href="mailto:<?php echo e($i['email']); ?>"><?php echo e($i['email']); ?></a></div></td>
									<td class="text-nowrap"><?php echo e(ucfirst(str_replace('_', ' ', $i['topic']))); ?></td>
									<td style="max-width:320px"><?php echo e($i['message']); ?></td>
									<td class="text-nowrap"><?php echo date('M j, g:i A', strtotime($i['created_at'])); ?></td>
									<td>
										<form method="POST" action="admin_actions.php" class="d-flex gap-1">
											<?php echo csrf_field(); ?>
											<input type="hidden" name="action" value="inquiry_status">
											<input type="hidden" name="inquiry_id" value="<?php echo (int) $i['inquiry_id']; ?>">
											<select name="status" class="form-select form-select-sm" style="width:auto" aria-label="Inquiry status" onchange="this.form.submit()">
												<?php foreach (['new' => 'New', 'replied' => 'Replied', 'closed' => 'Closed'] as $val => $label): ?>
													<option value="<?php echo $val; ?>" <?php echo $i['status'] === $val ? 'selected' : ''; ?>><?php echo $label; ?></option>
												<?php endforeach; ?>
											</select>
											<noscript><button class="btn btn-sm btn-navy">Save</button></noscript>
										</form>
										<?php if ($i['handler']): ?><div class="stat-note">by <?php echo e($i['handler']); ?></div><?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						</div>
						<?php endif; ?>
					</div>
				</div>
				<div class="col-lg-4">
					<div class="panel">
						<h3>Inquiries by topic</h3>
						<?php echo $inquiryTopics ? bars(array_map(function ($r) { $r['topic'] = ucfirst($r['topic']); return $r; }, $inquiryTopics), 'topic', 'n', function ($v) { return (string) (int) $v; }) : '<p class="text-muted small mb-0">None yet.</p>'; ?>
					</div>
				</div>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('rooms')): ?>
		<!-- ================= ROOM BOARD ================= -->
		<section id="rooms" class="dash-section mb-5">
			<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
				<h2 class="h4 mb-0"><i class="bi bi-grid-3x3-gap gold-text me-2"></i>Room board</h2>
				<div>
					<span class="legend-chip"><i class="bi bi-check-circle text-success"></i>Available (<?php echo $roomStatusCounts['available']; ?>)</span>
					<span class="legend-chip"><i class="bi bi-person-fill text-primary"></i>Occupied (<?php echo $roomStatusCounts['occupied']; ?>)</span>
					<span class="legend-chip"><i class="bi bi-tools text-warning"></i>Maintenance (<?php echo $roomStatusCounts['maintenance']; ?>)</span>
				</div>
			</div>
			<div class="panel">
				<?php foreach ($roomsByFloor as $floor => $floorRooms): ?>
					<div class="small fw-semibold text-muted text-uppercase mb-2 <?php echo $floor != array_key_first($roomsByFloor) ? 'mt-3' : ''; ?>">Floor <?php echo (int) $floor; ?></div>
					<div class="row g-2">
						<?php foreach ($floorRooms as $r): ?>
							<div class="col-6 col-sm-4 col-md-3 col-xl-2">
								<div class="room-tile room-<?php echo e($r['status']); ?>">
									<div class="d-flex justify-content-between align-items-center">
										<span class="num"><?php echo e($r['room_number']); ?></span>
										<span class="small"><i class="bi <?php echo $statusIcons[$r['status']]; ?> me-1"></i><?php echo ucfirst($r['status']); ?></span>
									</div>
									<div class="stat-note"><?php echo e($r['type_name']); ?></div>
									<?php if ($r['occupant']): ?>
										<div class="occupant"><?php echo e($r['occupant']); ?></div>
									<?php elseif ($r['status'] !== 'occupied'): ?>
										<form method="POST" action="admin_actions.php" class="mt-1">
											<?php echo csrf_field(); ?>
											<input type="hidden" name="action" value="room_status">
											<input type="hidden" name="room_id" value="<?php echo (int) $r['room_id']; ?>">
											<input type="hidden" name="status" value="<?php echo $r['status'] === 'maintenance' ? 'available' : 'maintenance'; ?>">
											<button class="btn btn-link btn-sm p-0 small"><?php echo $r['status'] === 'maintenance' ? 'Mark fixed' : 'Report issue'; ?></button>
										</form>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php endif; ?>

		<?php if (can('kitchen')): ?>
		<!-- ================= KITCHEN ================= -->
		<section id="kitchen" class="dash-section mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-cup-hot gold-text me-2"></i>Breakfast headcount</h2>
			<div class="row g-3">
				<?php foreach ([['This morning', date('M j'), $breakfastToday], ['Tomorrow morning', date('M j', strtotime($tomorrow)), $breakfastTomorrow]] as $bf): ?>
					<div class="col-lg-6">
						<div class="panel">
							<div class="d-flex justify-content-between align-items-baseline">
								<h3><?php echo $bf[0]; ?> · <?php echo $bf[1]; ?></h3>
								<span class="fs-4 fw-bold navy-text"><?php echo array_sum(array_column($bf[2], 'num_guests')); ?> <span class="small fw-normal text-muted">guests</span></span>
							</div>
							<?php if ($bf[2]): ?>
								<table class="table table-sm mb-0">
									<thead><tr><th>Guest</th><th>Room</th><th class="text-end">Guests</th><th>Why</th></tr></thead>
									<tbody>
									<?php foreach ($bf[2] as $b): ?>
										<tr><td><?php echo e($b['full_name']); ?><div class="stat-note"><?php echo e($b['reference_no']); ?></div></td><td><?php echo e($b['room_name']); ?></td><td class="text-end"><?php echo (int) $b['num_guests']; ?></td><td class="stat-note"><?php echo e($b['reason']); ?></td></tr>
									<?php endforeach; ?>
									</tbody>
								</table>
							<?php else: ?>
								<p class="text-muted small mb-0">No breakfasts to prepare.</p>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php endif; ?>

	</main>

	<script src="vendor/bootstrap/bootstrap.bundle.min.js"></script>
</body>
</html>
