<?php
require_once __DIR__ . '/lib.php';

$route_id = filter_input(INPUT_GET, 'route_id', FILTER_UNSAFE_RAW) ?: '';
if (!preg_match('/^[A-Za-z0-9._-]{1,32}$/', $route_id)) {
    chart_error('Ligne inconnue', "Le paramètre « route_id » est absent ou invalide.");
}

$cacheKey = 'ligne:' . $route_id;
chart_cache_serve($cacheKey);

$pdo = chart_pdo();

try {
    $query = $pdo->prepare("
        SELECT HOUR(recorded_at) AS hour, AVG(retard) AS avg_delay
        FROM historisation
        WHERE route_id = :route_id
          AND recorded_at >= DATE_SUB(NOW(), INTERVAL 2 MONTH)
        GROUP BY HOUR(recorded_at)
        ORDER BY hour ASC
    ");
    $query->execute(['route_id' => $route_id]);
    $rows = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[tam-gtfs] retard : ' . $e->getMessage());
    chart_error('Historique indisponible', 'La requête a échoué. Réessayez dans quelques instants.');
}

if (empty($rows)) {
    chart_error('Pas encore de mesures', 'Aucune donnée pour cette ligne sur les 2 derniers mois.');
}

$byHour = array_fill(0, 24, 0.0);
foreach ($rows as $row) {
    $byHour[(int)$row['hour']] = (float)$row['avg_delay'];
}

$meta  = loadRouteMeta()[$route_id] ?? null;
$label = $meta ? $meta['short'] . ' ' . $meta['long'] : $route_id;

chart_cache_store($cacheKey, chart_hourly_bars(
    $byHour, 's', 0,
    "Retard moyen par heure, ligne $label, en secondes",
    'Histogramme du retard moyen par heure de la journée, sur 2 mois.'
));
