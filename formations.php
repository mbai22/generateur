<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();
exiger_permission('formations');

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $id = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    if ($action === 'enregistrer') {
        $nom = trim((string) ($_POST['nom'] ?? ''));
        $duree = trim((string) ($_POST['duree'] ?? ''));
        $competences = trim((string) ($_POST['competences'] ?? ''));
        $actif = !empty($_POST['actif']) ? 1 : 0;
        if ($nom === '') {
            flash('Le nom de la formation est obligatoire.', 'erreur');
            rediriger('formations.php' . ($id ? '?edit=' . $id : '?nouveau=1'));
        }
        if ($id) {
            $pdo->prepare('UPDATE formations SET nom=?, duree=?, competences=?, actif=? WHERE id=?')
                ->execute([$nom, $duree, $competences, $actif, $id]);
        } else {
            $pdo->prepare('INSERT INTO formations (nom, duree, competences, actif, cree_le) VALUES (?,?,?,?,?)')
                ->execute([$nom, $duree, $competences, $actif, date('Y-m-d H:i:s')]);
        }
        flash('Formation enregistrée.');
        rediriger('formations.php');
    }

    if ($action === 'supprimer') {
        $n = $pdo->prepare('SELECT COUNT(*) FROM lots WHERE formation_id = ?');
        $n->execute([$id]);
        if ($n->fetchColumn() > 0) {
            flash('Cette formation a déjà des attestations : désactivez-la plutôt que de la supprimer.', 'erreur');
        } else {
            $pdo->prepare('DELETE FROM formations WHERE id = ?')->execute([$id]);
            flash('Formation supprimée.');
        }
        rediriger('formations.php');
    }
}

$formations = $pdo->query(
    'SELECT f.*, (SELECT COUNT(*) FROM attestations a JOIN lots l ON l.id = a.lot_id WHERE l.formation_id = f.id) AS nb
     FROM formations f ORDER BY f.actif DESC, f.nom'
)->fetchAll();

$edition = null;
if (isset($_GET['nouveau'])) {
    $edition = ['id' => 0, 'nom' => '', 'duree' => '3 mois', 'competences' => '', 'actif' => 1];
} elseif (isset($_GET['edit'])) {
    foreach ($formations as $f) {
        if ((int) $f['id'] === (int) $_GET['edit']) {
            $edition = $f;
        }
    }
}

page('Formations', 'formations', function () use ($formations, $edition) { ?>
    <div class="titre-page">
        <div>
            <h1>Catalogue des formations</h1>
            <p class="muted">Choisies dans le formulaire de génération : l'intitulé, la durée et les modules sont repris automatiquement.</p>
        </div>
        <a class="btn" href="formations.php?nouveau=1">+ Nouvelle formation</a>
    </div>

    <?php if ($edition !== null): ?>
    <section class="carte">
        <h2><?= $edition['id'] ? 'Modifier « ' . e($edition['nom']) . ' »' : 'Nouvelle formation' ?></h2>
        <form method="post">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="enregistrer">
            <input type="hidden" name="id" value="<?= (int) $edition['id'] ?>">
            <div class="deux-col">
                <label>Intitulé <input name="nom" value="<?= e($edition['nom']) ?>" required placeholder="Ex. Plomberie"></label>
                <label>Durée <input name="duree" value="<?= e($edition['duree']) ?>" placeholder="Ex. 3 mois"></label>
            </div>
            <label>Modules / compétences (un par ligne)
                <textarea name="competences" rows="6"><?= e($edition['competences']) ?></textarea>
            </label>
            <label class="case"><input type="checkbox" name="actif" value="1" <?= $edition['actif'] ? 'checked' : '' ?>> Formation proposée actuellement</label>
            <div class="boutons">
                <button class="btn">Enregistrer</button>
                <a class="btn secondaire" href="formations.php">Annuler</a>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <div class="grille-formations">
        <?php foreach ($formations as $f): ?>
            <article class="carte formation-carte <?= $f['actif'] ? '' : 'inactive' ?>">
                <div class="fc-entete">
                    <h3><?= e($f['nom']) ?></h3>
                    <span class="pastille"><?= e($f['duree'] ?: '—') ?></span>
                </div>
                <ul>
                    <?php foreach (array_filter(preg_split('/\R/u', (string) $f['competences'])) as $c): ?>
                        <li><?= e($c) ?></li>
                    <?php endforeach; ?>
                </ul>
                <div class="fc-pied">
                    <span class="muted"><?= (int) $f['nb'] ?> attestation(s)<?= $f['actif'] ? '' : ' · inactive' ?></span>
                    <span>
                        <a class="btn petit secondaire" href="formations.php?edit=<?= (int) $f['id'] ?>">Modifier</a>
                        <?php if (!$f['nb']): ?>
                        <form method="post" class="en-ligne" data-confirmer="Supprimer cette formation ?">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                            <button class="btn petit danger" name="action" value="supprimer">Supprimer</button>
                        </form>
                        <?php endif; ?>
                    </span>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php });
