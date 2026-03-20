<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

// Add columns safely using db_try_query helper
$sql_commands = [
    // Ensure avatar_path exists (might be redundant if previous migration ran, but safe)
    "ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL",
    
    // New fields for public profile
    "ALTER TABLE users ADD COLUMN bio TEXT NULL",
    "ALTER TABLE users ADD COLUMN job_title VARCHAR(100) NULL",
    "ALTER TABLE users ADD COLUMN is_public_visible TINYINT(1) NOT NULL DEFAULT 0", 
    "ALTER TABLE users ADD COLUMN is_awarded TINYINT(1) NOT NULL DEFAULT 0", // For "Best Staff" or similar awards
    
    // Index for fast public queries
    "CREATE INDEX idx_users_public ON users(is_public_visible)",
    "CREATE INDEX idx_users_awarded ON users(is_awarded)"
];

foreach ($sql_commands as $sql) {
    db_try_query($conn, $sql);
}

echo "Schema updated successfully for About Us / Staff features.\n";
?>
