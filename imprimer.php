<?php
/*
 * Page imprimable : une attestation par feuille A4.
 *   imprimer.php?lot=12      → toutes les attestations d'un lot
 *   imprimer.php?id=34       → une seule attestation
 *   imprimer.php?modele=3    → aperçu d'un modèle avec des données fictives
 * « Imprimer / PDF » ouvre la boîte d'impression du navigateur :
 * choisir l'imprimante, ou « Enregistrer au format PDF ».
 */
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$pdo = db();
$pages = [];

if (isset($_GET['modele'])) {
    $st = $pdo->prepare('SELECT * FROM modeles WHERE id = ?');
    $st->execute([(int) $_GET['modele']]);
    $modele = $st->fetch();
    $lot = [
        'formation' => 'Maçonnerie', 'date_debut' => date('Y-m-d', strtotime('-3 months')),
        'date_fin' => date('Y-m-d'), 'duree' => '3 mois', 'lieu' => "N'Djamena",
        'competences' => "Construction des murs\nRéalisation des fondations\nPréparation du béton\nLecture de plans simples\nRespect des normes de sécurité",
        'formateur' => '', 'date_delivrance' => date('Y-m-d'), 'lieu_delivrance' => "N'Djamena",
    ];
    $attestations = [['nom' => 'Jean-Baptiste EXEMPLE', 'mention' => 'Très bien', 'numero' => numero_attestation(1, date('Y-m-d'))]];
    $titre = 'Aperçu – ' . ($modele['nom'] ?? '');
} else {
    if (isset($_GET['id'])) {
        $st = $pdo->prepare('SELECT * FROM attestations WHERE id = ?');
        $st->execute([(int) $_GET['id']]);
        $attestations = $st->fetchAll();
        $lotId = (int) ($attestations[0]['lot_id'] ?? 0);
    } else {
        $lotId = (int) ($_GET['lot'] ?? 0);
        $st = $pdo->prepare('SELECT * FROM attestations WHERE lot_id = ? ORDER BY id');
        $st->execute([$lotId]);
        $attestations = $st->fetchAll();
    }
    $st = $pdo->prepare('SELECT * FROM lots WHERE id = ?');
    $st->execute([$lotId]);
    $lot = $st->fetch();
    $modele = null;
    if ($lot) {
        $st = $pdo->prepare('SELECT * FROM modeles WHERE id = ?');
        $st->execute([$lot['modele_id']]);
        $modele = $st->fetch();
    }
    $titre = count($attestations) === 1
        ? 'Attestation – ' . ($attestations[0]['nom'] ?? '')
        : 'Attestations – ' . ($lot['formation'] ?? '');
}

if (!$modele || !$lot || !$attestations) {
    http_response_code(404);
    exit('Rien à imprimer.');
}

foreach ($attestations as $a) {
    $pages[] = rendre_modele($modele['html'], valeurs_attestation($lot, $a));
}

// Vignette : première page seule, sans barre ni ombre (aperçus dans le choix du modèle).
$vignette = isset($_GET['vignette']);
if ($vignette) {
    $pages = array_slice($pages, 0, 1);
}

$paysage = $modele['orientation'] !== 'portrait';
$largeur = $paysage ? '297mm' : '210mm';
$hauteur = $paysage ? '210mm' : '297mm';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title><?= e($titre) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;700&family=Great+Vibes&family=Montserrat:wght@400;500;700;800&display=swap">
<style>
    @page { size: A4 <?= $paysage ? 'landscape' : 'portrait' ?>; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body { background: #6b7280; font-family: Arial, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .barre { position: sticky; top: 0; z-index: 10; display: flex; gap: 12px; align-items: center; justify-content: center;
             padding: 12px; background: #111827; color: #fff; font-size: 14px; }
    .barre button { background: #2563eb; color: #fff; border: 0; border-radius: 6px; padding: 10px 18px; font-size: 15px; cursor: pointer; }
    .barre button.gris { background: #374151; }
    .feuilles { padding: 20px 0; }
    .page { position: relative; width: <?= $largeur ?>; height: <?= $hauteur ?>; margin: 0 auto 20px; background: #fff;
            overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,.35); page-break-after: always; break-after: page; }
    .page:last-child { page-break-after: auto; break-after: auto; }
    .page > img.fond { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: fill; z-index: 0; }
    .page > .calque { position: absolute; inset: 0; z-index: 1; }
    body.vignette { background: #fff; overflow: hidden; }
    body.vignette .barre { display: none; }
    body.vignette .feuilles { padding: 0; }
    body.vignette .page { margin: 0; box-shadow: none; }
    @media print {
        body { background: #fff; }
        .barre { display: none; }
        .feuilles { padding: 0; }
        .page { margin: 0; box-shadow: none; }
    }
    /* --- CSS du modèle --- */
    <?= str_replace('</', '<\/', (string) $modele['css']) ?>
</style>
</head>
<body class="<?= $vignette ? 'vignette' : '' ?>">
    <div class="barre">
        <span><?= count($pages) ?> attestation(s) · A4 <?= $paysage ? 'paysage' : 'portrait' ?></span>
        <button onclick="window.print()">Imprimer / Enregistrer en PDF</button>
        <button class="gris" onclick="window.close()">Fermer</button>
    </div>
    <div class="feuilles">
        <?php foreach ($pages as $html): ?>
            <div class="page">
                <?php if ($modele['fond']): ?><img class="fond" src="<?= e($modele['fond']) ?>" alt=""><?php endif; ?>
                <div class="calque"><?= $html ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <script>
    // Si un texte long risque de toucher le bas de page (sceau, signatures), on réduit sa taille.
    document.fonts.ready.then(function () {
        document.querySelectorAll('.page').forEach(function (page) {
            var texte = page.querySelector('.texte, .bb-texte, .eo-texte'),
                obstacle = page.querySelector('.sceau, .bb-pied, .eo-pied');
            if (!texte || !obstacle) return;
            var taille = parseFloat(getComputedStyle(texte).fontSize);
            while (texte.getBoundingClientRect().bottom > obstacle.getBoundingClientRect().top - 6 && taille > 9) {
                taille -= 0.5;
                texte.style.fontSize = taille + 'px';
            }
        });
    });
    </script>
</body>
</html>
