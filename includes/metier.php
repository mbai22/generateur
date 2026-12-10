<?php
/*
 * Règles métier partagées : rôles et permissions, journal d'activité, statuts des attestations,
 * validation des lots et mise à niveau de la structure de la base.
 */

/* ------------------------------------------------------------------ */
/* Structure de la base (ajouts de décembre 2026)                       */
/* ------------------------------------------------------------------ */

function colonne_existe(string $table, string $colonne): bool
{
    try {
        db()->query("SELECT $colonne FROM $table WHERE 1 = 0");
        return true;
    } catch (PDOException) {
        return false;
    }
}

function ajouter_colonne(string $table, string $colonne, string $definition): void
{
    if (!colonne_existe($table, $colonne)) {
        db()->exec("ALTER TABLE $table ADD COLUMN $colonne $definition");
    }
}

/**
 * Rôles, partenaires, statuts, annulation, validation et journal.
 * Appelée une seule fois par base (migration « structure-v2 »), et à l'installation.
 */
function migrer_structure_v2(): void
{
    $pdo = db();
    $mysql = db_est_mysql();

    ajouter_colonne('utilisateurs', 'role', "VARCHAR(20) NOT NULL DEFAULT 'admin'");
    ajouter_colonne('utilisateurs', 'nom_complet', 'VARCHAR(150) NULL');
    ajouter_colonne('utilisateurs', 'actif', 'SMALLINT NOT NULL DEFAULT 1');

    ajouter_colonne('lots', 'partenaire', 'VARCHAR(150) NULL');
    ajouter_colonne('lots', 'valide_par', 'VARCHAR(80) NULL');
    ajouter_colonne('lots', 'valide_le', 'DATETIME NULL');

    ajouter_colonne('attestations', 'statut', "VARCHAR(20) NOT NULL DEFAULT 'a_imprimer'");
    ajouter_colonne('attestations', 'imprimee_le', 'DATETIME NULL');
    ajouter_colonne('attestations', 'remise_le', 'DATETIME NULL');
    ajouter_colonne('attestations', 'annulee_le', 'DATETIME NULL');
    ajouter_colonne('attestations', 'motif_annulation', 'VARCHAR(255) NULL');

    $id = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $suffix = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS journal (
        id $id,
        utilisateur VARCHAR(80) NULL,
        action VARCHAR(60) NOT NULL,
        details VARCHAR(500) NULL,
        ip VARCHAR(45) NULL,
        cree_le DATETIME NOT NULL
    )$suffix");

    // Les lots créés avant la validation sont considérés comme validés : rien ne change pour eux.
    $pdo->prepare("UPDATE lots SET valide_par = 'reprise', valide_le = ? WHERE valide_le IS NULL")->execute([date('Y-m-d H:i:s')]);

    // Partenaire des lots importés le 10/12/2026 (noté dans « cree_par »).
    foreach (["Armée de l'Air" => '%Armée de l\'Air%', 'ONAPE' => '%ONAPE%'] as $partenaire => $motif) {
        $pdo->prepare('UPDATE lots SET partenaire = ? WHERE partenaire IS NULL AND cree_par LIKE ?')->execute([$partenaire, $motif]);
    }
}

/* ------------------------------------------------------------------ */
/* Rôles et permissions                                                 */
/* ------------------------------------------------------------------ */

const ROLES = [
    'admin'       => 'Administrateur',
    'directeur'   => 'Directeur',
    'secretariat' => 'Secrétariat',
];

/** Qui peut faire quoi. Le secrétariat prépare, le directeur valide et annule, l'administrateur gère tout. */
const PERMISSIONS = [
    'valider'      => ['admin', 'directeur'],
    'annuler'      => ['admin', 'directeur'],
    'journal'      => ['admin', 'directeur'],
    'supprimer'    => ['admin'],
    'modeles'      => ['admin'],
    'formations'   => ['admin', 'directeur'],
    'utilisateurs' => ['admin'],
    'sauvegardes'  => ['admin'],
];

function role(): string
{
    return (string) (utilisateur()['role'] ?? 'secretariat');
}

function peut(string $permission): bool
{
    return !isset(PERMISSIONS[$permission]) || in_array(role(), PERMISSIONS[$permission], true);
}

function exiger_permission(string $permission): void
{
    if (!peut($permission)) {
        http_response_code(403);
        flash("Votre rôle (" . (ROLES[role()] ?? role()) . ") ne permet pas cette action.", 'erreur');
        rediriger('index.php');
    }
}

/** Recharge le compte à chaque requête : un compte désactivé ou un rôle changé prend effet immédiatement. */
function rafraichir_utilisateur(): void
{
    $u = utilisateur();
    if (!$u) {
        return;
    }
    $st = db()->prepare('SELECT * FROM utilisateurs WHERE id = ?');
    $st->execute([$u['id']]);
    $ligne = $st->fetch();
    if (!$ligne || (int) ($ligne['actif'] ?? 1) !== 1) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('Ce compte a été désactivé.', 'erreur');
        rediriger('login.php');
    }
    $_SESSION['utilisateur'] = [
        'id'          => (int) $ligne['id'],
        'identifiant' => $ligne['identifiant'],
        'role'        => $ligne['role'] ?? 'admin',
        'nom_complet' => $ligne['nom_complet'] ?? null,
    ];
}

