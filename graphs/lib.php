<?php
/**
 * Bibliothèque commune des graphiques SVG.
 *
 * Les graphiques sont servis comme images (<img>) : ils embarquent donc leur
 * propre feuille de style, avec un thème clair et un thème sombre qui suivent
 * la préférence du système, comme le reste du site.
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/referentiel.php';

const CHART_W = 600;
const CHART_H = 285;
const CHART_CACHE_TTL = 600; // secondes

/* ---- Cache -------------------------------------------------------------- */

function chart_cache_file(string $key): string {
    $dir = __DIR__ . '/cache_graphs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return "$dir/" . md5($key) . '.svg';
}

/** Sert le SVG en cache s'il est encore frais, puis termine la requête. */
function chart_cache_serve(string $key): void {
    $file = chart_cache_file($key);
    if (is_file($file) && (time() - filemtime($file)) < CHART_CACHE_TTL) {
        header('Content-Type: image/svg+xml');
        readfile($file);
        exit;
    }
}

/** Enregistre le SVG en cache, l'envoie et termine la requête. */
function chart_cache_store(string $key, string $svg): void {
    @file_put_contents(chart_cache_file($key), $svg);
    header('Content-Type: image/svg+xml');
    echo $svg;
    exit;
}

/* ---- Base de données ---------------------------------------------------- */

function chart_pdo(): PDO {
    try {
        return new PDO(
            'mysql:host=' . DB_SERVERNAME . ';dbname=' . DB_NAME . ';charset=utf8',
            DB_USERNAME,
            DB_PASSWORD,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
        );
    } catch (PDOException $e) {
        error_log('[tam-gtfs] graphiques : ' . $e->getMessage());
        chart_error('Historique indisponible', 'La base de données ne répond pas pour le moment.');
    }
}

/* ---- Échelles ----------------------------------------------------------- */

/** Pas de graduation « rond » (1, 2, 2,5, 5, 10…) pour viser ~5 graduations. */
function chart_step(float $max, int $target = 5): float {
    if ($max <= 0) return 1.0;
    $raw = $max / $target;
    $mag = pow(10, floor(log10($raw)));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $mag >= $raw) return $m * $mag;
    }
    return 10 * $mag;
}

/** [plafond, pas] pour un axe Y qui part de 0. */
function chart_axis(float $max): array {
    $step = chart_step($max);
    $top  = max($step, ceil($max / $step - 1e-9) * $step);
    return [$top, $step];
}

function chart_fmt(float $v, int $decimals = 0): string {
    return number_format($v, $decimals, ',', "\u{202F}");
}

/* ---- Rendu -------------------------------------------------------------- */

