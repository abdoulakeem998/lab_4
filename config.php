<?php
session_start();

$host = 'localhost';
$user = 'ngoila.karimou';
$password = 'Joker99@';
$database = 'webtech_2025A_ngoila_karimou';

$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set timezone
date_default_timezone_set('UTC');
?>