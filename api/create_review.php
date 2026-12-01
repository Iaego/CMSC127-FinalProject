<?php
require 'db.php';

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || empty($data['name']) || empty($data['text'])) {
    echo json_encode(['success' => false, 'message' => 'Please fill in all required review fields.']);
    exit;
}

$rating = (int)($data['rating'] ?? 5);
if ($rating < 1 || $rating > 5) {
    $rating = 5;
}

try {
    // Match room name (e.g. "Deluxe Mountain View") to room_type_id
    $roomStmt = $pdo->prepare("SELECT room_type_id FROM room_type WHERE name = ? OR code = ? LIMIT 1");
    $roomStmt->execute([$data['room'] ?? '', $data['room'] ?? '']);
    $roomRow = $roomStmt->fetch();
    $roomTypeId = $roomRow ? $roomRow['room_type_id'] : null;

    $stmt = $pdo->prepare("
        INSERT INTO review (reviewer_name, traveler_type, rating, message, created_at, is_published, room_type_id)
        VALUES (?, ?, ?, ?, NOW(), 1, ?)
    ");
    $stmt->execute([
        trim($data['name']),
        trim($data['type'] ?? 'Guest'),
        $rating,
        trim($data['text']),
        $roomTypeId
    ]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

?>