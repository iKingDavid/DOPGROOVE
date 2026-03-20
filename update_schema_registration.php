<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$sql = [
    "ALTER TABLE pending_registrations ADD COLUMN registration_type VARCHAR(20) NOT NULL DEFAULT 'ORDINANCE'",
    "ALTER TABLE pending_registrations ADD COLUMN preferred_venue VARCHAR(50) NULL", 
    "ALTER TABLE pending_registrations ADD COLUMN marriage_date DATE NULL",
    "ALTER TABLE pending_registrations ADD COLUMN marriage_place VARCHAR(255) NULL",
    "ALTER TABLE pending_registrations ADD COLUMN witness1_address TEXT NULL",
    "ALTER TABLE pending_registrations ADD COLUMN witness1_id_path VARCHAR(255) NULL",
    "ALTER TABLE pending_registrations ADD COLUMN witness2_address TEXT NULL",
    "ALTER TABLE pending_registrations ADD COLUMN witness2_id_path VARCHAR(255) NULL"
];

foreach ($sql as $q) {
    db_try_query($conn, $q);
}

echo "Schema updated for registration forms.\n";
?>
