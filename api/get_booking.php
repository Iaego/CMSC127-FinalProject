<?php
require 'db.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

$ref = $_GET['ref'] ?? '';

$sql = "
    SELECT 
        b.reference_no AS ref,
        g.full_name AS name,
        g.email,
        g.mobile_number AS phone,
        rt.code AS roomId,
        rt.name AS roomName,
        b.num_rooms AS rooms,
        b.num_guests AS guests,
        b.check_in_date AS checkIn,
        b.check_out_date AS checkOut,
        b.total_amount AS total,
        b.status
    FROM booking b
    JOIN guest g ON b.guest_id = g.guest_id
    JOIN room_type rt ON b.room_type_id = rt.room_type_id
";

if ($ref !== '') {
    $stmt = $pdo->prepare($sql . " WHERE b.reference_no = ?");
    $stmt->execute([$ref]);
    $booking = $stmt->fetch();
    echo json_encode(['success' => (bool)$booking, 'booking' => $booking]);
} else {
    $stmt = $pdo->query($sql . " ORDER BY b.created_at DESC");
    echo json_encode(['success' => true, 'bookings' => $stmt->fetchAll()]);
}

?>