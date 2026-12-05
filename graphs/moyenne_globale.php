<?php
require_once __DIR__ . '/lib.php';

const CACHE_KEY = 'moyenne';
chart_cache_serve(CACHE_KEY);

$pdo = chart_pdo();

try {
    $rows = $pdo->query("
        SELECT HOUR(recorded_at) AS hour, AVG(delay_moyen) AS avg_delay
        FROM etat_global
        WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 2 MONTH)
        GROUP BY HOUR(recorded_at)
        ORDER BY hour ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[tam-gtfs] moyenne_globale : ' . $e->getMessage());
    chart_error('Historique indisponible', 'La requête a échoué. Réessayez dans quelques instants.');
}

if (empty($rows)) {
    chart_error('Pas encore de mesures', 'Aucune donnée enregistrée sur les 2 derniers mois.');
}

$byHour = array_fill(0, 24, 0.0);
foreach ($rows as $row) {
    $byHour[(int)$row['hour']] = (float)$row['avg_delay'];
}

chart_cache_store(CACHE_KEY, chart_hourly_bars(
    $byHour, 'min', 1,
    'Retard moyen par heure de la journée, en minutes',
    'Histogramme du retard moyen des véhicules en retard, par heure, sur 2 mois.'
));
