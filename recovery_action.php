<?php
	// Backend POST handler for recovery.php.
	require 'auth.php';
	$staff = require_staff();
	include('conn.php');

	$auditLogFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vicentenium_security_audit.log';
	$safetyMetaFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vicentenium_last_safety.txt';

	function write_audit_log($logFile, $staff, $action, $status, $detail = '') {
		$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
		$user = ($staff['username'] ?? 'unknown') . ' (' . ($staff['role'] ?? 'none') . ')';
		$line = sprintf(
			"[%s] [%s] user=%s ip=%s action=%s %s\n",
			date('Y-m-d H:i:s'),
			strtoupper($status),
			$user,
			$ip,
			$action,
			$detail
		);
		@file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
	}

	if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
		header("Location: recovery.php");
		exit;
	}

	check_csrf();

	if (($staff['role'] ?? '') !== 'admin') {
		write_audit_log($auditLogFile, $staff, 'POST_' . ($_POST['action'] ?? 'UNKNOWN'), 'DENIED', 'Non-admin role blocked');
		http_response_code(403);
		exit('Admin role required.');
	}

	$action = $_POST['action'] ?? '';
	$staffId = (int) $staff['id'];

	function back_to_recovery($query, $anchor = '') {
		$hash = $anchor !== '' ? '#' . $anchor : '';
		header("Location: recovery.php?$query$hash");
		exit;
	}

	// Build a complete, comment-free SQL dump of hotel_db using mysqli
	function build_sql_dump($connection) {
		$sql  = "SET FOREIGN_KEY_CHECKS = 0;\n";
		$sql .= "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n";

		$tablesRes = mysqli_query($connection, "SHOW TABLES");
		while ($tRow = mysqli_fetch_row($tablesRes)) {
			$table = $tRow[0];
			$createRes = mysqli_query($connection, "SHOW CREATE TABLE `$table`");
			$createRow = mysqli_fetch_row($createRes);

			$sql .= "DROP TABLE IF EXISTS `$table`;\n";
			$sql .= $createRow[1] . ";\n\n";

			$dataRes = mysqli_query($connection, "SELECT * FROM `$table`");
			while ($dataRow = mysqli_fetch_assoc($dataRes)) {
				$cols = array_map(fn($c) => "`$c`", array_keys($dataRow));
				$vals = array_map(function ($v) use ($connection) {
					if ($v === null) {
						return 'NULL';
					}
					return "'" . mysqli_real_escape_string($connection, (string) $v) . "'";
				}, array_values($dataRow));

				$sql .= "INSERT INTO `$table` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
			}
			$sql .= "\n";
		}

		$sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
		return $sql;
	}

	// Execute a multi-statement SQL script safely using mysqli_multi_query
	function execute_sql_script($connection, $rawSql) {
		$wrappedSql = "SET FOREIGN_KEY_CHECKS = 0;\n" . $rawSql . "\nSET FOREIGN_KEY_CHECKS = 1;\n";
		mysqli_multi_query($connection, $wrappedSql);
		do {
			if ($res = mysqli_store_result($connection)) {
				mysqli_free_result($res);
			}
		} while (mysqli_more_results($connection) && mysqli_next_result($connection));
	}

	// DOWNLOAD SQL BACKUP DIRECTLY TO LOCAL COMPUTER 
	if ($action === 'download_backup') {
		$filename = 'hotel_db_' . date('Y-m-d_H-i-s') . '.sql';
		$dump = build_sql_dump($connection);

		write_audit_log($auditLogFile, $staff, 'DOWNLOAD_BACKUP', 'SUCCESS', "file=$filename bytes=" . strlen($dump));

		header('Content-Type: application/sql; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Content-Length: ' . strlen($dump));
		header('Cache-Control: no-store, no-cache, must-revalidate');
		echo $dump;
		exit;
	}

	// DOWNLOAD LAST PRE-RESTORE SAFETY SNAPSHOT
	if ($action === 'download_safety') {
		$lastSafetyPath = file_exists($safetyMetaFile) ? trim((string) @file_get_contents($safetyMetaFile)) : '';
		if ($lastSafetyPath === '' || !file_exists($lastSafetyPath)) {
			back_to_recovery('error=invalid_file', 'backup-restore');
		}

		$filename = basename($lastSafetyPath);
		$content = file_get_contents($lastSafetyPath);
		write_audit_log($auditLogFile, $staff, 'DOWNLOAD_SAFETY_COPY', 'SUCCESS', "file=$filename");

		header('Content-Type: application/sql; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Content-Length: ' . strlen($content));
		echo $content;
		exit;
	}

	// RESTORE DATABASE FROM UPLOADED LOCAL .SQL FILE ----------
	if ($action === 'restore_upload') {
		if (!isset($_FILES['sql_file']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
			back_to_recovery('error=invalid_file', 'backup-restore');
		}

		$origName = $_FILES['sql_file']['name'] ?? '';
		$tmpUpload = $_FILES['sql_file']['tmp_name'] ?? '';
		$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

		if ($ext !== 'sql' || !is_uploaded_file($tmpUpload) || filesize($tmpUpload) === 0) {
			back_to_recovery('error=invalid_file', 'backup-restore');
		}

		$uploadedSql = file_get_contents($tmpUpload);
		if (stripos($uploadedSql, 'CREATE TABLE') === false && stripos($uploadedSql, 'INSERT INTO') === false) {
			write_audit_log($auditLogFile, $staff, 'RESTORE_UPLOAD', 'REJECTED', "file=$origName reason=no_sql_ddl_or_dml");
			back_to_recovery('error=invalid_file', 'backup-restore');
		}

		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

		// Create pre-restore safety snapshot outside web root before touching live tables
		$safetyPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vicentenium_pre_restore_' . date('Y-m-d_H-i-s') . '.sql';
		file_put_contents($safetyPath, build_sql_dump($connection));
		file_put_contents($safetyMetaFile, $safetyPath);

		try {
			execute_sql_script($connection, $uploadedSql);
			write_audit_log($auditLogFile, $staff, 'RESTORE_UPLOAD', 'SUCCESS', "source_file=$origName");
			back_to_recovery('msg=restored_sql', 'backup-restore');
		} catch (Throwable $e) {
			// DDL statements commit immediately in MySQL, so replay the pre-restore safety copy
			try {
				if (file_exists($safetyPath)) {
					execute_sql_script($connection, file_get_contents($safetyPath));
				}
			} catch (Throwable $fallbackEx) {
				write_audit_log($auditLogFile, $staff, 'RESTORE_FALLBACK', 'CRITICAL', $fallbackEx->getMessage());
			}
			write_audit_log($auditLogFile, $staff, 'RESTORE_UPLOAD', 'REVERTED', "source_file=$origName err=" . $e->getMessage());
			back_to_recovery('error=reverted_safety', 'backup-restore');
		}
	}

	// RESTORE CANCELLED BOOKING (ACID TRANSACTION) ----------
	if ($action === 'restore_booking') {
		$bookingId = (int) ($_POST['booking_id'] ?? 0);
		if ($bookingId <= 0) {
			back_to_recovery('error=bad_booking', 'record-recovery');
		}

		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		mysqli_begin_transaction($connection);

		try {
			$stmt = mysqli_prepare($connection,
				"SELECT booking_id, reference_no, status, room_type_id, check_in_date, check_out_date, num_rooms
				 FROM booking WHERE booking_id = ? FOR UPDATE");
			mysqli_stmt_bind_param($stmt, "i", $bookingId);
			mysqli_stmt_execute($stmt);
			$b = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

			if (!$b || $b['status'] !== 'cancelled') {
				mysqli_rollback($connection);
				back_to_recovery('error=bad_booking', 'record-recovery');
			}

			// Check available inventory for those dates before restoring
			$stmtAvail = mysqli_prepare($connection,
				"SELECT
					(SELECT COUNT(*) FROM room WHERE room_type_id = ? AND status <> 'maintenance') -
					COALESCE((SELECT SUM(num_rooms) FROM booking
					          WHERE room_type_id = ? AND status IN ('confirmed', 'checked-in')
					            AND check_in_date < ? AND check_out_date > ?), 0) AS free_rooms");
			mysqli_stmt_bind_param($stmtAvail, "iiss", $b['room_type_id'], $b['room_type_id'], $b['check_out_date'], $b['check_in_date']);
			mysqli_stmt_execute($stmtAvail);
			$avail = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtAvail));

			if ((int) ($avail['free_rooms'] ?? 0) < (int) $b['num_rooms']) {
				mysqli_rollback($connection);
				write_audit_log($auditLogFile, $staff, 'RESTORE_BOOKING', 'BLOCKED', "ref={$b['reference_no']} reason=insufficient_rooms");
				back_to_recovery('error=no_rooms', 'record-recovery');
			}

			$stmtUpd = mysqli_prepare($connection,
				"UPDATE booking SET status = 'confirmed', cancelled_at = NULL, handled_by = ? WHERE booking_id = ?");
			mysqli_stmt_bind_param($stmtUpd, "ii", $staffId, $bookingId);
			mysqli_stmt_execute($stmtUpd);

			mysqli_commit($connection);
			write_audit_log($auditLogFile, $staff, 'RESTORE_BOOKING', 'SUCCESS', "ref={$b['reference_no']}");
			back_to_recovery('msg=booking_restored', 'record-recovery');
		} catch (Throwable $e) {
			mysqli_rollback($connection);
			write_audit_log($auditLogFile, $staff, 'RESTORE_BOOKING', 'FAILED', $e->getMessage());
			back_to_recovery('error=failed', 'record-recovery');
		}
	}

	// RECONCILE PHYSICAL ROOM STATUSES
	if ($action === 'reconcile_rooms') {
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		mysqli_begin_transaction($connection);

		try {
			mysqli_query($connection,
				"UPDATE room r SET r.status = 'occupied'
				 WHERE r.status = 'available'
				   AND EXISTS (
				       SELECT 1 FROM booking_room br JOIN booking b ON b.booking_id = br.booking_id
				        WHERE br.room_id = r.room_id AND b.status = 'checked-in'
				   )");
			$fixedOccupied = mysqli_affected_rows($connection);

			mysqli_query($connection,
				"UPDATE room r SET r.status = 'available'
				 WHERE r.status = 'occupied'
				   AND NOT EXISTS (
				       SELECT 1 FROM booking_room br JOIN booking b ON b.booking_id = br.booking_id
				        WHERE br.room_id = r.room_id AND b.status = 'checked-in'
				   )");
			$fixedAvailable = mysqli_affected_rows($connection);

			mysqli_commit($connection);
			write_audit_log($auditLogFile, $staff, 'RECONCILE_ROOMS', 'SUCCESS', "occupied=$fixedOccupied available=$fixedAvailable");
			back_to_recovery('msg=rooms_reconciled', 'record-recovery');
		} catch (Throwable $e) {
			mysqli_rollback($connection);
			back_to_recovery('error=failed', 'record-recovery');
		}
	}

	// CREATE STAFF ACCOUNT WITH BCRYPT (Kita ko lang to sa net check niyo kung trip niyo ilagay)
	if ($action === 'create_staff') {
		$fullName = trim($_POST['full_name'] ?? '');
		$username = trim($_POST['username'] ?? '');
		$role = $_POST['role'] ?? '';
		$password = $_POST['password'] ?? '';

		$validRoles = ['admin', 'manager', 'front_desk', 'housekeeping', 'kitchen'];
		if ($fullName === '' || $username === '' || !in_array($role, $validRoles, true)) {
			back_to_recovery('error=failed', 'staff-security');
		}
		if (strlen($password) < 8) {
			back_to_recovery('error=weak_password', 'staff-security');
		}

		$stmtDup = mysqli_prepare($connection, "SELECT staff_id FROM staff WHERE username = ? LIMIT 1");
		mysqli_stmt_bind_param($stmtDup, "s", $username);
		mysqli_stmt_execute($stmtDup);
		if (mysqli_fetch_assoc(mysqli_stmt_get_result($stmtDup))) {
			back_to_recovery('error=duplicate_user', 'staff-security');
		}

		$hash = password_hash($password, PASSWORD_BCRYPT);
		$isActive = 1;
		$stmtIns = mysqli_prepare($connection,
			"INSERT INTO staff (username, password_hash, full_name, role, is_active) VALUES (?, ?, ?, ?, ?)");
		mysqli_stmt_bind_param($stmtIns, "ssssi", $username, $hash, $fullName, $role, $isActive);
		mysqli_stmt_execute($stmtIns);

		write_audit_log($auditLogFile, $staff, 'CREATE_STAFF', 'SUCCESS', "created_user=$username role=$role");
		back_to_recovery('msg=staff_created', 'staff-security');
	}

	// ROTATE STAFF PASSWORD (BCRYPT) (Also this one)
	if ($action === 'reset_password') {
		$targetId = (int) ($_POST['staff_id'] ?? 0);
		$newPass = $_POST['new_password'] ?? '';

		if ($targetId <= 0 || strlen($newPass) < 8) {
			back_to_recovery('error=weak_password', 'staff-security');
		}

		$hash = password_hash($newPass, PASSWORD_BCRYPT);
		$stmt = mysqli_prepare($connection, "UPDATE staff SET password_hash = ? WHERE staff_id = ?");
		mysqli_stmt_bind_param($stmt, "si", $hash, $targetId);
		mysqli_stmt_execute($stmt);

		write_audit_log($auditLogFile, $staff, 'ROTATE_PASSWORD', 'SUCCESS', "target_staff_id=$targetId");
		back_to_recovery('msg=password_updated', 'staff-security');
	}

	// ---------- 8. ENABLE / DISABLE STAFF ACCOUNT ----------
	if ($action === 'toggle_staff') {
		$targetId = (int) ($_POST['staff_id'] ?? 0);
		$newState = ($_POST['is_active'] ?? '') === '1' ? 1 : 0;

		if ($targetId === $staffId) {
			back_to_recovery('error=self_disable', 'staff-security');
		}

		$stmt = mysqli_prepare($connection, "UPDATE staff SET is_active = ? WHERE staff_id = ?");
		mysqli_stmt_bind_param($stmt, "ii", $newState, $targetId);
		mysqli_stmt_execute($stmt);

		write_audit_log($auditLogFile, $staff, 'TOGGLE_STAFF', 'SUCCESS', "target_staff_id=$targetId is_active=$newState");
		back_to_recovery('msg=staff_toggled', 'staff-security');
	}

	// DOWNLOAD FULL AUDIT LOG TO LOCAL COMPUTER 
	if ($action === 'download_audit_log') {
		$content = file_exists($auditLogFile) ? file_get_contents($auditLogFile) : "No audit entries recorded yet.\n";
		$filename = 'vicentenium_audit_' . date('Y-m-d_H-i-s') . '.log';

		header('Content-Type: text/plain; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		header('Content-Length: ' . strlen($content));
		echo $content;
		exit;
	}

	back_to_recovery('error=failed');
