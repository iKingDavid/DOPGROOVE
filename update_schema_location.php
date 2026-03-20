<?php
require_once __DIR__ . '/config/db.php';

echo "<pre>";
echo "Updating Database Schema for Registry Locations...\n";

// Add validation to pending_registrations
try {
    $conn->query("ALTER TABLE pending_registrations ADD COLUMN registry_location VARCHAR(100) NULL AFTER registration_type");
    echo "Added 'registry_location' to pending_registrations.\n";
} catch (Exception $e) {
    echo "pending_registrations: " . $e->getMessage() . "\n";
}

// Add validation to marriages
try {
    $conn->query("ALTER TABLE marriages ADD COLUMN registry_location VARCHAR(100) NULL AFTER record_type");
    echo "Added 'registry_location' to marriages.\n";
} catch (Exception $e) {
    echo "marriages: " . $e->getMessage() . "\n";
}

echo "\nDone.</pre>";
?>
