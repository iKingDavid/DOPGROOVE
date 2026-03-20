<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json');

$date = $_GET['date'] ?? date('Y-m-d');

// Standard slots (Excluding 13:00 / 1PM for Lunch Break)
$all_slots = ['09:00', '10:00', '11:00', '12:00', '14:00', '15:00', '16:00'];

// Fetch booked slots for this date
$sql = "SELECT booking_time FROM bookings WHERE booking_date = ? AND status IN ('PENDING','CONFIRMED')";
$params = [$date];
$types = "s";

$location = $_GET['location'] ?? null;
if (!empty($location)) {
    $sql .= " AND registry_location = ?";
    $params[] = $location;
    $types .= "s";
}

$stmt = db_prepare($conn, $sql, $types, $params);
$res = $stmt->get_result();
$booked = [];
while ($row = $res->fetch_assoc()) {
    // Ensure format HH:MM
    $booked[] = substr($row['booking_time'], 0, 5);
}

$available = array_values(array_diff($all_slots, $booked));

echo json_encode([
    'date' => $date,
    'booked' => $booked,
    'available' => $available,
    'all_slots' => $all_slots,
    'is_weekend' => (date('N', strtotime($date)) >= 6)
]);
?>
