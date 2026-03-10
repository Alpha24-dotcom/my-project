<?php
/**
 * Setup Script for WRPlumb
 * Run this once to create the default admin user
 */

require_once __DIR__ . '/../config/database.php';

$db = (new Database())->getConnection();

// Check if admin user exists
$stmt = $db->query("SELECT id FROM users WHERE username = 'admin'");
if ($stmt->fetch()) {
    echo "Admin user already exists. Setup complete.\n";
    exit; 
}

// Create admin user
$password = 'admin123';
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

$stmt = $db->prepare("
    INSERT INTO users (username, password, full_name, email, status) 
    VALUES (?, ?, ?, ?, ?)
");

if ($stmt->execute(['admin', $hashed_password, 'Administrator', 'admin@weplumb.com', 'active'])) {
    echo "Setup complete! Default admin user created.\n";
    echo "Username: admin\n";
    echo "Password: admin123\n";
    echo "Please change the password after first login!\n";
} else {
    echo "Error creating admin user.\n";
}
?>

