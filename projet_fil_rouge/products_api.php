<?php
session_start();
header('Content-Type: application/json');

// Only admins can access the product list API
if (empty($_SESSION['user_id']) || empty($_SESSION['is_admin'])) {
  http_response_code(403);
  echo json_encode(['error'=>'forbidden']);
  exit;
}

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if (!$conn || $conn->connect_error) {
  http_response_code(500);
  echo json_encode(['error'=>'db']);
  exit;
}
$conn->set_charset('utf8mb4');

// Ensure table exists
$conn->query("CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  img VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$res = $conn->query('SELECT id, title, price, img FROM products ORDER BY id DESC');
$rows = [];
if ($res) {
  while($r = $res->fetch_assoc()) $rows[] = $r;
  $res->free();
}

$conn->close();

echo json_encode($rows);
