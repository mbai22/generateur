<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();
exiger_permission('utilisateurs');

$pdo = db();
$moi = utilisateur();

/** Nombre d'administrateurs actifs (on ne peut pas retirer le dernier). */
$admins_actifs = fn(): int => (int) $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'admin' AND actif = 1")->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM utilisateurs WHERE id = ?');
    $st->execute([$id]);
    $cible = $st->fetch();

    if ($action === 'creer') {
        $identifiant = trim((string) ($_POST['identifiant'] ?? ''));
        $role = (string) ($_POST['role'] ?? '');
        $mdp = (string) ($_POST['mot_de_passe'] ?? '');
        $existe = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE identifiant = ?');
        $existe->execute([$identifiant]);
        if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $identifiant)) {
            flash("Identifiant invalide : 3 à 40 caractères, lettres, chiffres, point, tiret ou souligné.", 'erreur');
        } elseif ($existe->fetchColumn()) {
            flash("L'identifiant « $identifiant » existe déjà.", 'erreur');
        } elseif (!isset(ROLES[$role])) {
            flash('Rôle invalide.', 'erreur');
        } elseif (mb_strlen($mdp) < 10) {
            flash('Le mot de passe provisoire doit contenir au moins 10 caractères.', 'erreur');
        } else {
            $pdo->prepare('INSERT INTO utilisateurs (identifiant, mot_de_passe, role, nom_complet, actif, cree_le) VALUES (?,?,?,?,1,?)')
                ->execute([$identifiant, password_hash($mdp, PASSWORD_DEFAULT), $role, trim((string) ($_POST['nom_complet'] ?? '')) ?: null,
                           date('Y-m-d H:i:s')]);
            journaliser('utilisateur_cree', "$identifiant (" . ROLES[$role] . ')');
            flash("Compte « $identifiant » créé. Communiquez-lui son mot de passe provisoire : il pourra le changer dans « Mon compte ».");
        }
    } elseif ($cible && $action === 'role') {
        $role = (string) ($_POST['role'] ?? '');
        if (!isset(ROLES[$role])) {
            flash('Rôle invalide.', 'erreur');
        } elseif ($cible['role'] === 'admin' && $role !== 'admin' && (int) $cible['actif'] === 1 && $admins_actifs() <= 1) {
            flash('Impossible : il doit rester au moins un administrateur actif.', 'erreur');
        } else {
            $pdo->prepare('UPDATE utilisateurs SET role = ? WHERE id = ?')->execute([$role, $id]);
            journaliser('utilisateur_role', $cible['identifiant'] . ' → ' . ROLES[$role]);
            flash('Rôle de « ' . $cible['identifiant'] . ' » : ' . ROLES[$role] . '.');
        }
    } elseif ($cible && $action === 'activer') {
        $actif = (int) ($_POST['actif'] ?? 0) === 1 ? 1 : 0;
        if ($id === $moi['id'] && !$actif) {
            flash('Vous ne pouvez pas désactiver votre propre compte.', 'erreur');
        } elseif (!$actif && $cible['role'] === 'admin' && $admins_actifs() <= 1) {
            flash('Impossible : il doit rester au moins un administrateur actif.', 'erreur');
        } else {
            $pdo->prepare('UPDATE utilisateurs SET actif = ? WHERE id = ?')->execute([$actif, $id]);
            journaliser($actif ? 'utilisateur_active' : 'utilisateur_desactive', $cible['identifiant']);
            flash('Compte « ' . $cible['identifiant'] . ' » ' . ($actif ? 'réactivé.' : 'désactivé : il ne peut plus se connecter.'));
        }
    } elseif ($cible && $action === 'mot_de_passe') {
        $mdp = (string) ($_POST['mot_de_passe'] ?? '');
        if (mb_strlen($mdp) < 10) {
            flash('Le mot de passe provisoire doit contenir au moins 10 caractères.', 'erreur');
        } else {
            $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $id]);
            journaliser('utilisateur_mot_de_passe', $cible['identifiant']);
            flash('Mot de passe de « ' . $cible['identifiant'] . ' » réinitialisé.');
        }
    }
    rediriger('utilisateurs.php');
}

