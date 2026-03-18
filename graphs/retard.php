<?php
declare(strict_types=1);

ini_set('display_errors', '1');
error_reporting(E_ALL);

require_once '../config.php';

$cache_dir      = __DIR__ . '/cache_graphs';
$cache_lifetime = 600; // 10 minutes

if (!is_dir($cache_dir)) {
    mkdir($cache_dir, 0755, true);
}

$route_id = strip_tags(filter_input(INPUT_GET, 'route_id', FILTER_UNSAFE_RAW));
if (!$route_id) {
    afficherMessageErreur("Parametre 'route_id' manquant.");
}

$cache_key  = md5($route_id);
$cache_file = "$cache_dir/{$cache_key}.svg";

if (file_exists($cache_file) && (time() - filemtime($cache_file)) < $cache_lifetime) {
    header('Content-Type: image/svg+xml');
    readfile($cache_file);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=" . DB_SERVERNAME . ";dbname=" . DB_NAME . ";charset=utf8",
        DB_USERNAME,
        DB_PASSWORD,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    afficherMessageErreur("Erreur de connexion BDD.");
}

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

if (empty($rows)) {
    afficherMessageErreur("Aucune donnee disponible");
}

$byHour = array_fill(0, 24, 0.0);
foreach ($rows as $row) {
    $byHour[(int)$row['hour']] = (float)$row['avg_delay'];
}

$svgW   = 820;
$svgH   = 400;
$padL   = 55;
$padR   = 20;
$padT   = 45;
$padB   = 45;
$chartW = $svgW - $padL - $padR;
$chartH = $svgH - $padT - $padB;

$maxDelay = max($byHour);
$maxY     = $maxDelay > 0 ? (int)(ceil($maxDelay / 10) * 10) : 10;
$stepX    = $chartW / 24;
$barW     = max(4, (int)($stepX * 0.55));

$yPos = fn(float $val): float => $padT + $chartH - ($val / $maxY * $chartH);

ob_start();
$titleRoute = htmlspecialchars($route_id, ENT_XML1);
echo "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"$svgW\" height=\"$svgH\" style=\"font-family:sans-serif;background:#fff\">\n";
echo "  <text x=\"410\" y=\"20\" text-anchor=\"middle\" font-size=\"13\" font-weight=\"bold\" fill=\"#222\">Retard moyen par heure — ligne $titleRoute (en secondes)</text>\n";

// Grille + labels axe Y
for ($i = 0; $i <= $maxY; $i += 10) {
    $y = $yPos((float)$i);
    printf("  <line x1=\"%d\" y1=\"%.1f\" x2=\"%d\" y2=\"%.1f\" stroke=\"#e0e0e0\" stroke-width=\"1\"/>\n", $padL, $y, $svgW - $padR, $y);
    printf("  <text x=\"%d\" y=\"%.1f\" text-anchor=\"end\" font-size=\"11\" fill=\"#555\">%d</text>\n", $padL - 5, $y + 4, $i);
}

// Axes
printf("  <line x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\" stroke=\"#333\" stroke-width=\"1.5\"/>\n", $padL, $padT, $padL, $padT + $chartH);
printf("  <line x1=\"%d\" y1=\"%d\" x2=\"%d\" y2=\"%d\" stroke=\"#333\" stroke-width=\"1.5\"/>\n", $padL, $padT + $chartH, $svgW - $padR, $padT + $chartH);

// Barres + labels axe X
for ($h = 0; $h < 24; $h++) {
    $val    = $byHour[$h];
    $cx     = $padL + $h * $stepX + $stepX / 2;
    $barH   = $val / $maxY * $chartH;
    $barTop = $padT + $chartH - $barH;
    $xBar   = $cx - $barW / 2;

    // Couleur : bleu clair → bleu foncé selon intensité
    $ratio = $maxDelay > 0 ? $val / $maxDelay : 0;
    $g     = (int)(153 - 102 * $ratio);
    $b     = (int)(255 - 102 * $ratio);
    $color = "rgb(0,$g,$b)";

    if ($val > 0) {
        printf("  <rect x=\"%.1f\" y=\"%.1f\" width=\"%d\" height=\"%.1f\" fill=\"%s\" rx=\"2\"/>\n", $xBar, $barTop, $barW, $barH, $color);
        if ($barH > 14) {
            printf("  <text x=\"%.1f\" y=\"%.1f\" text-anchor=\"middle\" font-size=\"9\" fill=\"#fff\">%d</text>\n", $cx, $barTop + 11, (int)$val);
        }
    }

    printf("  <text x=\"%.1f\" y=\"%d\" text-anchor=\"middle\" font-size=\"11\" fill=\"#555\">%02d</text>\n", $cx, $padT + $chartH + 16, $h);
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
       . "<text x=\"20\" y=\"100\" font-size=\"16\" fill=\"#c00\" font-family=\"sans-serif\">$msg</text>"
       . "</svg>";
    exit;
}
