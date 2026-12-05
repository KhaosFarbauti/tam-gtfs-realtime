<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/referentiel.php';
require_once __DIR__ . '/GPBMetadata/GtfsRealtime.php';

function requireAllPhpFiles($directory) {
    foreach (glob($directory . '/*.php') as $filename) {
        require_once $filename;
    }

    foreach (glob($directory . '/*', GLOB_ONLYDIR) as $subdir) {
        requireAllPhpFiles($subdir);
    }
}

requireAllPhpFiles(__DIR__ . '/Transit_realtime');


use \Transit_realtime\FeedMessage;

/** Messages d'erreur collectés pendant la requête, affichés par le gabarit. */
$gtfsErrors = [];

/** $message est affiché aux visiteurs ; $detail (technique) n'est que journalisé. */
function gtfsError(string $message, string $detail = ''): void {
    global $gtfsErrors;
    $gtfsErrors[] = $message;
    error_log('[tam-gtfs] ' . $message . ($detail !== '' ? ' — ' . $detail : ''));
}

/**
 * Enregistre une mesure en base. Une base indisponible ne doit pas empêcher
 * l'affichage de la page : l'échec est journalisé et la fonction renvoie false.
 */
function storeDB($colA, $colB, $colC, $table) {
    switch ($table) {
        case 'historisation':
            $colonnes = "route_id, stop_id, retard";
            $format_bind = "sii";
            break;
        case 'etat_global':
            $colonnes = "total_retard, total_lignes, delay_moyen";
            $format_bind = "iii";
            break;
        default:
            return false;
    }

    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @new mysqli(DB_SERVERNAME, DB_USERNAME, DB_PASSWORD, DB_NAME);
    if ($conn->connect_error) {
        error_log('[tam-gtfs] Connexion BDD échouée : ' . $conn->connect_error);
        return false;
    }

    $stmt = $conn->prepare("INSERT INTO " . $table . " (" . $colonnes . ") VALUES (?, ?, ?)");
    $ok = false;
    if ($stmt) {
        $stmt->bind_param($format_bind, $colA, $colB, $colC);
        $ok = $stmt->execute();
        if (!$ok) {
            error_log('[tam-gtfs] Insertion échouée : ' . $stmt->error);
        }
        $stmt->close();
    }
    $conn->close();
    return $ok;
}

/**
 * Historise tous les retards en une seule connexion (au lieu d'une connexion
 * par ligne). Même table et mêmes colonnes que storeDB(…, 'historisation').
 */
