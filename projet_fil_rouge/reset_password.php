<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// reset_password.php — Page pour définir un nouveau mot de passe après vérification du token

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$errors = [];
$info = [];

function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect_to($url){ header("Location: $url"); exit; }

$token = isset($_GET['token']) ? trim($_GET['token']) : '';
if ($token === '') {
  $errors[] = 'Lien invalide.';
}

// CSRF
if (empty($_SESSION['csrf_token'])) { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); }
$csrf = $_SESSION['csrf_token'];

$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn && !$conn->connect_error) {
  $conn->set_charset('utf8mb4');
} else {
  $errors[] = "Erreur de connexion à la base de données.";
}

$reset = null;
if (!$errors && $conn && !$conn->connect_error) {
  $stmt = $conn->prepare('SELECT pr.user_id, pr.expires_at, u.email, u.username FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.token = ? LIMIT 1');
  if ($stmt) {
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $res = $stmt->get_result();
    $reset = $res ? $res->fetch_assoc() : null;
    $stmt->close();
  }
  if (!$reset) {
    $errors[] = 'Lien de réinitialisation invalide.';
  } else {
    $expires = strtotime($reset['expires_at']);
    if ($expires < time()) {
      $errors[] = 'Lien expiré. Veuillez recommencer.';
    }
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
  if (!hash_equals($csrf, $_POST['csrf_token'] ?? '')) {
    $errors[] = 'CSRF invalide';
  } else {
    $pwd = $_POST['password'] ?? '';
    $pwd2 = $_POST['password_confirm'] ?? '';
    if (strlen($pwd) < 8) { $errors[] = 'Mot de passe: minimum 8 caractères.'; }
    if ($pwd !== $pwd2) { $errors[] = 'Les mots de passe ne correspondent pas.'; }

    if (!$errors) {
      $hash = password_hash($pwd, PASSWORD_DEFAULT);
      $uid = (int)$reset['user_id'];
      // Mettre à jour le mot de passe
      $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
      if ($stmt) {
        $stmt->bind_param('si', $hash, $uid);
        $ok = $stmt->execute();
        $stmt->close();
        if ($ok) {
          // Invalider le token
          $del = $conn->prepare('DELETE FROM password_resets WHERE token = ?');
          if ($del) { $del->bind_param('s', $token); $del->execute(); $del->close(); }

          // Option: déconnecter l'utilisateur
          $_SESSION = [];
          session_destroy();

          redirect_to('auth.php?password_reset=1');
        } else {
          $errors[] = 'Impossible de mettre à jour le mot de passe.';
        }
      } else {
        $errors[] = 'Erreur SQL (mise à jour).';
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
  <title>Définir un nouveau mot de passe</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container{max-width:520px;margin:2rem auto;padding:0 1rem}
    .message{padding:.75rem 1rem;border-radius:6px;margin-bottom:1rem}
    .error{background:#fee2e2;color:#991b1b}
    .info{background:#eff6ff;color:#1e3a8a}
    form{display:grid;gap:.5rem}
    label{font-weight:600}
    input[type=password]{padding:.6rem .7rem;border:1px solid #d1d5db;border-radius:8px}
    button{padding:.6rem .8rem;border:none;border-radius:8px;background:#111827;color:#fff;cursor:pointer}
    .password-field{position:relative}
    .password-field input[type=password], .password-field input[type=text]{padding-right:2.4rem}
    .toggle-password{position:absolute;top:50%;right:.6rem;transform:translateY(-50%);background:transparent;border:0;padding:0;cursor:pointer;width:24px;height:24px;color:#6b7280}
    .toggle-password:hover{color:#111827}
    .toggle-password:focus{outline:2px solid #111827;outline-offset:2px;border-radius:4px}
    .toggle-password svg{width:100%;height:100%;display:block}
  </style>
</head>
<body>
  <header class="topbar"><h1>Nouveau mot de passe</h1></header>
  <main class="main">
    <div class="container">
      <?php foreach($errors as $m): ?>
        <div class="message error" role="alert" aria-live="assertive"><?php echo e($m); ?></div>
      <?php endforeach; ?>

      <?php if (!$errors && $reset): ?>
        <div class="message info">Réinitialisation pour: <strong><?php echo e($reset['username'] ?: $reset['email']); ?></strong></div>
        <form method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
          <label for="password">Nouveau mot de passe</label>
          <input type="password" id="password" name="password" required minlength="8" placeholder="Au moins 8 caractères">
          <label for="password_confirm">Confirmer le mot de passe</label>
          <input type="password" id="password_confirm" name="password_confirm" required minlength="8" placeholder="Répétez le mot de passe">
          <button type="submit">Mettre à jour</button>
        </form>
      <?php endif; ?>

      <p style="margin-top:1rem"><a href="auth.php">← Retour à l'authentification</a></p>
    </div>
  </main>
  <script>
  document.addEventListener('DOMContentLoaded', function(){
    var pwInputs = document.querySelectorAll('input[type="password"]');
    if(!pwInputs.length) return;
    var ICON_SHOW = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>';
    var ICON_HIDE = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a10.05 10.05 0 013.34-4.568"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6.1 6.1A9.966 9.966 0 0112 5c4.477 0 8.268 2.943 9.542 7a9.956 9.956 0 01-4.042 5.092"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 00-3-3m0 0a3 3 0 013 3m-3-3l-6.9-6.9M3 3l18 18"/></svg>';
    pwInputs.forEach(function(inp){
      var wrapper = document.createElement('div');
      wrapper.className = 'password-field';
      var parent = inp.parentNode;
      parent.insertBefore(wrapper, inp);
      wrapper.appendChild(inp);
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'toggle-password';
      btn.setAttribute('aria-label','Afficher le mot de passe');
      btn.setAttribute('title','Afficher/masquer le mot de passe');
      btn.innerHTML = ICON_SHOW;
      btn.addEventListener('click', function(){
        var isText = inp.type === 'text';
        inp.type = isText ? 'password' : 'text';
        btn.innerHTML = isText ? ICON_SHOW : ICON_HIDE;
        btn.setAttribute('aria-label', isText ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
      });
      wrapper.appendChild(btn);
    });
  });
  </script>
</body>
</html>
