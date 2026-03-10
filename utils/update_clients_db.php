<?php
/**
 * Database Update Script for Clients Table
 * Adds username, password, and email verification fields
 */

require_once __DIR__ . '/../config/database.php';

$db = (new Database())->getConnection();

$errors = [];
$success = [];

try {
    // Check if username column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'username'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN username VARCHAR(50) UNIQUE");
        $success[] = "Added 'username' column";
    } else {
        $success[] = "'username' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding username column: " . $e->getMessage();
}

try {
    // Check if password column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'password'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN password VARCHAR(255)");
        $success[] = "Added 'password' column";
    } else {
        $success[] = "'password' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding password column: " . $e->getMessage();
}

try {
    // Check if email_verified column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'email_verified'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN email_verified TINYINT(1) DEFAULT 0");
        $success[] = "Added 'email_verified' column";
    } else {
        $success[] = "'email_verified' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding email_verified column: " . $e->getMessage();
}

try {
    // Check if verification_token column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'verification_token'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN verification_token VARCHAR(100)");
        $success[] = "Added 'verification_token' column";
    } else {
        $success[] = "'verification_token' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding verification_token column: " . $e->getMessage();
}

try {
    // Check if verification_token_expires column exists
    $stmt = $db->query("SHOW COLUMNS FROM clients LIKE 'verification_token_expires'");
    if ($stmt->rowCount() == 0) {
        $db->exec("ALTER TABLE clients ADD COLUMN verification_token_expires DATETIME");
        $success[] = "Added 'verification_token_expires' column";
    } else {
        $success[] = "'verification_token_expires' column already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error adding verification_token_expires column: " . $e->getMessage();
}

// Add indexes (check if they exist first)
try {
    $stmt = $db->query("SHOW INDEX FROM clients WHERE Key_name = 'idx_username'");
    if ($stmt->rowCount() == 0) {
        $db->exec("CREATE INDEX idx_username ON clients(username)");
        $success[] = "Created index on username";
    } else {
        $success[] = "Index on username already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error creating username index: " . $e->getMessage();
}

try {
    $stmt = $db->query("SHOW INDEX FROM clients WHERE Key_name = 'idx_verification_token'");
    if ($stmt->rowCount() == 0) {
        $db->exec("CREATE INDEX idx_verification_token ON clients(verification_token)");
        $success[] = "Created index on verification_token";
    } else {
        $success[] = "Index on verification_token already exists";
    }
} catch (PDOException $e) {
    $errors[] = "Error creating verification_token index: " . $e->getMessage();
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Database - WRPlumb</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
<div class="container mt-5">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h3 class="mb-0"><i class="fas fa-database"></i> Database Update</h3>
                </div>
                <div class="card-body">
                    <?php if (!empty($success)): ?>
                        <div class="alert alert-success">
                            <h5><i class="fas fa-check-circle"></i> Success:</h5>
                            <ul class="mb-0">
                                <?php foreach ($success as $msg): ?>
                                    <li><?php echo htmlspecialchars($msg); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger">
                            <h5><i class="fas fa-exclamation-circle"></i> Errors:</h5>
                            <ul class="mb-0">
                                <?php foreach ($errors as $msg): ?>
                                    <li><?php echo htmlspecialchars($msg); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (empty($errors)): ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> Database update completed successfully! 
                            You can now use the client registration system.
                        </div>
                        <a href="../client/register.html" class="btn btn-primary">
                            <i class="fas fa-arrow-right"></i> Go to Registration
                        </a>
                    <?php endif; ?>
                    
                    <hr>
                    <a href="../home.html" class="btn btn-secondary">
                        <i class="fas fa-home"></i> Back to Homepage
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
