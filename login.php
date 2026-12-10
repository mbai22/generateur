<?php
require __DIR__ . '/includes/bootstrap.php';

if (!db_installee()) {
    rediriger('install.php');
}
if (utilisateur()) {
    rediriger('index.php');
}

$erreur = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $st = db()->prepare('SELECT * FROM utilisateurs WHERE identifiant = ?');
    $st->execute([trim((string) ($_POST['identifiant'] ?? ''))]);
    $u = $st->fetch();
    if ($u && password_verify((string) ($_POST['mot_de_passe'] ?? ''), $u['mot_de_passe'])) {
        session_regenerate_id(true);
        $_SESSION['utilisateur'] = ['id' => $u['id'], 'identifiant' => $u['identifiant']];
        rediriger('index.php');
    }
    usleep(500000); // ralentit les essais en série
    $erreur = 'Identifiant ou mot de passe incorrect.';
}

page_simple('Connexion', function () use ($erreur) { ?>
    <h1>Connexion</h1>
    <?php if ($erreur): ?><div class="alerte erreur"><?= e($erreur) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_champ() ?>
        <label>Identifiant <input name="identifiant" required autofocus></label>
        <label>Mot de passe <input type="password" name="mot_de_passe" required></label>
        <button class="btn">Se connecter</button>
    </form>
<?php });
