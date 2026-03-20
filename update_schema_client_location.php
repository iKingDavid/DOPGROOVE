<?php
require_once __DIR__ . '/config/db.php';

echo "<pre>";
echo "Updating Clients Table...\n";

try {
    $conn->query("ALTER TABLE clients ADD COLUMN registry_location VARCHAR(100) NULL AFTER phone");
    echo "Added 'registry_location' column to 'clients' table.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\nDone.</pre>";
?>
