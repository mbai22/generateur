<?php
/*
 * Registre officiel des attestations délivrées (A4 portrait, à imprimer ou enregistrer en PDF).
 *   registre.php?lot=12            → un lot
 *   registre.php?lots[]=3&lots[]=4 → lots cochés dans l'historique
 *   registre.php?partenaire=ONAPE  → mêmes filtres que l'historique (q, partenaire, etat)
 * Seuls les lots validés et les attestations non annulées y figurent.
 */
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$sql = 'SELECT a.nom, a.mention, a.numero, a.statut, a.remise_le, l.id AS lot_id, l.formation, l.partenaire, l.date_debut, l.date_fin,
               l.duree, l.lieu, l.date_delivrance, l.lieu_delivrance, l.valide_le
        FROM attestations a JOIN lots l ON l.id = a.lot_id WHERE a.annulee_le IS NULL';
$params = [];
$ids = array_values(array_filter(array_map('intval', (array) ($_POST['lots'] ?? $_GET['lots'] ?? []))));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$ids) {
    $sql .= ' AND 1 = 0';   // « lots cochés » sans case cochée : rien, plutôt que tout
}
if (!empty($_GET['lot'])) {
    $ids[] = (int) $_GET['lot'];
}
if ($ids) {
    $sql .= ' AND l.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    array_push($params, ...$ids);
}
if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
    $sql .= ' AND (l.formation LIKE ? OR l.lieu LIKE ? OR l.partenaire LIKE ?
              OR l.id IN (SELECT lot_id FROM attestations WHERE nom LIKE ? OR numero LIKE ?))';
    array_push($params, ...array_fill(0, 5, '%' . $q . '%'));
}
$partenaire = trim((string) ($_GET['partenaire'] ?? ''));
if ($partenaire === '-') {
    $sql .= " AND (l.partenaire IS NULL OR l.partenaire = '')";
} elseif ($partenaire !== '') {
    $sql .= ' AND l.partenaire = ?';
    $params[] = $partenaire;
}
if (($_GET['etat'] ?? '') === 'sans_dates') {
    $sql .= ' AND l.date_debut IS NULL';
}
$st = db()->prepare($sql . ' ORDER BY l.formation, l.id, a.nom');
$st->execute($params);
$tout = $st->fetchAll();

// Les lots pas encore validés par le directeur ne figurent pas au registre.
$rangs = array_values(array_filter($tout, fn($r) => !empty($r['valide_le'])));
$nonValides = count(array_unique(array_column(array_filter($tout, fn($r) => empty($r['valide_le'])), 'lot_id')));

$lots = [];
foreach ($rangs as $r) {
    $lots[$r['lot_id']]['lot'] ??= $r;
    $lots[$r['lot_id']]['personnes'][] = $r;
}
$partenaires = array_values(array_unique(array_filter(array_column($rangs, 'partenaire'))));
$formations = array_values(array_unique(array_column($rangs, 'formation')));
$debuts = array_filter(array_column($rangs, 'date_debut'));
$fins = array_filter(array_column($rangs, 'date_fin'));
$periode = $debuts ? periode_fr(min($debuts), $fins ? max($fins) : null) : '';
$titre = nom_fichier('Registre', $partenaires[0] ?? '', count($formations) === 1 ? $formations[0] : '', date('Y-m-d'));
$telecharger = isset($_GET['telecharger']);

