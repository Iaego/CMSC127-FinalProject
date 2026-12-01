<?php
require 'db.php';

$data = json_decode(file_get_contents('php://input'), true);
if (!$data || empty($data['name']) || empty($data['email']) || empty($data['message'])) {
    echo json_encode(['success' => false, 'message' => 'Please fill in your name, email, and message.']);
    exit;
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO inquiry (sender_name, email, topic, message, status, created_at, handled_by)
        VALUES (?, ?, ?, ?, 'new', NOW(), NULL)
    ");
    $stmt->execute([
        trim($data['name']),
        trim($data['email']),
        trim($data['topic'] ?? 'General Inquiry'),
        trim($data['message'])
    ]);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

?>