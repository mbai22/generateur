<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$charger_lot = function () use ($pdo, $id) {
    $st = $pdo->prepare('SELECT l.*, m.nom AS modele FROM lots l JOIN modeles m ON m.id = l.modele_id WHERE l.id = ?');
    $st->execute([$id]);
    return $st->fetch();
};
$lot = $charger_lot();
if (!$lot) {
    flash('Lot introuvable.', 'erreur');
    rediriger('historique.php');
}
$libelle_lot = $lot['formation'] . ($lot['partenaire'] ? ' (' . $lot['partenaire'] . ')' : '') . " — lot $id";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    $attId = (int) ($_POST['attestation_id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM attestations WHERE id = ? AND lot_id = ?');
    $st->execute([$attId, $id]);
    $att = $st->fetch();
    $maintenant = date('Y-m-d H:i:s');

    switch ($action) {
        case 'renommer':
            $nom = nettoyer_nom((string) ($_POST['nom'] ?? ''));
            if ($att && $nom !== '') {
                $mention = trim((string) ($_POST['mention'] ?? ''));
                $pdo->prepare('UPDATE attestations SET nom = ?, mention = ? WHERE id = ?')->execute([$nom, $mention ?: null, $attId]);
                if ($nom !== $att['nom'] || $mention !== (string) $att['mention']) {
                    journaliser('participant_modifie', "{$att['numero']} : {$att['nom']} → $nom" . ($mention ? " ($mention)" : '') . " — $libelle_lot");
                }
                flash('Participant mis à jour.');
            }
            break;

        case 'ajouter':
            $existants = $pdo->prepare('SELECT LOWER(nom) FROM attestations WHERE lot_id = ?');
            $existants->execute([$id]);
            $deja = array_flip($existants->fetchAll(PDO::FETCH_COLUMN));
            $nouveaux = [];
            foreach (preg_split('/\R/u', (string) ($_POST['participants'] ?? '')) as $ligne) {
                [$nom, $mention] = decouper_participant($ligne);
                $nom = nettoyer_nom($nom);
                if ($nom !== '' && !isset($deja[mb_strtolower($nom)])) {
                    $deja[mb_strtolower($nom)] = true;
                    $nouveaux[] = [$nom, $mention];
                }
            }
            if ($nouveaux) {
                ajouter_participants($id, $lot['date_delivrance'], $nouveaux);
                journaliser('participant_ajoute', implode(', ', array_column($nouveaux, 0)) . " — $libelle_lot");
                flash(count($nouveaux) . ' participant(s) ajouté(s), avec numéro et code QR.');
            } else {
                flash('Aucun nouveau participant : la liste est vide ou les noms sont déjà dans le lot.', 'erreur');
            }
            break;

        case 'statut':
            $statut = (string) ($_POST['statut'] ?? '');
            if ($att && isset(STATUTS[$statut]) && !$att['annulee_le']) {
                $pdo->prepare('UPDATE attestations SET statut = ?,
                               imprimee_le = CASE WHEN ? = \'a_imprimer\' THEN NULL ELSE COALESCE(imprimee_le, ?) END,
                               remise_le = CASE WHEN ? = \'remise\' THEN ? ELSE NULL END WHERE id = ?')
                    ->execute([$statut, $statut, $maintenant, $statut, $maintenant, $attId]);
                journaliser('statut', "{$att['numero']} {$att['nom']} : " . STATUTS[$statut]);
                flash($att['nom'] . ' : ' . mb_strtolower(STATUTS[$statut]) . '.');
            }
            break;

        case 'statut_lot':
            $statut = (string) ($_POST['statut'] ?? '');
            if (isset(STATUTS[$statut])) {
                $pdo->prepare('UPDATE attestations SET statut = ?,
                               imprimee_le = CASE WHEN ? = \'a_imprimer\' THEN NULL ELSE COALESCE(imprimee_le, ?) END,
                               remise_le = CASE WHEN ? = \'remise\' THEN COALESCE(remise_le, ?) ELSE NULL END
                               WHERE lot_id = ? AND annulee_le IS NULL')
                    ->execute([$statut, $statut, $maintenant, $statut, $maintenant, $id]);
                journaliser('statut', 'Tout le lot : ' . STATUTS[$statut] . " — $libelle_lot");
                flash('Toutes les attestations du lot : ' . mb_strtolower(STATUTS[$statut]) . '.');
            }
            break;

        case 'annuler':
            exiger_permission('annuler');
            $motif = trim((string) ($_POST['motif'] ?? ''));
            if ($att && !$att['annulee_le'] && $motif !== '') {
                $pdo->prepare('UPDATE attestations SET annulee_le = ?, motif_annulation = ? WHERE id = ?')
                    ->execute([$maintenant, mb_substr($motif, 0, 255), $attId]);
                journaliser('attestation_annulee', "{$att['numero']} {$att['nom']} — motif : $motif");
                flash("Attestation {$att['numero']} annulée : son code QR indique désormais « Attestation annulée ».");
            } else {
                flash("Indiquez le motif de l'annulation.", 'erreur');
            }
            break;

        case 'retablir':
            exiger_permission('annuler');
            if ($att && $att['annulee_le']) {
                $pdo->prepare('UPDATE attestations SET annulee_le = NULL, motif_annulation = NULL WHERE id = ?')->execute([$attId]);
                journaliser('attestation_retablie', "{$att['numero']} {$att['nom']}");
                flash("Annulation levée : l'attestation {$att['numero']} est de nouveau valable.");
            }
            break;

        case 'valider':
            exiger_permission('valider');
            if (!lot_valide($lot)) {
                $pdo->prepare('UPDATE lots SET valide_par = ?, valide_le = ? WHERE id = ?')
                    ->execute([utilisateur()['identifiant'], $maintenant, $id]);
                journaliser('lot_valide', $libelle_lot);
                flash('Lot validé : les attestations peuvent être imprimées et remises.');
            }
            break;

        case 'modifier_lot':
            $date = function (string $champ): ?string {
                $v = trim((string) ($_POST[$champ] ?? ''));
                return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
            };
            $texte = fn (string $champ): ?string => trim((string) ($_POST[$champ] ?? '')) ?: null;
            if (!$texte('formation') || !$date('date_delivrance')) {
                flash("L'intitulé et la date de délivrance sont obligatoires.", 'erreur');
            } elseif ($date('date_debut') && $date('date_fin') && $date('date_fin') < $date('date_debut')) {
                flash('La date de fin doit être postérieure à la date de début.', 'erreur');
            } else {
                $pdo->prepare('UPDATE lots SET formation = ?, competences = ?, date_debut = ?, date_fin = ?, duree = ?, lieu = ?,
                               formateur = ?, date_delivrance = ?, lieu_delivrance = ?, partenaire = ? WHERE id = ?')
                    ->execute([$texte('formation'), $texte('competences'), $date('date_debut'), $date('date_fin'), $texte('duree'),
                               $texte('lieu'), $texte('formateur'), $date('date_delivrance'), $texte('lieu_delivrance'),
                               $texte('partenaire'), $id]);
                journaliser('lot_modifie', $libelle_lot . ' — ' . ($date('date_debut') ? periode_fr($date('date_debut'), $date('date_fin')) : 'sans dates'));
                flash('Informations de la formation mises à jour pour toutes les attestations du lot.');
            }
            break;

        case 'changer_modele':
            $nouveau = (int) ($_POST['modele_id'] ?? 0);
            $existe = $pdo->prepare('SELECT nom FROM modeles WHERE id = ?');
            $existe->execute([$nouveau]);
            if ($nomModele = $existe->fetchColumn()) {
                $pdo->prepare('UPDATE lots SET modele_id = ? WHERE id = ?')->execute([$nouveau, $id]);
                journaliser('lot_modele', "$libelle_lot → $nomModele");
                flash('Modèle changé : les attestations de ce lot s\'impriment désormais avec ce modèle.');
            }
            break;

        case 'supprimer_attestation':
            exiger_permission('supprimer');
            if ($att) {
                $pdo->prepare('DELETE FROM attestations WHERE id = ?')->execute([$attId]);
                journaliser('participant_supprime', "{$att['numero']} {$att['nom']} — $libelle_lot");
                flash('Attestation supprimée.');
            }
            break;

        case 'supprimer_lot':
            exiger_permission('supprimer');
            $n = $pdo->prepare('SELECT COUNT(*) FROM attestations WHERE lot_id = ?');
            $n->execute([$id]);
            $nb = (int) $n->fetchColumn();
            $pdo->prepare('DELETE FROM attestations WHERE lot_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM lots WHERE id = ?')->execute([$id]);
            journaliser('lot_supprime', "$libelle_lot ($nb attestation(s))");
            flash('Lot supprimé.');
            rediriger('historique.php');
    }
    rediriger('lot.php?id=' . $id . (isset($_POST['ancre']) ? '#' . preg_replace('/[^a-z0-9-]/', '', (string) $_POST['ancre']) : ''));
}

$st = $pdo->prepare('SELECT * FROM attestations WHERE lot_id = ? ORDER BY id');
$st->execute([$id]);
$attestations = $st->fetchAll();
$modeles = $pdo->query('SELECT id, nom FROM modeles ORDER BY id')->fetchAll();
$compte = ['a_imprimer' => 0, 'imprimee' => 0, 'remise' => 0, 'annulee' => 0];
foreach ($attestations as $a) {
    $compte[classe_statut($a)]++;
}
$valables = count($attestations) - $compte['annulee'];

page($lot['formation'], 'historique', function () use ($lot, $attestations, $modeles, $compte, $valables) { ?>
    <div class="titre-page">
        <div>
            <h1><?= e($lot['formation']) ?>
                <?php if ($lot['partenaire']): ?><span class="badge-partenaire"><?= e($lot['partenaire']) ?></span><?php endif; ?>
            </h1>
            <p class="muted"><?= e(implode(' · ', array_filter([
                ucfirst(periode_fr($lot['date_debut'], $lot['date_fin'])), $lot['lieu'], $lot['duree'],
                'modèle « ' . $lot['modele'] . ' »', 'délivrée le ' . date_fr($lot['date_delivrance']),
            ]))) ?></p>
        </div>
        <div class="boutons">
            <a class="btn" href="imprimer.php?lot=<?= (int) $lot['id'] ?>" target="_blank">Imprimer (<?= $valables ?>)</a>
            <a class="btn secondaire" href="imprimer.php?lot=<?= (int) $lot['id'] ?>&amp;telecharger=1" target="_blank">Télécharger le PDF</a>
            <a class="btn secondaire" href="export.php?lot=<?= (int) $lot['id'] ?>">Excel</a>
            <a class="btn secondaire" href="registre.php?lot=<?= (int) $lot['id'] ?>" target="_blank">Registre PDF</a>
        </div>
    </div>

    <?php if (!lot_valide($lot)): ?>
        <div class="alerte attention bandeau-action" role="status">
            <span><strong>Lot en attente de validation.</strong> Tant qu'il n'est pas validé, les attestations s'impriment avec la mention « PROJET »
                et leur code QR indique « en attente de validation ».</span>
            <?php if (peut('valider')): ?>
                <form method="post" class="en-ligne">
                    <?= csrf_champ() ?><input type="hidden" name="action" value="valider">
                    <button class="btn petit">Valider le lot</button>
                </form>
            <?php else: ?>
                <span class="muted">La validation est faite par le directeur.</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if (!$lot['date_debut']): ?>
        <div class="alerte attention" role="status">
            Les dates de la formation ne sont pas renseignées : l'attestation n'indiquera pas la période.
            Complétez-les dans <a href="#informations">« Informations de la formation »</a> avant d'imprimer.
        </div>
    <?php endif; ?>

    <section class="carte" id="participants">
        <div class="entete-carte">
            <h2>Participants</h2>
            <div class="compteurs-statut">
                <span class="statut a_imprimer"><?= $compte['a_imprimer'] ?> à imprimer</span>
                <span class="statut imprimee"><?= $compte['imprimee'] ?> imprimée(s)</span>
                <span class="statut remise"><?= $compte['remise'] ?> remise(s)</span>
                <?php if ($compte['annulee']): ?><span class="statut annulee"><?= $compte['annulee'] ?> annulée(s)</span><?php endif; ?>
            </div>
            <form method="post" class="en-ligne">
                <?= csrf_champ() ?><input type="hidden" name="action" value="statut_lot"><input type="hidden" name="ancre" value="participants">
                <select name="statut" aria-label="Statut à appliquer à tout le lot">
                    <?php foreach (STATUTS as $cle => $libelle): ?><option value="<?= e($cle) ?>"><?= e($libelle) ?></option><?php endforeach; ?>
                </select>
                <button class="btn petit secondaire">Appliquer à tout le lot</button>
            </form>
        </div>
        <div class="table-defile">
        <table class="participants">
            <thead><tr><th>N°</th><th>Nom et mention (modifiables)</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($attestations as $a): $annulee = (bool) $a['annulee_le']; ?>
                <tr class="<?= $annulee ? 'ligne-annulee' : '' ?>" id="a<?= (int) $a['id'] ?>">
                    <td class="mono"><?= e($a['numero']) ?></td>
                    <td>
                        <form method="post" class="en-ligne">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="action" value="renommer">
                            <input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>">
                            <input type="hidden" name="ancre" value="a<?= (int) $a['id'] ?>">
                            <input name="nom" aria-label="Nom de <?= e($a['nom']) ?>" value="<?= e($a['nom']) ?>" required>
                            <input name="mention" aria-label="Mention de <?= e($a['nom']) ?>" value="<?= e($a['mention'] ?? '') ?>" placeholder="Mention" class="court">
                            <button class="btn petit secondaire">Enregistrer</button>
                        </form>
                        <?php if ($annulee): ?>
                            <div class="motif">Annulée le <?= e(date('d/m/Y', strtotime($a['annulee_le']))) ?> — <?= e((string) $a['motif_annulation']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($annulee): ?>
                            <span class="statut annulee">Annulée</span>
                        <?php else: ?>
                            <form method="post" class="en-ligne">
                                <?= csrf_champ() ?><input type="hidden" name="action" value="statut">
                                <input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="ancre" value="a<?= (int) $a['id'] ?>">
                                <select name="statut" class="statut-choix <?= e(classe_statut($a)) ?>" data-envoi-auto aria-label="Statut de <?= e($a['nom']) ?>">
                                    <?php foreach (STATUTS as $cle => $libelle): ?>
                                        <option value="<?= e($cle) ?>" <?= $a['statut'] === $cle ? 'selected' : '' ?>><?= e($libelle) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <noscript><button class="btn petit secondaire">OK</button></noscript>
                            </form>
                            <?php if ($a['remise_le']): ?><div class="muted petit-texte">le <?= e(date('d/m/Y', strtotime($a['remise_le']))) ?></div><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="actions">
                        <?php if (!$annulee): ?><a class="btn petit" href="imprimer.php?id=<?= (int) $a['id'] ?>" target="_blank">Imprimer</a><?php endif; ?>
                        <a class="btn petit secondaire" href="apprenant.php?nom=<?= e(rawurlencode($a['nom'])) ?>" title="Toutes les attestations de cette personne">Fiche</a>
                        <?php if (peut('annuler')): ?>
                            <?php if ($annulee): ?>
                                <form method="post" class="en-ligne" data-confirmer="Lever l'annulation de cette attestation ?">
                                    <?= csrf_champ() ?><input type="hidden" name="action" value="retablir"><input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>">
                                    <button class="btn petit secondaire">Rétablir</button>
                                </form>
                            <?php else: ?>
                                <details class="annulation">
                                    <summary class="btn petit secondaire">Annuler</summary>
                                    <form method="post">
                                        <?= csrf_champ() ?><input type="hidden" name="action" value="annuler">
                                        <input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="ancre" value="a<?= (int) $a['id'] ?>">
                                        <input name="motif" required maxlength="255" placeholder="Motif (ex. erreur de nom)" aria-label="Motif de l'annulation">
                                        <button class="btn petit danger">Confirmer l'annulation</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (peut('supprimer')): ?>
                            <form method="post" class="en-ligne" data-confirmer="Supprimer définitivement cette attestation ? Préférez « Annuler » si elle a déjà été remise.">
                                <?= csrf_champ() ?><input type="hidden" name="action" value="supprimer_attestation"><input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>">
                                <button class="btn petit danger">Supprimer</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <details class="ajout-participants" <?= $attestations ? '' : 'open' ?>>
            <summary>+ Ajouter des participants à ce lot</summary>
            <form method="post">
                <?= csrf_champ() ?><input type="hidden" name="action" value="ajouter"><input type="hidden" name="ancre" value="participants">
                <label>Un participant par ligne — mention facultative après un point-virgule
                    <textarea name="participants" rows="4" required placeholder="NOM Prénom&#10;NOM Prénom ; Bien"></textarea>
                </label>
                <button class="btn">Ajouter</button>
            </form>
        </details>
    </section>

    <section class="carte" id="informations">
        <h2>Informations de la formation</h2>
        <form method="post">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="modifier_lot"><input type="hidden" name="ancre" value="informations">
            <div class="deux-col">
                <label>Intitulé sur l'attestation * <input name="formation" value="<?= e($lot['formation']) ?>" required></label>
                <label>Partenaire / commanditaire
                    <input name="partenaire" value="<?= e((string) $lot['partenaire']) ?>" list="partenaires" placeholder="Ex. ONAPE">
                </label>
            </div>
            <datalist id="partenaires"><?php foreach (partenaires_connus() as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?></datalist>
            <label>Modules / compétences (un par ligne)
                <textarea name="competences" rows="4"><?= e((string) $lot['competences']) ?></textarea>
            </label>
            <div class="deux-col">
                <label>Date de début <input type="date" name="date_debut" value="<?= e((string) $lot['date_debut']) ?>"></label>
                <label>Date de fin <input type="date" name="date_fin" value="<?= e((string) $lot['date_fin']) ?>"></label>
            </div>
            <div class="deux-col">
                <label>Durée <input name="duree" value="<?= e((string) $lot['duree']) ?>" placeholder="Ex. 3 mois"></label>
                <label>Lieu de la formation <input name="lieu" value="<?= e((string) $lot['lieu']) ?>"></label>
            </div>
            <label>Formateur / intervenant <input name="formateur" value="<?= e((string) $lot['formateur']) ?>"></label>
            <div class="deux-col">
                <label>Date de délivrance * <input type="date" name="date_delivrance" value="<?= e((string) $lot['date_delivrance']) ?>" required></label>
                <label>Fait à <input name="lieu_delivrance" value="<?= e((string) $lot['lieu_delivrance']) ?>"></label>
            </div>
            <button class="btn" type="submit">Enregistrer</button>
            <?php if (lot_valide($lot) && $lot['valide_par'] !== 'reprise'): ?>
                <p class="muted petit-texte">Validé par <?= e($lot['valide_par']) ?> le <?= e(date('d/m/Y à H:i', strtotime($lot['valide_le']))) ?>.</p>
            <?php endif; ?>
        </form>
    </section>

    <section class="carte">
        <h2>Modèle d'attestation</h2>
        <form method="post">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="changer_modele">
            <div class="choix-modeles">
                <?php foreach ($modeles as $m): ?>
                    <?= carte_modele($m, (int) $m['id'] === (int) $lot['modele_id']) ?>
                <?php endforeach; ?>
            </div>
            <button class="btn">Utiliser ce modèle pour ce lot</button>
        </form>
    </section>

    <?php if (peut('supprimer')): ?>
        <form method="post" data-confirmer="Supprimer définitivement ce lot et toutes ses attestations ?">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="supprimer_lot">
            <button class="btn danger">Supprimer tout le lot</button>
        </form>
    <?php endif; ?>
<?php });
