<?php
$conn = new mysqli('localhost', 'root', '', 'marriage_registry');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$res = $conn->query("SELECT email FROM users WHERE role IN ('ADMIN','SUPER_ADMIN') LIMIT 1");
if ($res && $row = $res->fetch_assoc()) {
    echo "Admin Email: " . $row['email'] . "\n";
} else {
    echo "No admin found.\n";
}
?>
