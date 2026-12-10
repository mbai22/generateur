<?php
/*
 * Export Excel (.xlsx) de la liste des diplômés.
 *   export.php?lot=12                 → un lot
 *   export.php?nom=…                  → une personne
 *   export.php?q=…&partenaire=…&etat= → mêmes filtres que l'historique
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/xlsx.php';
exiger_connexion();

$sql = 'SELECT a.*, l.formation, l.partenaire, l.date_debut, l.date_fin, l.duree, l.lieu, l.date_delivrance, l.lieu_delivrance, l.valide_le
        FROM attestations a JOIN lots l ON l.id = a.lot_id WHERE 1 = 1';
$params = [];
$titre = ['Attestations'];

if (!empty($_GET['lot'])) {
    $sql .= ' AND l.id = ?';
    $params[] = (int) $_GET['lot'];
}
if (($nom = trim((string) ($_GET['nom'] ?? ''))) !== '') {
    $sql .= ' AND LOWER(a.nom) = LOWER(?)';
    $params[] = $nom;
    $titre[] = $nom;
}
if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
    $sql .= ' AND (l.formation LIKE ? OR l.lieu LIKE ? OR l.partenaire LIKE ? OR a.nom LIKE ? OR a.numero LIKE ?)';
    array_push($params, ...array_fill(0, 5, '%' . $q . '%'));
}
$partenaire = trim((string) ($_GET['partenaire'] ?? ''));
if ($partenaire === '-') {
    $sql .= " AND (l.partenaire IS NULL OR l.partenaire = '')";
} elseif ($partenaire !== '') {
    $sql .= ' AND l.partenaire = ?';
    $params[] = $partenaire;
    $titre[] = $partenaire;
}
if (($_GET['etat'] ?? '') === 'sans_dates') {
    $sql .= ' AND l.date_debut IS NULL';
} elseif (($_GET['etat'] ?? '') === 'a_valider') {
    $sql .= ' AND l.valide_le IS NULL';
}
$st = db()->prepare($sql . ' ORDER BY l.formation, l.id, a.nom');
$st->execute($params);
$rangs = $st->fetchAll();

if (!empty($_GET['lot']) && $rangs) {
    $titre = ['Attestations', $rangs[0]['formation'], (string) $rangs[0]['partenaire']];
}
$d = fn(?string $v): string => $v ? date('d/m/Y', strtotime($v)) : '';

$lignes = array_map(fn($a) => [
    $a['numero'], $a['nom'], (string) $a['mention'], $a['formation'], (string) $a['partenaire'],
    $d($a['date_debut']), $d($a['date_fin']), (string) $a['duree'], (string) $a['lieu'],
    $d($a['date_delivrance']), (string) $a['lieu_delivrance'],
    $a['valide_le'] ? libelle_statut($a) : 'Lot à valider',
    $d($a['remise_le']), $d($a['annulee_le']), (string) $a['motif_annulation'],
    $a['jeton'] ? url_verification($a['jeton']) : '',
], $rangs);

journaliser('export', count($lignes) . ' ligne(s) — ' . implode(' · ', array_filter($titre)));

xlsx_envoyer(
    nom_fichier(...array_merge($titre, [date('Y-m-d')])) . '.xlsx',
    'Diplômés',
    ['N° attestation', 'Nom et prénoms', 'Mention', 'Formation', 'Partenaire', 'Début', 'Fin', 'Durée', 'Lieu',
     'Délivrée le', 'Délivrée à', 'Statut', 'Remise le', 'Annulée le', "Motif d'annulation", 'Lien de vérification'],
    $lignes,
    [17, 34, 12, 24, 18, 11, 11, 9, 13, 12, 13, 13, 11, 11, 24, 60]
);
