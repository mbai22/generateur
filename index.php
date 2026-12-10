<?php
/*
 * Tableau de bord — disposition calquée sur la maquette fournie :
 *   ligne 1 : 3 indicateurs avec mini-histogramme
 *   ligne 2 : jauge (objectif) · pourcentage + légende (mentions) · répartition par formation
 *   ligne 3 : deux « pilules » avec anneau de progression · carte d'appel à l'action
 */
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$pdo = db();
$annee = date('Y');
$moisCourant = date('Y-m');
$moisPrecedent = date('Y-m', strtotime('first day of last month'));
$nomsMois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

// Séries mensuelles (6 derniers mois) d'après la date de délivrance.
$mois = [];
for ($i = 5; $i >= 0; $i--) {
    $mois[date('Y-m', strtotime("first day of -$i month"))] = ['attestations' => 0, 'sessions' => 0];
}
$rows = $pdo->query(
    "SELECT SUBSTR(l.date_delivrance, 1, 7) AS m, COUNT(DISTINCT l.id) AS sessions, COUNT(a.id) AS attestations
     FROM lots l LEFT JOIN attestations a ON a.lot_id = l.id AND a.annulee_le IS NULL
     WHERE l.date_delivrance >= '" . array_key_first($mois) . "-01'
     GROUP BY SUBSTR(l.date_delivrance, 1, 7)"
)->fetchAll();
foreach ($rows as $r) {
    if (isset($mois[$r['m']])) {
        $mois[$r['m']] = ['attestations' => (int) $r['attestations'], 'sessions' => (int) $r['sessions']];
    }
}

$total      = (int) $pdo->query('SELECT COUNT(*) FROM attestations WHERE annulee_le IS NULL')->fetchColumn();
$cetteAnnee = (int) $pdo->query("SELECT COUNT(*) FROM attestations a JOIN lots l ON l.id = a.lot_id WHERE a.annulee_le IS NULL AND l.date_delivrance >= '$annee-01-01'")->fetchColumn();
$sessions   = (int) $pdo->query('SELECT COUNT(*) FROM lots')->fetchColumn();
$sessionsAn = (int) $pdo->query("SELECT COUNT(*) FROM lots WHERE date_delivrance >= '$annee-01-01'")->fetchColumn();
$objectif   = max(1, (int) ($CONFIG['objectif_annuel'] ?? 200));
$ceMois     = $mois[$moisCourant]['attestations'];
$objectifMois = max(1, (int) ceil($objectif / 12));

// Mentions
$mentions = $pdo->query(
    "SELECT COALESCE(NULLIF(TRIM(mention), ''), 'Sans mention') AS libelle, COUNT(*) AS nb
     FROM attestations WHERE annulee_le IS NULL GROUP BY COALESCE(NULLIF(TRIM(mention), ''), 'Sans mention') ORDER BY nb DESC"
)->fetchAll();
$sansMention = 0;
foreach ($mentions as $m) {
    if ($m['libelle'] === 'Sans mention') {
        $sansMention = (int) $m['nb'];
    }
}
$pctMention = $total ? round(($total - $sansMention) / $total * 100) : 0;

// Répartition par formation
$parFormation = $pdo->query(
    "SELECT l.formation AS nom, COUNT(a.id) AS nb
     FROM lots l JOIN attestations a ON a.lot_id = l.id AND a.annulee_le IS NULL
     GROUP BY l.formation ORDER BY nb DESC LIMIT 5"
)->fetchAll();

