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
    $attestations = [['nom' => 'ABAKAR MAHAMAT EXEMPLE', 'mention' => 'Très bien', 'numero' => numero_attestation(1, date('Y-m-d')), 'jeton' => 'apercu']];
    $titre = 'Aperçu – ' . ($modele['nom'] ?? '');
} else {
    if (isset($_GET['id'])) {
        $st = $pdo->prepare('SELECT * FROM attestations WHERE id = ?');
        $st->execute([(int) $_GET['id']]);
        $attestations = $st->fetchAll();
        $lotId = (int) ($attestations[0]['lot_id'] ?? 0);
    } else {
        $lotId = (int) ($_GET['lot'] ?? 0);
        // Les attestations annulées ne sont jamais imprimées avec le lot.
        $st = $pdo->prepare('SELECT * FROM attestations WHERE lot_id = ? AND annulee_le IS NULL ORDER BY id');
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

$apercu = isset($_GET['modele']);
$vignette = isset($_GET['vignette']);
$projet = !$apercu && !lot_valide($lot);
$telecharger = isset($_GET['telecharger']);
if ($telecharger) {
    // Titre de la page = nom proposé par le navigateur pour le fichier PDF.
    $titre = nom_fichier($lot['formation'], (string) ($lot['partenaire'] ?? ''), substr((string) $lot['date_delivrance'], 0, 4),
                         count($attestations) === 1 ? (string) $attestations[0]['nom'] : '');
}

// Une attestation d'un lot validé ouverte pour impression passe de « à imprimer » à « imprimée ».
if (!$apercu && !$vignette && !$projet) {
    $ids = array_map(fn($a) => (int) $a['id'],
        array_filter($attestations, fn($a) => ($a['statut'] ?? '') === 'a_imprimer' && empty($a['annulee_le'])));
    if ($ids) {
        $pdo->prepare("UPDATE attestations SET statut = 'imprimee', imprimee_le = ? WHERE id IN (" . implode(',', $ids) . ')')
            ->execute([date('Y-m-d H:i:s')]);
        journaliser('impression', count($ids) . " attestation(s) — {$lot['formation']}" . (!empty($lot['partenaire']) ? " ({$lot['partenaire']})" : ''));
    }
}

foreach ($attestations as $a) {
    $pages[] = [rendre_modele($modele['html'], valeurs_attestation($lot, $a)), !empty($a['annulee_le'])];
}

// Vignette : première page seule, sans barre ni ombre (aperçus dans le choix du modèle).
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
    .filigrane { position: absolute; inset: 0; z-index: 5; display: grid; place-items: center; pointer-events: none; }
    .filigrane span { transform: rotate(-24deg); font: 800 92pt/1 Arial, sans-serif; letter-spacing: 6mm; color: rgba(179,38,30,.16);
                      border: 3mm solid rgba(179,38,30,.16); padding: 6mm 14mm; border-radius: 8mm; }
    .barre .avert { background: #b45309; padding: 6px 12px; border-radius: 6px; }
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
<body class="<?= $vignette ? 'vignette' : '' ?>"<?= $telecharger ? ' data-telecharger' : '' ?>>
    <div class="barre">
        <span><?= count($pages) ?> attestation(s) · A4 <?= $paysage ? 'paysage' : 'portrait' ?></span>
        <?php if ($projet): ?><span class="avert">Lot non validé : impression en PROJET</span><?php endif; ?>
        <?php if ($telecharger): ?><span>Choisissez « Enregistrer au format PDF » comme destination.</span><?php endif; ?>
        <button type="button" id="btn-imprimer">Imprimer / Enregistrer en PDF</button>
        <button type="button" class="gris" id="btn-fermer">Fermer</button>
    </div>
    <div class="feuilles">
        <?php foreach ($pages as [$html, $annulee]): ?>
            <div class="page">
                <?php if ($annulee || $projet): ?><div class="filigrane"><span><?= $annulee ? 'ANNULÉE' : 'PROJET' ?></span></div><?php endif; ?>
                <?php if ($modele['fond']): ?><img class="fond" src="<?= e($modele['fond']) ?>" alt=""><?php endif; ?>
                <div class="calque"><?= $html ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <script src="assets/impression.js?v=<?= filemtime(RACINE . '/assets/impression.js') ?>" defer></script>
</body>
</html>