function storeDelaysBatch(array $delays): bool {
    if (empty($delays)) {
        return true;
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = @new mysqli(DB_SERVERNAME, DB_USERNAME, DB_PASSWORD, DB_NAME);
    if ($conn->connect_error) {
        error_log('[tam-gtfs] Connexion BDD échouée : ' . $conn->connect_error);
        return false;
    }
    $stmt = $conn->prepare("INSERT INTO historisation (route_id, stop_id, retard) VALUES (?, ?, ?)");
    if (!$stmt) {
        error_log('[tam-gtfs] Préparation échouée : ' . $conn->error);
        $conn->close();
        return false;
    }
    $conn->begin_transaction();
    $ok = true;
    foreach ($delays as $d) {
        $routeId = (string)$d['route_id'];
        $stopId  = (string)$d['stop_id'];
        $retard  = (int)$d['delay'];
        $stmt->bind_param('ssi', $routeId, $stopId, $retard);
        if (!$stmt->execute()) {
            error_log('[tam-gtfs] Insertion échouée : ' . $stmt->error);
            $ok = false;
            break;
        }
    }
    $ok ? $conn->commit() : $conn->rollback();
    $stmt->close();
    $conn->close();
    return $ok;
}

$routes = loadRoutes();
$routeMeta = loadRouteMeta();
$stops = loadStops();

function fetchUrl($url, $timeoutSeconds = 10) {
    $context = stream_context_create([
        'http'  => ['timeout' => $timeoutSeconds, 'ignore_errors' => true],
        'https' => ['timeout' => $timeoutSeconds, 'ignore_errors' => true],
    ]);

    set_error_handler(function() {});
    $rawData = file_get_contents($url, false, $context);
    restore_error_handler();

    if ($rawData === false) {
        $error = error_get_last();
        $reason = $error ? $error['message'] : 'raison inconnue';
        throw new RuntimeException("Impossible de joindre l'URL « $url » : $reason");
    }

    if (empty($rawData)) {
        throw new RuntimeException("La réponse de « $url » est vide.");
    }

    if (!empty($http_response_header)) {
        $statusLine = $http_response_header[0] ?? '';
        if (preg_match('#HTTP/\S+\s+(\d+)#', $statusLine, $matches)) {
            $statusCode = (int) $matches[1];
            if ($statusCode < 200 || $statusCode >= 300) {
                throw new RuntimeException("L'URL « $url » a retourné le code HTTP $statusCode.");
            }
        }
    }

    return $rawData;
}

/**
 * Récupère un flux avec cache partagé entre tous les visiteurs.
 *  - Un flux de moins de FEED_CACHE_TTL secondes est réutilisé sans appel réseau.
 *  - Si TaM répond par une erreur (429, 5xx, vide, délai dépassé), on réutilise la
 *    dernière copie valide (jusqu'à FEED_STALE_MAX secondes) et on en informe la page.
 *  - Après un échec, on ne réessaie pas avant FEED_BACKOFF secondes, pour ne pas
 *    aggraver une limitation de débit.
 */
const FEED_CACHE_TTL = 30;
const FEED_STALE_MAX = 600;
const FEED_BACKOFF   = 20;

$gtfsStaleSince = null; // horodatage de la copie utilisée quand le flux est périmé

function fetchUrlCached(string $url): string {
    global $gtfsStaleSince;
    $dir = __DIR__ . '/cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $file = $dir . '/' . md5($url) . '.pb';
    $fail = $file . '.fail';
    $age  = is_file($file) ? time() - filemtime($file) : PHP_INT_MAX;

    if ($age < FEED_CACHE_TTL) {
        return file_get_contents($file);
    }

    $backoff = is_file($fail) && (time() - filemtime($fail)) < FEED_BACKOFF;
    if (!$backoff) {
        try {
            $raw = fetchUrl($url);
            $tmp = $file . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, $raw) !== false) {
                @rename($tmp, $file);
            }
            @unlink($fail);
            return $raw;
        } catch (RuntimeException $e) {
            @touch($fail);
            if ($age >= FEED_STALE_MAX) {
                throw $e;
            }
            error_log('[tam-gtfs] Copie en cache utilisée : ' . $e->getMessage());
        }
    }

    if ($age < FEED_STALE_MAX) {
        $gtfsStaleSince = max($gtfsStaleSince ?? 0, filemtime($file));
        return file_get_contents($file);
    }
    throw new RuntimeException("Flux indisponible et aucune copie récente en cache ($url).");
}

function emptyDelayData(): array {
    return [
        'delays' => [],
        'delaysCount' => 0,
        'ontimeCount' => 0,
        'earlyCount' => 0,
        'averageDelay' => 0,
        'ok' => false,
    ];
}

