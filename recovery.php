<?php
	// Standalone Database Recovery & Security page (Admin only).

	require 'auth.php';
	$staff = require_staff();
	include('conn.php');

	// Store the activity log and safety-backup pointer in the computer's temp folder
	$auditLogFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vicentenium_security_audit.log';
	$safetyMetaFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'vicentenium_last_safety.txt';

	// Helper that appends one line to our security log whenever someone runs a recovery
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

	// Only accounts with the 'admin' role may open this page.
	// If front desk, housekeeping, or kitchen staff try to visit recovery.php, block them and log it.
	if (($staff['role'] ?? '') !== 'admin') {
		write_audit_log($auditLogFile, $staff, 'ACCESS_RECOVERY_PORTAL', 'DENIED', 'Non-admin role attempted access');
		http_response_code(403);
		?>
		<!DOCTYPE html>
		<html lang="en">
		<head>
			<meta charset="UTF-8">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title>403 Forbidden | Vicentenium Hotel</title>
			<link rel="stylesheet" href="vendor/bootstrap/bootstrap.min.css">
			<link rel="stylesheet" href="css/style.css">
		</head>
		<body class="cream-bg d-flex align-items-center" style="min-height:100vh;">
			<div class="container" style="max-width:480px;">
				<div class="card info-card p-4 text-center">
					<h1 class="h4 text-danger mb-2">Access Restricted (403)</h1>
					<p class="small text-muted mb-3">Only <strong>Admin</strong> accounts can access Database Recovery &amp; Security controls. This attempt has been logged.</p>
					<a href="admin.php" class="btn btn-navy btn-sm">Return to Staff Dashboard</a>
				</div>
			</div>
		</body>
		</html>
		<?php
		exit;
	}

	// 1. HEALTH & SECURITY CHECKS 
	// Load all staff accounts so we can display them and check their password security.
	$staffRows = mysqli_fetch_all(
		mysqli_query($connection, "SELECT staff_id, username, password_hash, full_name, role, is_active FROM staff ORDER BY staff_id"),
		MYSQLI_ASSOC
	);

	// Make sure every staff password is properly encrypted (bcrypt) and at least one admin is active.
	$unhashedCount = 0;
	$activeAdmins = 0;
	foreach ($staffRows as $sr) {
		$info = password_get_info($sr['password_hash']);
		if (($info['algoName'] ?? 'unknown') !== 'bcrypt') {
			$unhashedCount++;
		}
		if ($sr['role'] === 'admin' && (int) $sr['is_active'] === 1) {
			$activeAdmins++;
		}
	}

	// Check if any booking somehow has a check-out date on or before its check-in date.
	$badDatesCount = (int) mysqli_fetch_row(
		mysqli_query($connection, "SELECT COUNT(*) FROM booking WHERE check_out_date <= check_in_date")
	)[0];

	// Check if any room is marked 'occupied' without a checked-in guest (or marked 'available' when a guest is checked in).
	$roomMismatchCount = (int) mysqli_fetch_row(
		mysqli_query($connection,
			"SELECT COUNT(*) FROM room r
			 WHERE (r.status = 'occupied' AND NOT EXISTS (
			          SELECT 1 FROM booking_room br JOIN booking b ON b.booking_id = br.booking_id
			           WHERE br.room_id = r.room_id AND b.status = 'checked-in'
			       ))
			    OR (r.status = 'available' AND EXISTS (
			          SELECT 1 FROM booking_room br JOIN booking b ON b.booking_id = br.booking_id
			           WHERE br.room_id = r.room_id AND b.status = 'checked-in'
			       ))")
	)[0];

	// Check if PHP hides the login session cookie from JavaScript (helps prevent cookie theft).
	$cookieHttpOnly = (bool) ini_get('session.cookie_httponly');

	// Put all 5 health & security checks into a clean list for the table on the page.
	$securityChecks = [
		[
			'label' => 'Password Encryption (Bcrypt)',
			'ok'    => $unhashedCount === 0,
			'note'  => $unhashedCount === 0 ? 'All ' . count($staffRows) . ' staff accounts use encrypted passwords.' : $unhashedCount . ' account(s) are missing proper password encryption.'
		],
		[
			'label' => 'Active Admin Coverage',
			'ok'    => $activeAdmins >= 1,
			'note'  => $activeAdmins . ' active admin account(s) configured.'
		],
		[
			'label' => 'Session Cookie Protection',
			'ok'    => $cookieHttpOnly,
			'note'  => $cookieHttpOnly ? 'Browser scripts are blocked from reading login cookies.' : 'Turn on session.cookie_httponly = 1 in php.ini to protect login cookies.'
		],
		[
			'label' => 'Booking Date Integrity',
			'ok'    => $badDatesCount === 0,
			'note'  => $badDatesCount === 0 ? 'All bookings have valid check-in and check-out dates.' : $badDatesCount . ' booking(s) have invalid date ranges.'
		],
		[
			'label' => 'Room Status Sync',
			'ok'    => $roomMismatchCount === 0,
			'note'  => $roomMismatchCount === 0 ? 'All room statuses match current checked-in guests.' : $roomMismatchCount . ' room(s) are out of sync with active check-ins.'
		],
	];

	// 2. CANCELLED BOOKINGS THAT CAN BE RECOVERED 
	// Fetch the 25 most recently cancelled bookings
	$cancelledBookings = mysqli_fetch_all(
		mysqli_query($connection,
			"SELECT b.booking_id, b.reference_no, b.check_in_date, b.check_out_date,
			        b.num_guests, b.num_rooms, b.total_amount, b.cancelled_at,
			        g.full_name, rt.name AS room_name
			 FROM booking b
			 JOIN guest g ON g.guest_id = b.guest_id
			 JOIN room_type rt ON rt.room_type_id = b.room_type_id
			 WHERE b.status = 'cancelled'
			 ORDER BY COALESCE(b.cancelled_at, b.created_at) DESC
			 LIMIT 25"),
		MYSQLI_ASSOC
	);

	// 3. CHECK FOR AN AUTOMATIC PRE-RESTORE SAFETY BACKUP 
	// Whenever an admin restores a database file, we automatically save a backup right before
	$lastSafetyPath = file_exists($safetyMetaFile) ? trim((string) @file_get_contents($safetyMetaFile)) : '';
	$hasSafetyBackup = ($lastSafetyPath !== '' && file_exists($lastSafetyPath));

	// 4. LOAD RECENT ACTIVITY LOG LINES 
	// Read the last 25 log entries and show the newest ones at the top.
	$auditLines = [];
	if (file_exists($auditLogFile)) {
		$allLines = file($auditLogFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
		$auditLines = array_reverse(array_slice($allLines, -25));
	}

	// Alert banners shown at the top after an action finishes in recovery_action.php.
	$messages = [
		'restored_sql'     => ['success', 'Database successfully restored from your SQL backup file. A safety copy of the previous data was saved automatically.'],
		'reverted_safety'  => ['warning', 'The uploaded SQL file had an error halfway through, so the system automatically restored the pre-restore safety backup.'],
		'booking_restored' => ['success', 'Cancelled booking restored back to confirmed.'],
		'rooms_reconciled' => ['success', 'Room statuses synced with active check-ins.'],
		'staff_created'    => ['success', 'New staff account created with an encrypted password.'],
		'password_updated' => ['success', 'Staff password updated and re-encrypted.'],
		'staff_toggled'    => ['success', 'Staff account active status updated.'],
	];
	$errors = [
		'invalid_file'     => 'Please choose a valid, non-empty .sql backup file from your computer.',
		'no_rooms'         => 'Cannot restore that booking—not enough rooms of that type are free for those dates.',
		'bad_booking'      => 'That booking is no longer cancelled.',
		'weak_password'    => 'Password must be at least 8 characters long.',
		'duplicate_user'   => 'That username already exists.',
		'self_disable'     => 'You cannot disable your own currently logged-in admin account.',
		'failed'           => 'Something went wrong and any partial changes were undone.',
	];
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Recovery &amp; Security | Vicentenium Hotel</title>
	<!-- Reuses the same Bootstrap and theme stylesheets as the rest of the site -->
	<link rel="stylesheet" href="vendor/bootstrap/bootstrap.min.css">
	<link rel="stylesheet" href="vendor/bootstrap-icons/bootstrap-icons.min.css">
	<link rel="stylesheet" href="css/style.css">
	<style>
		body { background: #faf7f0; }
		.admin-bar { background: #0f1e3d; position: sticky; top: 0; z-index: 1020; }
		.admin-bar .nav-link { color: rgba(255,255,255,.75); font-size: 14px; padding: 6px 10px; border-radius: 6px; }
		.admin-bar .nav-link:hover { color: #fff; background: rgba(255,255,255,.08); }
		.panel { background: #fff; border-radius: 10px; box-shadow: 0 4px 14px rgba(15,30,61,.08); padding: 20px; height: 100%; }
		.panel h3 { font-size: 1.05rem; margin-bottom: 12px; }
		.stat-note { font-size: 12px; color: #6b7280; }
		.table-sm td, .table-sm th { font-size: 13px; }
		.audit-box { background: #0f1e3d; color: #e5e7eb; font-family: monospace; font-size: 12px; border-radius: 8px; padding: 12px; max-height: 260px; overflow-y: auto; }
	</style>
</head>
<body>

	<!-- Top navigation bar matching admin.php -->
	<header class="admin-bar py-2">
		<div class="container-xl d-flex flex-wrap align-items-center gap-2">
			<a href="admin.php" class="text-decoration-none me-2">
				<span class="brand-title fw-bold">Vicentenium</span>
				<span class="gold-text small ms-1">Recovery &amp; Security</span>
			</a>
			<nav class="d-flex flex-wrap gap-1 flex-grow-1">
				<a class="nav-link" href="#backup-restore"><i class="bi bi-database-check me-1"></i>Backup &amp; Restore</a>
				<a class="nav-link" href="#record-recovery"><i class="bi bi-arrow-counterclockwise me-1"></i>Record Recovery</a>
				<a class="nav-link" href="#security-audit"><i class="bi bi-shield-check me-1"></i>Security Checks</a>
				<a class="nav-link" href="#staff-security"><i class="bi bi-person-lock me-1"></i>Staff Access</a>
				<a class="nav-link" href="#audit-log"><i class="bi bi-journal-code me-1"></i>Activity Log</a>
			</nav>
			<a href="admin.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Dashboard</a>
			<a href="logout.php" class="btn btn-outline-warning btn-sm"><i class="bi bi-box-arrow-right me-1"></i>Log out</a>
		</div>
	</header>

	<main class="container-xl py-4">
		<div class="mb-3">
			<span class="gold-text text-uppercase small fw-semibold">Admin Controls</span>
			<h1 class="h3 mb-0">Database Recovery &amp; Security Center</h1>
			<div class="small text-muted">Logged in as <?php echo e($staff['name']); ?> (Admin) · Backups save directly to your computer</div>
		</div>

		<!-- Success or error banner after submitting any form on this page -->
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

		<!-- ================= 1. DOWNLOAD BACKUP & RESTORE FROM FILE ================= -->
		<section id="backup-restore" class="mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-database-check gold-text me-2"></i>1. Backup &amp; Restore Database</h2>
			<div class="row g-3">
				<!-- Left card: downloads a fresh .sql copy of hotel_db to the user's computer -->
				<div class="col-lg-5">
					<div class="panel d-flex flex-column justify-content-between">
						<div>
							<h3><i class="bi bi-download me-1"></i>Download Full SQL Backup</h3>
							<p class="small text-muted">Saves a complete copy of every table and record in <code>hotel_db</code> as a <code>.sql</code> file straight to your computer's Downloads folder.</p>
						</div>
						<div class="d-flex flex-wrap gap-2">
							<form method="POST" action="recovery_action.php">
								<?php echo csrf_field(); ?>
								<input type="hidden" name="action" value="download_backup">
								<button class="btn btn-navy"><i class="bi bi-file-earmark-arrow-down me-1"></i>Download .SQL Backup</button>
							</form>
							<?php if ($hasSafetyBackup): ?>
								<!-- Appears after a restore so you can download the pre-restore snapshot if needed -->
								<form method="POST" action="recovery_action.php">
									<?php echo csrf_field(); ?>
									<input type="hidden" name="action" value="download_safety">
									<button class="btn btn-outline-secondary" title="Download the backup taken right before the last restore">
										<i class="bi bi-shield-exclamation me-1"></i>Last Safety Copy
									</button>
								</form>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<!-- Right card: uploads a .sql file from the user's computer to restore the database -->
				<div class="col-lg-7">
					<div class="panel">
						<h3><i class="bi bi-upload me-1"></i>Restore from Saved .SQL File</h3>
						<p class="small text-muted mb-3">
							Pick a <code>.sql</code> backup file from your computer to restore the database. Because MySQL saves table changes immediately, the system automatically takes a safety backup first and puts the old data back if the uploaded file fails halfway through.
						</p>
						<form method="POST" action="recovery_action.php" enctype="multipart/form-data" class="row g-2 align-items-end" onsubmit="return confirm('Restore hotel_db from this SQL file? Current live data will be backed up first.')">
							<?php echo csrf_field(); ?>
							<input type="hidden" name="action" value="restore_upload">
							<div class="col-sm-8">
								<label for="sqlFile" class="form-label small fw-semibold mb-1">Choose .sql Backup File</label>
								<input type="file" id="sqlFile" name="sql_file" accept=".sql" class="form-control" required>
							</div>
							<div class="col-sm-4 d-grid">
								<button class="btn btn-danger"><i class="bi bi-arrow-repeat me-1"></i>Restore Database</button>
							</div>
						</form>
					</div>
				</div>
			</div>
		</section>

		<!-- 2. RECOVER CANCELLED BOOKINGS & SYNC ROOMS -->
		<section id="record-recovery" class="mb-5">
			<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
				<div>
					<h2 class="h4 mb-0"><i class="bi bi-arrow-counterclockwise gold-text me-2"></i>2. Record Recovery</h2>
					<div class="stat-note">Safely checks room availability inside a database transaction before restoring a cancelled booking.</div>
				</div>
				<!-- Fixes any room stuck as 'occupied' or 'available' if a check-in/out ever got out of sync -->
				<form method="POST" action="recovery_action.php" onsubmit="return confirm('Sync physical room statuses with active check-ins?')">
					<?php echo csrf_field(); ?>
					<input type="hidden" name="action" value="reconcile_rooms">
					<button class="btn btn-outline-navy btn-sm">
						<i class="bi bi-tools me-1"></i>Sync Room Statuses (<?php echo $roomMismatchCount; ?> mismatch)
					</button>
				</form>
			</div>

			<div class="panel">
				<h3>Cancelled Bookings</h3>
				<?php if (!$cancelledBookings): ?>
					<p class="text-muted small mb-0">No cancelled bookings found.</p>
				<?php else: ?>
					<div class="table-responsive">
						<table class="table table-sm align-middle mb-0">
							<thead>
								<tr>
									<th>Ref</th>
									<th>Guest</th>
									<th>Room Type</th>
									<th>Stay Dates</th>
									<th>Cancelled At</th>
									<th class="text-end">Total</th>
									<th class="text-end">Action</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($cancelledBookings as $cb): ?>
									<tr>
										<td class="fw-semibold"><?php echo e($cb['reference_no']); ?></td>
										<td><?php echo e($cb['full_name']); ?> <span class="stat-note">(<?php echo (int) $cb['num_guests']; ?> pax)</span></td>
										<td><?php echo e($cb['room_name']); ?> × <?php echo (int) $cb['num_rooms']; ?></td>
										<td><?php echo date('M j, Y', strtotime($cb['check_in_date'])); ?> – <?php echo date('M j, Y', strtotime($cb['check_out_date'])); ?></td>
										<td class="stat-note"><?php echo $cb['cancelled_at'] ? date('M j, Y g:i A', strtotime($cb['cancelled_at'])) : '—'; ?></td>
										<td class="text-end">₱<?php echo number_format((float) $cb['total_amount'], 2); ?></td>
										<td class="text-end">
											<form method="POST" action="recovery_action.php" class="d-inline" onsubmit="return confirm('Restore booking <?php echo e($cb['reference_no']); ?> back to confirmed?')">
												<?php echo csrf_field(); ?>
												<input type="hidden" name="action" value="restore_booking">
												<input type="hidden" name="booking_id" value="<?php echo (int) $cb['booking_id']; ?>">
												<button class="btn btn-sm btn-outline-success"><i class="bi bi-arrow-counterclockwise me-1"></i>Restore Booking</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</section>

		<!-- 3. SECURITY & DATABASE HEALTH TABLE -->
		<section id="security-audit" class="mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-shield-check gold-text me-2"></i>3. Security &amp; Database Health Checks</h2>
			<div class="panel">
				<div class="table-responsive">
					<table class="table table-sm align-middle mb-0">
						<thead>
							<tr>
								<th>Check</th>
								<th>Status</th>
								<th>Details</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ($securityChecks as $chk): ?>
								<tr>
									<td class="fw-semibold"><?php echo e($chk['label']); ?></td>
									<td>
										<?php if ($chk['ok']): ?>
											<span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>Pass</span>
										<?php else: ?>
											<span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle me-1"></i>Attention</span>
										<?php endif; ?>
									</td>
									<td class="small text-muted"><?php echo e($chk['note']); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</section>

		<!-- 4. MANAGE STAFF ACCOUNTS & PASSWORDS -->
		<section id="staff-security" class="mb-5">
			<h2 class="h4 mb-3"><i class="bi bi-person-lock gold-text me-2"></i>4. Staff Accounts &amp; Passwords</h2>
			<div class="row g-3">
				<!-- Left card: create a new staff login with an encrypted password -->
				<div class="col-lg-4">
					<div class="panel">
						<h3>Add Staff Account</h3>
						<form method="POST" action="recovery_action.php" class="vstack gap-2">
							<?php echo csrf_field(); ?>
							<input type="hidden" name="action" value="create_staff">
							<div>
								<label class="form-label small fw-semibold mb-1">Full Name</label>
								<input type="text" name="full_name" class="form-control form-control-sm" required>
							</div>
							<div>
								<label class="form-label small fw-semibold mb-1">Username</label>
								<input type="text" name="username" class="form-control form-control-sm" required>
							</div>
							<div>
								<label class="form-label small fw-semibold mb-1">Role</label>
								<select name="role" class="form-select form-select-sm" required>
									<option value="front_desk">Front Desk</option>
									<option value="manager">Manager</option>
									<option value="housekeeping">Housekeeping</option>
									<option value="kitchen">Kitchen</option>
									<option value="admin">Admin</option>
								</select>
							</div>
							<div>
								<label class="form-label small fw-semibold mb-1">Initial Password (min 8 chars)</label>
								<input type="password" name="password" minlength="8" class="form-control form-control-sm" required>
							</div>
							<button class="btn btn-navy btn-sm mt-1">Create Account</button>
						</form>
					</div>
				</div>

				<!-- Right card: change passwords or lock/unlock existing staff accounts -->
				<div class="col-lg-8">
					<div class="panel">
						<h3>Existing Staff Accounts</h3>
						<div class="table-responsive">
							<table class="table table-sm align-middle mb-0">
								<thead>
									<tr>
										<th>Username</th>
										<th>Name</th>
										<th>Role</th>
										<th>Status</th>
										<th class="text-end">Password &amp; Access Controls</th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ($staffRows as $sr): ?>
										<tr>
											<td class="fw-semibold"><?php echo e($sr['username']); ?></td>
											<td><?php echo e($sr['full_name']); ?></td>
											<td><span class="badge text-bg-light border"><?php echo e($sr['role']); ?></span></td>
											<td>
												<?php if ((int) $sr['is_active'] === 1): ?>
													<span class="badge text-bg-success">Active</span>
												<?php else: ?>
													<span class="badge text-bg-secondary">Disabled</span>
												<?php endif; ?>
											</td>
											<td class="text-end">
												<div class="d-inline-flex flex-wrap gap-1 justify-content-end">
													<form method="POST" action="recovery_action.php" class="d-inline-flex gap-1">
														<?php echo csrf_field(); ?>
														<input type="hidden" name="action" value="reset_password">
														<input type="hidden" name="staff_id" value="<?php echo (int) $sr['staff_id']; ?>">
														<input type="password" name="new_password" minlength="8" placeholder="New password" class="form-control form-control-sm" style="width:125px" required>
														<button class="btn btn-sm btn-outline-navy">Update</button>
													</form>
													<?php if ((int) $sr['staff_id'] !== (int) $staff['id']): ?>
														<form method="POST" action="recovery_action.php" class="d-inline">
															<?php echo csrf_field(); ?>
															<input type="hidden" name="action" value="toggle_staff">
															<input type="hidden" name="staff_id" value="<?php echo (int) $sr['staff_id']; ?>">
															<input type="hidden" name="is_active" value="<?php echo (int) $sr['is_active'] === 1 ? 0 : 1; ?>">
															<button class="btn btn-sm <?php echo (int) $sr['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success'; ?>">
																<?php echo (int) $sr['is_active'] === 1 ? 'Disable' : 'Enable'; ?>
															</button>
														</form>
													<?php endif; ?>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				</div>
			</div>
		</section>

		<!-- 5. SECURITY & RECOVERY ACTIVITY LOG-->
		<section id="audit-log" class="mb-4">
			<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
				<div>
					<h2 class="h4 mb-0"><i class="bi bi-journal-code gold-text me-2"></i>5. Security &amp; Recovery Activity Log</h2>
					<div class="stat-note">Records every backup download, database restore, booking recovery, password change, and blocked access attempt.</div>
				</div>
				<form method="POST" action="recovery_action.php">
					<?php echo csrf_field(); ?>
					<input type="hidden" name="action" value="download_audit_log">
					<button class="btn btn-outline-navy btn-sm"><i class="bi bi-download me-1"></i>Download Activity Log</button>
				</form>
			</div>
			<div class="audit-box">
				<?php if (!$auditLines): ?>
					<div class="text-white-50">No activity recorded yet.</div>
				<?php else: ?>
					<?php foreach ($auditLines as $line): ?>
						<div><?php echo e($line); ?></div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>
		</section>
	</main>

	<script src="vendor/bootstrap/bootstrap.bundle.min.js"></script>
</body>
</html>
