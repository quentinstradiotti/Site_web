<?php
// users.php — Liste des utilisateurs enregistrés
error_reporting(E_ALL);
ini_set('display_errors', 1);

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'root';
$db_pass = 'NouveauMotDePasse';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    http_response_code(500);
    $error = 'Erreur de connexion à la base de données.';
} else {
    $conn->set_charset('utf8mb4');
    $sql = 'SELECT id, identifiant, email FROM emails ORDER BY id DESC';
    $result = $conn->query($sql);
    if (!$result) {
        http_response_code(500);
        $error = 'Erreur lors de la récupération des utilisateurs.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Utilisateurs enregistrés</title>
  <link rel="stylesheet" href="style.css">
  <style>
    .container { max-width: 920px; margin: 2rem auto; padding: 0 1rem; }
    table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
    th, td { padding: 0.75rem; border-bottom: 1px solid #e5e7eb; text-align: left; }
    th { background: #f9fafb; font-weight: 600; }
    .message { padding: 0.75rem 1rem; border-radius: 6px; margin-top: 1rem; }
    .message.error { background: #fee2e2; color: #991b1b; }
    .back-link { display: inline-block; margin-top: 1rem; }
  </style>
</head>
<body>
  <header class="topbar">
    <h1>Utilisateurs enregistrés</h1>
  </header>

  <main class="main">
    <div class="container">
      <?php if (isset($error)) : ?>
        <div class="message error" role="alert" aria-live="assertive">
          <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
        </div>
      <?php else : ?>
        <?php $count = ($result && $result instanceof mysqli_result) ? $result->num_rows : 0; ?>
        <p><?php echo $count; ?> utilisateur(s) trouvé(s).</p>

        <?php if ($count > 0) : ?>
          <div class="table-wrapper" role="region" aria-label="Table des utilisateurs">
            <table>
              <thead>
                <tr>
                  <th scope="col">#</th>
                  <th scope="col">Identifiant</th>
                  <th scope="col">Email</th>
                </tr>
              </thead>
              <tbody>
              <?php while ($row = $result->fetch_assoc()) : ?>
                <tr>
                  <td><?php echo htmlspecialchars($row['id'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><?php echo htmlspecialchars($row['identifiant'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                  <td><?php echo htmlspecialchars($row['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                </tr>
              <?php endwhile; ?>
              </tbody>
            </table>
          </div>
        <?php else : ?>
          <div class="message" role="status" aria-live="polite">Aucun utilisateur enregistré pour le moment.</div>
        <?php endif; ?>
      <?php endif; ?>

      <p class="back-link"><a href="Page web du site.html">← Retour au formulaire</a></p>
    </div>
  </main>
</body>
</html>
<?php
if (isset($result) && $result instanceof mysqli_result) {
    $result->free();
}
if (isset($conn) && $conn instanceof mysqli) {
    $conn->close();
}
?>
