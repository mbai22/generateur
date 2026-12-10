<?php
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/schema.php';
exiger_connexion();
exiger_permission('modeles');

$pdo = db();

/** Enregistre l'image de fond envoyée ; renvoie son chemin relatif ou null. */
function televerser_fond(array $fichier): ?string
{
    if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($fichier['error'] !== UPLOAD_ERR_OK || $fichier['size'] > 10 * 1024 * 1024) {
        throw new RuntimeException("Échec de l'envoi de l'image (10 Mo maximum).");
    }
    $types = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    $info = @getimagesize($fichier['tmp_name']);
    if (!$info || !isset($types[$info[2]])) {
        throw new RuntimeException("L'image de fond doit être un PNG, JPG ou WEBP.");
    }
    $dossier = RACINE . '/uploads';
    if (!is_dir($dossier)) {
        mkdir($dossier, 0775, true);
    }
    $nom = 'fond-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $types[$info[2]];
    if (!move_uploaded_file($fichier['tmp_name'], $dossier . '/' . $nom)) {
        throw new RuntimeException("Impossible d'enregistrer l'image.");
    }
    return 'uploads/' . $nom;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $maintenant = date('Y-m-d H:i:s');

    try {
        if ($action === 'enregistrer') {
            $nom = trim((string) ($_POST['nom'] ?? ''));
            $orientation = ($_POST['orientation'] ?? '') === 'portrait' ? 'portrait' : 'paysage';
            $html = (string) ($_POST['html'] ?? '');
            $css = (string) ($_POST['css'] ?? '');
            if ($nom === '' || trim($html) === '') {
                throw new RuntimeException('Le nom et le contenu HTML sont obligatoires.');
            }
            $fond = televerser_fond($_FILES['fond'] ?? []);

            if ($id) {
                if (!empty($_POST['retirer_fond'])) {
                    $fond = '';
                }
                $pdo->prepare('UPDATE modeles SET nom=?, orientation=?, html=?, css=?, modifie_le=?' . ($fond !== null ? ', fond=?' : '') . ' WHERE id=?')
                    ->execute(array_merge([$nom, $orientation, $html, $css, $maintenant], $fond !== null ? [$fond ?: null] : [], [$id]));
            } else {
                $pdo->prepare('INSERT INTO modeles (nom, orientation, fond, html, css, cree_le, modifie_le) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$nom, $orientation, $fond, $html, $css, $maintenant, $maintenant]);
                $id = (int) $pdo->lastInsertId();
            }
            flash('Modèle enregistré.');
            rediriger('modeles.php?edit=' . $id);
        }

        if ($action === 'dupliquer') {
            $src = $pdo->prepare('SELECT * FROM modeles WHERE id = ?');
            $src->execute([$id]);
            $m = $src->fetch();
            if (!$m) {
                throw new RuntimeException('Modèle introuvable.');
            }
            $pdo->prepare('INSERT INTO modeles (nom, orientation, fond, html, css, cree_le, modifie_le) VALUES (?,?,?,?,?,?,?)')
                ->execute([$m['nom'] . ' (copie)', $m['orientation'], $m['fond'], $m['html'], $m['css'], $maintenant, $maintenant]);
            flash('Modèle dupliqué.');
            rediriger('modeles.php?edit=' . (int) $pdo->lastInsertId());
        }

        if ($action === 'supprimer') {
            $utilise = $pdo->prepare('SELECT COUNT(*) FROM lots WHERE modele_id = ?');
            $utilise->execute([$id]);
            if ($utilise->fetchColumn() > 0) {
                throw new RuntimeException('Ce modèle a déjà servi à des attestations : il ne peut pas être supprimé (dupliquez-le pour le faire évoluer).');
            }
            $pdo->prepare('DELETE FROM modeles WHERE id = ?')->execute([$id]);
            flash('Modèle supprimé.');
            rediriger('modeles.php');
        }
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'erreur');
        rediriger('modeles.php' . ($id ? '?edit=' . $id : '?nouveau=1'));
    }
}

$modeles = $pdo->query('SELECT m.*, (SELECT COUNT(*) FROM lots l WHERE l.modele_id = m.id) AS utilisations FROM modeles m ORDER BY m.nom')->fetchAll();

