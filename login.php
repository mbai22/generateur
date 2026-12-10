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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    if ($bloque) {
        http_response_code(429);
        $erreur = 'Trop de tentatives échouées. Réessayez dans ' . FENETRE_MINUTES . ' minutes.';
    } else {
        $st = $pdo->prepare('SELECT * FROM utilisateurs WHERE identifiant = ?');
        $st->execute([trim((string) ($_POST['identifiant'] ?? ''))]);
        $u = $st->fetch();
        if ($u && password_verify((string) ($_POST['mot_de_passe'] ?? ''), $u['mot_de_passe'])) {
            // Hachage mis à niveau si l'algorithme par défaut de PHP a évolué.
            if (password_needs_rehash($u['mot_de_passe'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?')
                    ->execute([password_hash((string) $_POST['mot_de_passe'], PASSWORD_DEFAULT), $u['id']]);
            }
            $pdo->prepare('DELETE FROM tentatives_connexion WHERE ip = ? OR cree_le < ?')->execute([$ip, $depuis]);
            session_regenerate_id(true);
            $_SESSION['utilisateur'] = ['id' => (int) $u['id'], 'identifiant' => $u['identifiant']];
            rediriger('index.php');
        }
        $pdo->prepare('INSERT INTO tentatives_connexion (ip, cree_le) VALUES (?, ?)')->execute([$ip, date('Y-m-d H:i:s')]);
        usleep(400000);
        $erreur = 'Identifiant ou mot de passe incorrect.';
    }
}

page_simple('Connexion', function () use ($erreur) { ?>
    <h1>Connexion</h1>
    <?php if ($erreur): ?><div class="alerte erreur" role="alert"><?= e($erreur) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_champ() ?>
        <label>Identifiant <input name="identifiant" required autofocus autocomplete="username"></label>
        <label>Mot de passe <input type="password" name="mot_de_passe" required autocomplete="current-password"></label>
        <button class="btn" type="submit">Se connecter</button>
    </form>
<?php });
