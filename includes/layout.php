<?php
/**
 * Gabarit commun : en-tête, navigation, pied de page.
 */

const SITE_NAME = 'Ponctualité TaM';

function siteNav(): array {
    return [
        'accueil'    => ['href' => 'index.php',      'label' => "Vue d'ensemble"],
        'retards'    => ['href' => 'retards.php',    'label' => 'Retards'],
        'graphiques' => ['href' => 'graphiques.php', 'label' => 'Statistiques'],
        'apropos'    => ['href' => 'a-propos.php',   'label' => 'À propos'],
    ];
}

/**
 * @param string $title       Titre de l'onglet (sans le nom du site)
 * @param string $active      Clé de la page active dans siteNav()
 * @param string $heroHtml    Contenu du bandeau sombre sous la navigation
 * @param string $description Meta description
 */
function renderHead(string $title, string $active, string $heroHtml = '', string $description = ''): void {
    $fullTitle = $title === '' ? SITE_NAME : $title . ' · ' . SITE_NAME;
    $description = $description ?: "Suivi indépendant des retards et des alertes du réseau de bus et tramways TaM de Montpellier, à partir des données ouvertes en temps réel.";
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($fullTitle) ?></title>
    <meta name="description" content="<?= h($description) ?>">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#0E1E2B">
    <link rel="icon" href="favicon.ico">
    <link rel="preload" href="assets/fonts/barlow-400.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="assets/css/app.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/app.css') ?>">
</head>
<body>
<a class="skip-link" href="#contenu">Aller au contenu</a>
<header class="masthead">
    <div class="wrap masthead__bar">
        <a class="brand" href="index.php" aria-label="<?= h(SITE_NAME) ?> – accueil">
            <svg class="brand__mark" viewBox="0 0 32 32" width="32" height="32" aria-hidden="true">
                <rect width="32" height="32" rx="7" fill="currentColor" opacity=".14"/>
                <path d="M7 22h18M9 22l3-9h8l3 9M12 13l1.5-4h5L20 13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="brand__text">
                <span class="brand__name"><?= h(SITE_NAME) ?></span>
                <span class="brand__sub">Réseau Montpellier Méditerranée Métropole</span>
            </span>
        </a>
        <nav class="nav" aria-label="Navigation principale">
            <?php foreach (siteNav() as $key => $item): ?>
                <a href="<?= h($item['href']) ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= h($item['label']) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php if ($heroHtml !== ''): ?>
    <div class="wrap hero"><?= $heroHtml ?></div>
    <?php endif; ?>
</header>
<main id="contenu" class="wrap main">
<?php
}

function renderErrors(): void {
    global $gtfsErrors, $gtfsStaleSince;
    if ($gtfsStaleSince) {
        echo '<div class="notice notice--info" role="status"><strong>Données légèrement différées</strong>'
           . '<p>La source de données est momentanément saturée. Les informations affichées datent de '
           . h(date('H:i:s', $gtfsStaleSince)) . ' et se mettront à jour automatiquement dès que possible.</p></div>';
    }
    if (empty($gtfsErrors)) {
        return;
    }
    echo '<div class="notice notice--error" role="alert"><strong>Données indisponibles</strong>';
    foreach ($gtfsErrors as $e) {
        echo '<p>' . h($e) . '</p>';
    }
    echo '<p class="notice__hint">Rechargez la page dans quelques instants. Si le problème persiste, la source de données est probablement en maintenance.</p></div>';
}

function renderFoot(array $scripts = []): void {
    ?>
</main>
<footer class="footer">
    <div class="wrap footer__inner">
        <p>Données ouvertes <a href="https://data.montpellier3m.fr/dataset/offre-de-transport-tam-en-temps-reel" rel="noopener">Montpellier Méditerranée Métropole</a>, flux GTFS-RT. Site indépendant, non affilié à TaM.</p>
        <p>Conçu par Khaos Farbauti Ibn Oblivion · <a href="https://github.com/KhaosFarbauti/tam-gtfs-realtime" rel="noopener">Code source</a></p>
    </div>
</footer>
<?php foreach ($scripts as $s): ?>
<script src="<?= h($s) ?>?v=<?= (int)@filemtime(__DIR__ . '/../' . $s) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