$edition = null;
if (isset($_GET['edit'])) {
    foreach ($modeles as $m) {
        if ((int) $m['id'] === (int) $_GET['edit']) {
            $edition = $m;
        }
    }
} elseif (isset($_GET['nouveau'])) {
    $edition = ['id' => 0, 'nom' => '', 'orientation' => 'paysage', 'fond' => null,
                'html' => modele_defaut_html(), 'css' => modele_defaut_css()];
}

page('Modèles', 'modeles', function () use ($modeles, $edition) { ?>
    <div class="titre-page">
        <h1>Modèles d'attestation</h1>
        <a class="btn" href="modeles.php?nouveau=1">+ Nouveau modèle</a>
    </div>

    <?php if ($edition !== null): ?>
    <section class="carte">
        <h2><?= $edition['id'] ? 'Modifier « ' . e($edition['nom']) . ' »' : 'Nouveau modèle' ?></h2>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="enregistrer">
            <input type="hidden" name="id" value="<?= (int) $edition['id'] ?>">
            <div class="deux-col">
                <label>Nom du modèle <input name="nom" value="<?= e($edition['nom']) ?>" required></label>
                <label>Orientation
                    <select name="orientation">
                        <option value="paysage" <?= $edition['orientation'] === 'paysage' ? 'selected' : '' ?>>A4 paysage</option>
                        <option value="portrait" <?= $edition['orientation'] === 'portrait' ? 'selected' : '' ?>>A4 portrait</option>
                    </select>
                </label>
            </div>
            <label>Image de fond (le modèle scanné ou exporté en PNG/JPG, sans les noms)
                <input type="file" name="fond" accept="image/png,image/jpeg,image/webp">
            </label>
            <?php if (!empty($edition['fond'])): ?>
                <div class="fond-actuel">
                    <img src="<?= e($edition['fond']) ?>" alt="Fond actuel">
                    <label class="case"><input type="checkbox" name="retirer_fond" value="1"> Retirer l'image de fond</label>
                </div>
            <?php endif; ?>

            <label>Contenu HTML (variables entre doubles accolades)
                <textarea name="html" rows="16" class="code" required><?= e($edition['html']) ?></textarea>
            </label>
            <label>CSS du modèle (positions, polices, couleurs — dimensions en mm conseillées)
                <textarea name="css" rows="10" class="code"><?= e($edition['css']) ?></textarea>
            </label>

            <details class="aide">
                <summary>Variables disponibles</summary>
                <table>
                    <?php foreach (variables_modele() as $var => $desc): ?>
                        <tr><td class="mono">{{<?= e($var) ?>}}</td><td><?= e($desc) ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <p class="muted">Astuce : avec une image de fond, placez chaque champ en position absolue, par exemple
                    <code>.nom { position:absolute; top:95mm; left:0; right:0; text-align:center; font-size:26pt; }</code></p>
            </details>

            <div class="boutons">
                <button class="btn">Enregistrer</button>
                <?php if ($edition['id']): ?>
                    <a class="btn secondaire" href="imprimer.php?modele=<?= (int) $edition['id'] ?>" target="_blank">Aperçu</a>
                <?php endif; ?>
                <a class="btn secondaire" href="modeles.php">Fermer</a>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <section class="carte">
        <table>
            <thead><tr><th>Nom</th><th>Format</th><th>Fond</th><th>Utilisé</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($modeles as $m): ?>
                <tr>
                    <td><strong><?= e($m['nom']) ?></strong></td>
                    <td>A4 <?= e($m['orientation']) ?></td>
                    <td><?= $m['fond'] ? 'Image' : '—' ?></td>
                    <td><?= (int) $m['utilisations'] ?> lot(s)</td>
                    <td class="actions">
                        <a class="btn petit" href="modeles.php?edit=<?= (int) $m['id'] ?>">Modifier</a>
                        <a class="btn petit secondaire" href="imprimer.php?modele=<?= (int) $m['id'] ?>" target="_blank">Aperçu</a>
                        <form method="post" class="en-ligne">
                            <?= csrf_champ() ?>
                            <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                            <button class="btn petit secondaire" name="action" value="dupliquer">Dupliquer</button>
                            <?php if (!$m['utilisations']): ?>
                                <button class="btn petit danger" name="action" value="supprimer" data-confirmer="Supprimer ce modèle ?">Supprimer</button>
                            <?php endif; ?>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
<?php });
