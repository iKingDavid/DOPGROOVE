<?php
require_once __DIR__ . '/config/db.php';
$res = $conn->query("SELECT email FROM users WHERE role IN ('ADMIN','SUPER_ADMIN') LIMIT 1");
if ($row = $res->fetch_assoc()) {
    echo "Admin Email: " . $row['email'] . "\n";
} else {
    echo "No admin found.\n";
}
?>