$derniere = $pdo->query(
    'SELECT l.*, (SELECT COUNT(*) FROM attestations a WHERE a.lot_id = l.id AND a.annulee_le IS NULL) AS nb FROM lots l ORDER BY l.id DESC LIMIT 1'
)->fetch();
// Suivi des remises (lots validés seulement) et travail en attente.
$suivi = ['a_imprimer' => 0, 'imprimee' => 0, 'remise' => 0];
foreach ($pdo->query("SELECT a.statut, COUNT(*) AS nb FROM attestations a JOIN lots l ON l.id = a.lot_id
                      WHERE a.annulee_le IS NULL AND l.valide_le IS NOT NULL GROUP BY a.statut") as $r) {
    $suivi[$r['statut']] = (int) $r['nb'];
}
$totalSuivi = array_sum($suivi);
$aValider = (int) $pdo->query('SELECT COUNT(*) FROM lots WHERE valide_le IS NULL')->fetchColumn();
$sansDates = (int) $pdo->query('SELECT COUNT(*) FROM lots WHERE date_debut IS NULL')->fetchColumn();

// Par partenaire
$parPartenaire = $pdo->query(
    "SELECT COALESCE(NULLIF(l.partenaire, ''), 'Sans partenaire') AS nom, COUNT(a.id) AS nb,
            SUM(CASE WHEN a.statut = 'remise' THEN 1 ELSE 0 END) AS remises
     FROM lots l JOIN attestations a ON a.lot_id = l.id AND a.annulee_le IS NULL
     GROUP BY COALESCE(NULLIF(l.partenaire, ''), 'Sans partenaire') ORDER BY nb DESC LIMIT 6"
)->fetchAll();
$maxPartenaire = max(1, ...array_map(fn($p) => (int) $p['nb'], $parPartenaire ?: [['nb' => 1]]));

$derniersNoms = $pdo->query('SELECT nom FROM attestations WHERE annulee_le IS NULL ORDER BY id DESC LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);

/** Mini-histogramme des 6 derniers mois, une seule série. */
function mini_barres(array $mois, string $cle, string $teinte): string
{
    $libelles = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $max = max(1, max(array_column($mois, $cle)));
    $html = '<div class="mini-barres ' . $teinte . '" role="img" aria-label="Évolution sur 6 mois">';
    foreach ($mois as $m => $val) {
        $h = $val[$cle] ? max(12, round($val[$cle] / $max * 100)) : 6;
        $titre = $libelles[(int) substr($m, 5, 2) - 1] . ' ' . substr($m, 0, 4) . ' : ' . $val[$cle];
        $html .= '<span style="height:' . $h . '%" title="' . e($titre) . '"></span>';
    }
    return $html . '</div>';
}

function variation(int $actuel, int $precedent): string
{
    if ($precedent === 0) {
        return $actuel > 0
            ? '<span class="hausse">▲ ' . $actuel . '</span> ce mois-ci'
            : '<span class="neutre">●</span> aucune ce mois-ci';
    }
    $pct = round(($actuel - $precedent) / $precedent * 100);
    return ($pct >= 0 ? '<span class="hausse">▲ ' : '<span class="baisse">▼ ') . abs($pct) . ' %</span> par rapport au mois dernier';
}

/** Anneau de progression (pilules du bas). */
function anneau(float $ratio, string $texte, string $classe): string
{
    $c = 2 * M_PI * 22;
    $plein = round($c * max(0, min(1, $ratio)), 1);
    return '<div class="anneau ' . $classe . '"><svg viewBox="0 0 54 54" aria-hidden="true">'
        . '<circle cx="27" cy="27" r="22" class="anneau-fond"/>'
        . '<circle cx="27" cy="27" r="22" class="anneau-plein" stroke-dasharray="' . $plein . ' ' . round($c, 1) . '" transform="rotate(-90 27 27)"/>'
        . '</svg><span>' . e($texte) . '</span></div>';
}

page('Tableau de bord', 'accueil', function () use (
    $mois, $moisCourant, $moisPrecedent, $total, $cetteAnnee, $sessions, $sessionsAn, $objectif, $ceMois, $objectifMois,
    $mentions, $pctMention, $parFormation, $derniere, $derniersNoms, $annee, $nomsMois,
    $suivi, $totalSuivi, $aValider, $sansDates, $parPartenaire, $maxPartenaire
) {
    $pctObjectif = min(100, round($cetteAnnee / $objectif * 100));
    $arc = M_PI * 80;                                  // demi-cercle de rayon 80
    $totalFormations = max(1, array_sum(array_column($parFormation, 'nb')));
    $maxFormation = max(1, (int) ($parFormation[0]['nb'] ?? 1));
    $nuances = ['n1', 'n2', 'n3', 'n4', 'n5'];          // du plus foncé au plus clair (selon le rang en volume)
    ?>
    <div class="tdb-entete">
        <h1>Tableau de bord</h1>
        <a class="btn" href="generer.php">Nouvelles attestations</a>
    </div>

    <!-- Mobile : carte principale et raccourcis -->
    <section class="m-carte-principale mobile-seul" aria-label="Résumé">
        <div class="m-cp-haut">
            <div><div class="m-cp-titre">Attestations délivrées</div><div class="m-cp-sous">M2E École Polytechnique</div></div>
            <a class="m-cp-fleche" href="historique.php" aria-label="Voir l'historique">↗</a>
        </div>
        <div class="m-cp-chiffre"><?= $total ?></div>
        <div class="m-cp-bas">
            <div><small>En <?= e($annee) ?></small><b><?= $cetteAnnee ?> / <?= $objectif ?></b></div>
            <div><small>Sessions</small><b><?= $sessions ?></b></div>
            <a class="m-cp-bouton" href="generer.php">Nouvelle promo</a>
        </div>
    </section>
    <div class="m-section mobile-seul"><h2>Raccourcis</h2></div>
    <nav class="m-raccourcis mobile-seul" aria-label="Raccourcis">
        <a href="generer.php"><span class="t1"><?= icone('generer') ?></span>Générer</a>
        <a href="import.php"><span class="t2"><?= icone('importer') ?></span>Importer</a>
        <a href="historique.php"><span class="t1"><?= icone('historique') ?></span>Historique</a>
        <a href="export.php"><span class="t2"><?= icone('exporter') ?></span>Excel</a>
    </nav>
    <div class="m-section mobile-seul"><h2>Indicateurs</h2></div>

    <!-- Ligne 1 : indicateurs -->
    <div class="tdb-kpis">
        <div class="tdb-carte kpi">
            <div class="kpi-libelle">Attestations délivrées</div>
            <div class="kpi-corps">
                <div class="kpi-valeur"><?= $total ?><small> au total</small></div>
                <?= mini_barres($mois, 'attestations', 'bleu') ?>
            </div>
            <div class="kpi-delta"><?= variation($mois[$moisCourant]['attestations'], $mois[$moisPrecedent]['attestations']) ?></div>
        </div>
        <div class="tdb-carte kpi">
            <div class="kpi-libelle">Participants formés en <?= e($annee) ?></div>
            <div class="kpi-corps">
                <div class="kpi-valeur"><?= $cetteAnnee ?><small>/<?= $objectif ?></small></div>
                <?= mini_barres($mois, 'attestations', 'or') ?>
            </div>
            <div class="kpi-delta"><span class="hausse"><?= $pctObjectif ?> %</span> de l'objectif annuel</div>
        </div>
        <div class="tdb-carte kpi">
            <div class="kpi-libelle">Sessions de formation</div>
            <div class="kpi-corps">
                <div class="kpi-valeur"><?= $sessions ?><small> sessions</small></div>
                <?= mini_barres($mois, 'sessions', 'bleu') ?>
            </div>
            <div class="kpi-delta"><span class="hausse"><?= $sessionsAn ?></span> en <?= e($annee) ?></div>
        </div>
    </div>

    <!-- Ligne 2 -->
    <div class="tdb-milieu">
        <div class="tdb-carte centre-carte">
            <div class="carte-titre">Objectif annuel <?= e($annee) ?></div>
            <div class="grand-chiffre"><?= $pctObjectif ?><small>%</small></div>
            <div class="jauge">
                <svg viewBox="0 0 200 110" role="img" aria-label="<?= $cetteAnnee ?> attestations sur <?= $objectif ?>">
                    <path d="M20 100 A80 80 0 0 1 180 100" fill="none" class="jauge-fond" stroke-width="30"/>
                    <path d="M20 100 A80 80 0 0 1 180 100" fill="none" class="jauge-plein" stroke-width="30"
                          stroke-dasharray="<?= round($arc * $pctObjectif / 100, 1) ?> <?= round($arc, 1) ?>"><title><?= $cetteAnnee ?> / <?= $objectif ?></title></path>
                </svg>
            </div>
            <div class="petit-pied">Reste à délivrer <strong><?= max(0, $objectif - $cetteAnnee) ?></strong></div>
        </div>

        <div class="tdb-carte centre-carte">
            <div class="carte-titre">Attestations avec mention</div>
            <div class="grand-chiffre"><?= $pctMention ?><small>%</small></div>
            <ul class="legende">
                <?php if (!$mentions): ?>
                    <li><span class="point n5"></span>Aucune donnée<b>—</b></li>
                <?php endif; ?>
                <?php foreach (array_slice($mentions, 0, 3) as $i => $m): ?>
                    <li><span class="point <?= $m['libelle'] === 'Sans mention' ? 'gris' : $nuances[$i] ?>"></span><?= e($m['libelle']) ?><b><?= round($m['nb'] / max(1, $total) * 100) ?>%</b></li>
                <?php endforeach; ?>
            </ul>
            <a class="btn contour" href="historique.php">Voir l'historique</a>
        </div>

        <div class="tdb-carte repartition-carte">
            <div class="rep-texte">
                <div class="carte-titre">Attestations par formation</div>
                <p class="sous-titre">Part de chaque formation dans les attestations délivrées par M2E.</p>
                <ul class="legende">
                    <?php if (!$parFormation): ?>
                        <li><span class="point n5"></span>Aucune attestation<b>—</b></li>
                    <?php endif; ?>
                    <?php foreach ($parFormation as $i => $f): ?>
                        <li><span class="point <?= $nuances[$i] ?>"></span><?= e($f['nom']) ?><b><?= round($f['nb'] / $totalFormations * 100) ?>%</b></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="rep-visuel" role="img" aria-label="Répartition des attestations par formation">
                <?php foreach ($parFormation as $i => $f): $h = max(10, round($f['nb'] / $maxFormation * 100)); ?>
                    <div class="colonne" title="<?= e($f['nom']) ?> : <?= (int) $f['nb'] ?>">
                        <?php if ($i === 0): ?>
                            <div class="badge"><span><?= e($f['nom']) ?><small>Plus demandée</small></span><b><?= round($f['nb'] / $totalFormations * 100) ?>%</b></div>
                        <?php endif; ?>
                        <div class="col-barre <?= $nuances[$i] ?>" style="height:<?= $h ?>%"></div>
                        <div class="col-nom"><?= e(mb_substr($f['nom'], 0, 4)) ?>.</div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$parFormation): ?><p class="sous-titre vide">Le graphique apparaîtra après la première génération.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Suivi -->
    <div class="tdb-suivi">
        <div class="carte-tdb">
            <div class="entete-carte">
                <h2>Suivi des remises</h2>
                <span class="sous-titre"><?= $totalSuivi ?> attestation(s) validée(s)</span>
            </div>
            <div class="barre-empilee" role="img" aria-label="<?= $suivi['a_imprimer'] ?> à imprimer, <?= $suivi['imprimee'] ?> imprimées, <?= $suivi['remise'] ?> remises">
                <?php foreach (['a_imprimer' => 'À imprimer', 'imprimee' => 'Imprimées', 'remise' => 'Remises'] as $cle => $lib): ?>
                    <?php if ($suivi[$cle]): ?><span class="seg <?= $cle ?>" style="flex: <?= $suivi[$cle] ?>"></span><?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$totalSuivi): ?><span class="seg vide" style="flex: 1"></span><?php endif; ?>
            </div>
            <ul class="legende-suivi">
                <?php foreach (['a_imprimer' => 'À imprimer', 'imprimee' => 'Imprimées, pas encore remises', 'remise' => 'Remises aux apprenants'] as $cle => $lib): ?>
                    <li><span class="puce <?= $cle ?>"></span><?= e($lib) ?><strong><?= $suivi[$cle] ?></strong></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($aValider || $sansDates): ?>
                <div class="a-faire">
                    <?php if ($aValider): ?><a href="historique.php?etat=a_valider"><strong><?= $aValider ?></strong> lot(s) à valider</a><?php endif; ?>
                    <?php if ($sansDates): ?><a href="historique.php?etat=sans_dates"><strong><?= $sansDates ?></strong> lot(s) sans dates de formation</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="carte-tdb">
            <div class="entete-carte">
                <h2>Par partenaire</h2>
                <span class="sous-titre">attestations délivrées</span>
            </div>
            <?php if (!$parPartenaire): ?>
                <p class="sous-titre vide">Aucune attestation pour le moment.</p>
            <?php else: ?>
                <ul class="barres-partenaires">
                    <?php foreach ($parPartenaire as $p): ?>
                        <li>
                            <a href="historique.php?partenaire=<?= e(rawurlencode($p['nom'] === 'Sans partenaire' ? '-' : $p['nom'])) ?>"><?= e($p['nom']) ?></a>
                            <span class="piste"><span style="width: <?= round($p['nb'] / $maxPartenaire * 100) ?>%"></span></span>
                            <strong><?= (int) $p['nb'] ?></strong>
                            <span class="muted"><?= (int) $p['remises'] ?> remise(s)</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Ligne 3 -->
    <div class="tdb-bas">
        <div class="pilules">
            <a class="pilule sombre" href="<?= $derniere ? 'lot.php?id=' . (int) $derniere['id'] : 'generer.php' ?>">
                <?= anneau($derniere ? 1 : 0, $derniere ? (string) $derniere['nb'] : '0', 'or') ?>
                <div>
                    <div class="pilule-titre">Dernière session<?= $derniere ? ' : ' . e($derniere['formation']) : '' ?></div>
                    <div class="pilule-texte"><?= $derniere ? (int) $derniere['nb'] . ' participant(s), attestations délivrées le ' . e(date_fr($derniere['date_delivrance'])) : 'Aucune session enregistrée pour le moment' ?></div>
                </div>
            </a>
            <a class="pilule claire" href="historique.php">
                <?= anneau($ceMois / $objectifMois, (string) $ceMois, 'bleu') ?>
                <div>
                    <div class="pilule-titre">Attestations en <?= e($nomsMois[(int) date('n') - 1]) ?></div>
                    <div class="pilule-texte">Objectif mensuel indicatif : <?= $objectifMois ?> attestations</div>
                </div>
            </a>
        </div>

        <a class="promo" href="generer.php">
            <span class="promo-photo" aria-hidden="true"></span>
            <div class="promo-marque"><img src="assets/logo-m2e-blanc.png" alt="M2E École Polytechnique"></div>
            <span class="promo-fleche">↗</span>
            <div class="promo-titre">Une promotion vient<br>de se terminer ?</div>
            <div class="promo-pied">
                <span class="avatars">
                    <?php foreach ($derniersNoms ?: ['M', '2', 'E'] as $nom): ?>
                        <span><?= e(mb_strtoupper(mb_substr($nom, 0, 1))) ?></span>
                    <?php endforeach; ?>
                </span>
                <?= $total ?> participant(s) certifié(s)
            </div>
        </a>
    </div>
<?php });
