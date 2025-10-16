<?php
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if (!$conn || $conn->connect_error) {
  http_response_code(500);
  echo json_encode(['error' => 'db_unavailable']);
  exit;
}
$conn->set_charset('utf8mb4');

// S'assurer que la table existe (lecture seule publique)
$conn->query("CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  price DECIMAL(10,2) NOT NULL DEFAULT 0,
  img VARCHAR(500) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$rows = [];
if ($res = $conn->query('SELECT id, title, price, img FROM products ORDER BY id DESC')) {
  while ($r = $res->fetch_assoc()) {
    $rows[] = [
      'id' => (int)$r['id'],
      'title' => (string)$r['title'],
      'price' => (float)$r['price'],
      'img' => $r['img'] !== null ? (string)$r['img'] : null,
    ];
  }
  $res->free();
}
$conn->close();

echo json_encode($rows);
