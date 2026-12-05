<?php
require __DIR__ . '/includes/bootstrap.php';

$delayData     = getDelays();
$delays        = $delayData['delays'];
$delaysCount   = $delayData['delaysCount'];
$ontimeCount   = $delayData['ontimeCount'];
$earlyCount    = $delayData['earlyCount'];
$averageSecs   = (int)round($delayData['averageDelay']);
$averageDelay  = (int)round($delayData['averageDelay'] / 60); // minutes, valeur historisée
$alerts        = getServiceAlerts();
$total         = $delaysCount + $ontimeCount + $earlyCount;

// Historisation (inchangée : un état global + un relevé par arrêt à chaque visite)
if ($delayData['ok']) {
    storeDB($delaysCount, $total, $averageDelay, 'etat_global');
    storeDelaysBatch($delays);
}

// Alertes : on retire les doublons exacts (le flux en publie souvent plusieurs copies)
$uniqueAlerts = [];
foreach ($alerts as $a) {
    $uniqueAlerts[md5($a['header'] . '|' . $a['description'])] = $a;
}
$alerts = array_values($uniqueAlerts);

// Lignes les plus perturbées : moyenne des retards en cours, par ligne
$byRoute = [];
foreach ($delays as $d) {
    if ($d['delay'] <= 0) continue;
    $r = &$byRoute[$d['route_id']];
    $r ??= ['d' => $d, 'count' => 0, 'sum' => 0, 'max' => 0];
    $r['count']++;
    $r['sum'] += $d['delay'];
    $r['max']  = max($r['max'], $d['delay']);
    unset($r);
}
foreach ($byRoute as &$r) { $r['avg'] = $r['sum'] / $r['count']; }
unset($r);
uasort($byRoute, fn($a, $b) => $b['avg'] <=> $a['avg']);
$worst   = array_slice($byRoute, 0, 8, true);
$maxAvg  = $worst ? max(array_column($worst, 'avg')) : 1;

$pct = fn($n) => $total > 0 ? $n / $total * 100 : 0;
$latePct = (int)round($pct($delaysCount));

// Bandeau d'en-tête
ob_start();
?>
<div class="hero__lead">
    <h1 class="hero__title">Le réseau en ce moment</h1>
    <?php if ($total > 0): ?>
    <p class="hero__figure">
        <span class="hero__num"><?= $latePct ?><small>&nbsp;%</small></span>
        <span class="hero__caption">des bus et tramways<br>sont en retard</span>
    </p>
    <div class="split" role="img" aria-label="<?= h("$delaysCount en retard, $ontimeCount à l'heure, $earlyCount en avance") ?>">
        <span class="split__seg split__seg--late"   style="flex-basis:<?= $pct($delaysCount) ?>%"></span>
        <span class="split__seg split__seg--ontime" style="flex-basis:<?= $pct($ontimeCount) ?>%"></span>
        <span class="split__seg split__seg--early"  style="flex-basis:<?= $pct($earlyCount) ?>%"></span>
    </div>
    <ul class="legend">
        <li><i class="dot dot--late"></i><b><?= $delaysCount ?></b> en retard</li>
        <li><i class="dot dot--ontime"></i><b><?= $ontimeCount ?></b> à l'heure</li>
        <li><i class="dot dot--early"></i><b><?= $earlyCount ?></b> en avance</li>
    </ul>
    <?php else: ?>
    <p class="hero__empty">Aucune donnée disponible pour le moment.</p>
    <?php endif; ?>
</div>
<dl class="hero__stats">
    <div>
        <dt>Retard moyen</dt>
        <dd><?= $delaysCount > 0 ? h(formatDelay($averageSecs, false)) : '—' ?></dd>
        <dd class="hero__note">parmi les véhicules en retard</dd>
    </div>
    <div>
        <dt>Véhicules suivis</dt>
        <dd><?= $delayData['ok'] ? $total : '—' ?></dd>
        <dd class="hero__note">bus et tramways en circulation</dd>
    </div>
    <div>
        <dt>Dernière mise à jour</dt>
        <dd><?= date('H:i:s') ?></dd>
        <dd class="hero__note"><a class="link-light" href="index.php">Actualiser</a></dd>
    </div>
</dl>
<?php
$hero = ob_get_clean();

renderHead('', 'accueil', $hero);
renderErrors();
?>

<?php if (!empty($alerts)): ?>
<section class="section" aria-labelledby="t-alertes">
    <div class="section__head">
        <h2 id="t-alertes">Alertes en cours <span class="count"><?= count($alerts) ?></span></h2>
        <p>Perturbations signalées par le réseau (travaux, déviations, interruptions).</p>
    </div>
    <ul class="alerts">
        <?php foreach ($alerts as $alert): ?>
        <?php $long = mb_strlen($alert['description']) > 240; ?>
        <li class="alert">
            <svg class="alert__icon" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><path d="M12 3 2.5 20h19L12 3Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M12 10v4.5M12 17.2v.1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            <div class="alert__body">
                <h3><?= h($alert['header'] ?: 'Information réseau') ?></h3>
                <?php if ($long): ?>
                    <details>
                        <summary><?= h(mb_substr($alert['description'], 0, 200)) ?>… <span class="more">Lire la suite</span></summary>
                        <p><?= nl2br(h($alert['description'])) ?></p>
                    </details>
                <?php elseif ($alert['description'] !== ''): ?>
                    <p><?= nl2br(h($alert['description'])) ?></p>
                <?php endif; ?>
            </div>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="section" aria-labelledby="t-lignes">
    <div class="section__head">
        <h2 id="t-lignes">Lignes les plus perturbées</h2>
        <p>Classées par retard moyen des véhicules actuellement en retard.</p>
    </div>
    <?php if ($worst): ?>
    <ol class="ranking">
        <?php foreach ($worst as $r): $d = $r['d']; $lvl = delayLevel((int)round($r['avg'])); ?>
        <li class="ranking__row">
            <?= lineBadge($d['route_short'], $d['route_color'], $d['route_text']) ?>
            <span class="ranking__name"><?= h($d['route_long'] ?: $d['route']) ?></span>
            <span class="ranking__bar" aria-hidden="true"><i class="lvl-<?= $lvl ?>" style="width:<?= max(4, $r['avg'] / $maxAvg * 100) ?>%"></i></span>
            <span class="ranking__val"><b><?= h(formatDelay((int)round($r['avg']), false)) ?></b>
                <small><?= $r['count'] ?> <?= pluralize($r['count'], 'véhicule', 'véhicules') ?></small></span>
        </li>
        <?php endforeach; ?>
    </ol>
    <p class="section__cta"><a class="btn" href="retards.php">Voir tous les retards</a> <a class="btn btn--ghost" href="graphiques.php">Consulter les statistiques</a></p>
    <?php elseif ($delayData['ok']): ?>
    <div class="empty">
        <h3>Aucun retard en cours</h3>
        <p>Tous les véhicules suivis circulent à l'heure ou en avance.</p>
    </div>
    <?php else: ?>
    <div class="empty"><p>Le classement s'affichera dès que les données seront de nouveau disponibles.</p></div>
    <?php endif; ?>
</section>

<?php renderFoot(); ?>
