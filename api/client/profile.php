<?php
/**
 * Client Profile API
 */

header('Content-Type: application/json');
require_once '../../config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check authentication
if (!isClientLoggedIn()) {
    echo json_encode(['success' => false, 'redirect' => BASE_URL . 'client/index.html']);
    exit();
}

$db = (new Database())->getConnection();
$client_id = $_SESSION['client_id'];
ensureProfilePhotosSchema($db);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Get client profile
    $stmt = $db->prepare("SELECT id, username, name, email, phone, address, created_at FROM clients WHERE id = ?");
    $stmt->execute([$client_id]);
    $client = $stmt->fetch();
    if ($client) {
        $client['profile_photo_url'] = getProfilePhotoUrl($db, 'client', (int)$client_id);
    }
    
    echo json_encode([
        'success' => true,
        'client' => $client
    ]);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['profile_photo'])) {
        echo json_encode(['success' => false, 'error' => 'Please choose an image file.']);
        exit();
    }

    $result = saveProfilePhoto($db, 'client', (int)$client_id, $_FILES['profile_photo']);
    if (!$result['success']) {
        echo json_encode(['success' => false, 'error' => $result['error'] ?? 'Upload failed.']);
        exit();
    }

    echo json_encode([
        'success' => true,
        'message' => 'Profile photo updated successfully.',
        'profile_photo_url' => $result['url'] ?? null
    ]);
} elseif ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    // Update client profile
    $data = json_decode(file_get_contents('php://input'), true);
    
    $name = $data['name'] ?? '';
    $email = $data['email'] ?? '';
    $phone = $data['phone'] ?? '';
    $address = $data['address'] ?? '';
    
    $stmt = $db->prepare("
        UPDATE clients 
        SET name = ?, email = ?, phone = ?, address = ? 
        WHERE id = ?
    ");
    
    try {
        $stmt->execute([$name, $email, $phone, $address, $client_id]);
        
        // Update session
        $_SESSION['client_name'] = $name;
        
        echo json_encode([
            'success' => true,
            'message' => 'Profile updated successfully'
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Failed to update profile']);
    }
}













