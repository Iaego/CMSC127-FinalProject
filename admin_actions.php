<?php
	// Handles every button on the staff dashboard (admin.php).
	// Each action checks the login, the role, and the form token, then sends the user back.
	require 'auth.php';
	$staff = require_staff();

	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		header("Location: admin.php");
		exit;
	}
	check_csrf();
	include('conn.php');

	$action = $_POST['action'] ?? '';
	$staffId = $staff['id'];

	function back($query, $anchor) {
		header("Location: admin.php?$query#$anchor");
		exit;
	}

	// check in / check out / cancel are handled by update_booking_status in process.php

	// ---------- record a payment ----------
	if ($action === 'record_payment') {
		if (!can('today') && !can('bookings')) back('error=not_allowed', 'bookings');

		$bookingId = (int) ($_POST['booking_id'] ?? 0);
		$amount = round((float) ($_POST['amount'] ?? 0), 2);
		$method = $_POST['method'] ?? '';
		if (!in_array($method, ['cash', 'gcash', 'card'], true)) back('error=bad_amount', 'bookings');

		// never accept more than what is still owed
		$stmt = mysqli_prepare($connection,
			"SELECT b.total_amount - COALESCE((SELECT SUM(amount) FROM payment WHERE booking_id = b.booking_id), 0) AS balance
			 FROM booking b WHERE b.booking_id = ? AND b.status <> 'cancelled'");
		mysqli_stmt_bind_param($stmt, "i", $bookingId);
		mysqli_stmt_execute($stmt);
		$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

		if (!$row || $amount <= 0 || $amount > round((float) $row['balance'], 2)) back('error=bad_amount', 'bookings');

		$stmt = mysqli_prepare($connection, "INSERT INTO payment (booking_id, amount, method, paid_at) VALUES (?, ?, ?, NOW())");
		mysqli_stmt_bind_param($stmt, "ids", $bookingId, $amount, $method);
		mysqli_stmt_execute($stmt);
		back('msg=payment', 'bookings');
	}

	// ---------- room status: report a problem / mark fixed ----------
	if ($action === 'room_status') {
		if (!can('rooms')) back('error=not_allowed', 'rooms');

		$roomId = (int) ($_POST['room_id'] ?? 0);
		$status = $_POST['status'] ?? '';
		if (!in_array($status, ['available', 'maintenance'], true)) back('error=failed', 'rooms');

		// occupied rooms are only freed by checking the guest out
		$stmt = mysqli_prepare($connection, "UPDATE room SET status = ? WHERE room_id = ? AND status <> 'occupied'");
		mysqli_stmt_bind_param($stmt, "si", $status, $roomId);
		mysqli_stmt_execute($stmt);
		back(mysqli_stmt_affected_rows($stmt) > 0 ? 'msg=room' : 'error=occupied', 'rooms');
	}

	// ---------- inquiry status ----------
	if ($action === 'inquiry_status') {
		if (!can('inquiries')) back('error=not_allowed', 'inquiries');

		$inquiryId = (int) ($_POST['inquiry_id'] ?? 0);
		$status = $_POST['status'] ?? '';
		if (!in_array($status, ['new', 'replied', 'closed'], true)) back('error=failed', 'inquiries');

		$stmt = mysqli_prepare($connection, "UPDATE inquiry SET status = ?, handled_by = ? WHERE inquiry_id = ?");
		mysqli_stmt_bind_param($stmt, "sii", $status, $staffId, $inquiryId);
		mysqli_stmt_execute($stmt);
		back('msg=inquiry', 'inquiries');
	}

	// ---------- publish / hide a review ----------
	if ($action === 'review_publish') {
		if (!can('guests')) back('error=not_allowed', 'guests');

		$reviewId = (int) ($_POST['review_id'] ?? 0);
		$publish = ($_POST['publish'] ?? '') === '1' ? 1 : 0;

		$stmt = mysqli_prepare($connection, "UPDATE review SET is_published = ? WHERE review_id = ?");
		mysqli_stmt_bind_param($stmt, "ii", $publish, $reviewId);
		mysqli_stmt_execute($stmt);
		back('msg=review', 'guests');
	}

	back('error=failed', 'today');
?>
