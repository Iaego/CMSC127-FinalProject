<?php
require 'db.php';

try {
    // Fetch all room types and count how many physical rooms belong to each type
    $sql = "
        SELECT 
            rt.code AS id,
            rt.name,
            rt.base_rate AS price,
            rt.max_capacity AS capacity,
            rt.size_sqm AS size,
            rt.bed_config AS bed,
            rt.photo_path AS photo,
            rt.description,
            COUNT(r.room_id) AS totalRooms
        FROM room_type rt
        LEFT JOIN room r ON rt.room_type_id = r.room_type_id
        GROUP BY rt.room_type_id
        ORDER BY rt.base_rate ASC
    ";

    $stmt = $pdo->query($sql);
    $rooms = $stmt->fetchAll();

    // Ensure numbers are returned as numbers (not strings)
    foreach ($rooms as &$room) {
        $room['price'] = (float)$room['price'];
        $room['capacity'] = (int)$room['capacity'];
        $room['size'] = (int)$room['size'];
        $room['totalRooms'] = (int)$room['totalRooms'];
    }

    echo json_encode(['success' => true, 'rooms' => $rooms]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load rooms.']);
}

?>