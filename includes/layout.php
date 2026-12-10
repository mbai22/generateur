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

function page(string $titre, string $actif, callable $contenu): void
{
    global $CONFIG;
    $menu = [
        'index.php'      => ['Tableau de bord', 'accueil'],
        'generer.php'    => ['Générer', 'generer'],
        'historique.php' => ['Historique', 'historique'],
        'formations.php' => ['Formations', 'formations'],
        'modeles.php'    => ['Modèles', 'modeles'],
    ];
    $f = flash();
    $identifiant = utilisateur()['identifiant'] ?? '';
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?> · <?= e($CONFIG['app_nom']) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <a class="marque" href="index.php"><img src="assets/logo-m2e-blanc.png" alt="<?= e($CONFIG['organisme']) ?>"></a>
        <div class="nav-titre">Navigation</div>
        <nav>
            <?php foreach ($menu as $lien => [$libelle, $cle]): ?>
                <a href="<?= e($lien) ?>" class="<?= $cle === $actif ? 'actif' : '' ?>"><?= icone($cle) ?><span><?= e($libelle) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <div class="nav-titre">Compte</div>
        <div class="compte">
            <span class="avatar"><?= e(mb_strtoupper(mb_substr($identifiant, 0, 1))) ?></span>
            <span class="compte-nom"><?= e($identifiant) ?><small>Administrateur</small></span>
            <a href="logout.php" title="Déconnexion" class="sortie">⏻</a>
        </div>
    </aside>
    <main class="contenu">
        <?php if ($f): ?><div class="alerte <?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endif; ?>
        <?php $contenu(); ?>
    </main>
</div>
<script>
// Les aperçus de modèles sont des pages A4 (1123 px) réduites à la largeur de leur carte.
(function () {
    var vignettes = document.querySelectorAll('.vignette');
    if (!vignettes.length || !window.ResizeObserver) return;
    var ro = new ResizeObserver(function (entrees) {
        entrees.forEach(function (e) { e.target.style.setProperty('--echelle', e.contentRect.width / 1123); });
    });
    vignettes.forEach(function (v) { ro.observe(v); });
})();
</script>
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
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titre) ?> · <?= e($CONFIG['app_nom']) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="centre">
    <div class="carte etroite">
        <img class="logo-connexion" src="assets/logo-m2e.png" alt="<?= e($CONFIG['organisme']) ?>">
        <?php if ($f): ?><div class="alerte <?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endif; ?>
        <?php $contenu(); ?>
    </div>
</body>
</html>
<?php
}