$utilisateurs = $pdo->query('SELECT * FROM utilisateurs ORDER BY actif DESC, identifiant')->fetchAll();

page('Utilisateurs', 'utilisateurs', function () use ($utilisateurs, $moi) { ?>
    <div class="titre-page">
        <div>
            <h1>Utilisateurs</h1>
            <p class="muted">Le <strong>secrétariat</strong> prépare et imprime les attestations. Le <strong>directeur</strong> valide les lots,
                annule les attestations et consulte le journal. L'<strong>administrateur</strong> gère en plus les comptes, les modèles et les sauvegardes.</p>
        </div>
    </div>

    <section class="carte">
        <h2>Comptes</h2>
        <div class="table-defile">
        <table>
            <thead><tr><th>Identifiant</th><th>Rôle</th><th>État</th><th>Mot de passe provisoire</th></tr></thead>
            <tbody>
            <?php foreach ($utilisateurs as $u): $soi = (int) $u['id'] === $moi['id']; ?>
                <tr class="<?= (int) $u['actif'] === 1 ? '' : 'inactif' ?>">
                    <td><strong><?= e($u['identifiant']) ?></strong><?= $soi ? ' <span class="badge-mini">vous</span>' : '' ?>
                        <?php if ($u['nom_complet']): ?><br><span class="muted"><?= e($u['nom_complet']) ?></span><?php endif; ?></td>
                    <td>
                        <form method="post" class="en-ligne">
                            <?= csrf_champ() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                            <select name="role" aria-label="Rôle de <?= e($u['identifiant']) ?>">
                                <?php foreach (ROLES as $cle => $libelle): ?>
                                    <option value="<?= e($cle) ?>" <?= $u['role'] === $cle ? 'selected' : '' ?>><?= e($libelle) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button class="btn petit secondaire">Changer</button>
                        </form>
                    </td>
                    <td>
                        <?php if (!$soi): ?>
                            <form method="post" class="en-ligne" <?= (int) $u['actif'] === 1 ? 'data-confirmer="Désactiver ce compte ? Il ne pourra plus se connecter."' : '' ?>>
                                <?= csrf_champ() ?><input type="hidden" name="action" value="activer"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="hidden" name="actif" value="<?= (int) $u['actif'] === 1 ? 0 : 1 ?>">
                                <span class="etat <?= (int) $u['actif'] === 1 ? 'oui' : 'non' ?>"><?= (int) $u['actif'] === 1 ? 'Actif' : 'Désactivé' ?></span>
                                <button class="btn petit secondaire"><?= (int) $u['actif'] === 1 ? 'Désactiver' : 'Réactiver' ?></button>
                            </form>
                        <?php else: ?>
                            <span class="etat oui">Actif</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!$soi): ?>
                            <form method="post" class="en-ligne">
                                <?= csrf_champ() ?><input type="hidden" name="action" value="mot_de_passe"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <input type="password" name="mot_de_passe" minlength="10" required autocomplete="new-password" class="court"
                                       aria-label="Nouveau mot de passe provisoire de <?= e($u['identifiant']) ?>" placeholder="10 caractères min.">
                                <button class="btn petit secondaire">Réinitialiser</button>
                            </form>
                        <?php else: ?>
                            <a href="compte.php">Changer le mien</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="carte formulaire-etroit">
        <h2>Nouveau compte</h2>
        <form method="post">
            <?= csrf_champ() ?>
            <input type="hidden" name="action" value="creer">
            <div class="deux-col">
                <label>Identifiant * <input name="identifiant" required pattern="[A-Za-z0-9._\-]{3,40}" autocomplete="off" placeholder="ex. secretariat"></label>
                <label>Rôle *
                    <select name="role" required>
                        <option value="secretariat">Secrétariat</option>
                        <option value="directeur">Directeur</option>
                        <option value="admin">Administrateur</option>
                    </select>
                </label>
            </div>
            <label>Nom complet <input name="nom_complet" autocomplete="off"></label>
            <label>Mot de passe provisoire * (10 caractères minimum)
                <input type="password" name="mot_de_passe" required minlength="10" autocomplete="new-password">
            </label>
            <button class="btn" type="submit">Créer le compte</button>
        </form>
    </section>
<?php });
