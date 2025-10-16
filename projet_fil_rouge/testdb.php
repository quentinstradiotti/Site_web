<?php
// list_users.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$db_host = 'localhost';
$db_name = 'test';
$db_user = 'quentin';
$db_pass = '';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($conn->connect_error) {
    die("Connexion DB impossible : " . $conn->connect_error);
}

$res = $conn->query("SELECT id, identifiant, email, created_at FROM emails ORDER BY id DESC");

// Si tu n'as pas de colonne created_at, ignore-la dans la SELECT ci-dessus ou ajoute-la :
/*
ALTER TABLE emails ADD created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP;
*/

?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Liste des utilisateurs</title>
  <link rel="stylesheet" href="style.css">
  <style>
    /* ajustement simple pour tableau */
    .table-card { max-width: 900px; margin: 2rem auto; padding: 1rem; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 0.6rem; border-bottom: 1px solid #eef2f7; text-align:left; }
    th { color: #334155; font-weight:600; }
  </style>
</head>
<body>
  <header class="topbar"><h1>Utilisateurs</h1></header>
  <main>
    <div class="container table-card">
      <p><a href="index.html">← Retour</a></p>
      <table>
        <thead>
          <tr><th>ID</th><th>Identifiant</th><th>Email</th><th>Inscrit le</th></tr>
        </thead>
        <tbody>
        <?php
        if ($res && $res->num_rows > 0) {
            while ($row = $res->fetch_assoc()) {
                $when = $row['created_at'] ?? '-';
                echo '<tr>'
                  . '<td>'.htmlspecialchars($row['id']).'</td>'
                  . '<td>'.htmlspecialchars($row['identifiant']).'</td>'
                  . '<td>'.htmlspecialchars($row['email']).'</td>'
                  . '<td>'.htmlspecialchars($when).'</td>'
                  . '</tr>';
            }
        } else {
            echo '<tr><td colspan="4">Aucun enregistrement.</td></tr>';
        }
        $conn->close();
        ?>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
