<?php
require_once __DIR__ . '/config/db.php';
echo "Connected to: " . DB_NAME . "\n";
echo "Tables:\n";
$res = $conn->query("SHOW TABLES");
while ($row = $res->fetch_row()) {
    echo "- " . $row[0] . "\n";
    $tres = $conn->query("DESCRIBE " . $row[0]);
    while ($trow = $tres->fetch_assoc()) {
        // echo "  " . $trow['Field'] . " (" . $trow['Type'] . ")\n";
    }
}
?>
