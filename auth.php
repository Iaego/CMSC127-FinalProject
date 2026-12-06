<?php
	// Shared login helpers for the staff pages (admin.php, admin_actions.php).
	// A logged-in staff member is kept in $_SESSION['staff'] = [id, name, username, role].

	if (session_status() === PHP_SESSION_NONE) {
		session_start();
	}

	// which dashboard sections each staff role may see / use
	$ROLE_ACCESS = [
		'admin'        => ['today', 'bookings', 'money', 'occupancy', 'guests', 'rooms', 'kitchen', 'inquiries'],
		'manager'      => ['today', 'bookings', 'money', 'occupancy', 'guests', 'rooms', 'kitchen', 'inquiries'],
		'front_desk'   => ['today', 'bookings', 'rooms', 'inquiries'],
		'housekeeping' => ['rooms'],
		'kitchen'      => ['kitchen'],
	];

	function current_staff() {
		return $_SESSION['staff'] ?? null;
	}

	// stop the page unless someone is logged in
	function require_staff() {
		if (!current_staff()) {
			header("Location: booking.php?login=required#staff-login");
			exit;
		}
		return current_staff();
	}

	// true if the logged-in role may see/use a section
	function can($section) {
		global $ROLE_ACCESS;
		$staff = current_staff();
		return $staff && in_array($section, $ROLE_ACCESS[$staff['role']] ?? [], true);
	}

	// one random token per session, sent with every dashboard form,
	// so another website cannot submit forms to admin_actions.php on our behalf
	function csrf_token() {
		if (empty($_SESSION['csrf'])) {
			$_SESSION['csrf'] = bin2hex(random_bytes(16));
		}
		return $_SESSION['csrf'];
	}

	function csrf_field() {
		return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
	}

	function check_csrf() {
		if (!isset($_POST['csrf']) || !hash_equals(csrf_token(), $_POST['csrf'])) {
			http_response_code(403);
			exit("Invalid form token. Go back, refresh the page and try again.");
		}
	}

	// escape text for HTML
	function e($value) {
		return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
	}
?>
