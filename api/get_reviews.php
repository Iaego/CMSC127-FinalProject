<?php
require 'db.php';

try {
    $sql = "
        SELECT 
            r.review_id,
            r.reviewer_name AS name,
            r.traveler_type AS type,
            COALESCE(rt.name, 'General Stay') AS room,
            r.rating,
            r.message AS text,
            r.created_at
        FROM review r
        LEFT JOIN room_type rt ON r.room_type_id = rt.room_type_id
        WHERE r.is_published = 1
        ORDER BY r.created_at DESC, r.review_id DESC
    ";

    $stmt = $pdo->query($sql);
    $reviews = $stmt->fetchAll();

    foreach ($reviews as &$rev) {
        $rev['rating'] = (int)$rev['rating'];
    }

    echo json_encode(['success' => true, 'reviews' => $reviews]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to load reviews.']);
}

?>