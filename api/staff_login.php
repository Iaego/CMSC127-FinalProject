<?php
session_start();
require 'db.php';

$data = json_decode(file_get_contents('php://input'), true);
$username = $data['username'] ?? '';
$password = $data['password'] ?? '';

$stmt = $pdo->prepare("SELECT staff_id, password_hash, full_name FROM staff WHERE username = ? AND is_active = 1");
$stmt->execute([$username]);
$staff = $stmt->fetch();

// Note: Use password_verify($password, $staff['password_hash']) once passwords are hashed with password_hash()
if ($staff && ($password === $staff['password_hash'] || password_verify($password, $staff['password_hash']))) {
    $_SESSION['staff_id'] = $staff['staff_id'];
    echo json_encode(['success' => true, 'full_name' => $staff['full_name']]);
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid username or password.']);
}

?>