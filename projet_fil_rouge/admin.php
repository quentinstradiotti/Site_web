<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Admin-only products management
if (empty($_SESSION['user_id']) || empty($_SESSION['is_admin'])) {
  header('Location: auth.php?need_login=1');
  exit;
}

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$errors = [];
$info = [];

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// CSRF
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$csrf = $_SESSION['csrf_token'];

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if (!$conn || $conn->connect_error) {
  $errors[] = 'Erreur de connexion à la base de données';
} else {
  $conn->set_charset('utf8mb4');
  // Create products table
  $sql = "CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    price DECIMAL(10,2) NOT NULL DEFAULT 0,
    img VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
  if (!$conn->query($sql)) { $errors[] = 'Impossible de créer la table products'; }
}

// Handle actions: add, update, delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
  if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
    $errors[] = 'CSRF invalide';
  } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
      $title = trim($_POST['title'] ?? '');
      $price = (float)($_POST['price'] ?? 0);
      $img = trim($_POST['img'] ?? '');
      if ($title === '' || $price < 0) { $errors[] = 'Titre requis et prix >= 0'; }
      if (!$errors) {
        $stmt = $conn->prepare('INSERT INTO products (title, price, img) VALUES (?, ?, ?)');
        if ($stmt) {
          $stmt->bind_param('sds', $title, $price, $img);
          $stmt->execute(); $stmt->close();
          $info[] = 'Produit ajouté';
        } else { $errors[] = 'Erreur SQL (insert)'; }
      }
    } elseif ($action === 'update') {
      $id = (int)($_POST['id'] ?? 0);
      $title = trim($_POST['title'] ?? '');
      $price = (float)($_POST['price'] ?? 0);
      $img = trim($_POST['img'] ?? '');
      if ($id < 1 || $title === '' || $price < 0) { $errors[] = 'Champs invalides'; }
      if (!$errors) {
        $stmt = $conn->prepare('UPDATE products SET title=?, price=?, img=? WHERE id=?');
        if ($stmt) {
          $stmt->bind_param('sdsi', $title, $price, $img, $id);
          $stmt->execute(); $stmt->close();
          $info[] = 'Produit mis à jour';
        } else { $errors[] = 'Erreur SQL (update)'; }
      }
    } elseif ($action === 'delete') {
      $id = (int)($_POST['id'] ?? 0);
      if ($id < 1) { $errors[] = 'ID invalide'; }
      if (!$errors) {
        $stmt = $conn->prepare('DELETE FROM products WHERE id=?');
        if ($stmt) {
          $stmt->bind_param('i', $id);
          $stmt->execute(); $stmt->close();
          $info[] = 'Produit supprimé';
        } else { $errors[] = 'Erreur SQL (delete)'; }
      }
    }
  }
}

// Fetch list
$rows = [];
if (!$errors && $conn && !$conn->connect_error) {
  $res = $conn->query('SELECT id, title, price, img FROM products ORDER BY id DESC');
  if ($res) { while($r = $res->fetch_assoc()) { $rows[] = $r; } $res->free(); }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Admin — Produits</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container{max-width:960px;margin:2rem auto;padding:0 1rem}
    table{width:100%;border-collapse:collapse}
    th,td{padding:.6rem;border-bottom:1px solid #eee;text-align:left}
    th{background:#f8fafc}
    .message{padding:.6rem .8rem;border-radius:8px;margin-bottom:1rem}
    .error{background:#fee2e2;color:#991b1b}
    .info{background:#eff6ff;color:#1e3a8a}
    form.inline{display:flex;gap:.4rem;align-items:center}
    input[type=text],input[type=number]{padding:.4rem .5rem;border:1px solid #e5e7eb;border-radius:6px}
    .btn{padding:.45rem .6rem;border:1px solid #e5e7eb;border-radius:6px;background:#fff;cursor:pointer}
    .btn-danger{color:#ef4444;border-color:#fecaca}
    .grid{display:grid;grid-template-columns:1fr;gap:.8rem;margin-top:1rem}
  </style>
</head>
<body>
  <header class="topbar"><h1>Administration — Produits</h1></header>
  <main class="main">
    <div class="container">
      <?php foreach($errors as $m): ?><div class="message error"><?php echo e($m); ?></div><?php endforeach; ?>
      <?php foreach($info as $m): ?><div class="message info"><?php echo e($m); ?></div><?php endforeach; ?>

      <section class="card">
        <h2>Ajouter un produit</h2>
        <form method="POST" class="grid">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
          <input type="hidden" name="action" value="add">
          <div>
            <label>Titre</label>
            <input type="text" name="title" required>
          </div>
          <div>
            <label>Prix (€)</label>
            <input type="number" step="0.01" min="0" name="price" required>
          </div>
          <div>
            <label>URL de l'image</label>
            <input type="text" name="img" placeholder="https://...">
          </div>
          <div>
            <button type="submit" class="btn">Ajouter</button>
          </div>
        </form>
      </section>

      <section class="card" style="margin-top:1rem">
        <h2>Produits</h2>
        <table>
          <thead>
            <tr><th>#</th><th>Titre</th><th>Prix</th><th>Image</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php if (!$rows): ?>
              <tr><td colspan="5">Aucun produit</td></tr>
            <?php else: foreach($rows as $p): ?>
              <tr>
                <td><?php echo (int)$p['id']; ?></td>
                <td>
                  <form class="inline" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                    <input type="text" name="title" value="<?php echo e($p['title']); ?>">
                </td>
                <td>
                    <input type="number" step="0.01" min="0" name="price" value="<?php echo e($p['price']); ?>">
                </td>
                <td>
                    <input type="text" name="img" value="<?php echo e($p['img']); ?>" placeholder="https://..." style="width:100%">
                </td>
                <td>
                    <button type="submit" class="btn">Enregistrer</button>
                  </form>
                  <form class="inline" method="POST" onsubmit="return confirm('Supprimer ce produit ?')">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                    <button type="submit" class="btn btn-danger">Supprimer</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </section>

      <p style="margin-top:1rem"><a class="btn" href="website.html">��� Retour au site</a></p>
    </div>
  </main>
</body>
</html>
