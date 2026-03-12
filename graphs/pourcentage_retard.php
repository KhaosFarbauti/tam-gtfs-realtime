<?php
include '../config.php';

$cache_dir      = __DIR__ . '/cache_graphs';
$cache_lifetime = 600;

if (!is_dir($cache_dir)) {
    mkdir($cache_dir, 0755, true);
}

$cache_file = "$cache_dir/" . md5("pourcentage") . ".svg";

if (file_exists($cache_file) && (time() - filemtime($cache_file)) < $cache_lifetime) {
    header('Content-Type: image/svg+xml');
    readfile($cache_file);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=" . DB_SERVERNAME . ";dbname=" . DB_NAME . ";charset=utf8",
        DB_USERNAME, DB_PASSWORD,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    afficherMessageErreur("Erreur de connexion BDD.");
}

$rows = $pdo->query("
    SELECT recorded_at, total_retard, total_lignes
    FROM etat_global
    WHERE recorded_at >= NOW() - INTERVAL 7 DAY
    ORDER BY recorded_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

if (empty($rows)) {
    afficherMessageErreur("Aucune donnée disponible pour les 7 derniers jours.");
}

// Calcul des ratios — on ignore les mesures où total_lignes = 0
$points = [];
foreach ($rows as $row) {
    if ((int)$row['total_lignes'] === 0) continue;
    $points[] = [
        'ts'    => strtotime($row['recorded_at']),
        'ratio' => (float)$row['total_retard'] / (float)$row['total_lignes'],
    ];
}

if (empty($points)) {
    afficherMessageErreur("Aucune donnée valide (total_lignes = 0 sur toute la période).");
}

// Fenêtre temporelle fixe : exactement 7 jours jusqu'à maintenant
$tsEnd   = time();
$tsStart = $tsEnd - 7 * 24 * 3600;
$tSpan   = $tsEnd - $tsStart; // toujours 604 800 s

$ratios   = array_column($points, 'ratio');
$minRatio = min($ratios);
$maxRatio = max($ratios);
$spread   = $maxRatio - $minRatio ?: 1.0;

// ── SVG ────────────────────────────────────────────────────────────────────
$svgW   = 1000; $svgH   = 600;
$padL   = 60;   $padR   = 20;
$padT   = 45;   $padB   = 55;
$chartW = $svgW - $padL - $padR;
$chartH = $svgH - $padT - $padB;

// Convertit un timestamp en coordonnée X (position temporelle réelle)
$xPos = fn(int $ts): float => $padL + (($ts - $tsStart) / $tSpan) * $chartW;
$yPos = fn(float $v): float => $padT + $chartH - (($v - $minRatio) / $spread * $chartH);

ob_start();
echo "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$svgW\" height=\"$svgH\" style=\"font-family:sans-serif;background:#fff\">\n";
echo "  <text x=\"500\" y=\"22\" text-anchor=\"middle\" font-size=\"13\" font-weight=\"bold\" fill=\"#0066cc\">% de bus/tram en retard — 7 derniers jours</text>\n";

// Grille + axe Y (graduations tous les 10 %)
$gradStep = 0.1;
for ($v = floor($minRatio / $gradStep) * $gradStep; $v <= $maxRatio + $gradStep / 2; $v += $gradStep) {
    $y = $yPos($v);
    if ($y < $padT - 1 || $y > $padT + $chartH + 1) continue;
    printf("  <line x1=\"%d\" y1=\"%.1f\" x2=\"%d\" y2=\"%.1f\" stroke=\"#e8e8e8\" stroke-width=\"1\"/>\n", $padL, $y, $svgW - $padR, $y);
    printf("  <text x=\"%d\" y=\"%.1f\" text-anchor=\"end\" font-size=\"11\" fill=\"#555\">%d%%</text>\n", $padL - 4, $y + 4, (int)round($v * 100));
}

// Axes
printf("  <line x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\" stroke=\"#333\" stroke-width=\"1.5\"/>\n", $padL, $padT, $padL, $padT + $chartH);
printf("  <line x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\" stroke=\"#333\" stroke-width=\"1.5\"/>\n", $padL, $padT + $chartH, $svgW - $padR, $padT + $chartH);

// Lignes verticales + labels par jour (J-7 → aujourd'hui)
for ($d = 0; $d <= 7; $d++) {
    $ts    = $tsEnd - (7 - $d) * 86400;
    // Aligner sur minuit
    $ts    = mktime(0, 0, 0, (int)date('m', $ts), (int)date('d', $ts), (int)date('Y', $ts));
    if ($ts < $tsStart || $ts > $tsEnd) continue;
    $x     = $xPos($ts);
    $label = date('d/m', $ts);
    printf("  <line x1=\"%.1f\" y1=\"%d\" x2=\"%.1f\" y2=\"%d\" stroke=\"#d0d0d0\" stroke-width=\"1\" stroke-dasharray=\"4,3\"/>\n",
        $x, $padT, $x, $padT + $chartH);
    printf("  <text x=\"%.1f\" y=\"%d\" text-anchor=\"middle\" font-size=\"11\" fill=\"#555\">%s</text>\n",
        $x, $padT + $chartH + 18, $label);
}

// Courbe : un seul <polyline> positionné temporellement
$polyPoints = [];
foreach ($points as $pt) {
    $polyPoints[] = sprintf("%.1f,%.1f", $xPos($pt['ts']), $yPos($pt['ratio']));
}
echo "  <polyline points=\"" . implode(' ', $polyPoints) . "\" fill=\"none\" stroke=\"#0066cc\" stroke-width=\"1.8\" stroke-linejoin=\"round\"/>\n";

echo "</svg>\n";
$svg = ob_get_clean();

file_put_contents($cache_file, $svg);
header('Content-Type: image/svg+xml');
echo $svg;
exit;

function afficherMessageErreur(string $message): void {
    $msg = htmlspecialchars($message, ENT_XML1);
    header('Content-Type: image/svg+xml');
    echo "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"600\" height=\"200\" style=\"background:#fff\">"
       . "<text x=\"20\" y=\"100\" font-size=\"16\" fill=\"#c00\" font-family=\"sans-serif\">$msg</text></svg>";
    exit;
}
