<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// IMPORTANT — Assurez-vous d'avoir une table `users` dans votre base MySQL :
//
// CREATE TABLE IF NOT EXISTS users (
//   id INT AUTO_INCREMENT PRIMARY KEY,
//   username VARCHAR(50) NOT NULL UNIQUE,
//   email VARCHAR(254) NOT NULL UNIQUE,
//   password_hash VARCHAR(255) NOT NULL,
//   created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
// ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$errors = [];
$info = [];
$active_view = isset($_GET['view']) && $_GET['view'] === 'register' ? 'register' : 'login';

// Messages GET (ex: besoin de login)
if (isset($_GET['need_login'])) {
    $info[] = "Veuillez vous connecter pour continuer.";
}
if (isset($_GET['registered'])) {
    $info[] = "Inscription réussie, vous pouvez maintenant vous connecter.";
}
if (isset($_GET['logged_out'])) {
    $info[] = "Vous avez été déconnecté.";
}

// CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// DB
$conn = @new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn && !$conn->connect_error) {
    $conn->set_charset('utf8mb4');
 
    // Création automatique de la table users si elle n'existe pas
  $createSql = "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

  if (!$conn->query($createSql)) {
      $errors[] = "Impossible de créer la table 'users'.";
  }
    // Création automatique de la table users si elle n'existe pas (avec is_admin)
    $createSql = "CREATE TABLE IF NOT EXISTS users (
      id INT AUTO_INCREMENT PRIMARY KEY,
      username VARCHAR(50) NOT NULL UNIQUE,
      email VARCHAR(254) NOT NULL UNIQUE,
      password_hash VARCHAR(255) NOT NULL,
      is_admin TINYINT(1) NOT NULL DEFAULT 0,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if (!$conn->query($createSql)) {
        $errors[] = "Impossible de créer la table 'users'.";
    }
    // S'assurer que la colonne is_admin existe (migration ancienne version)
    if ($res = $conn->query("SHOW COLUMNS FROM users LIKE 'is_admin'")) {
        if ($res->num_rows === 0) {
            $conn->query("ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0");
        }
        $res->free();
    }
} else {
    $errors[] = "Erreur de connexion à la base de données.";
}

function redirect_to($url) {
    header("Location: $url");
    exit;
}

