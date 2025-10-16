<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// delete_account.php — Page de suppression de compte sécurisée

// Vérifier que l'utilisateur est connecté
if (empty($_SESSION['user_id'])) {
    header('Location: auth.php?need_login=1');
    exit;
}

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$errors = [];
$info = [];

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Connexion base
$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn && !$conn->connect_error) {
    $conn->set_charset('utf8mb4');
} else {
    $errors[] = "Erreur de connexion à la base de données.";
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect_to($url) { header("Location: $url"); exit; }

$userId = (int)($_SESSION['user_id'] ?? 0);
$username = $_SESSION['username'] ?? '';
$email = $_SESSION['email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_token = $_POST['csrf_token'] ?? '';
    $password = $_POST['password'] ?? '';

    if (!hash_equals($csrf_token, $posted_token)) {
        $errors[] = "Jeton CSRF invalide — veuillez réessayer.";
    }
    if ($password === '') {
        $errors[] = "Mot de passe requis pour confirmer la suppression.";
    }

    if (!$errors && $conn && !$conn->connect_error) {
        // Récupérer le hash du mot de passe pour vérifier l'identité
        $stmt = $conn->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            $errors[] = "Erreur SQL (lecture utilisateur).";
        } else {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            $user = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if (!$user) {
                $errors[] = "Utilisateur introuvable.";
            } elseif (!password_verify($password, $user['password_hash'])) {
                $errors[] = "Mot de passe incorrect.";
            }
        }
    }

    if (!$errors && $conn && !$conn->connect_error) {
        // Supprimer l'utilisateur
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            $errors[] = "Erreur SQL (suppression).";
        } else {
            $stmt->bind_param('i', $userId);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok) {
                // Détruire la session et rediriger
                session_unset();
                session_destroy();
                redirect_to('website.html?account_deleted=1');
            } else {
                $errors[] = "Suppression impossible.";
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
  <title>Supprimer mon compte</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container { max-width: 560px; margin: 2rem auto; padding: 0 1rem; }
    .danger { color: #b91c1c; }
    .card { background: #fff; border-radius: 10px; padding: 16px; box-shadow: 0 1px 4px rgba(15,23,42,.06); }
    label { display:block; font-weight:600; margin-top: .5rem; }
    input[type="password"] { width:100%; padding:.6rem .7rem; border:1px solid #d1d5db; border-radius:8px; }
    .actions { display:flex; gap:.5rem; margin-top:1rem; }
    .btn { padding:.6rem .8rem; border:none; border-radius:8px; cursor:pointer; }
    .btn-danger { background:#ef4444; color:#fff; }
    .btn-ghost { background:#fff; border:1px solid #e5e7eb; }
    .message { padding:.75rem 1rem; border-radius:6px; margin-bottom:1rem; }
    .message.error { background:#fee2e2; color:#991b1b; }
  </style>
</head>
<body>
  <header class="topbar">
    <h1>Supprimer mon compte</h1>
  </header>

  <main class="main">
    <div class="container">
      <?php if ($errors): ?>
        <div class="message error" role="alert" aria-live="assertive">
          <ul style="margin:0; padding-left:1rem;">
            <?php foreach ($errors as $err): ?>
              <li><?php echo e($err); ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <div class="card">
        <p>Vous êtes connecté en tant que <strong><?php echo e($username ?: $email); ?></strong>.</p>
        <p class="danger"><strong>Attention:</strong> cette action est définitive. Toutes les données de votre compte seront supprimées et ne pourront pas être récupérées.</p>

        <form method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">

          <label for="password">Confirmez votre mot de passe</label>
          <input type="password" id="password" name="password" required placeholder="Votre mot de passe actuel" autocomplete="current-password">

          <div class="actions">
            <button type="submit" class="btn btn-danger">Supprimer mon compte définitivement</button>
            <a class="btn btn-ghost" href="website.html">Annuler</a>
          </div>
        </form>
      </div>
    </div>
  </main>
</body>
</html>
