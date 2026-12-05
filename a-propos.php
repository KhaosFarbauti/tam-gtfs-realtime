<?php
require __DIR__ . '/includes/bootstrap.php';

renderHead('À propos', 'apropos',
    '<div class="hero__lead hero__lead--page"><h1 class="hero__title">À propos</h1>'
    . '<p class="hero__intro">Comment ce site mesure la ponctualité du réseau, et ce que ses chiffres veulent dire.</p></div>');
?>

<div class="prose">
    <h2>Les données</h2>
    <p>Ce site lit en continu le flux ouvert <abbr title="General Transit Feed Specification – Realtime">GTFS-RT</abbr> publié par Montpellier Méditerranée Métropole pour le réseau TaM. Il s'agit de la source officielle de l'<a href="https://data.montpellier3m.fr/dataset/offre-de-transport-tam-en-temps-reel" rel="noopener">offre de transport TaM en temps réel</a>.</p>
    <p>Les noms des lignes, leurs couleurs et les noms des arrêts proviennent du GTFS statique du réseau, actualisé régulièrement.</p>

    <h2>Lire les chiffres</h2>
    <dl class="defs">
        <div><dt>Écart</dt><dd>Différence entre l'horaire de départ prévu et l'horaire estimé au prochain arrêt de chaque véhicule. Positif : retard. Négatif : avance.</dd></div>
        <div><dt>Part en retard</dt><dd>Nombre de véhicules avec un écart positif, divisé par le nombre de véhicules suivis.</dd></div>
        <div><dt>Retard moyen</dt><dd>Moyenne des écarts des seuls véhicules en retard.</dd></div>
        <div><dt>Gravité</dt><dd>Un écart jusqu'à 1 minute est un léger retard, jusqu'à 5 minutes un retard, au-delà un retard important.</dd></div>
    </dl>

    <h2>Historique</h2>
    <p>À chaque consultation de la vue d'ensemble, l'état du réseau est enregistré. Ces mesures alimentent les pages de statistiques : 7 jours pour la part de véhicules en retard, 2 mois pour les moyennes par heure.</p>

    <h2>Un site indépendant</h2>
    <p>Ce projet est libre et n'est affilié ni à TaM ni à la Métropole. Le code est disponible sur <a href="https://github.com/KhaosFarbauti/tam-gtfs-realtime" rel="noopener">GitHub</a>. Pour les informations officielles et la planification d'un trajet, consultez le site de <a href="https://www.tam-voyages.com" rel="noopener">TaM</a>.</p>
</div>

<?php renderFoot(); ?>
