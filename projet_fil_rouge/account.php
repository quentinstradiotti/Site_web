<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// account.php — Espace Compte (affiche stats) + endpoint d'enregistrement de commande (POST JSON)

if (empty($_SESSION['user_id'])) {
  header('Location: auth.php?need_login=1');
  exit;
}

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$errors = [];

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function json_response($data, $code=200){ header('Content-Type: application/json'); http_response_code($code); echo json_encode($data); exit; }

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if (!$conn || $conn->connect_error) {
  if ($_SERVER['REQUEST_METHOD'] === 'POST') json_response(['success'=>false,'error'=>'DB indisponible'], 500);
  $errors[] = 'Erreur de connexion à la base de données.';
} else {
  $conn->set_charset('utf8mb4');

  // Créer les tables si besoin
  $sql1 = "CREATE TABLE IF NOT EXISTS orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    total DECIMAL(10,2) NOT NULL DEFAULT 0,
    item_count INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(user_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
  $sql2 = "CREATE TABLE IF NOT EXISTS order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id VARCHAR(64) DEFAULT NULL,
    title VARCHAR(255) DEFAULT NULL,
    price DECIMAL(10,2) NOT NULL DEFAULT 0,
    qty INT NOT NULL DEFAULT 1,
    INDEX(order_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
  $conn->query($sql1);
  $conn->query($sql2);
}

$userId = (int)($_SESSION['user_id'] ?? 0);
$username = $_SESSION['username'] ?? '';
$email = $_SESSION['email'] ?? '';

// Endpoint: enregistrement d'une commande (appelé depuis le site JS)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!$conn || $conn->connect_error) json_response(['success'=>false,'error'=>'DB indisponible'], 500);

  $raw = file_get_contents('php://input');
  $data = json_decode($raw, true);
  if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
    json_response(['success'=>false,'error'=>'Payload invalide'], 400);
  }

  // Calcul serveur
  $items = $data['items'];
  $total = 0.0; $item_count = 0;
  $cleanItems = [];
  foreach ($items as $it) {
    $title = isset($it['title']) ? trim((string)$it['title']) : '';
    $pid = isset($it['id']) ? trim((string)$it['id']) : null;
    $qty = isset($it['qty']) ? (int)$it['qty'] : 0;
    $price = isset($it['price']) ? (float)$it['price'] : 0.0;
    if ($qty < 1 || $price < 0) continue;
    $total += $price * $qty; $item_count += $qty;
    $cleanItems[] = [ 'id'=>$pid, 'title'=>$title, 'qty'=>$qty, 'price'=>$price ];
  }

  if ($item_count === 0) {
    json_response(['success'=>false,'error'=>'Aucun article'], 400);
  }

  // Insérer commande
  $stmt = $conn->prepare('INSERT INTO orders (user_id, total, item_count) VALUES (?, ?, ?)');
  if (!$stmt) json_response(['success'=>false,'error'=>'Erreur SQL (commande)'], 500);
  $stmt->bind_param('idi', $userId, $total, $item_count);
  $ok = $stmt->execute();
  $orderId = $stmt->insert_id;
  $stmt->close();
  if (!$ok) json_response(['success'=>false,'error'=>'Insertion commande échouée'], 500);

  // Insérer lignes
  $stmt = $conn->prepare('INSERT INTO order_items (order_id, product_id, title, price, qty) VALUES (?, ?, ?, ?, ?)');
  if ($stmt) {
    foreach ($cleanItems as $ci) {
      $pid = $ci['id']; $title = $ci['title']; $price = $ci['price']; $qty = $ci['qty'];
      $stmt->bind_param('issdi', $orderId, $pid, $title, $price, $qty);
      $stmt->execute();
    }
    $stmt->close();
  }

  json_response(['success'=>true,'orderId'=>$orderId,'total'=>$total,'itemCount'=>$item_count]);
}

// GET: afficher le tableau de bord du compte
$order_count = 0; $total_spent = 0.0; $items_count = 0;
if ($conn && !$conn->connect_error) {
  $q = $conn->prepare('SELECT COUNT(*) AS c, COALESCE(SUM(total),0) AS t, COALESCE(SUM(item_count),0) AS n FROM orders WHERE user_id = ?');
  if ($q) {
    $q->bind_param('i', $userId);
    $q->execute();
    $res = $q->get_result();
    if ($res) {
      $row = $res->fetch_assoc();
      $order_count = (int)($row['c'] ?? 0);
      $total_spent = (float)($row['t'] ?? 0);
      $items_count = (int)($row['n'] ?? 0);
    }
    $q->close();
  }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Mon compte</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container{max-width:720px;margin:2rem auto;padding:0 1rem}
    .card{background:#fff;border-radius:12px;padding:16px;box-shadow:0 1px 4px rgba(15,23,42,.08)}
    .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-top:12px}
    .stat{background:#f8fafc;border:1px solid #eef2f7;border-radius:10px;padding:14px}
    .stat .label{color:#6b7280;font-size:13px}
    .stat .value{font-size:20px;font-weight:700;margin-top:6px}
    .actions{display:flex;gap:8px;margin-top:14px}
    .btn{padding:.6rem .8rem;border-radius:8px;border:1px solid #e5e7eb;background:#fff;cursor:pointer;text-decoration:none;color:#111827}
    .btn-primary{background:#111827;color:#fff;border-color:#111827}
  </style>
</head>
<body>
  <header class="topbar">
    <h1>Mon compte</h1>
  </header>
  <main class="main">
    <div class="container">
      <?php if ($errors): ?>
        <div class="card" style="border:1px solid #fecaca;background:#fee2e2;color:#991b1b">
          <strong>Erreur:</strong>
          <ul>
            <?php foreach($errors as $err): ?><li><?php echo e($err); ?></li><?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <div class="card">
        <h2 style="margin-top:0">Bienvenue, <?php echo e($username ?: $email); ?></h2>
        <div class="grid">
          <div class="stat">
            <div class="label">Nombre d'achats</div>
            <div class="value"><?php echo (int)$order_count; ?></div>
          </div>
          <div class="stat">
            <div class="label">Nombre d'articles achetés</div>
            <div class="value"><?php echo (int)$items_count; ?></div>
          </div>
          <div class="stat">
            <div class="label">Total dépensé</div>
            <div class="value">€<?php echo number_format($total_spent, 2, ',', ' '); ?></div>
          </div>
        </div>

        <div class="actions">
          <a class="btn" href="website.html">← Retour à la boutique</a>
          <a class="btn" href="delete_account.php" style="color:#ef4444;border-color:#fecaca">Supprimer mon compte</a>
          <a class="btn btn-primary" href="logout.php">Se déconnecter</a>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
