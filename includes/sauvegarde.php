<?php
/*
 * Sauvegardes de la base : export SQL compressé (.sql.gz) de toutes les tables.
 * Rangées dans data/sauvegardes/ (dossier interdit d'accès depuis le web : téléchargement
 * uniquement via sauvegardes.php, réservé aux administrateurs).
 * Une sauvegarde automatique est faite si la dernière date de plus de 7 jours ; on garde les 8 dernières.
 */

const SAUVEGARDE_JOURS = 7;
const SAUVEGARDE_GARDER = 8;
const SAUVEGARDE_TABLES = ['utilisateurs', 'modeles', 'formations', 'lots', 'attestations', 'journal', 'migrations'];

function dossier_sauvegardes(): string
{
    $d = RACINE . '/data/sauvegardes';
    if (!is_dir($d)) {
        mkdir($d, 0750, true);
    }
    if (!is_file($d . '/.htaccess')) {
        file_put_contents($d . '/.htaccess', "Require all denied\n");
    }
    return $d;
}

/** Liste des sauvegardes, la plus récente d'abord : [[fichier, taille, date], …]. */
function liste_sauvegardes(): array
{
    $fichiers = glob(dossier_sauvegardes() . '/sauvegarde-*.sql.gz') ?: [];
    rsort($fichiers);
    return array_map(fn($f) => ['fichier' => basename($f), 'taille' => filesize($f), 'date' => filemtime($f)], $fichiers);
}

function creer_sauvegarde(string $origine = 'manuelle'): string
{
    $pdo = db();
    $mysql = db_est_mysql();
    $q = fn(string $nom) => $mysql ? "`$nom`" : "\"$nom\"";
    $sql = "-- Sauvegarde M2E Attestations — " . date('d/m/Y H:i') . " ($origine)\n"
         . "-- Base : " . ($mysql ? 'MySQL' : 'SQLite') . ". Restauration : importer ce fichier dans une base vide\n"
         . "-- créée par install.php (phpMyAdmin › Importer).\n\n";
    if ($mysql) {
        $sql .= "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
    }
    foreach (SAUVEGARDE_TABLES as $table) {
        try {
            $lignes = $pdo->query("SELECT * FROM $table")->fetchAll();
        } catch (PDOException) {
            continue;   // table absente sur une ancienne base
        }
        $sql .= "-- Table $table (" . count($lignes) . " ligne(s))\nDELETE FROM " . $q($table) . ";\n";
        foreach ($lignes as $l) {
            $valeurs = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($l));
            $sql .= 'INSERT INTO ' . $q($table) . ' (' . implode(', ', array_map($q, array_keys($l))) . ') VALUES ('
                  . implode(', ', $valeurs) . ");\n";
        }
        $sql .= "\n";
    }
    if ($mysql) {
        $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";
    }
    $nom = 'sauvegarde-' . date('Y-m-d-His') . '.sql.gz';
    file_put_contents(dossier_sauvegardes() . '/' . $nom, gzencode($sql, 9));

    // Rotation : seules les plus récentes sont gardées.
    foreach (array_slice(liste_sauvegardes(), SAUVEGARDE_GARDER) as $vieille) {
        @unlink(dossier_sauvegardes() . '/' . $vieille['fichier']);
    }
    return $nom;
}

/** Sauvegarde hebdomadaire, déclenchée par la visite d'un administrateur. Ne bloque jamais la page. */
function sauvegarde_automatique(): void
{
    try {
        $derniere = liste_sauvegardes()[0]['date'] ?? 0;
        if (time() - $derniere > SAUVEGARDE_JOURS * 86400) {
            $nom = creer_sauvegarde('automatique');
            journaliser('sauvegarde', "Sauvegarde automatique $nom");
        }
    } catch (Throwable $ex) {
        error_log('[attestations] sauvegarde automatique : ' . $ex->getMessage());
    }
}
