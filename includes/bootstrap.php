<?php
/**
 * Socle commun des pages : configuration PHP, données GTFS, fonctions d'affichage.
 */

// Les erreurs sont journalisées, jamais affichées aux visiteurs.
// Ajouter ?debug=1 à l'URL pour les afficher pendant le développement.
$debug = isset($_GET['debug']) && $_GET['debug'] === '1';
ini_set('display_errors', $debug ? '1' : '0');
ini_set('display_startup_errors', $debug ? '1' : '0');
error_reporting(E_ALL);

date_default_timezone_set('Europe/Paris');

require_once __DIR__ . '/../gtfs.php';
require_once __DIR__ . '/layout.php';

/** Échappement HTML court. */
function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** « 2 min 05 s », « +2 min 05 s » ou « −0 min 30 s » (signe typographique). */
function formatDelay(int $seconds, bool $signed = true): string {
    $abs = abs($seconds);
    $text = sprintf('%d min %02d s', intdiv($abs, 60), $abs % 60);
    if (!$signed || $seconds === 0) {
        return $text;
    }
    return ($seconds < 0 ? '−' : '+') . $text;
}

/** Niveau de gravité d'un écart, utilisé pour la couleur des pastilles. */
function delayLevel(int $seconds): string {
    if ($seconds < 0)    return 'early';
    if ($seconds <= 60)  return 'minor';
    if ($seconds <= 300) return 'major';
    return 'severe';
}

function delayLevelLabel(string $level): string {
    return [
        'early'  => 'En avance',
        'minor'  => 'Léger retard',
        'major'  => 'Retard',
        'severe' => 'Retard important',
    ][$level] ?? '';
}

/** Pastille de ligne aux couleurs officielles du réseau. */
function lineBadge(string $short, string $color, string $text, string $extraClass = ''): string {
    return sprintf(
        '<span class="line %s" style="--line-bg:%s;--line-fg:%s">%s</span>',
        h($extraClass), h($color), h($text), h($short)
    );
}

function pluralize(int $n, string $one, string $many): string {
    return $n > 1 ? $many : $one;
}
