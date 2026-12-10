<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();
exiger_permission('journal');

const LIBELLES_JOURNAL = [
    'connexion'                => 'Connexion',
    'generation'               => 'Génération d\'attestations',
    'import'                   => 'Import d\'une liste',
    'lot_modifie'              => 'Lot modifié',
    'lot_dates_groupees'       => 'Dates modifiées (plusieurs lots)',
    'lot_valide'               => 'Lot validé',
    'lot_modele'               => 'Modèle changé',
    'lot_supprime'             => 'Lot supprimé',
    'participant_ajoute'       => 'Participant ajouté',
    'participant_modifie'      => 'Participant modifié',
    'participant_supprime'     => 'Participant supprimé',
    'attestation_annulee'      => 'Attestation annulée',
    'attestation_retablie'     => 'Annulation levée',
    'statut'                   => 'Statut changé',
    'impression'               => 'Impression',
    'export'                   => 'Export Excel',
    'registre'                 => 'Registre imprimé',
    'sauvegarde'               => 'Sauvegarde',
    'utilisateur_cree'         => 'Compte créé',
    'utilisateur_role'         => 'Rôle changé',
    'utilisateur_active'       => 'Compte réactivé',
    'utilisateur_desactive'    => 'Compte désactivé',
    'utilisateur_mot_de_passe' => 'Mot de passe réinitialisé',
];

$qui = trim((string) ($_GET['qui'] ?? ''));
$action = trim((string) ($_GET['action'] ?? ''));
$sql = 'SELECT * FROM journal WHERE 1 = 1';
$params = [];
if ($qui !== '') {
    $sql .= ' AND utilisateur = ?';
    $params[] = $qui;
}
if ($action !== '') {
    $sql .= ' AND action = ?';
    $params[] = $action;
}
$st = db()->prepare($sql . ' ORDER BY id DESC LIMIT 300');
$st->execute($params);
$entrees = $st->fetchAll();
$personnes = db()->query('SELECT DISTINCT utilisateur FROM journal WHERE utilisateur IS NOT NULL ORDER BY utilisateur')->fetchAll(PDO::FETCH_COLUMN);

page('Journal', 'journal', function () use ($entrees, $personnes, $qui, $action) { ?>
    <div class="titre-page">
        <div>
            <h1>Journal d'activité</h1>
            <p class="muted">Qui a fait quoi, et quand. Les 300 dernières actions.</p>
        </div>
    </div>
    <form class="recherche" method="get">
        <select name="qui" aria-label="Filtrer par utilisateur">
            <option value="">Tous les utilisateurs</option>
            <?php foreach ($personnes as $p): ?><option <?= $p === $qui ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?>
        </select>
        <select name="action" aria-label="Filtrer par action">
            <option value="">Toutes les actions</option>
            <?php foreach (LIBELLES_JOURNAL as $cle => $libelle): ?>
                <option value="<?= e($cle) ?>" <?= $cle === $action ? 'selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn">Filtrer</button>
    </form>
    <section class="carte">
        <?php if (!$entrees): ?>
            <p class="muted">Aucune action enregistrée.</p>
        <?php else: ?>
        <div class="table-defile">
        <table>
            <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détails</th></tr></thead>
            <tbody>
            <?php foreach ($entrees as $j): ?>
                <tr>
                    <td class="nowrap"><?= e(date('d/m/Y H:i', strtotime($j['cree_le']))) ?></td>
                    <td><?= e((string) $j['utilisateur']) ?></td>
                    <td class="nowrap"><?= e(LIBELLES_JOURNAL[$j['action']] ?? $j['action']) ?></td>
                    <td><?= e((string) $j['details']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </section>
<?php });
