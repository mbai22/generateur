<?php
require __DIR__ . '/includes/bootstrap.php';

if (!db_installee()) {
    rediriger('install.php');
}
if (utilisateur()) {
    rediriger('index.php');
}

const ESSAIS_MAX = 5;           // échecs autorisés…
const FENETRE_MINUTES = 15;     // …sur cette durée, par adresse IP

$pdo = db();
creer_table_tentatives($pdo, db_est_mysql());
$ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? 'inconnue'), 0, 45);
$depuis = date('Y-m-d H:i:s', time() - FENETRE_MINUTES * 60);

$compter = $pdo->prepare('SELECT COUNT(*) FROM tentatives_connexion WHERE ip = ? AND cree_le >= ?');
$compter->execute([$ip, $depuis]);
$bloque = (int) $compter->fetchColumn() >= ESSAIS_MAX;

$erreur = null;
$identifiant = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $identifiant = trim((string) ($_POST['identifiant'] ?? ''));
    if ($bloque) {
        http_response_code(429);
        $erreur = 'Trop de tentatives échouées. Réessayez dans ' . FENETRE_MINUTES . ' minutes.';
    } else {
        $st = $pdo->prepare('SELECT * FROM utilisateurs WHERE identifiant = ?');
        $st->execute([$identifiant]);
        $u = $st->fetch();
        if ($u && password_verify((string) ($_POST['mot_de_passe'] ?? ''), $u['mot_de_passe'])) {
            // Hachage mis à niveau si l'algorithme par défaut de PHP a évolué.
            if (password_needs_rehash($u['mot_de_passe'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?')
                    ->execute([password_hash((string) $_POST['mot_de_passe'], PASSWORD_DEFAULT), $u['id']]);
            }
            $pdo->prepare('DELETE FROM tentatives_connexion WHERE ip = ? OR cree_le < ?')->execute([$ip, $depuis]);
            session_regenerate_id(true);
            if ((int) ($u['actif'] ?? 1) !== 1) {
                $erreur = 'Ce compte est désactivé. Contactez l\'administrateur.';
            } else {
                $_SESSION['utilisateur'] = ['id' => (int) $u['id'], 'identifiant' => $u['identifiant'], 'role' => $u['role'] ?? 'admin'];
                journaliser('connexion', '', $u['identifiant']);
                rediriger('index.php');
            }
        } else {
            $pdo->prepare('INSERT INTO tentatives_connexion (ip, cree_le) VALUES (?, ?)')->execute([$ip, date('Y-m-d H:i:s')]);
            usleep(400000);
            $erreur = 'Identifiant ou mot de passe incorrect.';
        }
    }
}

$f = flash();
?>
<!DOCTYPE html>
<html lang="fr">
<?php entete_html('Connexion'); ?>
<body class="page-connexion">
<div class="cx-carte">
    <section class="cx-visuel" aria-hidden="true">
        <p class="cx-accroche">Vos attestations de fin de formation, en <span class="cx-souligne">quelques clics.</span></p>
        <p class="cx-sous-titre">Saisissez les participants, choisissez le modèle et imprimez des attestations officielles M2E École Polytechnique.</p>
        <span class="cx-illustration"></span>
    </section>

    <main class="cx-formulaire">
        <img class="cx-logo" src="assets/logo-m2e.png" alt="<?= e($CONFIG['organisme']) ?>" width="170" height="92">
        <h1>Bon retour !</h1>
        <p class="cx-intro">Connectez-vous à votre espace</p>

        <?php alerte_flash($f); ?>
        <?php if ($erreur): ?><div class="alerte erreur" role="alert"><?= e($erreur) ?></div><?php endif; ?>

        <form method="post">
            <?= csrf_champ() ?>
            <label class="cx-champ">
                <span class="visuellement-cache">Identifiant</span>
                <input name="identifiant" value="<?= e($identifiant) ?>" placeholder="Identifiant" required autofocus autocomplete="username">
            </label>
            <label class="cx-champ">
                <span class="visuellement-cache">Mot de passe</span>
                <input type="password" name="mot_de_passe" id="mot-de-passe" placeholder="Mot de passe" required autocomplete="current-password">
                <button type="button" class="cx-oeil" data-afficher="mot-de-passe" aria-label="Afficher le mot de passe" aria-pressed="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="barre" d="M3 3l18 18"/></svg>
                </button>
            </label>
            <p class="cx-oubli">Mot de passe oublié ? Contactez l'administrateur.</p>
            <button class="cx-bouton" type="submit">Se connecter</button>
        </form>

        <p class="cx-pied">Accès réservé au personnel de <?= e($CONFIG['organisme']) ?></p>
    </main>
</div>
</body>
</html>
