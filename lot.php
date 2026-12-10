<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$st = $pdo->prepare('SELECT l.*, m.nom AS modele FROM lots l JOIN modeles m ON m.id = l.modele_id WHERE l.id = ?');
$st->execute([$id]);
$lot = $st->fetch();
if (!$lot) {
    flash('Lot introuvable.', 'erreur');
    rediriger('historique.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    if ($action === 'renommer') {
        $nom = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['nom'] ?? '')));
        if ($nom !== '') {
            $mention = trim((string) ($_POST['mention'] ?? ''));
            $pdo->prepare('UPDATE attestations SET nom = ?, mention = ? WHERE id = ? AND lot_id = ?')
                ->execute([$nom, $mention ?: null, (int) $_POST['attestation_id'], $id]);
            flash('Participant mis à jour.');
        }
    } elseif ($action === 'supprimer_attestation') {
        $pdo->prepare('DELETE FROM attestations WHERE id = ? AND lot_id = ?')->execute([(int) $_POST['attestation_id'], $id]);
        flash('Attestation supprimée.');
    } elseif ($action === 'changer_modele') {
        $nouveau = (int) ($_POST['modele_id'] ?? 0);
        $existe = $pdo->prepare('SELECT COUNT(*) FROM modeles WHERE id = ?');
        $existe->execute([$nouveau]);
        if ($existe->fetchColumn()) {
            $pdo->prepare('UPDATE lots SET modele_id = ? WHERE id = ?')->execute([$nouveau, $id]);
            flash('Modèle changé : les attestations de ce lot s\'impriment désormais avec ce modèle.');
        }
    } elseif ($action === 'modifier_lot') {
        $date = function (string $champ): ?string {
            $v = trim((string) ($_POST[$champ] ?? ''));
            return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        };
        $texte = fn (string $champ): ?string => trim((string) ($_POST[$champ] ?? '')) ?: null;
        $formation = $texte('formation');
        $delivrance = $date('date_delivrance');
        if (!$formation || !$delivrance) {
            flash("L'intitulé et la date de délivrance sont obligatoires.", 'erreur');
        } elseif ($date('date_debut') && $date('date_fin') && $date('date_fin') < $date('date_debut')) {
            flash('La date de fin doit être postérieure à la date de début.', 'erreur');
        } else {
            $pdo->prepare('UPDATE lots SET formation = ?, competences = ?, date_debut = ?, date_fin = ?, duree = ?, lieu = ?,
                           formateur = ?, date_delivrance = ?, lieu_delivrance = ? WHERE id = ?')
                ->execute([$formation, $texte('competences'), $date('date_debut'), $date('date_fin'), $texte('duree'), $texte('lieu'),
                           $texte('formateur'), $delivrance, $texte('lieu_delivrance'), $id]);
            flash('Informations de la formation mises à jour pour toutes les attestations du lot.');
        }
    } elseif ($action === 'supprimer_lot') {
        $pdo->prepare('DELETE FROM attestations WHERE lot_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM lots WHERE id = ?')->execute([$id]);
        flash('Lot supprimé.');
        rediriger('historique.php');
    }
    rediriger('lot.php?id=' . $id);
}

$st = $pdo->prepare('SELECT * FROM attestations WHERE lot_id = ? ORDER BY id');
$st->execute([$id]);
$attestations = $st->fetchAll();
$modeles = $pdo->query('SELECT id, nom FROM modeles ORDER BY id')->fetchAll();

page($lot['formation'], 'historique', function () use ($lot, $attestations, $modeles) { ?>
    <div class="titre-page">
        <div>
            <h1><?= e($lot['formation']) ?></h1>
            <p class="muted"><?= e(implode(' · ', array_filter([
                ucfirst(periode_fr($lot['date_debut'], $lot['date_fin'])), $lot['lieu'], $lot['duree'],
                'modèle « ' . $lot['modele'] . ' »', 'délivrée le ' . date_fr($lot['date_delivrance']),
            ]))) ?></p>
        </div>
        <a class="btn" href="imprimer.php?lot=<?= (int) $lot['id'] ?>" target="_blank">Imprimer / PDF (<?= count($attestations) ?>)</a>
    </div>

    <?php if (!$lot['date_debut']): ?>
        <div class="alerte attention" role="status">
            Les dates de la formation ne sont pas renseignées : l'attestation n'indiquera pas la période.
            Complétez-les dans « Informations de la formation » ci-dessous avant d'imprimer.
        </div>
    <?php endif; ?>

    <section class="carte">
        <h2>Participants</h2>
        <div class="table-defile">
        <table>
            <thead><tr><th>N°</th><th>Nom et mention (modifiables)</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($attestations as $a): ?>
                <tr>
                    <td class="mono"><?= e($a['numero']) ?></td>
                    <td>
                        <form method="post" class="en-ligne">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="action" value="renommer">
                            <input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>">
                            <input name="nom" aria-label="Nom de <?= e($a['nom']) ?>" value="<?= e($a['nom']) ?>" required>
                            <input name="mention" aria-label="Mention de <?= e($a['nom']) ?>" value="<?= e($a['mention'] ?? '') ?>" placeholder="Mention" class="court">
                            <button class="btn petit secondaire">Enregistrer</button>
                        </form>
                    </td>
                    <td class="actions">
                        <a class="btn petit" href="imprimer.php?id=<?= (int) $a['id'] ?>" target="_blank">Imprimer</a>
                        <form method="post" class="en-ligne" data-confirmer="Supprimer cette attestation ?">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="action" value="supprimer_attestation">
                            <input type="hidden" name="attestation_id" value="<?= (int) $a['id'] ?>">
                            <button class="btn petit danger">Supprimer</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="carte" id="informations">
        <h2>Informations de la formation</h2>
        <form method="post">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="modifier_lot">
            <label>Intitulé sur l'attestation *
                <input name="formation" value="<?= e($lot['formation']) ?>" required>
            </label>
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

    <form method="post" data-confirmer="Supprimer définitivement ce lot et toutes ses attestations ?">
        <?= csrf_champ() ?>
        <input type="hidden" name="action" value="supprimer_lot">
        <button class="btn danger">Supprimer tout le lot</button>
    </form>
<?php });
