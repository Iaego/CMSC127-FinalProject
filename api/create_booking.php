<?php
require 'db.php';

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid request data.']);
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Find room_type_id from room code ('standard', 'deluxe', etc.)
    $stmt = $pdo->prepare("SELECT room_type_id, name FROM room_type WHERE code = ?");
    $stmt->execute([$data['roomId']]);
    $roomType = $stmt->fetch();
    if (!$roomType) {
        throw new Exception("Invalid room type.");
    }

    // 2. Insert guest
    $stmt = $pdo->prepare("INSERT INTO guest (full_name, email, mobile_number, created_at) VALUES (?, ?, ?, NOW())");
    $stmt->execute([$data['name'], $data['email'], $data['phone']]);
    $guestId = $pdo->lastInsertId();

    // 3. Generate unique reference number
    $refCode = "VH-" . strtoupper(substr(uniqid(), -4));

    // 4. Insert booking
    $stmt = $pdo->prepare("
        INSERT INTO booking (
            room_type_id, reference_no, check_in_date, guest_id, check_out_date,
            num_guests, num_rooms, status, room_subtotal, weekend_surcharge,
            addons_total, service_charge, total_amount, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed', ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $roomType['room_type_id'],
        $refCode,
        $data['checkIn'],
        $guestId,
        $data['checkOut'],
        $data['guests'],
        $data['rooms'],
        $data['roomTotal'],
        $data['weekendFee'],
        $data['addonsTotal'],
        $data['serviceCharge'],
        $data['grandTotal']
    ]);
    $bookingId = $pdo->lastInsertId();

    // 5. Insert selected add-ons into booking_addon
    if (!empty($data['addons'])) {
        $addonStmt = $pdo->prepare("SELECT addon_id, price FROM addon WHERE code = ?");
        $insertAddon = $pdo->prepare("
            INSERT INTO booking_addon (booking_id, addon_id, quantity, unit_price_at_booking, line_total)
            VALUES (?, ?, ?, ?, ?)
        ");

        foreach ($data['addons'] as $addonItem) {
            $addonStmt->execute([$addonItem['code']]);
            $addonRow = $addonStmt->fetch();
            if ($addonRow) {
                $insertAddon->execute([
                    $bookingId,
                    $addonRow['addon_id'],
                    $addonItem['qty'],
                    $addonRow['price'],
                    $addonItem['lineTotal']
                ]);
            }
        }
    }

    $pdo->commit();
    echo json_encode(['success' => true, 'ref' => $refCode]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

?>