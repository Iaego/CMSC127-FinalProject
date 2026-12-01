<?php
require 'db.php';

$data = json_decode(file_get_contents('php://input'), true);
$ref = $data['ref'] ?? '';
$status = $data['status'] ?? '';

$allowed = ['confirmed', 'checked-in', 'completed', 'cancelled'];
if (!$ref || !in_array($status, $allowed)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
    exit;
}

$cancelledAt = ($status === 'cancelled') ? date('Y-m-d H:i:s') : null;
$stmt = $pdo->prepare("UPDATE booking SET status = ?, cancelled_at = COALESCE(?, cancelled_at) WHERE reference_no = ?");
$stmt->execute([$status, $cancelledAt, $ref]);

echo json_encode(['success' => true]);

?>