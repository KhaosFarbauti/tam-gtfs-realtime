<?php
/**
 * Données de référence issues du GTFS statique (lignes et arrêts).
 * Fichier volontairement sans dépendance à protobuf : il est aussi utilisé
 * par les endpoints de graphiques.
 */

const GTFS_DIR = __DIR__ . '/../gtfs_extract';

/** Lit un CSV GTFS et renvoie chaque ligne sous forme de tableau associatif. */
function readGtfsCsv(string $filename): array {
    $rows = [];
    if (($handle = @fopen($filename, 'r')) === false) {
        return $rows;
    }
    $header = fgetcsv($handle, 1000, ',');
    if ($header) {
        // Supprime un éventuel BOM UTF-8 sur la première colonne
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
        while (($data = fgetcsv($handle, 1000, ',')) !== false) {
            if (count($data) < count($header)) {
                continue;
            }
            $rows[] = array_combine($header, array_slice($data, 0, count($header)));
        }
    }
    fclose($handle);
    return $rows;
}

/** route_id => « (T1) Mosson - Odysseum » */
function loadRoutes($filename = null): array {
    $routes = [];
    foreach (readGtfsCsv($filename ?? GTFS_DIR . '/routes.txt') as $r) {
        $routes[$r['route_id']] = '(' . $r['route_short_name'] . ') ' . $r['route_long_name'];
    }
    return $routes;
}

/**
 * route_id => ['short' => 'T1', 'long' => 'Mosson - Odysseum',
 *              'color' => '#0044A9', 'text' => '#FFFFFF', 'type' => 0]
 * La couleur de texte est calculée si le GTFS n'en fournit pas.
 */
function loadRouteMeta($filename = null): array {
    $meta = [];
    foreach (readGtfsCsv($filename ?? GTFS_DIR . '/routes.txt') as $r) {
        $color = preg_match('/^[0-9A-Fa-f]{6}$/', $r['route_color'] ?? '') ? strtoupper($r['route_color']) : '10202E';
        $text  = preg_match('/^[0-9A-Fa-f]{6}$/', $r['route_text_color'] ?? '') ? strtoupper($r['route_text_color']) : contrastText($color);
        $meta[$r['route_id']] = [
            'short' => $r['route_short_name'],
            'long'  => $r['route_long_name'],
            'color' => '#' . $color,
            'text'  => '#' . $text,
            'type'  => (int)($r['route_type'] ?? 3),
        ];
    }
    return $meta;
}

/** Noir ou blanc selon la luminance du fond (WCAG). */
function contrastText(string $hex): string {
    $lin = function ($c) {
        $c /= 255;
        return $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    };
    $l = 0.2126 * $lin(hexdec(substr($hex, 0, 2)))
       + 0.7152 * $lin(hexdec(substr($hex, 2, 2)))
       + 0.0722 * $lin(hexdec(substr($hex, 4, 2)));
    // Blanc si le contraste avec le blanc est supérieur à celui avec le noir
    return (1.05 / ($l + 0.05)) >= (($l + 0.05) / 0.05) ? 'FFFFFF' : '000000';
}

/** stop_id => nom de l'arrêt */
function loadStops($filename = null): array {
    $stops = [];
    $rows = readGtfsCsv($filename ?? GTFS_DIR . '/stops.txt');
    // Repli : certains flux temps réel référencent l'arrêt par son code
    foreach ($rows as $r) {
        if (($r['stop_code'] ?? '') !== '') {
            $stops[$r['stop_code']] = $r['stop_name'];
        }
    }
    foreach ($rows as $r) {   // les stop_id restent prioritaires
        $stops[$r['stop_id']] = $r['stop_name'];
    }
    return $stops;
}

/** Liste des route_id triés naturellement (T1, T2, 06, 07, 10…). */
function getLignes(): array {
    $lignes = array_keys(loadRoutes());
    sort($lignes, SORT_NATURAL);
    return $lignes;
}
