<?php
/* Fiche d'un apprenant : toutes ses attestations, toutes formations confondues. */
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$nom = nettoyer_nom((string) ($_GET['nom'] ?? ''));
if ($nom === '') {
    rediriger('historique.php');
}
$st = db()->prepare('SELECT a.*, l.formation, l.partenaire, l.date_debut, l.date_fin, l.duree, l.date_delivrance, l.valide_le
                     FROM attestations a JOIN lots l ON l.id = a.lot_id WHERE LOWER(a.nom) = LOWER(?) ORDER BY l.date_delivrance DESC, a.id DESC');
$st->execute([$nom]);
$attestations = $st->fetchAll();

// Noms proches (fautes de frappe, ordre des prénoms) : aide à repérer les doublons.
$proches = [];
$mots = array_filter(explode(' ', $nom), fn($m) => mb_strlen($m) >= 4);
if ($mots) {
    $conditions = implode(' AND ', array_fill(0, min(2, count($mots)), 'nom LIKE ?'));
    $st = db()->prepare("SELECT DISTINCT nom FROM attestations WHERE $conditions AND LOWER(nom) <> LOWER(?) ORDER BY nom LIMIT 8");
    $st->execute([...array_map(fn($m) => "%$m%", array_slice(array_values($mots), 0, 2)), $nom]);
    $proches = $st->fetchAll(PDO::FETCH_COLUMN);
}

page($nom, 'historique', function () use ($nom, $attestations, $proches) { ?>
    <div class="titre-page">
        <div>
            <h1><?= e($nom) ?></h1>
            <p class="muted"><?= count($attestations) ?> attestation(s)<?php if ($attestations): ?> ·
                <?= e(implode(', ', array_unique(array_column($attestations, 'formation')))) ?><?php endif; ?></p>
        </div>
        <?php if ($attestations): ?>
            <a class="btn secondaire" href="export.php?nom=<?= e(rawurlencode($nom)) ?>">Exporter vers Excel</a>
        <?php endif; ?>
    </div>

    <section class="carte">
        <?php if (!$attestations): ?>
            <p class="muted">Aucune attestation à ce nom.</p>
        <?php else: ?>
        <div class="table-defile">
        <table>
            <thead><tr><th>N°</th><th>Formation</th><th>Partenaire</th><th>Période</th><th>Délivrance</th><th>Statut</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($attestations as $a): ?>
                <tr class="<?= $a['annulee_le'] ? 'ligne-annulee' : '' ?>">
                    <td class="mono"><?= e($a['numero']) ?></td>
                    <td><strong><?= e($a['formation']) ?></strong><?php if ($a['mention']): ?><br><span class="muted">Mention <?= e($a['mention']) ?></span><?php endif; ?></td>
                    <td><?= e((string) $a['partenaire']) ?: '<span class="muted">—</span>' ?></td>
                    <td class="nowrap"><?= $a['date_debut'] ? e(periode_courte($a['date_debut'], $a['date_fin'])) : '<span class="muted">—</span>' ?></td>
                    <td class="nowrap"><?= e(date('d/m/Y', strtotime($a['date_delivrance']))) ?></td>
                    <td>
                        <?php if (!$a['valide_le']): ?><span class="statut attente">Lot à valider</span>
                        <?php else: ?><span class="statut <?= e(classe_statut($a)) ?>"><?= e(libelle_statut($a)) ?></span><?php endif; ?>
                        <?php if ($a['remise_le']): ?><div class="muted petit-texte">le <?= e(date('d/m/Y', strtotime($a['remise_le']))) ?></div><?php endif; ?>
                    </td>
                    <td class="actions">
                        <?php if (!$a['annulee_le']): ?><a class="btn petit" href="imprimer.php?id=<?= (int) $a['id'] ?>" target="_blank">Imprimer</a><?php endif; ?>
                        <a class="btn petit secondaire" href="lot.php?id=<?= (int) $a['lot_id'] ?>#a<?= (int) $a['id'] ?>">Lot</a>
                        <?php if ($a['jeton']): ?><a class="btn petit secondaire" href="verifier.php?c=<?= e($a['jeton']) ?>" target="_blank">Vérification</a><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($proches): ?>
        <section class="carte">
            <h2>Noms proches</h2>
            <p class="muted">S'agit-il de la même personne écrite autrement ? Corrigez le nom dans le lot concerné pour regrouper ses attestations.</p>
            <div class="liste-pastilles">
                <?php foreach ($proches as $p): ?><a class="pastille" href="apprenant.php?nom=<?= e(rawurlencode($p)) ?>"><?= e($p) ?></a><?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
<?php });
