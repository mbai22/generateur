<?php
/* Gabarits de page : page() pour le tableau de bord, page_simple() pour connexion/installation. */

function icone(string $nom): string
{
    $chemins = [
        'accueil'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'generer'     => '<path d="M12 5v14M5 12h14"/>',
        'historique'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'formations'  => '<path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c3 2 9 2 12 0v-5"/>',
        'modeles'     => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M7 9h10M7 13h6"/>',
        'importer'    => '<path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 17v3h16v-3"/>',
        'utilisateurs' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.6 3.4-5.5 6.5-5.5s5.7 1.9 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18.5 14.8c1.6.9 2.6 2.6 3 5.2"/>',
        'journal'     => '<path d="M6 3h12v18H6z"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'sauvegardes' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/>',
    ];
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($chemins[$nom] ?? '') . '</svg>';
}

/** Carte de choix d'un modèle, avec aperçu réel (vignette de imprimer.php). */
function carte_modele(array $m, bool $coche, string $nom = 'modele_id'): string
{
    $id = (int) $m['id'];
    return '<label class="choix-modele">'
        . '<input type="radio" name="' . e($nom) . '" value="' . $id . '"' . ($coche ? ' checked' : '') . ' required>'
        . '<span class="vignette"><iframe src="imprimer.php?modele=' . $id . '&amp;vignette=1" loading="lazy" tabindex="-1" title="Aperçu ' . e($m['nom']) . '"></iframe></span>'
        . '<span class="vignette-nom">' . e($m['nom']) . '</span>'
        . '</label>';
}

/** URL d'un fichier statique avec sa date de modification : le navigateur peut le garder en cache sans risque. */
function ressource(string $chemin): string
{
    $fichier = RACINE . '/' . $chemin;
    return e($chemin) . (is_file($fichier) ? '?v=' . filemtime($fichier) : '');
}

/** <head> commun à toutes les pages. */
function entete_html(string $titre): void
{
    global $CONFIG; ?>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="description" content="Génération des attestations de fin de formation — <?= e($CONFIG['organisme']) ?>">
    <meta name="theme-color" content="#0f3048">
    <title><?= e($titre) ?> · <?= e($CONFIG['app_nom']) ?></title>
    <link rel="icon" href="<?= ressource('assets/favicon.svg') ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= ressource('assets/style.css') ?>">
    <script src="<?= ressource('assets/app.js') ?>" defer></script>
</head>
<?php
}

function alerte_flash(?array $f): void
{
    if ($f) {
        $role = $f['type'] === 'erreur' ? 'alert' : 'status';
        echo '<div class="alerte ' . e($f['type']) . '" role="' . $role . '">' . e($f['message']) . '</div>';
    }
}

function page(string $titre, string $actif, callable $contenu): void
{
    global $CONFIG;
    $menu = [
        'index.php'      => ['Tableau de bord', 'accueil'],
        'generer.php'    => ['Générer', 'generer'],
        'import.php'     => ['Importer une liste', 'importer'],
        'historique.php' => ['Historique', 'historique'],
        'formations.php' => ['Formations', 'formations'],
        'modeles.php'    => ['Modèles', 'modeles'],
    ];
    $menu = array_filter($menu, fn($m) => peut($m[1]));
    $admin = array_filter([
        'utilisateurs.php' => ['Utilisateurs', 'utilisateurs'],
        'journal.php'      => ['Journal', 'journal'],
        'sauvegardes.php'  => ['Sauvegardes', 'sauvegardes'],
    ], fn($m) => peut($m[1]));
    $f = flash();
    $identifiant = utilisateur()['identifiant'] ?? '';
    ?>
<!DOCTYPE html>
<html lang="fr">
<?php entete_html($titre); ?>
<body>
<a class="lien-evitement" href="#contenu">Aller au contenu</a>
<div class="app">
    <aside class="sidebar">
        <a class="marque" href="index.php"><img src="assets/logo-m2e-blanc.png" alt="<?= e($CONFIG['organisme']) ?> — tableau de bord" width="150" height="82"></a>
        <div class="nav-titre" id="titre-nav">Navigation</div>
        <nav aria-labelledby="titre-nav">
            <?php foreach ($menu as $lien => [$libelle, $cle]): ?>
                <a href="<?= e($lien) ?>"<?= $cle === $actif ? ' class="actif" aria-current="page"' : '' ?>><?= icone($cle) ?><span><?= e($libelle) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($admin): ?>
            <div class="nav-titre" id="titre-admin">Administration</div>
            <nav aria-labelledby="titre-admin">
                <?php foreach ($admin as $lien => [$libelle, $cle]): ?>
                    <a href="<?= e($lien) ?>"<?= $cle === $actif ? ' class="actif" aria-current="page"' : '' ?>><?= icone($cle) ?><span><?= e($libelle) ?></span></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <div class="nav-titre">Compte</div>
        <div class="compte">
            <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($identifiant, 0, 1))) ?></span>
            <a class="compte-nom<?= $actif === 'compte' ? ' actif' : '' ?>" href="compte.php"<?= $actif === 'compte' ? ' aria-current="page"' : '' ?>><?= e($identifiant) ?><small><?= e(ROLES[role()] ?? '') ?> · Mon compte</small></a>
            <form method="post" action="logout.php" class="en-ligne">
                <?= csrf_champ() ?>
                <button type="submit" class="sortie" title="Se déconnecter" aria-label="Se déconnecter">⏻</button>
            </form>
        </div>
    </aside>
    <main class="contenu" id="contenu" tabindex="-1">
        <?php alerte_flash($f); ?>
        <?php $contenu(); ?>
    </main>
</div>
</body>
</html>
<?php
}

function page_simple(string $titre, callable $contenu): void
{
    global $CONFIG;
    $f = flash();
    ?>
<!DOCTYPE html>
<html lang="fr">
<?php entete_html($titre); ?>
<body class="centre">
    <main class="carte etroite">
        <img class="logo-connexion" src="assets/logo-m2e.png" alt="<?= e($CONFIG['organisme']) ?>" width="190" height="103">
        <?php alerte_flash($f); ?>
        <?php $contenu(); ?>
    </main>
</body>
</html>
<?php
}
