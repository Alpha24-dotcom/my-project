<?php

header('Content-Type: application/json');
require_once '../../config/config.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

session_destroy();

echo json_encode(['success' => true]);













