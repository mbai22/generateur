<?php
function afficher_lots(array $lots): void
{ ?>
    <div class="table-defile">
    <table>
        <thead>
            <tr><th>Formation</th><th>Période</th><th>Participants</th><th>Modèle</th><th>Délivrance</th><th></th></tr>
        </thead>
        <tbody>
        <?php foreach ($lots as $l): ?>
            <tr>
                <td><strong><?= e($l['formation']) ?></strong><?php if ($l['lieu']): ?><br><span class="muted"><?= e($l['lieu']) ?></span><?php endif; ?></td>
                <td class="nowrap"><?= e(periode_courte($l['date_debut'], $l['date_fin'])) ?></td>
                <td><?= (int) $l['nb'] ?></td>
                <td><?= e($l['modele']) ?></td>
                <td class="nowrap"><?= e(date('d/m/Y', strtotime($l['date_delivrance']))) ?></td>
                <td class="actions">
                    <a class="btn petit" href="imprimer.php?lot=<?= (int) $l['id'] ?>" target="_blank">Imprimer / PDF</a>
                    <a class="btn petit secondaire" href="lot.php?id=<?= (int) $l['id'] ?>">Détails</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php }
