<?php
/*
 * Copiez ce fichier en « config.php » puis adaptez les valeurs.
 * config.php n'est jamais versionné (voir .gitignore).
 *
 * En local : SQLite (aucun serveur MySQL à lancer).
 * Sur Hostinger : MySQL (hPanel > Bases de données > MySQL), hôte « localhost ».
 */
return [
    'app_nom'       => 'M2E Attestations',
    'organisme'     => 'M2E École Polytechnique',
    'lieu_defaut'   => "N'Djamena",          // lieu pré-rempli (formation et « Fait à »)
    'directeur'     => '',                    // nom du Directeur Général imprimé au-dessus de sa signature
    'objectif_annuel' => 200,                 // attestations visées par an (jauge du tableau de bord)

    // --- Base de données -------------------------------------------------
    'db_driver'     => 'sqlite',                       // 'sqlite' ou 'mysql'
    'db_sqlite'     => __DIR__ . '/data/attestations.sqlite',

    'db_host'       => 'localhost',
    'db_name'       => 'u000000000_attestations',
    'db_user'       => 'u000000000_admin',
    'db_pass'       => '',

    // Fuseau horaire (liste : https://www.php.net/manual/fr/timezones.php)
    'fuseau'        => 'Africa/Ndjamena',

    // Préfixe des numéros d'attestation : ATT-2026-00001
    'prefixe_numero' => 'ATT',

    // true uniquement en développement : affiche le détail des erreurs. Toujours false en production.
    'debug'          => false,
];