function e($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $posted_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf_token, $posted_token)) {
        $errors[] = "Jeton CSRF invalide. Veuillez réessayer.";
    } elseif (!$conn || $conn->connect_error) {
        $errors[] = "Base de données indisponible.";
    } else {
        if ($action === 'register') {
            $active_view = 'register';
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $password = $_POST['password'] ?? '';
            $password2 = $_POST['password_confirm'] ?? '';

            // Validation
            if ($username === '' || strlen($username) < 3 || strlen($username) > 50) {
                $errors[] = "Identifiant: 3 à 50 caractères.";
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Email invalide.";
            }
            if (strlen($password) < 8) {
                $errors[] = "Mot de passe: minimum 8 caractères.";
            }
            if ($password !== $password2) {
                $errors[] = "Les mots de passe ne correspondent pas.";
            }

            if (!$errors) {
                // Unicité
                $stmt = $conn->prepare('SELECT 1 FROM users WHERE email = ? OR username = ? LIMIT 1');
                if (!$stmt) {
                    $errors[] = "Erreur SQL (préparation).";
                } else {
                    $stmt->bind_param('ss', $email, $username);
                    $stmt->execute();
                    $stmt->store_result();
                    if ($stmt->num_rows > 0) {
                        $errors[] = "Email ou identifiant déjà utilisé.";
                    }
                    $stmt->close();
                }
            }

            if (!$errors) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                // Déterminer si un admin existe déjà — si non, le premier compte devient admin
                $is_admin = 0;
                if ($chk = $conn->query('SELECT COUNT(*) AS c FROM users WHERE is_admin = 1')) {
                    $row = $chk->fetch_assoc();
                    if ((int)($row['c'] ?? 0) === 0) { $is_admin = 1; }
                    $chk->free();
                }

                $stmt = $conn->prepare('INSERT INTO users (username, email, password_hash, is_admin) VALUES (?, ?, ?, ?)');
                if (!$stmt) {
                    $errors[] = "Erreur SQL (insert). Vérifiez que la table 'users' existe.";
                } else {
                    $stmt->bind_param('sssi', $username, $email, $hash, $is_admin);
                    $ok = $stmt->execute();
                    $new_id = $stmt->insert_id;
                    $stmt->close();

                    if ($ok) {
                        // Connexion automatique puis redirection vers le site
                        $_SESSION['user_id'] = (int)$new_id;
                        $_SESSION['username'] = $username;
                        $_SESSION['email'] = $email;
                        $_SESSION['is_admin'] = (int)$is_admin;
                        redirect_to('website.html');
                    } else {
                        $errors[] = "Inscription impossible (doublon ou erreur).";
                    }
                }
            }
        } elseif ($action === 'login') {
            $active_view = 'login';
            $login = trim($_POST['login'] ?? ''); // email ou identifiant
            $password = $_POST['password'] ?? '';

            if ($login === '' || $password === '') {
                $errors[] = "Veuillez saisir vos identifiants.";
            }

            if (!$errors) {
                $stmt = $conn->prepare('SELECT id, username, email, password_hash, is_admin FROM users WHERE email = ? OR username = ? LIMIT 1');
                if (!$stmt) {
                    $errors[] = "Erreur SQL (sélection).";
                } else {
                    $stmt->bind_param('ss', $login, $login);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    $user = $res ? $res->fetch_assoc() : null;
                    $stmt->close();

                    if ($user && password_verify($password, $user['password_hash'])) {
                        $_SESSION['user_id'] = (int)$user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['is_admin'] = (int)($user['is_admin'] ?? 0);
                        redirect_to('website.html');
                    } else {
                        $errors[] = "Identifiants invalides.";
                    }
                }
            }
        } else {
            $errors[] = "Action inconnue.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Connexion / Inscription</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container { max-width: 560px; margin: 2rem auto; padding: 0 1rem; }
    .tabs { display: flex; gap: .5rem; margin-bottom: 1rem; }
    .tabs a { padding: .5rem .75rem; border: 1px solid #e5e7eb; border-radius: 6px; text-decoration: none; color: #111827; }
    .tabs a.active { background: #111827; color: #fff; }
    form { display: grid; gap: .5rem; }
    label { font-weight: 600; }
    input[type="text"], input[type="email"], input[type="password"] { padding: .5rem .6rem; border: 1px solid #d1d5db; border-radius: 6px; }
    button { margin-top: .5rem; padding: .6rem .8rem; border: none; background: #111827; color: #fff; border-radius: 6px; cursor: pointer; }
    .message { padding: .75rem 1rem; border-radius: 6px; margin-bottom: 1rem; }
    .message.error { background: #fee2e2; color: #991b1b; }
    .message.info { background: #eff6ff; color: #1e3a8a; }
    .hidden { display: none !important; }
    .password-field { position: relative; }
    .password-field input[type="password"], .password-field input[type="text"] { padding-right: 2.4rem; }
    .toggle-password { position: absolute; top: 50%; right: .6rem; transform: translateY(-50%); background: transparent; border: 0; padding: 0; cursor: pointer; width: 24px; height: 24px; color: #6b7280; }
    .toggle-password:hover { color: #111827; }
    .toggle-password:focus { outline: 2px solid #111827; outline-offset: 2px; border-radius: 4px; }
    .toggle-password svg { width: 100%; height: 100%; display: block; }
  </style>
</head>
<body>
  <header class="topbar">
    <h1>Connexion / Inscription</h1>
  </header>

  <main class="main">
    <div class="container">
      <?php if ($errors): ?>
        <div class="message error" role="alert" aria-live="assertive">
          <ul style="margin:0; padding-left: 1rem;">
            <?php foreach ($errors as $err): ?>
              <li><?php echo e($err); ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if ($info): ?>
        <div class="message info" role="status" aria-live="polite">
          <ul style="margin:0; padding-left: 1rem;">
            <?php foreach ($info as $msg): ?>
              <li><?php echo e($msg); ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <nav class="tabs" aria-label="Choisir Connexion ou Inscription">
        <a href="?view=login" class="<?php echo $active_view === 'login' ? 'active' : ''; ?>">Se connecter</a>
        <a href="?view=register" class="<?php echo $active_view === 'register' ? 'active' : ''; ?>">Créer un compte</a>
      </nav>

      <section id="pane-login" class="pane <?php echo $active_view === 'login' ? '' : 'hidden'; ?>" aria-labelledby="tab-login">
        <h2 id="tab-login">Se connecter</h2>
        <form method="POST" action="">
          <input type="hidden" name="action" value="login">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">

          <label for="login">Email ou identifiant</label>
          <input type="text" id="login" name="login" required autocomplete="username" placeholder="email ou identifiant" value="<?php echo isset($_POST['login']) ? e($_POST['login']) : ''; ?>">

          <label for="password-login">Mot de passe</label>
          <input type="password" id="password-login" name="password" required autocomplete="current-password" placeholder="Votre mot de passe">

          <button type="submit">Connexion</button>
        </form>
      </section>

      <section id="pane-register" class="pane <?php echo $active_view === 'register' ? '' : 'hidden'; ?>" aria-labelledby="tab-register">
        <h2 id="tab-register">Créer un compte</h2>
        <form method="POST" action="">
          <input type="hidden" name="action" value="register">
          <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">

          <label for="username">Identifiant</label>
          <input type="text" id="username" name="username" required minlength="3" maxlength="50" autocomplete="username" placeholder="Votre identifiant" value="<?php echo isset($_POST['username']) ? e($_POST['username']) : ''; ?>">

          <label for="email">Email</label>
          <input type="email" id="email" name="email" required maxlength="254" autocomplete="email" placeholder="exemple@domaine.com" value="<?php echo isset($_POST['email']) ? e($_POST['email']) : ''; ?>">

          <label for="password">Mot de passe</label>
          <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password" placeholder="Au moins 8 caractères">

          <label for="password_confirm">Confirmer le mot de passe</label>
          <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password" placeholder="Répétez le mot de passe">

          <button type="submit">Créer le compte</button>
        </form>
      </section>

    </div>
  </main>
  <script>
  document.addEventListener('DOMContentLoaded', function() {
    var pwInputs = document.querySelectorAll('input[type="password"]');
    if (!pwInputs.length) return;

    var ICON_SHOW = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>';
    var ICON_HIDE = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.477 0-8.268-2.943-9.542-7a10.05 10.05 0 013.34-4.568"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6.1 6.1A9.966 9.966 0 0112 5c4.477 0 8.268 2.943 9.542 7a9.956 9.956 0 01-4.042 5.092"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 00-3-3m0 0a3 3 0 013 3m-3-3l-6.9-6.9M3 3l18 18"/></svg>';

    pwInputs.forEach(function(inp) {
      // Créer un conteneur autour de l'input pour positionner l'icône
      var wrapper = document.createElement('div');
      wrapper.className = 'password-field';
      var parent = inp.parentNode;
      parent.insertBefore(wrapper, inp);
      wrapper.appendChild(inp);

      // Bouton d'affichage/masquage
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'toggle-password';
      btn.setAttribute('aria-label', 'Afficher le mot de passe');
      btn.setAttribute('title', 'Afficher/masquer le mot de passe');
      btn.innerHTML = ICON_SHOW;
      btn.addEventListener('click', function() {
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
