<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

if (!db_has_column($conn, 'users', 'avatar_path')) {
    $conn->query("ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL");
    echo "Added avatar_path to users table.\n";
} else {
    echo "avatar_path already exists.\n";
}
?>
