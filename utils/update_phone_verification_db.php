<?php
/**
 * Database Update Script for Phone Verification
 * Adds phone_verified, phone_verification_code, and phone_verification_code_expires columns
 */

require_once __DIR__ . '/../config/database.php';

$db = (new Database())->getConnection();

$errors = [];
$success = [];

try {
    // Check if phone_verified column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'phone_verified'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN phone_verified TINYINT(1) DEFAULT 0");
        $success[] = "Added 'phone_verified' column";
    } else {
        $success[] = "'phone_verified' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding phone_verified column: " . $e->getMessage();
}

try {
    // Check if phone_verification_code column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'phone_verification_code'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN phone_verification_code VARCHAR(10)");
        $success[] = "Added 'phone_verification_code' column";
    } else {
        $success[] = "'phone_verification_code' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding phone_verification_code column: " . $e->getMessage();
}

try {
    // Check if phone_verification_code_expires column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'phone_verification_code_expires'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN phone_verification_code_expires DATETIME");
        $success[] = "Added 'phone_verification_code_expires' column";
    } else {
        $success[] = "'phone_verification_code_expires' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding phone_verification_code_expires column: " . $e->getMessage();
}

try {
    // Create index on phone_verification_code
    $stmt = $db->query("SHOW INDEX FROM clients WHERE Key_name = 'idx_phone_verification_code'");
    if ($stmt->rowCount() == 0) {
        $db->exec("CREATE INDEX idx_phone_verification_code ON clients(phone_verification_code)");
        $success[] = "Created index on 'phone_verification_code'";
    } else {
        $success[] = "Index on 'phone_verification_code' already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error creating index: " . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Database - Phone Verification</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">Database Update - Phone Verification</h4>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($success)): ?>
                            <div class="alert alert-success">
                                <h5>Success:</h5>
                                <ul class="mb-0">
                                    <?php foreach ($success as $msg): ?>
                                        <li><?php echo htmlspecialchars($msg); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($errors)): ?>
                            <div class="alert alert-danger">
                                <h5>Errors:</h5>
                                <ul class="mb-0">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <a href="../client/register.html" class="btn btn-primary">Go to Registration</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>