function chart_open(string $title, string $desc = ''): string {
    $w = CHART_W; $h = CHART_H;
    $t = htmlspecialchars($title, ENT_XML1);
    $d = htmlspecialchars($desc, ENT_XML1);
    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 $w $h" width="$w" height="$h" role="img" aria-label="$t">
<title>$t</title>
<desc>$d</desc>
<style>
  text { font-family: Barlow, "Segoe UI", system-ui, -apple-system, Roboto, sans-serif; }
  .lbl   { font-size: 13px; fill: #556575; }
  .unit  { font-size: 13px; fill: #556575; font-weight: 600; }
  .grid  { stroke: #E2E8ED; stroke-width: 1; }
  .axis  { stroke: #8C9CAA; stroke-width: 1.25; }
  .tick  { stroke: #C3CDD6; stroke-width: 1; stroke-dasharray: 3 4; }
  .bar   { fill: #F0A064; }
  .peak  { fill: #E5681B; }
  .peakl { font-size: 13px; font-weight: 700; fill: #8A3500; }
  .curve { fill: none; stroke: #E5681B; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
  .area  { fill: #E5681B; opacity: .12; stroke: none; }
  .msg   { font-size: 18px; font-weight: 600; fill: #15212C; }
  .sub   { font-size: 14px; fill: #556575; }
  @media (prefers-color-scheme: dark) {
    .lbl, .unit, .sub { fill: #9AAEBF; }
    .grid  { stroke: #243646; }
    .axis  { stroke: #5C7284; }
    .tick  { stroke: #34495B; }
    .bar   { fill: #B8602B; }
    .peak  { fill: #FF8A3D; }
    .peakl { fill: #FFBE8F; }
    .curve { stroke: #FF8A3D; }
    .area  { fill: #FF8A3D; opacity: .16; }
    .msg   { fill: #E6EDF2; }
  }
</style>

SVG;
}

/** Cadre de tracé : [gauche, droite, haut, bas]. */
function chart_plot(): array {
    return [40, CHART_W - 12, 30, CHART_H - 30];
}

/** Grille horizontale et graduations de l'axe Y. */
function chart_yaxis(float $top, float $step, string $unit, int $decimals = 0, string $suffix = ''): string {
    [$x0, $x1, $y0, $y1] = chart_plot();
    $out = sprintf("<text class=\"unit\" x=\"%d\" y=\"%d\">%s</text>\n", $x0 - 34, $y0 - 14, htmlspecialchars($unit, ENT_XML1));
    for ($v = 0.0; $v <= $top + $step / 2; $v += $step) {
        $y = $y1 - ($v / $top) * ($y1 - $y0);
        if ($v > 0) {
            $out .= sprintf("<line class=\"grid\" x1=\"%d\" y1=\"%.1f\" x2=\"%d\" y2=\"%.1f\"/>\n", $x0, $y, $x1, $y);
        }
        $out .= sprintf("<text class=\"lbl\" x=\"%d\" y=\"%.1f\" text-anchor=\"end\">%s%s</text>\n", $x0 - 8, $y + 4, chart_fmt($v, $decimals), $suffix);
    }
    $out .= sprintf("<line class=\"axis\" x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\"/>\n", $x0, $y1, $x1, $y1);
    return $out;
}

/**
 * Histogramme « valeur moyenne par heure de la journée ».
 * @param float[] $byHour 24 valeurs indexées de 0 à 23
 */
function chart_hourly_bars(array $byHour, string $unit, int $decimals, string $title, string $desc): string {
    [$x0, $x1, $y0, $y1] = chart_plot();
    $max = max($byHour);
    [$top, $step] = chart_axis($max);
    $stepX = ($x1 - $x0) / 24;
    $barW  = $stepX * 0.62;
    $peakH = $max > 0 ? array_search($max, $byHour, true) : -1;

    $svg = chart_open($title, $desc);
    $svg .= chart_yaxis($top, $step, $unit, $step < 1 ? 1 : 0);

    for ($h = 0; $h < 24; $h++) {
        $val = $byHour[$h];
        $cx  = $x0 + $h * $stepX + $stepX / 2;
        if ($val > 0) {
            $barH = $val / $top * ($y1 - $y0);
            $cls  = $h === $peakH ? 'peak' : 'bar';
            $svg .= sprintf(
                "<rect class=\"%s\" x=\"%.1f\" y=\"%.1f\" width=\"%.1f\" height=\"%.1f\" rx=\"3\"><title>%02d h : %s %s</title></rect>\n",
                $cls, $cx - $barW / 2, $y1 - $barH, $barW, $barH, $h, chart_fmt($val, $decimals), htmlspecialchars($unit, ENT_XML1)
            );
            if ($h === $peakH) {
                $svg .= sprintf("<text class=\"peakl\" x=\"%.1f\" y=\"%.1f\" text-anchor=\"middle\">%s</text>\n", $cx, $y1 - $barH - 6, chart_fmt($val, $decimals));
            }
        }
        if ($h % 2 === 0) {
            $svg .= sprintf("<text class=\"lbl\" x=\"%.1f\" y=\"%d\" text-anchor=\"middle\">%02d h</text>\n", $cx, $y1 + 19, $h);
        }
    }
    return $svg . "</svg>\n";
}

/**
 * Courbe d'une série temporelle sur une fenêtre de $days jours (axe Y à partir de 0).
 * @param array<array{ts:int,value:float}> $points Valeurs déjà converties dans l'unité d'affichage
 */
function chart_timeseries(array $points, int $days, string $unit, string $suffix, string $title, string $desc): string {
    [$x0, $x1, $y0, $y1] = chart_plot();
    $tsEnd   = time();
    $tsStart = $tsEnd - $days * 86400;
    $span    = $tsEnd - $tsStart;
    $max     = max(array_column($points, 'value'));
    [$top, $step] = chart_axis($max);

    $xPos = fn(int $ts): float => $x0 + (($ts - $tsStart) / $span) * ($x1 - $x0);
    $yPos = fn(float $v): float => $y1 - ($v / $top) * ($y1 - $y0);

    $svg = chart_open($title, $desc);
    $svg .= chart_yaxis($top, $step, $unit, 0, $suffix);

    // Repères de minuit, un par jour
    $midnight = strtotime('today', $tsEnd);
    for ($d = 0; $d <= $days; $d++) {
        $ts = strtotime("-$d day", $midnight);
        if ($ts < $tsStart) break;
        $x = $xPos($ts);
        $svg .= sprintf("<line class=\"tick\" x1=\"%.1f\" y1=\"%d\" x2=\"%.1f\" y2=\"%d\"/>\n", $x, $y0, $x, $y1);
        $svg .= sprintf("<text class=\"lbl\" x=\"%.1f\" y=\"%d\" text-anchor=\"middle\">%s</text>\n", $x, $y1 + 20, date('d/m', $ts));
    }

    // Segments : une interruption de plus de 3 h casse la courbe
    $segments = [];
    $current  = [];
    $prev     = null;
    foreach ($points as $p) {
        if ($prev !== null && $p['ts'] - $prev > 3 * 3600) {
            $segments[] = $current;
            $current = [];
        }
        $current[] = $p;
        $prev = $p['ts'];
    }
    if ($current) $segments[] = $current;

    foreach ($segments as $seg) {
        $coords = array_map(fn($p) => sprintf('%.1f,%.1f', $xPos($p['ts']), $yPos($p['value'])), $seg);
        if (count($seg) > 1) {
            $first = $xPos($seg[0]['ts']);
            $last  = $xPos($seg[count($seg) - 1]['ts']);
            $svg .= sprintf("<polygon class=\"area\" points=\"%.1f,%d %s %.1f,%d\"/>\n", $first, $y1, implode(' ', $coords), $last, $y1);
            $svg .= '<polyline class="curve" points="' . implode(' ', $coords) . "\"/>\n";
        } else {
            $svg .= sprintf("<circle class=\"peak\" cx=\"%.1f\" cy=\"%.1f\" r=\"2.5\"/>\n", $xPos($seg[0]['ts']), $yPos($seg[0]['value']));
        }
    }
    return $svg . "</svg>\n";
}

/** Image d'erreur ou d'absence de données, à la taille des graphiques. */
function chart_error(string $headline, string $detail = ''): void {
    $w = CHART_W; $h = CHART_H;
    $svg = chart_open($headline, $detail);
    $svg .= sprintf("<text class=\"msg\" x=\"%d\" y=\"%d\" text-anchor=\"middle\">%s</text>\n", $w / 2, $h / 2 - 4, htmlspecialchars($headline, ENT_XML1));
    if ($detail !== '') {
        $svg .= sprintf("<text class=\"sub\" x=\"%d\" y=\"%d\" text-anchor=\"middle\">%s</text>\n", $w / 2, $h / 2 + 20, htmlspecialchars($detail, ENT_XML1));
    }
    $svg .= "</svg>\n";
    header('Content-Type: image/svg+xml');
    echo $svg;
    exit;
}
