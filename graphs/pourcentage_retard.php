<?php
require_once __DIR__ . '/lib.php';

const CACHE_KEY = 'pourcentage';
chart_cache_serve(CACHE_KEY);

$pdo = chart_pdo();

try {
    $rows = $pdo->query("
        SELECT recorded_at, total_retard, total_lignes
        FROM etat_global
        WHERE recorded_at >= NOW() - INTERVAL 7 DAY
        ORDER BY recorded_at ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('[tam-gtfs] pourcentage_retard : ' . $e->getMessage());
    chart_error('Historique indisponible', 'La requête a échoué. Réessayez dans quelques instants.');
}

// On ignore les mesures où total_lignes = 0 (division par zéro)
$points = [];
foreach ($rows as $row) {
    if ((int)$row['total_lignes'] === 0) continue;
    $points[] = [
        'ts'    => strtotime($row['recorded_at']),
        'value' => (float)$row['total_retard'] / (float)$row['total_lignes'] * 100,
    ];
}

if (empty($points)) {
    chart_error('Pas encore de mesures', 'Aucune donnée enregistrée sur les 7 derniers jours.');
}

chart_cache_store(CACHE_KEY, chart_timeseries(
    $points, 7, '% en retard', '%',
    'Part de bus et tramways en retard, 7 derniers jours',
    'Courbe du pourcentage de véhicules en retard, mesuré à chaque consultation du site.'
));
