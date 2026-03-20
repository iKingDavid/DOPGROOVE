<?php
$conn = new mysqli('localhost', 'root', '', 'marriage_registry');
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$email = 'admin@tutorial.com';
$pass = password_hash('password123', PASSWORD_DEFAULT);
$name = 'Tutorial Admin';
$role = 'SUPER_ADMIN';

// Check if exists
$check = $conn->query("SELECT id FROM users WHERE email='$email'");
if ($check->num_rows > 0) {
    echo "Admin already exists.\n";
} else {
    $sql = "INSERT INTO users (name, email, password_hash, role, created_at) VALUES ('$name', '$email', '$pass', '$role', NOW())";
    if ($conn->query($sql) === TRUE) {
        echo "Admin created successfully.\n";
    } else {
        echo "Error: " . $conn->error . "\n";
    }
}
?>
