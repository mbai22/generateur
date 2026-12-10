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
            <p class="muted">
                <?= e(periode_fr($lot['date_debut'], $lot['date_fin'])) ?>
                <?= $lot['lieu'] ? ' · ' . e($lot['lieu']) : '' ?>
                <?= $lot['duree'] ? ' · ' . e($lot['duree']) : '' ?>
                · modèle « <?= e($lot['modele']) ?> » · délivrée le <?= e(date_fr($lot['date_delivrance'])) ?>
            </p>
        </div>
        <a class="btn" href="imprimer.php?lot=<?= (int) $lot['id'] ?>" target="_blank">Imprimer / PDF (<?= count($attestations) ?>)</a>
    </div>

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