function getDelays() {
    global $routes, $routeMeta, $stops;
    $url = GTFS_RT_URL_DELAYS;

    try {
        $rawData = fetchUrlCached($url);
    } catch (RuntimeException $e) {
        gtfsError("Les données de retards sont momentanément inaccessibles.", $e->getMessage());
        return emptyDelayData();
    }

    try {
        $feed = new FeedMessage();
        $feed->mergeFromString($rawData);
    } catch (Exception $e) {
        gtfsError("Les données de retards n'ont pas pu être décodées.", $e->getMessage());
        return emptyDelayData();
    }

    $delays = [];
    $delaysCount = 0;
    $ontimeCount = 0;
    $earlyCount = 0;
    $totalDelay = 0;

    try {
        foreach ($feed->getEntity() as $entity) {
            if ($entity->hasTripUpdate()) {
                $tripUpdate = $entity->getTripUpdate();
                $routeId = $tripUpdate->getTrip()->getRouteId();
                $stopTimeUpdates = $tripUpdate->getStopTimeUpdate();

                // Vérifier que l'array getStopTimeUpdate() n'est pas vide avant d'y accéder
                if (!empty($stopTimeUpdates) && (count($stopTimeUpdates) > 0)) {
                    $stopTimeUpdate = $stopTimeUpdates[0]; // Récupérer le premier élément
                    if (is_null($stopTimeUpdate->getDeparture())) {
                        $delay = 0;
                        $scheduledDeparture = 0;
                    } else {
                        $delay = $stopTimeUpdate->getDeparture()->getDelay();
                        $scheduledDeparture = $stopTimeUpdate->getDeparture()->getTime();
                    }
                    $stopId = $stopTimeUpdate->getStopId();

                    // Calcul de l'heure de départ estimée
                    $estimatedDeparture = $scheduledDeparture + $delay;
                    $scheduledDepartureFormatted = date("H:i", $scheduledDeparture);
                    $estimatedDepartureFormatted = date("H:i", $estimatedDeparture);

                    // Obtenir les noms de la ligne et de l'arrêt
                    $routeName = isset($routes[$routeId]) ? $routes[$routeId] : $routeId;
                    $stopName = $stops[$stopId] ?? 'Arrêt non référencé';
                    $meta = $routeMeta[$routeId] ?? null;

                    // Ajouter au tableau des retards
                    $delays[] = [
                        'route' => $routeName,
                        'route_id' => $routeId,
                        'route_short' => $meta['short'] ?? $routeId,
                        'route_long' => $meta['long'] ?? '',
                        'route_color' => $meta['color'] ?? '#10202E',
                        'route_text' => $meta['text'] ?? '#FFFFFF',
                        'route_type' => $meta['type'] ?? 3,
                        'stop' => $stopName,
                        'stop_id' => $stopId,
                        'delay' => $delay,
                        'scheduled_departure' => $scheduledDepartureFormatted,
                        'estimated_departure' => $estimatedDepartureFormatted
                    ];

                    // Décompte des lignes en retard, à l'heure et en avance
                    if ($delay > 0) {
                        $delaysCount++;
                        $totalDelay += $delay;
                    } elseif ($delay == 0) {
                        $ontimeCount++;
                    } elseif ($delay < 0) {
                        $earlyCount++;
                    }
                }
            }
        }

    } catch (Exception $e) {
        gtfsError("Les données de retards sont illisibles.", $e->getMessage());
        return emptyDelayData();
    }

    usort($delays, function($a, $b) {
        $routeComparison = strnatcasecmp($a['route_short'], $b['route_short']);
        if ($routeComparison === 0) {
            return strcmp($a['stop'], $b['stop']);
        }
        return $routeComparison;
    });

    $averageDelay = $delaysCount > 0 ? $totalDelay / $delaysCount : 0;

    return [
        'delays' => $delays,
        'delaysCount' => $delaysCount,
        'ontimeCount' => $ontimeCount,
        'earlyCount' => $earlyCount,
        'averageDelay' => $averageDelay,
        'ok' => true,
    ];
}

function getServiceAlerts() {
    $url = GTFS_RT_URL_ALERTS;

    try {
        $rawData = fetchUrlCached($url);
    } catch (RuntimeException $e) {
        gtfsError("Les alertes de service sont momentanément inaccessibles.", $e->getMessage());
        return [];
    }

    try {
        $feed = new FeedMessage();
        $feed->mergeFromString($rawData);
    } catch (Exception $e) {
        gtfsError("Les alertes de service n'ont pas pu être décodées.", $e->getMessage());
        return [];
    }

    $alerts = [];
    foreach ($feed->getEntity() as $entity) {
        if ($entity->hasAlert()) {
            $alert = $entity->getAlert();

            $alertHeader = (null !== $alert->getHeaderText() && count($alert->getHeaderText()->getTranslation()) > 0)
                ? $alert->getHeaderText()->getTranslation()[0]->getText()
                : "";

            $alertDescription = (null !== $alert->getDescriptionText() && count($alert->getDescriptionText()->getTranslation()) > 0)
                ? $alert->getDescriptionText()->getTranslation()[0]->getText()
                : "";

            $alerts[] = [
                'header' => $alertHeader,
                'description' => $alertDescription
            ];
        }
    }

    return $alerts;
}
