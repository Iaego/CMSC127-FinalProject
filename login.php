<?php
	// Staff login: checks the username and password against the staff table.
	require 'auth.php';

	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		header("Location: booking.php#staff-login");
		exit;
	}

	include('conn.php');

	$username = trim($_POST['staffUsername'] ?? '');
	$password = $_POST['staffPassword'] ?? '';

	$stmt = mysqli_prepare($connection,
		"SELECT staff_id, username, password_hash, full_name, role
		 FROM staff WHERE username = ? AND is_active = 1");
	mysqli_stmt_bind_param($stmt, "s", $username);
	mysqli_stmt_execute($stmt);
	$staff = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

	// password_verify compares against the bcrypt hash; the real password is never stored
	if (!$staff || !password_verify($password, $staff['password_hash'])) {
		header("Location: booking.php?login_error=1#staff-login");
		exit;
	}

	// new session id after login, so an old (possibly stolen) id stops working
	session_regenerate_id(true);
	$_SESSION['staff'] = [
		'id'       => (int) $staff['staff_id'],
		'name'     => $staff['full_name'],
		'username' => $staff['username'],
		'role'     => $staff['role'],
	];

	header("Location: admin.php");
	exit;
?>
