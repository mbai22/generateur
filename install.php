<?php
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/schema.php';

try {
    db();
} catch (PDOException $ex) {
    http_response_code(500);
    page_simple('Installation', function () { ?>
        <h1>Installation</h1>
        <div class="alerte erreur">Connexion à la base de données impossible : vérifiez les paramètres db_* de config.php.</div>
    <?php });
    exit;
}

// L'installation est verrouillée dès qu'un compte existe.
if (db_installee() && db()->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn() > 0) {
    rediriger('login.php');
}

$erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $identifiant = trim((string) ($_POST['identifiant'] ?? ''));
    $mdp = (string) ($_POST['mot_de_passe'] ?? '');
    if ($identifiant === '' || mb_strlen($mdp) < 8) {
        $erreur = 'Identifiant obligatoire et mot de passe de 8 caractères minimum.';
    } elseif ($mdp !== ($_POST['confirmation'] ?? '')) {
        $erreur = 'Les deux mots de passe ne correspondent pas.';
    } else {
        creer_schema(db(), db_est_mysql());
        $st = db()->prepare('INSERT INTO utilisateurs (identifiant, mot_de_passe, cree_le) VALUES (?,?,?)');
        $st->execute([$identifiant, password_hash($mdp, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
        flash('Installation terminée. Connectez-vous avec le compte créé.');
        rediriger('login.php');
    }
}

page_simple('Installation', function () use ($erreur) { ?>
    <h1>Installation</h1>
    <p class="muted">Création des tables et du compte administrateur.</p>
    <?php if ($erreur): ?><div class="alerte erreur"><?= e($erreur) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_champ() ?>
        <label>Identifiant <input name="identifiant" required autofocus></label>
        <label>Mot de passe <input type="password" name="mot_de_passe" minlength="8" required></label>
        <label>Confirmation <input type="password" name="confirmation" minlength="8" required></label>
        <button class="btn">Installer</button>
    </form>
<?php });
