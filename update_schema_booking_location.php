<?php
require_once __DIR__ . '/config/db.php';

echo "<pre>";
echo "Updating Bookings Table...\n";

try {
    $conn->query("ALTER TABLE bookings ADD COLUMN registry_location VARCHAR(100) NULL AFTER client_email");
    echo "Added 'registry_location' column to 'bookings' table.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\nDone.</pre>";
?>
