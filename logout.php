<?php
	// Staff logout: forget the logged-in staff member.
	require 'auth.php';

	$_SESSION = [];
	session_destroy();

	header("Location: booking.php");
	exit;
?>
