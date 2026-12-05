<?php
require __DIR__ . '/includes/bootstrap.php';

$delayData = getDelays();
$all       = array_values(array_filter($delayData['delays'], fn($d) => $d['delay'] != 0));

$filters = [
    'all'    => ['label' => 'Tous les écarts',    'test' => fn($d) => true],
    'late'   => ['label' => 'Retards',            'test' => fn($d) => $d['delay'] > 0],
    'over60' => ['label' => 'Plus de 60 s',       'test' => fn($d) => $d['delay'] > 60],
    'early'  => ['label' => 'Avances',            'test' => fn($d) => $d['delay'] < 0],
];
$current = $_GET['delayFilter'] ?? 'all';
if (!isset($filters[$current])) $current = 'all';

$rows = array_values(array_filter($all, $filters[$current]['test']));

// Compteurs par filtre
$counts = [];
foreach ($filters as $k => $f) $counts[$k] = count(array_filter($all, $f['test']));

// Lignes présentes (pour le sélecteur)
$lines = [];
foreach ($all as $d) {
    $lines[$d['route_id']] = $d;
}
uasort($lines, fn($a, $b) => strnatcasecmp($a['route_short'], $b['route_short']));

renderHead('Retards', 'retards',
    '<div class="hero__lead hero__lead--page"><h1 class="hero__title">Retards en temps réel</h1>'
    . '<p class="hero__intro">Prochain départ de chaque véhicule en circulation, comparé à l\'horaire prévu. Les véhicules pile à l\'heure ne sont pas listés.</p></div>');
renderErrors();
?>

<section class="section" aria-label="Liste des retards">
    <div class="toolbar">
        <nav class="chips" aria-label="Filtrer par écart">
            <?php foreach ($filters as $k => $f): ?>
            <a class="chip<?= $k === $current ? ' is-active' : '' ?>" href="?delayFilter=<?= h($k) ?>"<?= $k === $current ? ' aria-current="true"' : '' ?>>
                <?= h($f['label']) ?> <span><?= $counts[$k] ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <div class="toolbar__fields">
            <label class="field">
                <span class="sr-only">Rechercher un arrêt</span>
                <input type="search" id="q" placeholder="Rechercher un arrêt" autocomplete="off">
            </label>
            <label class="field">
                <span class="sr-only">Filtrer par ligne</span>
                <select id="line">
                    <option value="">Toutes les lignes</option>
                    <?php foreach ($lines as $id => $d): ?>
                    <option value="<?= h($id) ?>"><?= h($d['route_short'] . ' – ' . $d['route_long']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
    </div>

    <?php if (!empty($rows)): ?>
    <p class="result-count" id="result-count" aria-live="polite"><b><?= count($rows) ?></b> <?= pluralize(count($rows), 'résultat', 'résultats') ?></p>
    <div class="table-wrap">
        <table class="table" id="delays">
            <thead>
                <tr>
                    <th scope="col" data-sort="text">Ligne</th>
                    <th scope="col" data-sort="text">Arrêt</th>
                    <th scope="col" data-sort="num" aria-sort="none">Écart</th>
                    <th scope="col" data-sort="text">Horaire prévu</th>
                    <th scope="col" data-sort="text">Départ estimé</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $d): $lvl = delayLevel((int)$d['delay']); ?>
                <tr data-route="<?= h($d['route_id']) ?>" data-stop="<?= h(mb_strtolower($d['stop'])) ?>">
                    <td data-label="Ligne" data-value="<?= h($d['route_short']) ?>">
                        <div class="cell-line">
                            <?= lineBadge($d['route_short'], $d['route_color'], $d['route_text']) ?>
                            <span class="cell-sub"><?= h($d['route_long']) ?></span>
                        </div>
                    </td>
                    <td data-label="Arrêt" data-value="<?= h($d['stop']) ?>"><?= h($d['stop']) ?></td>
                    <td data-label="Écart" data-value="<?= (int)$d['delay'] ?>"><span class="pill lvl-<?= $lvl ?>" title="<?= h(delayLevelLabel($lvl)) ?>"><?= h(formatDelay((int)$d['delay'])) ?></span></td>
                    <td data-label="Horaire prévu" data-value="<?= h($d['scheduled_departure']) ?>" class="num"><?= h($d['scheduled_departure']) ?></td>
                    <td data-label="Départ estimé" data-value="<?= h($d['estimated_departure']) ?>" class="num"><b><?= h($d['estimated_departure']) ?></b></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="empty" id="no-match" hidden>
        <h3>Aucun résultat</h3>
        <p>Modifiez la recherche ou choisissez une autre ligne.</p>
    </div>
    <?php elseif ($delayData['ok']): ?>
    <div class="empty">
        <h3>Aucun écart à afficher</h3>
        <p><?= $current === 'all' ? 'Tous les véhicules suivis sont à l\'heure.' : 'Aucun véhicule ne correspond à ce filtre pour le moment.' ?></p>
        <?php if ($current !== 'all'): ?><p><a class="btn btn--ghost" href="retards.php">Afficher tous les écarts</a></p><?php endif; ?>
    </div>
    <?php endif; ?>
</section>

<?php renderFoot(['assets/js/app.js']); ?>
