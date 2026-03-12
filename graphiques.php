<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'gtfs.php';

$host = DB_SERVERNAME;
$user = DB_USERNAME;
$password = DB_PASSWORD;
$dbname = DB_NAME;

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}

function afficherGraphique($routeId, $routeName) {
    $safeRouteId   = htmlspecialchars($routeId,   ENT_QUOTES);
    $safeRouteName = htmlspecialchars($routeName, ENT_QUOTES);
    // width/height explicites : les SVG sans viewBox fixe n'ont pas de taille intrinsèque
    // loading="lazy" : les graphiques hors-écran ne sont chargés qu'au scroll
    return <<<HTML
    <h2>{$safeRouteName}</h2>
    <div class="graph">
        <a href="/graphs/retard.php?route_id={$safeRouteId}">
            <img src="/graphs/retard.php?route_id={$safeRouteId}"
                 alt="Retard ligne {$safeRouteId}"
                 title="Cliquez pour voir les détails de {$safeRouteName}"
                 width="820" height="400"
                 loading="lazy">
        </a>
    </div>
HTML;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Graphiques des mesures</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            text-align: center;
            margin: 20px;
        }
        .graph {
            display: inline-block;
            border: 1px solid #ccc;
            padding: 10px;
            background-color: #f9f9f9;
            margin: 10px;
        }
    </style>
</head>
<body>
    <h1>État global</h1>
    <div class="graph">
        <a href="/graphs/pourcentage_retard.php">
            <img src="/graphs/pourcentage_retard.php" alt="Pourcentage de lignes en retard" title="Cliquez pour voir le pourcentage de retard" width="820" height="400" loading="lazy">
        </a>
    </div>
    <div class="graph">
        <a href="/graphs/moyenne_globale.php">
            <img src="/graphs/moyenne_globale.php" alt="Retard moyen" title="Cliquez pour voir la moyenne des retards" width="820" height="400" loading="lazy">
        </a>
    </div>
    <p><a href="/">Voir les données temps réel</a></p>

    <h1>Retard par lignes</h1>
<?php
    $liste_lignes = getLignes();
    $aujourdhui   = date("Y-m-d");

    $placeholders = implode(',', array_fill(0, count($liste_lignes), '?'));
    $stmt = $pdo->prepare("
        SELECT DISTINCT route_id
        FROM historisation
        WHERE route_id IN ($placeholders)
          AND recorded_at >= ?
    ");
    $stmt->execute([...$liste_lignes, $aujourdhui]);
    $lignesAvecDonnees = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));

    foreach ($liste_lignes as $routeId) {
        if (!array_key_exists($routeId, $lignesAvecDonnees)) {
            continue;
        }
        $routeName = isset($routes[$routeId]) ? $routes[$routeId] : $routeId;
        echo afficherGraphique($routeId, $routeName);
    }
?>
    <p class="footer">
        Données issues de <a href="https://data.montpellier3m.fr/">https://data.montpellier3m.fr/</a> —
        Codé par Khaos Farbauti Ibn Oblivion —
        <a href="https://github.com/KhaosFarbauti/tam-gtfs-realtime">Sources GitHub</a>
    </p>
</body>
</html>