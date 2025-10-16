<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// forgot_password.php — Saisie email/identifiant, vérifie l'utilisateur et redirige vers la page de changement de mot de passe avec un jeton

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$errors = [];
$info = [];

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect_to($url){ header("Location: $url"); exit; }

// CSRF
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$csrf = $_SESSION['csrf_token'];

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn && !$conn->connect_error) {
  $conn->set_charset('utf8mb4');
  // Table des tokens de réinitialisation
  $sql = "CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(user_id),
    INDEX(token)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
  if (!$conn->query($sql)) { $errors[] = "Impossible de préparer le système de réinitialisation."; }
} else {
  $errors[] = "Erreur de connexion à la base de données.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
  if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
    $errors[] = 'CSRF invalide';
  } else {
    $login = trim($_POST['login'] ?? '');
    if ($login === '') { $errors[] = "Veuillez entrer votre email ou identifiant."; }

    if (!$errors) {
      $stmt = $conn->prepare('SELECT id, email FROM users WHERE email = ? OR username = ? LIMIT 1');
      if (!$stmt) {
        $errors[] = "Erreur SQL (sélection utilisateur).";
      } else {
        $stmt->bind_param('ss', $login, $login);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$user) {
          $errors[] = "Utilisateur inconnu.";
        } else {
          // Nettoyer les anciens tokens de cet utilisateur
          $del = $conn->prepare('DELETE FROM password_resets WHERE user_id = ?');
          if ($del) { $uid = (int)$user['id']; $del->bind_param('i', $uid); $del->execute(); $del->close(); }

          // Créer un nouveau token
          $token = bin2hex(random_bytes(32)); // 64 caractères hex
          $expires = date('Y-m-d H:i:s', time() + 1800); // 30 minutes
          $ins = $conn->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)');
          if ($ins) {
            $ins->bind_param('iss', $uid, $token, $expires);
            $ok = $ins->execute();
            $ins->close();
            if ($ok) {
              // Dans un vrai site, on enverrait un email avec le lien; ici on redirige directement
              redirect_to('reset_password.php?token=' . urlencode($token));
            } else {
              $errors[] = "Impossible de générer le lien de réinitialisation.";
            }
          } else {
            $errors[] = "Erreur SQL (insertion du token).";
          }
        }
      }
    }
  }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Mot de passe oublié</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container{max-width:520px;margin:2rem auto;padding:0 1rem}
    .message{padding:.75rem 1rem;border-radius:6px;margin-bottom:1rem}
    .error{background:#fee2e2;color:#991b1b}
    form{display:grid;gap:.5rem}
    label{font-weight:600}
    input[type=text]{padding:.6rem .7rem;border:1px solid #d1d5db;border-radius:8px}
    button{padding:.6rem .8rem;border:none;border-radius:8px;background:#111827;color:#fff;cursor:pointer}
  </style>
</head>
<body>
  <header class="topbar"><h1>Mot de passe oublié</h1></header>
  <main class="main">
    <div class="container">
      <?php foreach($errors as $m): ?>
        <div class="message error" role="alert" aria-live="assertive"><?php echo e($m); ?></div>
      <?php endforeach; ?>

      <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
        <label for="login">Votre email ou identifiant</label>
        <input type="text" id="login" name="login" required placeholder="email ou identifiant">
        <button type="submit">Continuer</button>
      </form>

      <p style="margin-top:1rem"><a href="auth.php">← Retour à l'authentification</a></p>
    </div>
  </main>
</body>
</html>
