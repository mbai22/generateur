<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/table_lots.php';
exiger_connexion();

$q = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT l.*, m.nom AS modele, (SELECT COUNT(*) FROM attestations a WHERE a.lot_id = l.id) AS nb
        FROM lots l JOIN modeles m ON m.id = l.modele_id';
$params = [];
if ($q !== '') {
    // Recherche dans l'intitulé de la formation, le lieu, le nom d'un participant ou le numéro.
    $sql .= ' WHERE l.formation LIKE ? OR l.lieu LIKE ?
              OR l.id IN (SELECT lot_id FROM attestations WHERE nom LIKE ? OR numero LIKE ?)';
    $params = array_fill(0, 4, '%' . $q . '%');
}
$sql .= ' ORDER BY l.id DESC LIMIT 200';
$st = db()->prepare($sql);
$st->execute($params);
$lots = $st->fetchAll();

page('Historique', 'historique', function () use ($lots, $q) { ?>
    <div class="titre-page"><h1>Historique</h1></div>
    <form class="recherche" method="get">
        <input type="search" name="q" aria-label="Rechercher dans l'historique" value="<?= e($q) ?>" placeholder="Formation, lieu, participant ou n° d'attestation…">
        <button class="btn">Rechercher</button>
    </form>
    <section class="carte">
        <?php if (!$lots): ?>
            <p class="muted">Aucun résultat.</p>
        <?php else: afficher_lots($lots); endif; ?>
    </section>
<?php });