/* ------------------------------------------------------------------ */
/* Journal d'activité                                                   */
/* ------------------------------------------------------------------ */

function journaliser(string $action, string $details = '', ?string $qui = null): void
{
    try {
        db()->prepare('INSERT INTO journal (utilisateur, action, details, ip, cree_le) VALUES (?,?,?,?,?)')->execute([
            $qui ?? (utilisateur()['identifiant'] ?? null),
            $action,
            mb_substr($details, 0, 500),
            substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            date('Y-m-d H:i:s'),
        ]);
    } catch (PDOException $ex) {
        error_log('[attestations] journal : ' . $ex->getMessage());
    }
}

/* ------------------------------------------------------------------ */
/* Statuts des attestations                                             */
/* ------------------------------------------------------------------ */

const STATUTS = [
    'a_imprimer' => 'À imprimer',
    'imprimee'   => 'Imprimée',
    'remise'     => 'Remise',
];

function libelle_statut(array $a): string
{
    if (!empty($a['annulee_le'])) {
        return 'Annulée';
    }
    return STATUTS[$a['statut'] ?? 'a_imprimer'] ?? 'À imprimer';
}

function classe_statut(array $a): string
{
    return !empty($a['annulee_le']) ? 'annulee' : (string) ($a['statut'] ?? 'a_imprimer');
}

/** Un lot non validé s'imprime en brouillon (filigrane « PROJET »). */
function lot_valide(array $lot): bool
{
    return !empty($lot['valide_le']);
}

/** Partenaires déjà utilisés, pour les listes de suggestions. */
function partenaires_connus(): array
{
    return db()->query("SELECT DISTINCT partenaire FROM lots WHERE partenaire IS NOT NULL AND partenaire <> '' ORDER BY partenaire")
        ->fetchAll(PDO::FETCH_COLUMN);
}

/** Nom propre : espaces superflus retirés, mentions entre parenthèses supprimées. */
function nettoyer_nom(string $nom): string
{
    $nom = preg_replace('/\([^)]*\)/u', ' ', $nom);
    return trim(preg_replace('/\s+/u', ' ', (string) $nom));
}

/** Texte comparable : minuscules, sans accents ni ponctuation. */
function normaliser(string $texte): string
{
    $t = mb_strtolower(trim($texte));
    $t = strtr($t, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                    'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'œ' => 'oe']);
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $t));
}

/** Nom de fichier sûr : « Peinture bâtiment – ONAPE » → « Peinture-batiment-ONAPE ». */
function nom_fichier(string ...$parties): string
{
    $s = implode('-', array_filter($parties, fn($p) => trim((string) $p) !== ''));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
                    'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'É' => 'E', 'È' => 'E', 'À' => 'A', 'Ç' => 'C', "'" => '', '’' => '']);
    $s = preg_replace('/[^A-Za-z0-9]+/', '-', $s);
    return trim((string) $s, '-') ?: 'attestations';
}

/** Crée un lot et ses attestations ; renvoie l'identifiant du lot. */
function creer_lot(array $lot, array $participants): int
{
    $pdo = db();
    $maintenant = date('Y-m-d H:i:s');
    $pdo->prepare('INSERT INTO lots (modele_id, formation_id, formation, competences, date_debut, date_fin, duree, lieu, formateur,
                   date_delivrance, lieu_delivrance, partenaire, cree_par, cree_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([
            (int) $lot['modele_id'], $lot['formation_id'] ?: null, $lot['formation'], $lot['competences'] ?? null,
            $lot['date_debut'] ?: null, $lot['date_fin'] ?: null, $lot['duree'] ?? null, $lot['lieu'] ?? null,
            $lot['formateur'] ?? null, $lot['date_delivrance'], $lot['lieu_delivrance'] ?? null,
            trim((string) ($lot['partenaire'] ?? '')) ?: null, utilisateur()['identifiant'] ?? null, $maintenant,
        ]);
    $lotId = (int) $pdo->lastInsertId();
    ajouter_participants($lotId, $lot['date_delivrance'], $participants);
    return $lotId;
}

/** Ajoute des participants [[nom, mention], …] à un lot, avec numéro et jeton de vérification. */
function ajouter_participants(int $lotId, string $dateDelivrance, array $participants): int
{
    $pdo = db();
    $ins = $pdo->prepare('INSERT INTO attestations (lot_id, nom, mention, jeton, cree_le) VALUES (?,?,?,?,?)');
    $num = $pdo->prepare('UPDATE attestations SET numero = ? WHERE id = ?');
    $n = 0;
    foreach ($participants as [$nom, $mention]) {
        $nom = nettoyer_nom((string) $nom);
        if ($nom === '') {
            continue;
        }
        $ins->execute([$lotId, $nom, trim((string) $mention) ?: null, nouveau_jeton(), date('Y-m-d H:i:s')]);
        $id = (int) $pdo->lastInsertId();
        $num->execute([numero_attestation($id, $dateDelivrance), $id]);
        $n++;
    }
    return $n;
}
