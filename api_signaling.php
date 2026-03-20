<?php
require_once __DIR__ . '/config/db.php';

// Allow CORS for mobile/ngrok access
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$action = $_GET['action'] ?? '';
$room_id = $_GET['room'] ?? '';

if (!$room_id) {
    echo json_encode(['error' => 'No room']);
    exit;
}

if ($action === 'send') {
    $input = json_decode(file_get_contents('php://input'), true);
    $sender = $input['sender'] ?? 'unknown';
    $type = $input['type'] ?? '';
    // $data is usually a JSON object, store as string
    $data = isset($input['data']) ? json_encode($input['data']) : '';

    if ($type && $data) {
        $stmt = $conn->prepare("INSERT INTO video_signals (room_id, sender, type, data, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssss", $room_id, $sender, $type, $data);
        $stmt->execute();
        echo json_encode(['ok' => true, 'id' => $stmt->insert_id]);
    } else {
        echo json_encode(['error' => 'Invalid data']);
    }

} elseif ($action === 'poll') {
    $last_id = (int)($_GET['last_id'] ?? 0);
    // Get signals sent by OTHERS (not self, if sender provided)
    // Actually, simple polling: client filters own messages
    $stmt = $conn->prepare("SELECT id, sender, type, data FROM video_signals WHERE room_id = ? AND id > ? ORDER BY id ASC LIMIT 50");
    $stmt->bind_param("si", $room_id, $last_id);
    $stmt->execute();
    $res = $stmt->get_result();
    $signals = [];
    while ($row = $res->fetch_assoc()) {
        // Decode data back to object/string
        $row['data'] = json_decode($row['data']);
        $signals[] = $row;
    }
    echo json_encode(['signals' => $signals]);
} elseif ($action === 'clear') {
    // Optional maintenance
    $stmt = $conn->prepare("DELETE FROM video_signals WHERE room_id = ?");
    $stmt->bind_param("s", $room_id);
    $stmt->execute();
    echo json_encode(['ok' => true]);
}
