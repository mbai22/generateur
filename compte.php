<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$erreurs = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $st = db()->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = ?');
    $st->execute([utilisateur()['id']]);
    $hash = (string) $st->fetchColumn();

    $actuel = (string) ($_POST['actuel'] ?? '');
    $nouveau = (string) ($_POST['nouveau'] ?? '');

    if (!password_verify($actuel, $hash)) {
        $erreurs[] = 'Le mot de passe actuel est incorrect.';
    }
    if (mb_strlen($nouveau) < 10) {
        $erreurs[] = 'Le nouveau mot de passe doit contenir au moins 10 caractères.';
    }
    if ($nouveau !== (string) ($_POST['confirmation'] ?? '')) {
        $erreurs[] = 'La confirmation ne correspond pas au nouveau mot de passe.';
    }
    if ($nouveau !== '' && hash_equals($actuel, $nouveau)) {
        $erreurs[] = "Le nouveau mot de passe doit être différent de l'actuel.";
    }

    if (!$erreurs) {
        db()->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?')
            ->execute([password_hash($nouveau, PASSWORD_DEFAULT), utilisateur()['id']]);
        session_regenerate_id(true);
        flash('Mot de passe modifié.');
        rediriger('compte.php');
    }
}

page('Mon compte', 'compte', function () use ($erreurs) { ?>
    <div class="titre-page">
        <div>
            <h1>Mon compte</h1>
            <p class="muted">Connecté en tant que <strong><?= e(utilisateur()['identifiant']) ?></strong>.</p>
        </div>
    </div>

    <section class="carte formulaire-etroit">
        <h2>Changer le mot de passe</h2>
        <?php if ($erreurs): ?>
            <div class="alerte erreur" role="alert"><?= implode('<br>', array_map('e', $erreurs)) ?></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_champ() ?>
            <label>Mot de passe actuel
                <input type="password" name="actuel" required autocomplete="current-password">
            </label>
            <label>Nouveau mot de passe (10 caractères minimum)
                <input type="password" name="nouveau" required minlength="10" autocomplete="new-password">
            </label>
            <label>Confirmation
                <input type="password" name="confirmation" required minlength="10" autocomplete="new-password">
            </label>
            <button class="btn" type="submit">Enregistrer</button>
        </form>
    </section>
<?php });
