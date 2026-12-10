<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$pdo = db();

/* Saisie groupée : mêmes dates pour plusieurs lots cochés. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'dates_groupees') {
    csrf_verifier();
    $ids = array_values(array_filter(array_map('intval', (array) ($_POST['lots'] ?? []))));
    $date = function (string $champ): ?string {
        $v = trim((string) ($_POST[$champ] ?? ''));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    };
    $debut = $date('date_debut');
    $fin = $date('date_fin');
    $delivrance = $date('date_delivrance');
    if (!$ids) {
        flash('Cochez au moins un lot.', 'erreur');
    } elseif (!$debut && !$fin && !$delivrance) {
        flash('Indiquez au moins une date à appliquer.', 'erreur');
    } elseif ($debut && $fin && $fin < $debut) {
        flash('La date de fin doit être postérieure à la date de début.', 'erreur');
    } else {
        // Seules les dates saisies sont modifiées ; les champs laissés vides ne touchent à rien.
        $champs = array_filter(['date_debut' => $debut, 'date_fin' => $fin, 'date_delivrance' => $delivrance]);
        $set = implode(', ', array_map(fn($c) => "$c = ?", array_keys($champs)));
        $place = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("UPDATE lots SET $set WHERE id IN ($place)")->execute([...array_values($champs), ...$ids]);
        journaliser('lot_dates_groupees', count($ids) . ' lot(s) (n° ' . implode(', ', $ids) . ') — '
            . implode(', ', array_map(fn($c, $v) => str_replace('_', ' ', $c) . ' ' . date('d/m/Y', strtotime($v)), array_keys($champs), $champs)));
        flash('Dates appliquées à ' . count($ids) . ' lot(s).');
    }
    rediriger('historique.php?' . http_build_query(array_filter(['q' => $_POST['q'] ?? '', 'partenaire' => $_POST['partenaire'] ?? '',
                                                                  'etat' => $_POST['etat'] ?? ''])));
}

$q = trim((string) ($_GET['q'] ?? ''));
$partenaire = trim((string) ($_GET['partenaire'] ?? ''));
$etat = (string) ($_GET['etat'] ?? '');

$sql = "SELECT l.*, m.nom AS modele,
               (SELECT COUNT(*) FROM attestations a WHERE a.lot_id = l.id AND a.annulee_le IS NULL) AS nb,
               (SELECT COUNT(*) FROM attestations a WHERE a.lot_id = l.id AND a.annulee_le IS NULL AND a.statut = 'remise') AS remises
        FROM lots l JOIN modeles m ON m.id = l.modele_id WHERE 1 = 1";
$params = [];
if ($q !== '') {
    // Intitulé de la formation, lieu, partenaire, nom d'un participant ou numéro.
    $sql .= ' AND (l.formation LIKE ? OR l.lieu LIKE ? OR l.partenaire LIKE ?
              OR l.id IN (SELECT lot_id FROM attestations WHERE nom LIKE ? OR numero LIKE ?))';
    array_push($params, ...array_fill(0, 5, '%' . $q . '%'));
}
if ($partenaire === '-') {
    $sql .= " AND (l.partenaire IS NULL OR l.partenaire = '')";
} elseif ($partenaire !== '') {
    $sql .= ' AND l.partenaire = ?';
    $params[] = $partenaire;
}
if ($etat === 'sans_dates') {
    $sql .= ' AND l.date_debut IS NULL';
} elseif ($etat === 'a_valider') {
    $sql .= ' AND l.valide_le IS NULL';
}
$st = $pdo->prepare($sql . ' ORDER BY l.id DESC LIMIT 300');
$st->execute($params);
$lots = $st->fetchAll();

// Personnes correspondant à la recherche : accès direct à leur fiche.
$apprenants = [];
if (mb_strlen($q) >= 2) {
    $st = $pdo->prepare('SELECT nom, COUNT(*) AS nb FROM attestations WHERE nom LIKE ? GROUP BY nom ORDER BY nom LIMIT 12');
    $st->execute(['%' . $q . '%']);
    $apprenants = $st->fetchAll();
}
$partenaires = partenaires_connus();
$filtres = array_filter(['q' => $q, 'partenaire' => $partenaire, 'etat' => $etat]);

page('Historique', 'historique', function () use ($lots, $q, $partenaire, $etat, $apprenants, $partenaires, $filtres) { ?>
    <div class="titre-page">
        <h1>Historique</h1>
        <div class="boutons">
            <a class="btn secondaire" href="registre.php?<?= e(http_build_query($filtres)) ?>" target="_blank">Registre PDF</a>
            <a class="btn secondaire" href="export.php?<?= e(http_build_query($filtres)) ?>">Exporter vers Excel</a>
        </div>
    </div>
    <form class="recherche" method="get">
        <input type="search" name="q" aria-label="Rechercher dans l'historique" value="<?= e($q) ?>" placeholder="Formation, partenaire, participant ou n° d'attestation…">
        <select name="partenaire" aria-label="Filtrer par partenaire">
            <option value="">Tous les partenaires</option>
            <?php foreach ($partenaires as $p): ?><option <?= $p === $partenaire ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
            <option value="-" <?= $partenaire === '-' ? 'selected' : '' ?>>Sans partenaire</option>
        </select>
        <select name="etat" aria-label="Filtrer par état">
            <option value="">Tous les lots</option>
            <option value="sans_dates" <?= $etat === 'sans_dates' ? 'selected' : '' ?>>Dates à compléter</option>
            <option value="a_valider" <?= $etat === 'a_valider' ? 'selected' : '' ?>>À valider</option>
        </select>
        <button class="btn">Filtrer</button>
    </form>

    <?php if ($apprenants): ?>
        <section class="carte">
            <h2>Apprenants</h2>
            <div class="liste-pastilles">
                <?php foreach ($apprenants as $ap): ?>
                    <a class="pastille" href="apprenant.php?nom=<?= e(rawurlencode($ap['nom'])) ?>"><?= e($ap['nom']) ?>
                        <?php if ($ap['nb'] > 1): ?><span><?= (int) $ap['nb'] ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="carte">
        <?php if (!$lots): ?>
            <p class="muted">Aucun résultat.</p>
        <?php else: ?>
        <form method="post" id="form-lots">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="dates_groupees">
            <?php foreach ($filtres as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
            <div class="table-defile">
            <table>
                <thead>
                    <tr>
                        <th><input type="checkbox" data-tout-cocher="lots[]" aria-label="Sélectionner tous les lots"></th>
                        <th>Formation</th><th>Partenaire</th><th>Période</th><th>Participants</th><th>Délivrance</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lots as $l): ?>
                    <tr>
                        <td><input type="checkbox" name="lots[]" value="<?= (int) $l['id'] ?>" aria-label="Sélectionner le lot <?= e($l['formation']) ?>"></td>
                        <td><strong><?= e($l['formation']) ?></strong>
                            <?php if (!lot_valide($l)): ?> <span class="statut attente">À valider</span><?php endif; ?>
                            <?php if ($l['lieu']): ?><br><span class="muted"><?= e($l['lieu']) ?></span><?php endif; ?></td>
                        <td><?= $l['partenaire'] ? e($l['partenaire']) : '<span class="muted">—</span>' ?></td>
                        <td class="nowrap"><?= $l['date_debut'] ? e(periode_courte($l['date_debut'], $l['date_fin'])) : '<span class="statut attente">À compléter</span>' ?></td>
                        <td class="nowrap"><?= (int) $l['nb'] ?><?php if ($l['nb']): ?> <span class="muted">· <?= (int) $l['remises'] ?> remise(s)</span><?php endif; ?></td>
                        <td class="nowrap"><?= e(date('d/m/Y', strtotime($l['date_delivrance']))) ?></td>
                        <td class="actions">
                            <a class="btn petit" href="imprimer.php?lot=<?= (int) $l['id'] ?>" target="_blank">Imprimer</a>
                            <a class="btn petit secondaire" href="lot.php?id=<?= (int) $l['id'] ?>">Détails</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>

            <div class="boutons coches">
                <button class="btn secondaire" type="submit" formaction="registre.php" formtarget="_blank" formnovalidate>Registre PDF des lots cochés</button>
            </div>

            <fieldset class="dates-groupees">
                <legend>Appliquer des dates aux lots cochés</legend>
                <p class="muted">Seules les dates remplies sont modifiées : laissez vide celles qui ne changent pas.</p>
                <div class="trois-col">
                    <label>Date de début <input type="date" name="date_debut"></label>
                    <label>Date de fin <input type="date" name="date_fin"></label>
                    <label>Date de délivrance <input type="date" name="date_delivrance"></label>
                </div>
                <button class="btn" type="submit">Appliquer aux lots cochés</button>
            </fieldset>
        </form>
        <?php endif; ?>
    </section>
<?php });
