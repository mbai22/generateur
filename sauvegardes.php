<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();
exiger_permission('sauvegardes');

// Téléchargement : uniquement un nom de fichier de sauvegarde existant (aucun chemin arbitraire).
if (isset($_GET['fichier'])) {
    $nom = (string) $_GET['fichier'];
    $chemin = dossier_sauvegardes() . '/' . $nom;
    if (!preg_match('/^sauvegarde-\d{4}-\d{2}-\d{2}-\d{6}\.sql\.gz$/', $nom) || !is_file($chemin)) {
        http_response_code(404);
        exit('Sauvegarde introuvable.');
    }
    journaliser('sauvegarde', "Téléchargement $nom");
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="m2e-attestations-' . substr($nom, 11) . '"');
    header('Content-Length: ' . filesize($chemin));
    readfile($chemin);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $nom = creer_sauvegarde('manuelle');
    journaliser('sauvegarde', "Sauvegarde manuelle $nom");
    flash('Sauvegarde créée. Téléchargez-la pour en garder une copie hors du serveur.');
    rediriger('sauvegardes.php');
}

$sauvegardes = liste_sauvegardes();

page('Sauvegardes', 'sauvegardes', function () use ($sauvegardes) { ?>
    <div class="titre-page">
        <div>
            <h1>Sauvegardes</h1>
            <p class="muted">Une sauvegarde complète de la base est faite automatiquement chaque semaine (à la première visite d'un
                administrateur) ; les <?= SAUVEGARDE_GARDER ?> dernières sont conservées sur le serveur.</p>
        </div>
        <form method="post">
            <?= csrf_champ() ?>
            <button class="btn">Sauvegarder maintenant</button>
        </form>
    </div>

    <div class="alerte attention">
        <strong>Gardez une copie ailleurs.</strong> Une sauvegarde laissée sur le même serveur ne protège pas d'une panne du serveur :
        téléchargez régulièrement la plus récente (clé USB, Google Drive…). Ces fichiers contiennent les noms des apprenants : rangez-les en lieu sûr.
    </div>

    <section class="carte">
        <?php if (!$sauvegardes): ?>
            <p class="muted">Aucune sauvegarde pour le moment.</p>
        <?php else: ?>
        <table>
            <thead><tr><th>Date</th><th>Taille</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($sauvegardes as $i => $s): ?>
                <tr>
                    <td><?= e(date('d/m/Y à H:i', $s['date'])) ?><?= $i === 0 ? ' <span class="badge-mini">la plus récente</span>' : '' ?></td>
                    <td><?= e(number_format($s['taille'] / 1024, 1, ',', ' ')) ?> Ko</td>
                    <td class="actions"><a class="btn petit" href="sauvegardes.php?fichier=<?= e(rawurlencode($s['fichier'])) ?>">Télécharger</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>

    <section class="carte aide">
        <strong>Restaurer une sauvegarde</strong>
        <ol>
            <li>Décompressez le fichier téléchargé (.sql.gz → .sql, avec 7-Zip par exemple).</li>
            <li>Dans hPanel › Bases de données › phpMyAdmin, sélectionnez la base de l'application puis « Importer » ce fichier .sql.</li>
            <li>Les données de la sauvegarde remplacent alors les données actuelles.</li>
        </ol>
    </section>
<?php });
