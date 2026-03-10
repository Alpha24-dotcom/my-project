<?php
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script_name = $_SERVER['SCRIPT_NAME'] ?? '';
$base_path = dirname($script_name);

$base_path = str_replace('\\', '/', $base_path);
$base_path = rtrim($base_path, '/');

$base_url = $protocol . '://' . $host . $base_path . '/';


header('Location: ' . $base_url . 'home.html');
exit();
