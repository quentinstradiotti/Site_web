<?php
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

echo json_encode([
  'loggedIn' => !empty($_SESSION['user_id']),
  'username' => $_SESSION['username'] ?? null,
  'email' => $_SESSION['email'] ?? null,
  'is_admin' => !empty($_SESSION['is_admin']) ? (int)$_SESSION['is_admin'] : 0,
]);
