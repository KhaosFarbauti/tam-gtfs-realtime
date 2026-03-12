<?php
include 'config.php';
require 'GPBMetadata/GtfsRealtime.php';

function requireAllPhpFiles($directory) {
    foreach (glob($directory . '/*.php') as $filename) {
        require $filename;
    }

    foreach (glob($directory . '/*', GLOB_ONLYDIR) as $subdir) {
        requireAllPhpFiles($subdir);
    }
}

requireAllPhpFiles(__DIR__ .'/Transit_realtime');


use \Transit_realtime\FeedMessage;

function storeDB($colA, $colB, $colC, $table) {
	$servername = DB_SERVERNAME;
	$username = DB_USERNAME;
	$password = DB_PASSWORD;
	$dbname = DB_NAME;

    $conn = new mysqli($servername, $username, $password, $dbname);

    if ($conn->connect_error) {
        die("Connexion échouée : " . $conn->connect_error);
    }

	$colonnes = "";
	switch($table) {
		case 'historisation':
			$colonnes = "route_id, stop_id, retard";
			$format_bind = "sii";
			break;
		case 'etat_global':
			$colonnes = "total_retard, total_lignes, delay_moyen";
			$format_bind = "iii";
			break;
	}

	$stmt = $conn->prepare("INSERT INTO ".$table." (".$colonnes.") VALUES (?, ?, ?)");
	$stmt->bind_param($format_bind, $colA, $colB, $colC);

    if (!$stmt->execute()) {
        echo "Erreur : " . $stmt->error;
    }

    $stmt->close();
    $conn->close();
}

function loadRoutes($filename) {
    $routes = [];
    if (($handle = fopen($filename, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $routeId = $data[array_search('route_id', $header)];
			$routeShortName = $data[array_search('route_short_name', $header)];
            $routeName = $data[array_search('route_long_name', $header)];
            $routes[$routeId] = "(".$routeShortName.") ".$routeName;
        }
        fclose($handle);
    }
    return $routes;
}

function loadStops($filename) {
    $stops = [];
    if (($handle = fopen($filename, "r")) !== FALSE) {
        $header = fgetcsv($handle, 1000, ",");
        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $stopId = $data[array_search('stop_id', $header)];
            $stopName = $data[array_search('stop_name', $header)];
            $stops[$stopId] = $stopName;
        }
        fclose($handle);
    }
    return $stops;
}

$routes = loadRoutes(__DIR__ .'/gtfs_extract/routes.txt');
$stops = loadStops(__DIR__ .'/gtfs_extract/stops.txt');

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

function getDelays() {
    global $routes, $stops;
    $url = GTFS_RT_URL_DELAYS;

    try {
        $rawData = fetchUrl($url);
    } catch (RuntimeException $e) {
        echo "<p>Erreur réseau (retards) : " . htmlspecialchars($e->getMessage()) . "</p>";
        return [];
    }

    try {
        $feed = new FeedMessage();
        $feed->mergeFromString($rawData);
    } catch (Exception $e) {
        echo "<p>Erreur : échec du décodage des données GTFS-RT - " . htmlspecialchars($e->getMessage()) . "</p>";
        return [];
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
                    $stopName = isset($stops[$stopId]) ? $stops[$stopId] : $stopId;

                    // Ajouter au tableau des retards
                    $delays[] = [
						'route' => $routeName,
						'route_id' => $routeId,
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
        echo "<p>Erreur lors de la lecture des données de retards : " . htmlspecialchars($e->getMessage()) . "</p>";
        return [];
    }
	
    usort($delays, function($a, $b) {
        $routeComparison = strcmp($a['route'], $b['route']);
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
		'averageDelay' => $averageDelay
    ];
}

function getServiceAlerts() {
    $url = GTFS_RT_URL_ALERTS;

    try {
        $rawData = fetchUrl($url);
    } catch (RuntimeException $e) {
        echo "<p>Erreur réseau (alertes) : " . htmlspecialchars($e->getMessage()) . "</p>";
        return [];
    }

    try {
        $feed = new FeedMessage();
        $feed->mergeFromString($rawData);
    } catch (Exception $e) {
        echo "<p>Erreur : échec du décodage des données GTFS-RT - " . htmlspecialchars($e->getMessage()) . "</p>";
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

function getLignes() {
    $routes = loadRoutes('gtfs_extract/routes.txt');
	$lignes = array_keys($routes);
	sort($lignes, SORT_NATURAL);
	return $lignes;
}

?>