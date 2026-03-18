<?php
include '../config.php';

$cache_dir      = __DIR__ . '/cache_graphs';
$cache_lifetime = 600;

if (!is_dir($cache_dir)) {
    mkdir($cache_dir, 0755, true);
}

$cache_file = "$cache_dir/" . md5("moyenne") . ".svg";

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
    SELECT HOUR(recorded_at) AS hour, AVG(delay_moyen) AS avg_delay
    FROM etat_global
	WHERE recorded_at >= DATE_SUB(NOW(), INTERVAL 2 MONTH)
    GROUP BY HOUR(recorded_at)
    ORDER BY hour ASC
")->fetchAll(PDO::FETCH_ASSOC);

if (empty($rows)) {
    afficherMessageErreur("Aucune donnée disponible.");
}

// Indexation O(1) par heure
$byHour = array_fill(0, 24, 0.0);
foreach ($rows as $row) {
    $byHour[(int)$row['hour']] = (float)$row['avg_delay'];
}

// ── SVG ────────────────────────────────────────────────────────────────────
$svgW   = 820; $svgH   = 400;
$padL   = 55;  $padR   = 20;
$padT   = 45;  $padB   = 45;
$chartW = $svgW - $padL - $padR;
$chartH = $svgH - $padT - $padB;

$maxDelay = max($byHour);

// Arrondi adaptatif : choisit le palier (1, 2, 5, 10, 20, 50…) qui donne
// un plafond <= 120 % du max, pour que les barres occupent au moins 80 % de la hauteur.
function niceMax(float $value): float {
    if ($value <= 0) return 10.0;
    $magnitude = pow(10, floor(log10($value)));
    foreach ([1, 2, 5, 10] as $factor) {
        $candidate = ceil($value / ($magnitude * $factor)) * ($magnitude * $factor);
        if ($candidate <= $value * 1.2) return $candidate;
    }
    return ceil($value / $magnitude) * $magnitude;
}

$maxY     = niceMax($maxDelay);
// Palier des graduations Y : ~5 lignes au maximum
$gradStep = niceMax($maxY / 5);
$stepX    = $chartW / 24;
$barW     = max(4, (int)($stepX * 0.55));
$yPos     = fn(float $v): float => $padT + $chartH - ($v / $maxY * $chartH);

ob_start();
echo "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$svgW\" height=\"$svgH\" style=\"font-family:sans-serif;background:#fff\">\n";
echo "  <text x=\"410\" y=\"20\" text-anchor=\"middle\" font-size=\"13\" font-weight=\"bold\" fill=\"#222\">Retard moyen par heure (en minutes)</text>\n";

// Grille + axe Y
for ($i = 0; $i <= $maxY + $gradStep / 2; $i += $gradStep) {
    $y = $yPos((float)$i);
    if ($y < $padT - 1) break;
    printf("  <line x1=\"%d\" y1=\"%.1f\" x2=\"%d\" y2=\"%.1f\" stroke=\"#e0e0e0\" stroke-width=\"1\"/>\n", $padL, $y, $svgW - $padR, $y);
    printf("  <text x=\"%d\" y=\"%.1f\" text-anchor=\"end\" font-size=\"11\" fill=\"#555\">%g</text>\n", $padL - 5, $y + 4, $i);
}

// Axes
printf("  <line x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\" stroke=\"#333\" stroke-width=\"1.5\"/>\n", $padL, $padT, $padL, $padT + $chartH);
printf("  <line x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\" stroke=\"#333\" stroke-width=\"1.5\"/>\n", $padL, $padT + $chartH, $svgW - $padR, $padT + $chartH);

// Barres
for ($h = 0; $h < 24; $h++) {
    $val   = $byHour[$h];
    $cx    = $padL + $h * $stepX + $stepX / 2;
    $barH  = $val / $maxY * $chartH;
    $ratio = $maxDelay > 0 ? $val / $maxDelay : 0;
    $g     = (int)(153 - 102 * $ratio);
    $b     = (int)(255 - 102 * $ratio);

    if ($val > 0) {
        printf("  <rect x=\"%.1f\" y=\"%.1f\" width=\"%d\" height=\"%.1f\" fill=\"rgb(0,%d,%d)\" rx=\"2\"/>\n",
            $cx - $barW / 2, $yPos($val), $barW, $barH, $g, $b);
        if ($barH > 14) {
            printf("  <text x=\"%.1f\" y=\"%.1f\" text-anchor=\"middle\" font-size=\"9\" fill=\"#fff\">%.1f</text>\n",
                $cx, $yPos($val) + 11, $val);
        }
    }
    printf("  <text x=\"%.1f\" y=\"%d\" text-anchor=\"middle\" font-size=\"11\" fill=\"#555\">%02d</text>\n",
        $cx, $padT + $chartH + 16, $h);
}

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
