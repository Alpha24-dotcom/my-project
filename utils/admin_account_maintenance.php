<?php
/**
 * Admin Account Maintenance Script
 * Creates or updates the default admin account for local setup.
 */

require_once __DIR__ . '/../config/database.php';

echo '<h2>Admin Account Maintenance</h2>';

try {
    $db = (new Database())->getConnection();
    if (!$db instanceof PDO) {
        throw new RuntimeException('Database connection is not available.');
    }

    $username = 'admin';
    $password = 'admin123';
    $fullName = 'Administrator';
    $email = 'admin@weplumb.com';
    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $db->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {
        $stmt = $db->prepare("
            UPDATE users
            SET password = ?, full_name = ?, email = ?, status = 'active', updated_at = NOW()
            WHERE username = ?
        ");
        $ok = $stmt->execute([$hashedPassword, $fullName, $email, $username]);
        echo $ok
            ? "<p style='color: green;'>OK: Admin account updated.</p>"
            : "<p style='color: red;'>ERROR: Failed to update admin account.</p>";
    } else {
        $stmt = $db->prepare("
            INSERT INTO users (username, password, full_name, email, status, created_at)
            VALUES (?, ?, ?, ?, 'active', NOW())
        ");
        $ok = $stmt->execute([$username, $hashedPassword, $fullName, $email]);
        echo $ok
            ? "<p style='color: green;'>OK: Admin account created.</p>"
            : "<p style='color: red;'>ERROR: Failed to create admin account.</p>";
    }

    $stmt = $db->prepare('SELECT password FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $verified = $user && password_verify($password, $user['password']);
    echo $verified
        ? "<p style='color: green;'>OK: Password verification passed.</p>"
        : "<p style='color: red;'>ERROR: Password verification failed.</p>";

    echo '<hr>';
    echo '<p><strong>Username:</strong> ' . htmlspecialchars($username) . '</p>';
    echo '<p><strong>Password:</strong> ' . htmlspecialchars($password) . '</p>';
    echo "<p><a href='../admin/login.html'>Go to Admin Login</a></p>";
} catch (Throwable $e) {
    echo "<p style='color: red;'>Database/Script error: " . htmlspecialchars($e->getMessage()) . '</p>';
}
?>