if ($rangs) {
    journaliser('registre', count($rangs) . ' attestation(s), ' . count($lots) . ' lot(s)' . ($partenaires ? ' — ' . implode(', ', $partenaires) : ''));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title><?= e($titre) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Great+Vibes&family=Montserrat:wght@400;500;600;700;800&display=swap">
<style>
    @page { size: A4 portrait; margin: 14mm 13mm 16mm;
            @bottom-center { content: "Registre M2E École Polytechnique — page " counter(page) " / " counter(pages); font: 7.5pt Montserrat, Arial, sans-serif; color: #7d8b98; } }
    * { box-sizing: border-box; }
    html, body { margin: 0; }
    body { background: #6b7280; font-family: 'Montserrat', Arial, sans-serif; color: #16222e; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .barre { position: sticky; top: 0; z-index: 10; display: flex; gap: 12px; align-items: center; justify-content: center; flex-wrap: wrap;
             padding: 12px; background: #0f3048; color: #fff; font-size: 14px; }
    .barre button { background: #c9a12f; color: #0b2436; border: 0; border-radius: 8px; padding: 10px 18px; font: 700 15px Montserrat, Arial, sans-serif; cursor: pointer; }
    .barre button.gris { background: #374151; color: #fff; }
    .feuille { width: 210mm; min-height: 297mm; margin: 20px auto; padding: 14mm 13mm 16mm; background: #fff; box-shadow: 0 4px 20px rgba(0,0,0,.35); }
    @media print { body { background: #fff; } .barre { display: none; } .feuille { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } }

    .entete { display: grid; grid-template-columns: 30mm 1fr 30mm; align-items: center; gap: 4mm; padding-bottom: 4mm; border-bottom: 0.8mm solid #1a4a6b; }
    .entete img { width: 100%; }
    .entete .onape { width: 24mm; height: 24mm; border-radius: 50%; object-fit: cover; justify-self: end; }
    .institution { text-align: center; line-height: 1.35; }
    .institution .pays { font-weight: 800; font-size: 10pt; text-transform: uppercase; color: #0f3048; }
    .institution .devise { font-size: 7.5pt; font-style: italic; color: #5b6b7b; }
    .institution .ministere { font-size: 8pt; margin-top: 1mm; }
    .institution .ecole { font-weight: 800; font-size: 10pt; color: #a8842a; margin-top: 1mm; text-transform: uppercase; letter-spacing: .3mm; }
    .lisere { height: 1.6mm; background: #c9a12f; margin-top: .8mm; }

    h1 { text-align: center; font-size: 15pt; font-weight: 800; text-transform: uppercase; color: #0f3048; margin: 7mm 0 1.5mm; letter-spacing: .3mm; }
    .sous-titre { text-align: center; font-size: 9pt; color: #5b6b7b; margin: 0 0 5mm; }
    .resume { display: grid; grid-template-columns: repeat(4, 1fr); gap: 3mm; margin-bottom: 6mm; }
    .resume div { border: 0.3mm solid #d7dfe7; border-left: 1.2mm solid #c9a12f; border-radius: 1.5mm; padding: 2.2mm 3mm; }
    .resume small { display: block; font-size: 6.8pt; text-transform: uppercase; letter-spacing: .3mm; color: #5b6b7b; }
    .resume b { font-size: 10.5pt; color: #0f3048; }

    .lot { margin-bottom: 7mm; }
    .lot h2 { font-size: 10.5pt; margin: 0; padding: 2mm 3mm; background: #1a4a6b; color: #fff; border-radius: 1.5mm 1.5mm 0 0; display: flex; justify-content: space-between; gap: 4mm; }
    .lot h2 span { font-weight: 500; font-size: 8.5pt; color: #e0c36a; white-space: nowrap; }
    table { width: 100%; border-collapse: collapse; font-size: 8.8pt; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
    th { background: #e8eff5; color: #0f3048; text-align: left; font-size: 7pt; text-transform: uppercase; letter-spacing: .3mm; padding: 1.8mm 2mm; }
    td { padding: 2mm; border-bottom: 0.25mm solid #d7dfe7; vertical-align: middle; }
    td.ordre { width: 9mm; text-align: center; color: #5b6b7b; }
    td.nom { font-weight: 700; }
    td.num { font-family: Consolas, 'Courier New', monospace; font-size: 8pt; white-space: nowrap; }
    td.emargement { width: 34mm; }
    tr:nth-child(even) td { background: #fafbfc; }

    .cloture { margin-top: 6mm; font-size: 9.5pt; line-height: 1.6; break-inside: avoid; }
    .signatures { display: flex; justify-content: space-between; align-items: flex-end; margin-top: 8mm; break-inside: avoid; }
    .signatures .bloc { width: 62mm; text-align: center; font-size: 8.5pt; }
    .signatures .nom-signataire { font-family: 'Great Vibes', cursive; font-size: 17pt; min-height: 9mm; }
    .signatures .ligne { border-top: 0.35mm solid #1a4a6b; margin: 1mm 0 1.5mm; }
    .signatures .fonction { font-weight: 700; text-transform: uppercase; letter-spacing: .3mm; color: #0f3048; }
    .signatures img { width: 26mm; }
    .vide { text-align: center; padding: 30mm 10mm; color: #5b6b7b; }
</style>
</head>
<body<?= $telecharger ? ' data-telecharger' : '' ?>>
    <div class="barre">
        <span><?= count($rangs) ?> attestation(s) · <?= count($lots) ?> lot(s) · A4 portrait</span>
        <?php if ($nonValides): ?><span>— <?= $nonValides ?> lot(s) non validé(s) exclu(s)</span><?php endif; ?>
        <button type="button" id="btn-imprimer">Imprimer / Enregistrer en PDF</button>
        <button type="button" class="gris" id="btn-fermer">Fermer</button>
    </div>

    <div class="feuille">
        <header class="entete">
            <img src="assets/logo-m2e.png" alt="M2E École Polytechnique">
            <div class="institution">
                <div class="pays">République du Tchad</div>
                <div class="devise">Unité – Travail – Progrès</div>
                <div class="ministere">Ministère de la Formation Professionnelle et des Petits Métiers</div>
                <div class="ecole"><?= e($CONFIG['organisme']) ?></div>
            </div>
            <img class="onape" src="assets/logo-onape.jpg" alt="ONAPE">
        </header>
        <div class="lisere"></div>

        <h1>Registre des attestations de fin de formation</h1>
        <p class="sous-titre">
            <?= $partenaires ? 'Partenaire : <b>' . e(implode(', ', $partenaires)) . '</b> · ' : '' ?>
            <?= $periode ? 'Formation organisée ' . e($periode) . ' · ' : '' ?>
            Arrêté le <?= e(date_fr(date('Y-m-d'))) ?>
        </p>

        <?php if (!$rangs): ?>
            <p class="vide">Aucune attestation validée ne correspond à cette sélection.
                <?= $nonValides ? 'Les lots choisis doivent d\'abord être validés par le directeur.' : '' ?></p>
        <?php else: ?>
            <div class="resume">
                <div><small>Diplômés</small><b><?= count($rangs) ?></b></div>
                <div><small>Formations</small><b><?= count($formations) ?></b></div>
                <div><small>Lots</small><b><?= count($lots) ?></b></div>
                <div><small>Remises</small><b><?= count(array_filter($rangs, fn($r) => $r['statut'] === 'remise')) ?> / <?= count($rangs) ?></b></div>
            </div>

            <?php $ordre = 0; foreach ($lots as ['lot' => $l, 'personnes' => $personnes]): ?>
                <section class="lot">
                    <h2><?= e($l['formation']) ?><?= $l['partenaire'] ? ' — ' . e($l['partenaire']) : '' ?>
                        <span><?= e(trim(($l['date_debut'] ? periode_courte($l['date_debut'], $l['date_fin']) : '') . ($l['duree'] ? ' · ' . $l['duree'] : ''), ' ·')) ?> · <?= count($personnes) ?> pers.</span></h2>
                    <table>
                        <thead><tr><th>N°</th><th>Nom et prénoms</th><th>Mention</th><th>N° d'attestation</th><th>Émargement</th></tr></thead>
                        <tbody>
                        <?php foreach ($personnes as $p): ?>
                            <tr>
                                <td class="ordre"><?= ++$ordre ?></td>
                                <td class="nom"><?= e($p['nom']) ?></td>
                                <td><?= e((string) $p['mention']) ?: '—' ?></td>
                                <td class="num"><?= e($p['numero']) ?></td>
                                <td class="emargement"></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            <?php endforeach; ?>

            <p class="cloture">Arrêté le présent registre au nombre de <b><?= count($rangs) ?></b> attestation(s) de fin de formation
                délivrée(s) par <?= e($CONFIG['organisme']) ?>. Chaque attestation porte un code QR permettant d'en vérifier l'authenticité en ligne.</p>

            <div class="signatures">
                <div class="bloc">
                    <div>Fait à <?= e($CONFIG['lieu_defaut'] ?? "N'Djamena") ?>, le <?= e(date_fr(date('Y-m-d'))) ?></div>
                </div>
                <img src="assets/sceau-or.svg" alt="">
                <div class="bloc">
                    <div class="nom-signataire"><?= e((string) ($CONFIG['directeur'] ?? '')) ?></div>
                    <div class="ligne"></div>
                    <div class="fonction">Le Directeur Général</div>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <script src="assets/impression.js?v=<?= filemtime(RACINE . '/assets/impression.js') ?>" defer></script>
</body>
</html>
