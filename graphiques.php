<?php
require __DIR__ . '/includes/bootstrap.php';

$lignesAvecDonnees = [];
$dbError = null;

try {
    $pdo = new PDO(
        'mysql:host=' . DB_SERVERNAME . ';dbname=' . DB_NAME . ';charset=utf8',
        DB_USERNAME,
        DB_PASSWORD,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
    );

    $liste_lignes = getLignes();
    if ($liste_lignes) {
        $placeholders = implode(',', array_fill(0, count($liste_lignes), '?'));
        $stmt = $pdo->prepare("
            SELECT DISTINCT route_id
            FROM historisation
            WHERE route_id IN ($placeholders)
              AND recorded_at >= ?
        ");
        $stmt->execute([...$liste_lignes, date('Y-m-d')]);
        $lignesAvecDonnees = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    }
} catch (PDOException $e) {
    error_log('[tam-gtfs] graphiques : ' . $e->getMessage());
    $dbError = "L'historique des mesures est momentanément indisponible.";
    $liste_lignes = [];
}

$lignes = [];
foreach ($liste_lignes as $routeId) {
    if (isset($lignesAvecDonnees[$routeId])) {
        $lignes[$routeId] = $routeMeta[$routeId] ?? ['short' => $routeId, 'long' => '', 'color' => '#10202E', 'text' => '#FFFFFF'];
    }
}

renderHead('Statistiques', 'graphiques',
    '<div class="hero__lead hero__lead--page"><h1 class="hero__title">Statistiques de ponctualité</h1>'
    . '<p class="hero__intro">Évolution des retards mesurés sur le réseau, globalement et ligne par ligne. Chaque graphique est cliquable pour l\'afficher en grand.</p></div>');

if ($dbError) {
    echo '<div class="notice notice--error" role="alert"><strong>Statistiques indisponibles</strong><p>' . h($dbError) . '</p></div>';
}
?>

<section class="section" aria-labelledby="t-global">
    <div class="section__head">
        <h2 id="t-global">Vue globale</h2>
        <p>Tous bus et tramways confondus.</p>
    </div>
    <div class="charts charts--global">
        <figure class="chart">
            <figcaption>
                <h3>Part de véhicules en retard</h3>
                <p>7 derniers jours</p>
            </figcaption>
            <a href="graphs/pourcentage_retard.php" title="Ouvrir le graphique en grand">
                <img src="graphs/pourcentage_retard.php" alt="Courbe du pourcentage de bus et tramways en retard sur les 7 derniers jours" width="800" height="380" loading="lazy">
            </a>
        </figure>
        <figure class="chart">
            <figcaption>
                <h3>Retard moyen selon l'heure</h3>
                <p>Moyenne sur 2 mois, en minutes</p>
            </figcaption>
            <a href="graphs/moyenne_globale.php" title="Ouvrir le graphique en grand">
                <img src="graphs/moyenne_globale.php" alt="Histogramme du retard moyen par heure de la journée" width="800" height="380" loading="lazy">
            </a>
        </figure>
    </div>
</section>

<section class="section" aria-labelledby="t-lignes">
    <div class="section__head">
        <h2 id="t-lignes">Par ligne</h2>
        <p>Retard moyen selon l'heure, sur 2 mois, en secondes.</p>
    </div>

    <?php if ($lignes): ?>
    <nav class="line-index" aria-label="Aller à une ligne">
        <?php foreach ($lignes as $id => $m): ?>
            <a href="#ligne-<?= h($id) ?>"><?= lineBadge($m['short'], $m['color'], $m['text']) ?><span><?= h($m['long']) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <div class="charts">
        <?php foreach ($lignes as $id => $m): ?>
        <figure class="chart" id="ligne-<?= h($id) ?>">
            <figcaption class="chart__line">
                <?= lineBadge($m['short'], $m['color'], $m['text']) ?>
                <h3><?= h($m['long']) ?></h3>
            </figcaption>
            <a href="graphs/retard.php?route_id=<?= urlencode($id) ?>" title="Ouvrir le graphique de la ligne <?= h($m['short']) ?> en grand">
                <img src="graphs/retard.php?route_id=<?= urlencode($id) ?>"
                     alt="Retard moyen par heure, ligne <?= h($m['short']) ?> <?= h($m['long']) ?>"
                     width="800" height="380" loading="lazy">
            </a>
        </figure>
        <?php endforeach; ?>
    </div>
    <?php elseif (!$dbError): ?>
    <div class="empty">
        <h3>Pas encore de mesures aujourd'hui</h3>
        <p>Les graphiques par ligne apparaissent dès que des retards ont été enregistrés dans la journée.</p>
        <p><a class="btn btn--ghost" href="index.php">Aller à la vue d'ensemble</a></p>
    </div>
    <?php endif; ?>
</section>

<?php renderFoot(); ?>
