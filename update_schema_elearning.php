<?php
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/db.php';

echo "Updating schema for E-Learning...\n";

$sql = [];

$sql[] = "CREATE TABLE IF NOT EXISTS clients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  phone VARCHAR(40) NULL,
  password_hash VARCHAR(255) NULL,
  auth_provider VARCHAR(20) DEFAULT 'LOCAL',
  avatar_path VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

$sql[] = "CREATE TABLE IF NOT EXISTS elearning_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(200) NOT NULL,
  description TEXT NULL,
  type ENUM('VIDEO','DOCUMENT','AUDIO') NOT NULL DEFAULT 'VIDEO',
  file_path VARCHAR(255) NOT NULL,
  thumbnail_path VARCHAR(255) NULL,
  duration_minutes INT DEFAULT 0,
  is_premium BOOLEAN DEFAULT TRUE,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

$sql[] = "CREATE TABLE IF NOT EXISTS elearning_subscriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_id INT NOT NULL,
  plan_name VARCHAR(50) NOT NULL COMMENT 'e.g. 7_DAYS, 30_DAYS',
  amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_ref VARCHAR(120) NULL,
  start_time DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  end_time DATETIME NOT NULL,
  status ENUM('ACTIVE','EXPIRED') NOT NULL DEFAULT 'ACTIVE',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sub_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

// Add some sample materials if empty
$sql_seed = "INSERT IGNORE INTO elearning_materials (title, description, type, file_path, thumbnail_path, duration_minutes) VALUES 
('Marriage Foundation 101', 'Understanding the core principles of a happy marriage.', 'VIDEO', 'assets/videos/sample_intro.mp4', 'assets/img/course1.jpg', 45),
('Conflict Resolution', 'How to resolve disputes amicably.', 'DOCUMENT', 'assets/docs/conflict_res.pdf', NULL, 15),
('Financial Planning for Couples', 'Managing finances together.', 'VIDEO', 'assets/videos/money.mp4', 'assets/img/money.jpg', 60)";

foreach ($sql as $q) {
    if ($conn->query($q) === TRUE) {
        echo "Query executed successfully.\n";
    } else {
        echo "Error: " . $conn->error . "\n";
    }
}

if ($conn->query($sql_seed) === TRUE) {
    echo "Seeded sample materials.\n";
} else {
    echo "Error seeding: " . $conn->error . "\n";
}

echo "Done.";
